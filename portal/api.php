<?php
declare(strict_types=1);
// API JSON untuk tampilan di public/ (pengganti main.py di Hostinger).

const AUTH_COOKIE = 'aa_auth';

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function setAuthCookie(string $value, int $expires): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie(AUTH_COOKIE, $value, ['expires'=>$expires, 'path'=>'/', 'secure'=>$https, 'httponly'=>true, 'samesite'=>'Strict']);
}

function sessionHash(): string
{
    return hash('sha256', (string)($_COOKIE[AUTH_COOKIE] ?? ''), true);
}

// Dipanggil di dalam transaksi untuk akun yang sudah diautentikasi.
function linkLegacyLogs(string $owner, string $name): void
{
    // Login SSO sudah memverifikasi username dan ID profil sebelum sesi dibuat.
    $pending = query('SELECT legacy_log_id, status, message, created_at FROM legacy_attendance
        WHERE username=? AND participant IS NULL ORDER BY legacy_log_id FOR UPDATE', [$name])->fetchAll();
    foreach ($pending as $entry) {
        query('INSERT INTO run_logs (participant, status, message, created_at) VALUES (?,?,?,?)',
            [$owner, $entry['status'], $entry['message'], $entry['created_at']]);
        query('UPDATE legacy_attendance SET participant=? WHERE legacy_log_id=?',
            [$owner, $entry['legacy_log_id']]);
    }
}

function createSession(string $owner, string $name, string $pass, int $expires): string
{
    $token = bin2hex(random_bytes(32));
    db()->beginTransaction();
    try {
        query('DELETE FROM participant_sessions WHERE token_hash=?', [sessionHash()]);
        query('INSERT INTO participant_sessions (token_hash, participant, credential, expires) VALUES (?,?,?,?)',
            [hash('sha256', $token, true), $owner, seal([$name, $pass], "session:$owner"), $expires]);
        query('UPDATE users SET credential=? WHERE participant=? AND auto_absen=1', [seal([$name, $pass], $owner), $owner]);
        linkLegacyLogs($owner, $name);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return $token;
}

function currentUser(): array
{
    $row = query('SELECT participant, credential FROM participant_sessions WHERE token_hash=? AND expires>?',
        [sessionHash(), time()])->fetch();
    if (!$row) respond(['status'=>false, 'need_login'=>true, 'message'=>'Silakan masuk kembali.'], 401);
    $owner = $row['participant'];
    [$username, $password] = unseal($row['credential'], "session:$owner");
    return [$owner, $username, $password];
}

function connectHub(string $owner, string $username, string $password): MagangHub
{
    $hub = new MagangHub();
    if ($hub->login($username, $password) !== $owner) throw new RuntimeException('Akun tidak cocok.');
    return $hub;
}

function profileData(array $raw): array
{
    $photo = (string)($raw['photo_url'] ?? $raw['photo'] ?? $raw['avatar'] ?? '');
    if (str_starts_with($photo, '/')) $photo = 'https://monev.maganghub.kemnaker.go.id' . $photo;
    return [
        'name' => $raw['name'] ?? $raw['full_name'] ?? '',
        'photo_url' => $photo,
        'mitra_name' => $raw['internship_company'] ?? '',
        'position' => $raw['job_role'] ?? '',
        'company_latitude' => $raw['internship_location_latitude'] ?? null,
        'company_longitude' => $raw['internship_location_longitude'] ?? null,
    ];
}

function preferences(string $owner): array
{
    $row = query('SELECT settings, auto_absen FROM users WHERE participant=?', [$owner])->fetch();
    // Pengguna baru: otomatis nonaktif sampai disimpan sendiri.
    if (!$row) return ['user_auto_absen'=>false];
    $s = json_decode($row['settings'], true, 8, JSON_THROW_ON_ERROR);
    $out = ['user_auto_absen'=>(bool)$row['auto_absen']];
    foreach (['location','latitude','longitude','clock_in_time','activity_log','lesson_learned','obstacles'] as $key) {
        $out["user_$key"] = $s[$key] ?? null;
    }
    return $out;
}

/** Validasi isian form. $complete = wajib siap dikirim ke MagangHub. */
function readSettings(array $input, bool $complete): array
{
    $out = [];
    foreach (FIELDS as $key => $label) {
        $value = $input[$key] ?? '';
        if (!is_scalar($value)) throw new DomainException("Isian $label tidak valid.");
        $value = trim((string)$value);
        if (mb_strlen($value) > ($key === 'location' ? 250 : 5000)) throw new DomainException("Isian $label terlalu panjang.");
        if ($complete && $value === '') throw new DomainException("Isi $label terlebih dahulu.");
        if (in_array($key, ['latitude','longitude'], true) && $value !== '') {
            if (!is_numeric($value) || abs((float)$value) > ($key === 'latitude' ? 90 : 180)) {
                throw new DomainException("Koordinat $label tidak valid.");
            }
            $value = (float)$value;
        }
        $out[$key] = $value;
    }
    if ($complete && mb_strlen($out['activity_log']) < 100) throw new DomainException('Aktivitas minimal 100 karakter.');
    $time = $input['clock_in_time'] ?? '13:30';
    if (!is_string($time) || !preg_match('/^(?:0[7-9]|1[0-9]|2[0-3]):[0-5][0-9]$/D', $time)) {
        throw new DomainException('Pilih jam antara 07:00 dan 23:59 WIB.');
    }
    $out['clock_in_time'] = $time;
    return $out;
}

function saveSettings(string $owner, string $username, string $password, array $input): void
{
    $auto = $input['auto_absen'] ?? null;
    if (!is_bool($auto)) throw new DomainException('Status absen otomatis tidak valid.');
    $s = readSettings($input, $auto);
    query('INSERT INTO users (participant, settings, auto_absen, clock_time, credential) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE settings=VALUES(settings), auto_absen=VALUES(auto_absen),
        clock_time=VALUES(clock_time), credential=VALUES(credential), attempts=0',
        [$owner, json_encode($s, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), (int)$auto, $s['clock_in_time'],
            $auto ? seal([$username, $password], $owner) : null]);
}

function leaveDates(string $owner): array
{
    return query('SELECT leave_date FROM leave_days WHERE participant=? AND leave_date>=? ORDER BY leave_date',
        [$owner, date('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN);
}

function changeLeave(string $owner, array $input): void
{
    $parse = static function (mixed $value): DateTimeImmutable {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (!$date || $date->format('Y-m-d') !== $value) throw new DomainException('Tanggal tidak valid.');
        return $date;
    };
    $action = $input['action'] ?? '';
    if ($action === 'remove') {
        query('DELETE FROM leave_days WHERE participant=? AND leave_date=?',
            [$owner, $parse($input['date'] ?? null)->format('Y-m-d')]);
        return;
    }
    if ($action !== 'add') throw new DomainException('Aksi izin tidak dikenal.');
    $from = $parse($input['from'] ?? null);
    $to = $parse($input['to'] ?? null);
    $today = new DateTimeImmutable('today');
    if ($from < $today || $to < $from || $to > $today->modify('+180 days')) {
        throw new DomainException('Pilih tanggal mulai hari ini, paling jauh 180 hari ke depan.');
    }
    if ($from->diff($to)->days > 30) throw new DomainException('Maksimal 31 hari sekali tambah.');
    for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
        query('INSERT IGNORE INTO leave_days (participant, leave_date) VALUES (?,?)', [$owner, $day->format('Y-m-d')]);
    }
}

// Menghapus semua data peserta di portal. Data di MagangHub tidak disentuh.
function deleteAccount(string $owner, string $username): void
{
    db()->beginTransaction();
    try {
        foreach (['users','participant_sessions','reports','run_logs','leave_days'] as $table) {
            query("DELETE FROM $table WHERE participant=?", [$owner]);
        }
        // Riwayat lama yang belum tertaut dicocokkan lewat username, supaya tidak terimpor lagi.
        query('DELETE FROM legacy_attendance WHERE participant=? OR (participant IS NULL AND username=?)', [$owner, $username]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function handleApi(string $endpoint): never
{
    try {
        // Header khusus tidak bisa dikirim lintas situs tanpa izin CORS: pelindung CSRF.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') respond(['status'=>false, 'message'=>'Permintaan ditolak.'], 403);
        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        if (in_array($endpoint, ['login','logout','save_settings','trigger','delete_account'], true) && !$post) respond(['status'=>false], 405);
        $input = $post ? json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true) : [];
        if (!is_array($input)) respond(['status'=>false, 'message'=>'JSON tidak valid.'], 400);

        if ($endpoint === 'logout') {
            query('DELETE FROM participant_sessions WHERE token_hash=?', [sessionHash()]);
            setAuthCookie('', 1);
            respond(['status'=>true]);
        }
        if ($endpoint === 'login') {
            $name = $input['username'] ?? '';
            $pass = $input['password'] ?? '';
            if (!is_string($name) || !is_string($pass) || trim($name) === '' || $pass === '' || strlen($name)>254 || strlen($pass)>1024) {
                throw new DomainException('Periksa kembali nama pengguna dan kata sandi.');
            }
            $name = trim($name);
            limitLogin($_SERVER['REMOTE_ADDR'], $name);
            $hub = new MagangHub();
            try { $owner = $hub->login($name, $pass); }
            catch (Throwable $e) {
                error_log('Login SSO gagal: ' . $e->getMessage());
                throw new DomainException('Gagal masuk. Periksa akun SIAPkerja atau coba lagi saat SSO tersedia.');
            }
            $remember = !empty($input['remember']);
            $expires = time() + ($remember ? 30 * 86400 : 28800);
            $token = createSession($owner, $name, $pass, $expires);
            setAuthCookie($token, $remember ? $expires : 0);
            respond(['status'=>true, 'session'=>true, 'profile'=>profileData($hub->profile)]);
        }

        [$owner, $username, $password] = currentUser();
        switch ($endpoint) {
            case 'delete_account':
                deleteAccount($owner, $username);
                setAuthCookie('', 1);
                respond(['status'=>true, 'message'=>'Akun dan data Anda sudah dihapus.']);

            case 'leave':
                if ($post) changeLeave($owner, $input);
                respond(['status'=>true, 'dates'=>leaveDates($owner)]);

            case 'status':
                $hub = connectHub($owner, $username, $password);
                respond(['status'=>true, 'db_connected'=>true, 'profile'=>profileData($hub->profile),
                    'preferences'=>preferences($owner), 'is_attended'=>attended($hub, $owner, date('Y-m-d'))]);

            case 'save_settings':
                saveSettings($owner, $username, $password, $input);
                respond(['status'=>true, 'message'=>'Pengaturan tersimpan.']);

            case 'trigger':
                $s = readSettings($input, true);
                unset($s['clock_in_time']);
                $reason = null;
                $state = deliver([
                    'work_date'=>date('Y-m-d'), 'participant'=>$owner,
                    'credential'=>seal([$username, $password], $owner),
                    'payload'=>json_encode($s, JSON_THROW_ON_ERROR),
                ], new MagangHub(), '23:59', $reason);
                [$result, $message] = outcome($state);
                recordRun($owner, $result, withReason($message, $reason));
                respond(['status'=>$result !== 'FAILED', 'message'=>$message], $result === 'FAILED' ? 502 : 200);

            case 'logs':
                db()->beginTransaction();
                try {
                    linkLegacyLogs($owner, $username);
                    db()->commit();
                } catch (Throwable $e) {
                    db()->rollBack();
                    throw $e;
                }
                respond(['status'=>true, 'logs'=>query('SELECT status, message, created_at FROM run_logs
                    WHERE participant=? ORDER BY created_at DESC, id DESC LIMIT 15', [$owner])->fetchAll()]);

            case 'daily_logs':
                $response = connectHub($owner, $username, $password)
                    ->api('/daily-logs?' . http_build_query(['participant_id'=>$owner, 'limit'=>25]));
                respond(['status'=>true, 'logs'=>$response['data'] ?? []]);
        }
        respond(['status'=>false, 'message'=>'Aksi tidak dikenal.'], 404);
    } catch (DomainException $e) {
        // Login membaca field status; endpoint lain membaca kode HTTP.
        respond(['status'=>false, 'message'=>$e->getMessage()], http_response_code() === 429 ? 429 : 422);
    } catch (Throwable $e) {
        error_log("API $endpoint gagal: " . $e->getMessage());
        respond(['status'=>false, 'message'=>'Server belum dapat melayani permintaan. Coba lagi.'], 503);
    }
}
