<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/reports.php';
require __DIR__.'/maganghub.php';
require __DIR__.'/cron.php';
require __DIR__.'/api.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=(), payment=()');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!$https && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) {
    http_response_code(403); exit('Gunakan HTTPS untuk membuka portal.');
}
if ($https) header('Strict-Transport-Security: max-age=31536000');

if (isset($_GET['api'])) {
    handleApi(is_string($_GET['api']) ? $_GET['api'] : '');
}

$html = file_get_contents(dirname(__DIR__).'/public/index.html');
// Satu-satunya skrip inline (pemilih tema) diizinkan lewat hash.
preg_match_all('#<script>(.*?)</script>#s', $html, $inline);
$hashes = implode(' ', array_map(fn($s) => "'sha256-".base64_encode(hash('sha256', $s, true))."'", $inline[1]));
header("Content-Security-Policy: default-src 'self'; script-src 'self' $hashes; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' https: data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Content-Type: text/html; charset=utf-8');
// Hostinger menyimpan CSS/JS 7 hari di browser; versi di URL memaksa unduh ulang setelah update.
foreach (['app.js', 'app.css'] as $asset) {
    $html = str_replace('"'.$asset.'"', '"'.$asset.'?v='.filemtime(dirname(__DIR__).'/public/'.$asset).'"', $html);
}
echo $html;
