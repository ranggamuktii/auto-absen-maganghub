<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) { http_response_code(404); exit; }
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/maganghub.php';
require_once __DIR__.'/auto.php';

function attended(object $client, string $owner, string $date): bool
{
    $response = $client->api('/attendances?' . http_build_query([
        'participant_id' => $owner, 'start_date' => $date, 'end_date' => $date,
    ]));
    if (!isset($response['data']) || !is_array($response['data']) || !array_is_list($response['data'])) {
        throw new RuntimeException('Data absensi tidak terbaca.');
    }
    foreach ($response['data'] as $record) {
        if (substr($record['date'] ?? '', 0, 10) === $date && (string)($record['participant_id'] ?? $owner) === $owner) return true;
    }
    return false;
}

function deliver(array $row, object $client, string $deadline = '23:59', ?string &$reason = null): string
{
    $date = $row['work_date'];
    $owner = $row['participant'];
    try {
        [$username, $password] = unseal($row['credential'], $owner);
        if ($client->login($username, $password) !== $owner) throw new RuntimeException('Login ditolak: akun tidak cocok.');
        if (attended($client, $owner, $date)) return 'recorded';
        $payload = json_decode($row['payload'], true, 8, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $reason = failureReason($e);
        return 'failed';
    }
    if ($date !== date('Y-m-d') || date('H:i') > $deadline) return 'missed';
    try {
        $result = $client->api('/attendances/with-daily-log', ['date'=>$date, 'status'=>'PRESENT'] + $payload);
        if (($result['success'] ?? true) === false || ($result['status'] ?? true) === false) return 'unknown';
        $receipt = $result['data'] ?? $result;
        if (isset($receipt['id']) || isset($receipt['attendance']['id']) || ($result['success'] ?? false) === true) {
            return 'sent';
        }
        return 'unknown';
    } catch (Throwable) {
        return 'unknown';
    }
}

function runQueue(callable $clientFactory): void
{
    $today = date('Y-m-d');
    query('DELETE FROM login_limits WHERE expires < ?', [time()]);
    query("UPDATE reports SET state='missed',credential=NULL WHERE state='queued' AND
        work_date < ?", [$today]);
    query("UPDATE reports SET state='unknown',credential=NULL WHERE state='processing'
        AND updated_at < CURRENT_TIMESTAMP - INTERVAL 10 MINUTE");
    while (date('Y-m-d') === $today) {
        $row = query("SELECT * FROM reports WHERE work_date=? AND state='queued' AND clock_time<=?
            AND NOT EXISTS (SELECT 1 FROM leave_days l WHERE l.participant=reports.participant AND l.leave_date=reports.work_date)
            ORDER BY clock_time, participant LIMIT 1", [$today,date('H:i:s')])->fetch();
        if (!$row) break;
        $key = [$row['participant'],$today,$row['revision']];
        $claim = query("UPDATE reports SET state='processing',credential=NULL WHERE participant=? AND work_date=?
            AND revision=? AND state='queued'", $key);
        if ($claim->rowCount() !== 1) continue;
        $state = deliver($row, $clientFactory());
        query("UPDATE reports SET state=? WHERE participant=? AND work_date=? AND revision=? AND state='processing'", [$state,...$key]);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        query('DELETE FROM participant_sessions WHERE expires <= ?', [time()]);
        runQueue(fn() => new MagangHub());
        runAuto(fn() => new MagangHub());
    }
    catch (Throwable) { fwrite(STDERR, "Antrean gagal dijalankan. Periksa database dan konfigurasi.\n"); exit(1); }
}
