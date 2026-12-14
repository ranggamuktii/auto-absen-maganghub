<?php
// Run with PORTAL_TEST_DSN (disposable MySQL server, no dbname), PORTAL_TEST_USER and PORTAL_TEST_PASSWORD.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function refused(callable $operation): void
{
    try { $operation(); } catch (DomainException) { return; }
    throw new RuntimeException('Expected request to be refused.');
}
class FixtureHub
{
    public function login(string $username, string $password): string { return $username; }
    public function api(string $path, ?array $payload = null): array
    {
        if ($payload === null) return ['data'=>[]];
        query('INSERT INTO deliveries (work_date) VALUES (?)', [$payload['date']]);
        usleep(150000);
        return ['data'=>['id'=>1]];
    }
}

if (($argv[1] ?? '') === 'worker') {
    require $argv[2].'/cron.php';
    runQueue(fn() => new FixtureHub());
    exit;
}
$dsn = getenv('PORTAL_TEST_DSN');
if (!$dsn || !str_starts_with($dsn, 'mysql:') || str_contains($dsn,'dbname')) exit("Set PORTAL_TEST_DSN to a disposable MySQL server.\n");
$user = getenv('PORTAL_TEST_USER') ?: 'root';
$password = getenv('PORTAL_TEST_PASSWORD') ?: '';
$dbName = 'agenda_test_' . bin2hex(random_bytes(8));
$tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.$dbName;
mkdir($tmp,0700);
$admin = new PDO($dsn,$user,$password);
$admin->exec("CREATE DATABASE `$dbName`");
try {
    foreach (['bootstrap','reports','maganghub','auto','cron','api'] as $file) copy(__DIR__."/../portal/$file.php", "$tmp/$file.php");
    $settings = ['dsn'=>$dsn.';dbname='.$dbName,'user'=>$user,'password'=>$password,'key'=>base64_encode(random_bytes(32))];
    file_put_contents("$tmp/config.php", '<?php return '.var_export($settings,true).';');
    require "$tmp/reports.php";
    require "$tmp/cron.php";
    db()->exec(file_get_contents(__DIR__.'/../portal/schema.sql'));
    require "$tmp/api.php";
    db()->exec(file_get_contents(__DIR__.'/../portal/upgrade.sql'));
    query("INSERT INTO legacy_attendance (legacy_log_id,username,log_date,status,message,created_at)
        VALUES (1,'alice',CURRENT_DATE,'SUCCESS','lama',NOW()),(2,'bob',CURRENT_DATE,'FAILED','lama',NOW())");
    // A distinct minute every ten minutes, spanning 07:00 to 23:30.
    $workday = '2026-12-11';
    for ($i = 0; $i < 100; $i++) {
        $minutes = 420 + 10 * $i;
        $scheduled = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        query('INSERT INTO users (participant,settings,auto_absen,clock_time,credential) VALUES (?,?,?,?,?)',
            ["scheduled-$i", '{}', 1, $scheduled, 'fixture']);
    }
    check(dueUsers($workday, '06:59:59') === [], 'No premature attendance.');
    for ($i = 0; $i < 100; $i++) {
        $minutes = 420 + 10 * $i;
        $now = sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
        $due = dueUsers($workday, $now);
        check(array_column($due, 'participant') === ["scheduled-$i"], 'Independent participant schedule.');
        query('UPDATE users SET run_date=? WHERE participant=?', [$workday, $due[0]['participant']]);
    }
    foreach (['07:00','23:59'] as $time) check(readSettings(['clock_in_time'=>$time], false)['clock_in_time'] === $time, 'Schedule boundary.');
    foreach (['00:00','06:59','24:00'] as $time) refused(fn()=>readSettings(['clock_in_time'=>$time], false));
    $day = date('Y-m-d');
    changeLeave('carol', ['action'=>'add','from'=>$day,'to'=>date('Y-m-d', strtotime('+2 days'))]);
    check(count(leaveDates('carol')) === 3 && onLeave('carol', $day), 'Leave range saved.');
    check(!onLeave('alice', $day), 'Leave is per participant.');
    changeLeave('carol', ['action'=>'remove','date'=>$day]);
    check(!onLeave('carol', $day), 'Leave removed.');
    foreach ([['from'=>'2000-01-01','to'=>'2000-01-01'], ['from'=>$day,'to'=>'x'],
        ['from'=>$day,'to'=>date('Y-m-d', strtotime('+40 days'))]] as $bad) {
        refused(fn()=>changeLeave('carol', ['action'=>'add'] + $bad));
    }
    $token = createSession('alice','alice','example',time()+3600);
    $_COOKIE[AUTH_COOKIE] = $token;
    check(currentUser() === ['alice','alice','example'], 'Session lookup.');
    $newToken = createSession('alice','alice','example',time()+3600);
    check($newToken !== $token, 'Session rotation.');
    check((int)query('SELECT COUNT(*) FROM participant_sessions WHERE token_hash=?',[sessionHash()])->fetchColumn() === 0,
        'Old session invalidated.');
    check((int)query("SELECT COUNT(*) FROM run_logs WHERE participant='alice'")->fetchColumn() === 1,
        'Repeated login must import once.');
    check(query('SELECT participant FROM legacy_attendance WHERE legacy_log_id=2')->fetchColumn() === null,
        'Other usernames stay pending.');
    db()->exec('CREATE TABLE deliveries (work_date DATE)');
    $down = new class extends FixtureHub {
        public function login(string $username, string $password): string { throw new RuntimeException('Koneksi putus.'); }
    };
    query('UPDATE users SET auto_absen=0');
    query('INSERT INTO users (participant,settings,auto_absen,clock_time,credential) VALUES (?,?,?,?,?)',
        ['dave', '{}', 1, '00:00', seal(['dave','example'], 'dave')]);
    $isDue = fn(int $offset) => array_column(dueUsers(date('Y-m-d'), date('H:i:s', time() + $offset)), 'participant') === ['dave'];
    if ((int)date('N') <= 5 && date('H:i') > '00:40' && date('H:i') < '23:20') {
        runAuto(fn() => $down);
        check(query("SELECT message FROM run_logs WHERE participant='dave'")->fetchColumn()
            === "Otomatis: Gagal sebelum pengiriman\nKoneksi putus.", 'Failure reason recorded.');
        check(!$isDue(0) && !$isDue(29 * 60) && $isDue(31 * 60), 'Retry waits 30 minutes.');
        $runDate = fn() => query("SELECT run_date FROM users WHERE participant='dave'")->fetchColumn();
        // Gangguan koneksi: tidak ada batas jumlah percobaan.
        for ($i = 0; $i < 5; $i++) {
            query("DELETE FROM run_logs WHERE participant='dave'");
            runAuto(fn() => $down);
            check($runDate() === null, 'Outage keeps retrying.');
        }
        $rejected = new class extends FixtureHub {
            public function login(string $username, string $password): string { throw new RuntimeException('Login ditolak Kemnaker.'); }
        };
        query("DELETE FROM run_logs WHERE participant='dave'");
        for ($i = 1; $i <= 3; $i++) {
            // Mundurkan catatan lama tanpa keluar dari hari ini, lalu lewati jeda.
            query("UPDATE run_logs SET created_at=CURRENT_DATE WHERE participant='dave'");
            runAuto(fn() => $rejected);
            check($runDate() === ($i < 3 ? null : date('Y-m-d')), 'Rejected login stops after three.');
        }
    } else {
        echo "Retry checks skipped: weekend or near midnight.\n";
    }
    [$today,$next,$third] = dateOptions();
    $secret = seal(['alice','example'], 'alice');
    $form = ['dates'=>[$next,$third],'clock_time'=>'15:00','mode'=>'queued','location'=>'Kantor',
        'latitude'=>'-6','longitude'=>'106','activity_log'=>str_repeat('a',100),'lesson_learned'=>'Belajar','obstacles'=>'Nihil'];
    saveReports('alice',$secret,$form);
    refused(fn()=>saveReports('alice',$secret,['dates'=>[$today,$next]]+$form));
    check((int)query('SELECT COUNT(*) FROM reports')->fetchColumn() === 2,'Batch must roll back.');
    saveReports('bob',seal(['bob','example'],'bob'),['mode'=>'draft','dates'=>[$next],'clock_time'=>'15:00']);
    $edit = ['dates'=>[$next],'mode'=>'draft','editing'=>$next,'revision'=>'1'] + $form;
    saveReports('alice',$secret,$edit);
    refused(fn()=>saveReports('alice',$secret,$edit));
    $row = query('SELECT credential,state FROM reports WHERE participant=? AND work_date=?',['alice',$next])->fetch();
    check($row['credential'] === null && $row['state'] === 'draft','Cancel queued report.');
    check((int)query("SELECT revision FROM reports WHERE participant='bob'")->fetchColumn() === 1,'Participant isolation.');
    try { unseal($secret,'bob'); throw new LogicException('Expected owner binding.'); } catch (RuntimeException) {}
    for ($i=0; $i<8; $i++) limitLogin('127.0.0.1','alice');
    refused(fn()=>limitLogin('127.0.0.1','alice'));

    // Hapus akun: semua data milik peserta hilang, milik orang lain tetap.
    changeLeave('carol', ['action'=>'add','from'=>$day,'to'=>$day]);
    deleteAccount('carol', 'carol');
    check(leaveDates('carol') === [], 'Leave deleted.');
    createSession('erin','erin','example',time()+3600);
    query("INSERT INTO users (participant,settings,auto_absen,clock_time,credential) VALUES ('erin','{}',1,'08:00','fixture')");
    recordRun('erin','SUCCESS','x');
    deleteAccount('erin','erin');
    foreach (['users','participant_sessions','reports','run_logs','leave_days','legacy_attendance'] as $table) {
        check((int)query("SELECT COUNT(*) FROM $table WHERE participant='erin'")->fetchColumn() === 0, "Deleted from $table.");
    }
    check((int)query("SELECT COUNT(*) FROM reports WHERE participant='bob'")->fetchColumn() === 1,'Other participant kept.');

    // Place a due fixture independently of the current hour and exercise overlapping workers.
    $due = query("SELECT * FROM reports WHERE participant='alice' AND work_date=?",[$third])->fetch();
    $due['work_date'] = $today;
    $alreadyRecorded = new class extends FixtureHub {
        public function api(string $path, ?array $payload = null): array {
            if ($payload !== null) throw new LogicException('Duplicate POST.');
            return ['data'=>[['date'=>date('Y-m-d'), 'participant_id'=>'alice']]];
        }
    };
    check(deliver($due, $alreadyRecorded) === 'recorded','Existing remote attendance.');
    $unconfirmed = new class extends FixtureHub {
        public function api(string $path, ?array $payload = null): array {
            if ($payload !== null) throw new RuntimeException('Connection lost after POST.');
            return ['data'=>[]];
        }
    };
    check(deliver($due, $unconfirmed) === 'unknown','Ambiguous POST outcome.');
    query("UPDATE reports SET work_date=?,clock_time='00:00' WHERE participant='alice' AND work_date=?",[$today,$third]);
    $workers = [];
    for ($i=0; $i<2; $i++) $workers[] = proc_open([PHP_BINARY,__FILE__,'worker',$tmp],[], $pipes);
    foreach ($workers as $worker) check(proc_close($worker) === 0,'Worker failed.');
    check((int)query('SELECT COUNT(*) FROM deliveries')->fetchColumn() === 1,'Exactly one POST expected.');
    check(query("SELECT state FROM reports WHERE participant='alice' AND work_date=?",[$today])->fetchColumn() === 'sent','Expected receipt.');
    echo "Portal integration checks passed.\n";
} finally {
    $admin->exec("DROP DATABASE `$dbName`");
    foreach (glob("$tmp/*.php") as $file) unlink($file);
    rmdir($tmp);
}
