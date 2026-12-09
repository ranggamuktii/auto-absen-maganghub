<?php
declare(strict_types=1);

const LABELS = [
    'draft' => 'Draf', 'queued' => 'Terjadwal', 'processing' => 'Sedang diproses',
    'sent' => 'Terkirim', 'recorded' => 'Sudah tercatat di MagangHub', 'missed' => 'Jadwal terlewat',
    'failed' => 'Gagal sebelum pengiriman', 'unknown' => 'Periksa hasil di MagangHub',
];
const FIELDS = ['location'=>'Lokasi kerja', 'latitude'=>'Lintang', 'longitude'=>'Bujur',
    'activity_log'=>'Aktivitas', 'lesson_learned'=>'Pembelajaran', 'obstacles'=>'Kendala'];

function editable(string $state): bool
{
    return in_array($state, ['draft','queued','failed'], true);
}

function dateOptions(): array
{
    $today = new DateTimeImmutable('today');
    return array_map(fn($i) => $today->modify("+$i days")->format('Y-m-d'), range(0, 6));
}

function saveReports(string $owner, string $secret, array $input): void
{
    $dates = $input['dates'] ?? [];
    $state = $input['mode'] ?? '';
    if (!in_array($state, ['queued','draft'], true) || !is_array($dates) || !$dates || count($dates) > 7) {
        throw new DomainException('Pilih tanggal dan cara menyimpan laporan.');
    }
    $options = dateOptions();
    foreach ($dates as $date) {
        if (!in_array($date, $options, true)) throw new DomainException('Tanggal di luar rentang perencanaan.');
    }
    $dates = array_unique($dates);
    sort($dates);
    $time = $input['clock_time'] ?? '';
    if (!is_string($time) || !preg_match('/^(?:1[3-9]:[0-5][0-9]|20:00)$/D', $time)) {
        throw new DomainException('Pilih jam antara 13.00 dan 20.00 WIB.');
    }
    if ($state === 'queued' && in_array($options[0], $dates, true) && date('H:i') > '20:00') {
        throw new DomainException('Waktu absensi hari ini sudah berakhir.');
    }
    $payload = [];
    foreach (FIELDS as $key => $label) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new DomainException('Isian tidak valid.');
        $value = trim($value);
        $max = $key === 'location' ? 250 : 5000;
        if (mb_strlen($value) > $max || ($state === 'queued' && $value === '')) {
            throw new DomainException("Periksa isian $label (maksimum $max karakter).");
        }
        if (in_array($key, ['latitude','longitude'], true) && $value !== '') {
            if (!is_numeric($value) || abs((float)$value) > ($key === 'latitude' ? 90 : 180)) {
                throw new DomainException("Koordinat $label tidak valid.");
            }
            $value = (float)$value;
        }
        $payload[$key] = $value;
    }
    if ($state === 'queued' && mb_strlen($payload['activity_log']) < 100) {
        throw new DomainException('Tulis sedikitnya 100 karakter untuk aktivitas sebelum menjadwalkan.');
    }
    $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $credential = $state === 'queued' ? $secret : null;
    db()->beginTransaction();
    try {
        foreach ($dates as $date) {
            $row = query('SELECT state, revision FROM reports WHERE participant=? AND work_date=? FOR UPDATE', [$owner,$date])->fetch();
            if ($row) {
                if (count($dates) !== 1 || $date !== ($input['editing'] ?? '') || !editable($row['state'])
                    || (string)$row['revision'] !== ($input['revision'] ?? '')) {
                    throw new DomainException("Laporan $date sudah ada atau berubah. Buka kembali dari daftar jadwal.");
                }
                query('UPDATE reports SET clock_time=?, payload=?, state=?, credential=?, revision=revision+1
                    WHERE participant=? AND work_date=?', [$time,$json,$state,$credential,$owner,$date]);
            } else {
                if (!empty($input['editing'])) throw new DomainException('Tanggal laporan yang sedang diubah berbeda.');
                query('INSERT INTO reports (clock_time,payload,state,credential,participant,work_date) VALUES (?,?,?,?,?,?)',
                    [$time,$json,$state,$credential,$owner,$date]);
            }
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}
