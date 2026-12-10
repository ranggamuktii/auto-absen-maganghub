<?php
declare(strict_types=1);
// Absen otomatis harian dan catatan hasil eksekusi.

function ensureTables(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS users (
        participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PRIMARY KEY,
        settings MEDIUMTEXT NOT NULL,
        auto_absen TINYINT(1) NOT NULL DEFAULT 0,
        clock_time TIME NOT NULL,
        credential TEXT NULL,
        run_date DATE NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS run_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
        status VARCHAR(16) NOT NULL,
        message VARCHAR(500) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX (participant, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}

/** @return array{0:string,1:string} status riwayat dan pesannya */
function outcome(string $state): array
{
    return match ($state) {
        'sent' => ['SUCCESS', 'Presensi berhasil dikirim'],
        'recorded' => ['SKIPPED', 'Sudah absen hari ini'],
        'unknown' => ['FAILED', 'Hasil tidak pasti, periksa di MagangHub'],
        'missed' => ['FAILED', 'Jadwal terlewat'],
        default => ['FAILED', 'Gagal sebelum pengiriman'],
    };
}

function recordRun(string $owner, string $status, string $message): void
{
    query('INSERT INTO run_logs (participant, status, message, created_at) VALUES (?,?,?,?)',
        [$owner, $status, $message, date('Y-m-d H:i:s')]);
}

function nationalHoliday(object $client, string $date): ?string
{
    try {
        for ($page = 1; $page <= 20; $page++) {
            $response = $client->api('/holidays?' . http_build_query(['page'=>$page, 'limit'=>100]));
            if (empty($response['data'])) break;
            foreach ($response['data'] as $h) {
                if (($h['date'] ?? '') === $date && strtoupper(($h['scope'] ?? '') ?: ($h['type'] ?? '')) === 'NATIONAL') {
                    return (string)($h['name'] ?? 'Libur nasional');
                }
            }
        }
    } catch (Throwable) {} // Kalender libur gagal dibaca: absen tetap jalan.
    return null;
}

function runAuto(callable $clientFactory): void
{
    $today = date('Y-m-d');
    if ((int)date('N') > 5 || date('H:i') > '20:00') return;
    $due = query('SELECT * FROM users WHERE auto_absen=1 AND credential IS NOT NULL AND clock_time<=?
        AND (run_date IS NULL OR run_date<>?)', [date('H:i:s'), $today])->fetchAll();
    foreach ($due as $user) {
        $owner = $user['participant'];
        // Klaim dulu supaya dua cron yang tumpang tindih tidak mengirim dua kali.
        $claim = query('UPDATE users SET run_date=? WHERE participant=? AND (run_date IS NULL OR run_date<>?)',
            [$today, $owner, $today]);
        if ($claim->rowCount() !== 1) continue;
        try {
            $client = $clientFactory();
            [$username, $password] = unseal($user['credential'], $owner);
            $client->login($username, $password);
            $holiday = nationalHoliday($client, $today);
            if ($holiday !== null) {
                recordRun($owner, 'SKIPPED', "Hari libur: $holiday");
                continue;
            }
            $payload = json_decode($user['settings'], true, 8, JSON_THROW_ON_ERROR);
            unset($payload['clock_in_time']);
            $state = deliver(['work_date'=>$today, 'participant'=>$owner, 'credential'=>$user['credential'],
                'payload'=>json_encode($payload, JSON_THROW_ON_ERROR)], $client);
        } catch (Throwable) {
            $state = 'failed';
        }
        [$status, $message] = outcome($state);
        // Gagal sebelum terkirim aman diulang, maksimal 3 kali sehari.
        $attempts = (int)query('SELECT COUNT(*) FROM run_logs WHERE participant=? AND status=? AND created_at>=?',
            [$owner, 'FAILED', "$today 00:00:00"])->fetchColumn();
        if ($state === 'failed' && $attempts < 2) query('UPDATE users SET run_date=NULL WHERE participant=?', [$owner]);
        recordRun($owner, $status, $message);
    }
}
