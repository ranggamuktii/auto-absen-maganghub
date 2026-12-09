<?php
$months = [1=>'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$upcoming = [];
$past = [];
foreach ($rows as $row) {
    if ($row['work_date'] >= $options[0]) {
        $upcoming[] = $row;
    } else {
        $past[] = $row;
    }
}
// The query returns newest first. Show the nearest upcoming date first.
$groups = ['Hari ini dan mendatang' => array_reverse($upcoming), 'Sebelumnya' => $past];
?>
<section class="card history" id="riwayat" aria-labelledby="history-title" tabindex="-1">
    <h2 id="history-title">Jadwal dan riwayat</h2>
    <?php if (!$rows): ?>
        <p class="empty">Belum ada laporan tersimpan.</p>
    <?php endif; ?>
    <?php foreach ($groups as $heading => $entries): ?>
        <?php if (!$entries) continue; ?>
        <h3><?= h($heading) ?></h3>
        <ul class="history-list">
            <?php foreach ($entries as $entry):
                $date = $entry['work_date'];
                $day = new DateTimeImmutable($date);
                $dayLabel = $date === $options[0] ? 'Hari ini' : $days[$day->format('w')];
                $label = $dayLabel.', '.$day->format('j').' '.$months[$day->format('n')].' '.$day->format('Y');
                $time = substr($entry['clock_time'], 0, 5);
            ?>
                <li class="entry">
                    <div class="date-tile<?= in_array($day->format('w'), ['0', '6'], true) ? ' weekend' : '' ?>" aria-hidden="true"><b><?= $day->format('d') ?></b><span><?= h($months[(int) $day->format('n')]) ?></span></div>
                    <div class="entry-main">
                        <div class="when">
                            <strong><time datetime="<?= h($date) ?>"><?= h($label) ?></time></strong>
                            <time class="clock" datetime="<?= h($time) ?>"><?= h($time) ?> WIB</time>
                        </div>
                        <p class="status <?= h($entry['state']) ?>"><?= h(LABELS[$entry['state']]) ?></p>
                        <div class="links">
                            <?php if (editable($entry['state']) && in_array($date, $options, true)): ?>
                                <a href="?edit=<?= h($date) ?>" aria-label="Ubah laporan <?= h($label) ?>">Ubah</a>
                            <?php endif; ?>
                            <a href="?copy=<?= h($date) ?>" aria-label="Salin ke tanggal lain dari <?= h($label) ?>">Salin ke tanggal lain</a>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endforeach; ?>
    <a class="official" href="https://monev.maganghub.kemnaker.go.id/">Buka MagangHub <span aria-hidden="true">↗</span></a>
</section>
