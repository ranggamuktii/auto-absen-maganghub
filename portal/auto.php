<?php
declare(strict_types=1);
// Absen otomatis harian dan catatan hasil eksekusi.

const RETRY_MINUTES = 30;
const RETRY_PREFIX = 'Otomatis: Gagal sebelum pengiriman';
const REJECTED_PREFIX = 'Login ditolak';
const MAX_REJECTED = 3;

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

/** Alasan gagal yang aman ditampilkan; detail error lain hanya masuk log server. */
function failureReason(Throwable $e): string
{
    error_log('Presensi gagal: ' . $e->getMessage());
    // Hanya pesan buatan portal. PDOException dan lainnya bisa memuat detail database.
    return get_class($e) === RuntimeException::class ? $e->getMessage() : 'Kesalahan internal (' . get_class($e) . ')';
}

function recordRun(string $owner, string $status, string $message): void
{
    query('INSERT INTO run_logs (participant, status, message, created_at) VALUES (?,?,?,?)',
        [$owner, $status, $message, date('Y-m-d H:i:s')]);
}

/** Baris kedua tampil sebagai rincian di riwayat. */
function withReason(string $message, ?string $reason): string
{
    return $reason === null ? $message : mb_substr("$message\n$reason", 0, 500);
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

function onLeave(string $owner, string $date): bool
{
    return (bool)query('SELECT 1 FROM leave_days WHERE participant=? AND leave_date=?', [$owner, $date])->fetchColumn();
}

function dueUsers(string $today, string $time): array
{
    // Yang baru saja gagal menunggu dulu, supaya gangguan singkat tidak menghabiskan semua percobaan.
    $retryAfter = date('Y-m-d H:i:s', strtotime("$today $time") - RETRY_MINUTES * 60);
    return query("SELECT * FROM users WHERE auto_absen=1 AND credential IS NOT NULL AND clock_time<=?
        AND (run_date IS NULL OR run_date<>?)
        AND NOT EXISTS (SELECT 1 FROM run_logs l WHERE l.participant=users.participant AND l.message LIKE ? AND l.created_at>?)
        ORDER BY clock_time, participant", [$time, $today, RETRY_PREFIX . '%', $retryAfter])->fetchAll();
}

function runAuto(callable $clientFactory): void
{
    $today = date('Y-m-d');
    if ((int)date('N') > 5) return;
    $due = dueUsers($today, date('H:i:s'));
    foreach ($due as $user) {
        $owner = $user['participant'];
        if (date('Y-m-d') !== $today) break;
        // Klaim dulu supaya dua cron yang tumpang tindih tidak mengirim dua kali.
        $claim = query('UPDATE users SET run_date=? WHERE participant=? AND auto_absen=1 AND credential=? AND clock_time<=? AND (run_date IS NULL OR run_date<>?)',
            [$today, $owner, $user['credential'], date('H:i:s'), $today]);
        if ($claim->rowCount() !== 1) continue;
        $reason = null;
        try {
            // Diperiksa sebelum login: tanggal izin tidak boleh menyentuh MagangHub sama sekali.
            if (onLeave($owner, $today)) {
                recordRun($owner, 'SKIPPED', 'Dilewati: tanggal izin');
                continue;
            }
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
                'payload'=>json_encode($payload, JSON_THROW_ON_ERROR)], $client, '23:59', $reason);
        } catch (Throwable $e) {
            $state = 'failed';
            $reason = failureReason($e);
        }
        [$status, $message] = outcome($state);
        // Gagal sebelum terkirim aman diulang tiap RETRY_MINUTES sampai hari berganti.
        // Kecuali login ditolak: berhenti setelah MAX_REJECTED kali sehari.
        $rejected = str_starts_with($reason ?? '', REJECTED_PREFIX);
        db()->beginTransaction();
        try {
            recordRun($owner, $status, withReason('Otomatis: ' . $message, $reason));
            if ($state === 'failed') {
                $count = !$rejected ? 0 : (int)query('SELECT COUNT(*) FROM run_logs WHERE participant=? AND message LIKE ? AND created_at>=?',
                    [$owner, RETRY_PREFIX . "\n" . REJECTED_PREFIX . '%', "$today 00:00:00"])->fetchColumn();
                if ($count < MAX_REJECTED) {
                    query('UPDATE users SET run_date=NULL WHERE participant=? AND run_date=?', [$owner, $today]);
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }
}
