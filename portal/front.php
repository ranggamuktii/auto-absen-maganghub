<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/reports.php';
require __DIR__.'/maganghub.php';

header("Cache-Control: no-store");
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!$https && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
    http_response_code(403); exit('Gunakan HTTPS untuk membuka portal.');
}
if ($https) header('Strict-Transport-Security: max-age=31536000');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('magang_portal');
session_cache_limiter('');
$cookiePath = substr($_SERVER['SCRIPT_NAME'], 0, strrpos($_SERVER['SCRIPT_NAME'], '/') + 1);
session_set_cookie_params(['secure'=>$https,'httponly'=>true,'samesite'=>'Lax','path'=>$cookiePath]);
if (!session_start()) {
    http_response_code(503);
    exit('Penyimpanan sesi portal belum tersedia.');
}
if (isset($_SESSION['owner']) && (time() - $_SESSION['active'] > 1800 || time() - $_SESSION['started'] > 28800)) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['active'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function h(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrfField(): void { echo '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
function reloadPortal(): never { header('Location: index.php', true, 303); exit; }

$error = '';
$rows = [];
$form = [];
$editing = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
try {
    $owner = $_SESSION['owner'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            throw new DomainException('Formulir kedaluwarsa. Muat ulang halaman.');
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'login' && $owner === null) {
            $name = $_POST['username'] ?? '';
            $pass = $_POST['password'] ?? '';
            if (!is_string($name) || !is_string($pass) || trim($name) === '' || $pass === '' || strlen($name)>254 || strlen($pass)>1024) {
                throw new DomainException('Periksa kembali nama pengguna dan kata sandi.');
            }
            limitLogin($_SERVER['REMOTE_ADDR'], trim($name));
            try { $id = (new MagangHub())->login(trim($name), $pass); }
            catch (Throwable) { throw new DomainException('Gagal masuk. Periksa akun SIAPkerja atau coba lagi saat SSO tersedia.'); }
            $secret = seal([trim($name),$pass], $id);
            session_regenerate_id(true);
            $_SESSION = ['owner'=>$id,'credential'=>$secret,'csrf'=>bin2hex(random_bytes(32)), 'active'=>time(),'started'=>time()];
            reloadPortal();
        }
        if ($owner === null) { http_response_code(401); throw new DomainException('Masuk untuk mengakses laporan.'); }
        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            reloadPortal();
        }
        if ($action !== 'save') throw new DomainException('Aksi tidak dikenal.');
        $form = $_POST;
        $editing = is_string($form['editing'] ?? null) ? $form['editing'] : '';
        saveReports($owner, $_SESSION['credential'], $_POST);
        $_SESSION['flash'] = $_POST['mode'] === 'queued' ? 'Jadwal pengiriman tersimpan.' : 'Draf tersimpan.';
        reloadPortal();
    }
} catch (DomainException $e) { $error = $e->getMessage(); }
catch (Throwable) { http_response_code(503); $error = 'Portal belum dapat melayani permintaan. Periksa konfigurasi atau coba lagi.'; }

if ($owner !== null) {
    try {
        $rows = query('SELECT work_date,clock_time,state,revision FROM reports WHERE participant=? ORDER BY work_date DESC LIMIT 60', [$owner])->fetchAll();
        $source = $_GET['edit'] ?? $_GET['copy'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $source !== null) {
            $row = is_string($source) ? query('SELECT * FROM reports WHERE participant=? AND work_date=?', [$owner,$source])->fetch() : false;
            if (!$row) throw new DomainException('Laporan tidak ditemukan.');
            $form = json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR);
            $form['clock_time'] = substr($row['clock_time'],0,5);
            if (isset($_GET['edit'])) {
                if (!editable($row['state']) || !in_array($source,dateOptions(),true)) throw new DomainException('Jadwal sudah ditutup.');
                $editing = $source;
                $form['revision'] = $row['revision'];
            }
        }
    } catch (DomainException $e) { $error = $e->getMessage(); }
    catch (Throwable) { http_response_code(503); $error = 'Gagal memuat daftar laporan.'; }
}
require __DIR__.'/view.php';
