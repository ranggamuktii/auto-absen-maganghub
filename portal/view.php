<?php
$days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$options = dateOptions();
$selectedDates = (array) ($form['dates'] ?? [date('Y-m-d')]);
$value = static function (string $key, string $default = '') use ($form): string {
    $input = $form[$key] ?? $default;
    return is_scalar($input) ? h($input) : '';
};
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Agenda magang</title>
    <link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="topbar">
    <div class="bar-inner">
        <strong class="brand">Agenda magang</strong>
        <?php if ($owner !== null): ?>
            <form method="post">
                <?php csrfField(); ?>
                <button class="secondary" name="action" value="logout">Keluar</button>
            </form>
        <?php endif; ?>
    </div>
</header>
<main>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>

    <?php if ($owner === null): ?>
        <section class="card login">
            <h1>Masuk ke agenda</h1>
            <p>Gunakan akun SIAPkerja untuk mengelola laporan dan jam absensi Anda.</p>
            <form method="post">
                <?php csrfField(); ?>
                <label>Email atau nama pengguna<input required name="username" autocomplete="username" maxlength="254"></label>
                <label>Kata sandi<input required type="password" name="password" autocomplete="current-password" maxlength="1024"></label>
                <p class="hint">Kredensial disimpan terenkripsi selama sesi. Untuk laporan terjadwal, salinannya disimpan hingga jadwal diproses atau dikembalikan ke draf.</p>
                <button name="action" value="login">Masuk dengan SIAPkerja</button>
            </form>
        </section>
    <?php else: ?>
        <h1>Agenda saya</h1>
        <div class="layout">
            <section class="card">
                <h2><?= $editing ? 'Ubah laporan' : 'Siapkan laporan' ?></h2>
                <form method="post" action="index.php">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="editing" value="<?= h($editing) ?>">
                    <input type="hidden" name="revision" value="<?= $value('revision') ?>">
                    <fieldset>
                        <legend>Tanggal laporan</legend>
                        <?php if ($editing): ?>
                            <input type="hidden" name="dates[]" value="<?= h($editing) ?>">
                            <strong><?= h($editing) ?></strong>
                        <?php else: ?>
                            <p class="hint">Pilih beberapa tanggal jika isi laporan dan jamnya sama.</p>
                            <div class="dates">
                                <?php foreach ($options as $date): $day = strtotime($date); ?>
                                    <label>
                                        <input type="checkbox" name="dates[]" value="<?= $date ?>" <?= in_array($date, $selectedDates, true) ? 'checked' : '' ?>>
                                        <span><?= $days[date('w', $day)] ?><b><?= date('d/m', $day) ?></b></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </fieldset>
                    <label>Jam pengiriman (WIB)<input required type="time" name="clock_time" min="13:00" max="20:00" value="<?= $value('clock_time', '15:00') ?>"></label>
                    <div class="coordinates">
                        <?php foreach (['location', 'latitude', 'longitude'] as $key): ?>
                            <label><?= h(FIELDS[$key]) ?><input name="<?= $key ?>" maxlength="250" value="<?= $value($key) ?>"></label>
                        <?php endforeach; ?>
                    </div>
                    <?php foreach (['activity_log', 'lesson_learned', 'obstacles'] as $key): ?>
                        <label><?= h(FIELDS[$key]) ?>
                            <?php if ($key === 'activity_log'): ?><small>Minimal 100 karakter untuk dijadwalkan</small><?php endif; ?>
                            <textarea name="<?= $key ?>" rows="3" maxlength="5000"><?= $value($key) ?></textarea>
                        </label>
                    <?php endforeach; ?>
                    <p class="hint">Draf boleh belum lengkap. Jika jam pilihan hari ini sudah lewat, jadwal masuk antrean saat disimpan.</p>
                    <div class="actions">
                        <button class="secondary" name="mode" value="draft">Simpan draf</button>
                        <button name="mode" value="queued">Jadwalkan pengiriman</button>
                    </div>
                </form>
            </section>
            <section class="card history">
                <h2>Jadwal dan riwayat</h2>
                <?php if (!$rows): ?><p class="empty">Belum ada laporan tersimpan.</p><?php endif; ?>
                <?php foreach ($rows as $row): $date = $row['work_date']; ?>
                    <article>
                        <div class="when"><strong><?= h($date) ?></strong><time><?= h(substr($row['clock_time'], 0, 5)) ?> WIB</time></div>
                        <p class="status <?= h($row['state']) ?>"><?= h(LABELS[$row['state']]) ?></p>
                        <div class="links">
                            <?php if (editable($row['state']) && in_array($date, $options, true)): ?>
                                <a href="?edit=<?= h($date) ?>">Ubah</a>
                            <?php endif; ?>
                            <a href="?copy=<?= h($date) ?>">Salin ke tanggal lain</a>
                        </div>
                    </article>
                <?php endforeach; ?>
                <a class="official" href="https://monev.maganghub.kemnaker.go.id/">Buka MagangHub</a>
            </section>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
