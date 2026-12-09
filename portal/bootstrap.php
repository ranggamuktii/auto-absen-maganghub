<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

function config(): array
{
    static $settings;
    if ($settings === null) {
        $settings = require __DIR__ . '/config.php';
        $key = base64_decode($settings['key'], true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Kunci aplikasi belum benar.');
        }
        $settings['key'] = $key;
    }
    return $settings;
}

function db(): PDO
{
    static $db;
    $c = config();
    return $db ??= new PDO($c['dsn'], $c['user'], $c['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function query(string $sql, array $args = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($args);
    return $statement;
}

function seal(array $login, string $owner): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt(json_encode($login, JSON_THROW_ON_ERROR), 'aes-256-gcm',
        config()['key'], OPENSSL_RAW_DATA, $iv, $tag, $owner);
    if ($cipher === false) throw new RuntimeException('Enkripsi gagal.');
    return base64_encode($iv . $tag . $cipher);
}

function unseal(string $secret, string $owner): array
{
    $raw = base64_decode($secret, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Kredensial rusak.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', config()['key'],
        OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $owner);
    if ($plain === false) throw new RuntimeException('Kredensial tidak valid.');
    return json_decode($plain, true, 8, JSON_THROW_ON_ERROR);
}

function limitLogin(string $ip, string $login): void
{
    $window = intdiv(time(), 600);
    foreach ([['ip', $ip, 100], ['login', mb_strtolower($login), 8]] as [$type, $value, $max]) {
        $bucket = hash_hmac('sha256', json_encode([$type, $window, $value]), config()['key']);
        query('INSERT INTO login_limits (bucket, expires, attempts) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE attempts = attempts + 1', [$bucket, ($window + 1) * 600]);
        if (query('SELECT attempts FROM login_limits WHERE bucket=?', [$bucket])->fetchColumn() > $max) {
            http_response_code(429);
            throw new DomainException('Terlalu banyak percobaan masuk. Coba lagi dalam 10 menit.');
        }
    }
}
