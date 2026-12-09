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
    <title>Auto Absen MagangHub</title>
    <link rel="icon" href="maganghub-logo.png" type="image/png">
    <script src="portal.js"></script>
    <link rel="stylesheet" href="portal.css">
</head>
<body>
<header class="topbar">
    <div class="bar-inner">
        <a class="brand" href="index.php"><img src="maganghub-logo.png" width="32" height="32" alt=""><span>Auto Absen <span class="sub">MagangHub</span></span></a>
        <div class="toolbar">
        <?php if ($owner !== null): ?>
            <button type="button" id="tour-open" class="icon" aria-label="Tutorial">?</button>
        <?php endif; ?>
        <button type="button" id="theme-toggle" class="tsw" role="switch" aria-checked="false" aria-label="Mode malam"><svg class="ic sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><svg class="ic moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
        <?php if ($owner !== null): ?>
            <form method="post">
                <?php csrfField(); ?>
                <button class="secondary" name="action" value="logout">Keluar</button>
            </form>
        <?php endif; ?>
        </div>
    </div>
</header>
<main>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if ($flash): ?><p class="notice" role="status"><?= h($flash) ?></p><?php endif; ?>
    

    <?php if ($owner === null): ?>
        <section class="login">
            <img class="mark" src="maganghub-logo.png" width="56" height="56" alt="MagangHub">
            <h1>Masuk</h1>
            <p class="lead">Gunakan akun SIAPkerja Anda.</p>
            <form method="post" data-loading="Menghubungkan ke SIAPkerja…">
                <?php csrfField(); ?>
                <label>Email atau username<input required name="username" autocomplete="username" autocapitalize="off" maxlength="254"></label>
                <label>Kata sandi
                    <span class="field"><input required id="password" type="password" name="password" autocomplete="current-password" maxlength="1024"><button type="button" id="pw-toggle" class="reveal" aria-pressed="false">Tampilkan</button></span>
                </label>
                <button class="primary" name="action" value="login">Masuk</button>
                <p class="pending" role="status"></p>
                <p class="hint">Data masuk dienkripsi dan hanya dipakai untuk menjalankan jadwal Anda.</p>
            </form>
        </section>
    <?php else: ?>
        <div class="agenda-heading">
            <h1>Agenda saya</h1>
            <a class="history-shortcut" href="#riwayat">Lihat riwayat</a>
        </div>
        <section class="tour" id="tour" aria-label="Tutorial" hidden>
            <div class="tour-head"><strong class="count"></strong><button type="button" class="link" data-skip>Lewati</button></div>
            <div data-step="#dates-set"><h2>1. Pilih tanggal dan jam</h2><p>Centang satu atau beberapa tanggal, lalu atur jam pengiriman dalam WIB.</p></div>
            <div data-step="#fields" hidden><h2>2. Isi laporan</h2><p>Tulis lokasi, aktivitas (minimal 100 karakter), pembelajaran, dan kendala.</p></div>
            <div data-step="#actions" hidden><h2>3. Simpan atau jadwalkan</h2><p>Pilih Simpan draf jika belum selesai, atau Jadwalkan pengiriman jika laporan sudah siap.</p></div>
            <div data-step="#riwayat" hidden><h2>4. Periksa riwayat</h2><p>Pantau status tiap laporan. Ubah laporan yang masih terbuka atau salin ke tanggal lain.</p></div>
            <div class="dots" aria-hidden="true"><i class="dot"></i><i class="dot"></i><i class="dot"></i><i class="dot"></i></div>
            <div class="tour-act"><button type="button" class="secondary" data-back hidden>Kembali</button><button type="button" class="primary" data-next>Lanjut</button></div>
        </section>
        <div class="layout">
            <section class="card" id="form-card">
                <h2><?= $editing ? 'Ubah laporan' : 'Siapkan laporan' ?></h2>
                <form method="post" action="index.php" data-loading="Menyimpan laporan…">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="editing" value="<?= h($editing) ?>">
                    <input type="hidden" name="revision" value="<?= $value('revision') ?>">
                    <fieldset id="dates-set">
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
                    <div id="fields"><label>Jam pengiriman (WIB)<input required type="time" name="clock_time" min="13:00" max="20:00" value="<?= $value('clock_time', '15:00') ?>"></label>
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
                    </div>
                    <p class="hint">Draf boleh belum lengkap. Jika jam pilihan hari ini sudah lewat, jadwal masuk antrean saat disimpan.</p>
                    <div class="actions" id="actions">
                        <button class="secondary" name="mode" value="draft">Simpan draf</button>
                        <button name="mode" value="queued">Jadwalkan pengiriman</button>
                    </div>
                    <p class="pending" role="status"></p>
                </form>
            </section>
            <?php require __DIR__.'/history.php'; ?>
        </div>
    <?php endif; ?>
</main>
<footer class="credit">
    <span>Powered by</span>
    <a href="https://danovadigital.com/" aria-label="Danova Digital">
        <img src="DanovaMark-96.webp" width="32" height="32" alt="">
        <span class="danova-name">Danova<span>digital</span></span>
    </a>
</footer>
</body>
</html>
