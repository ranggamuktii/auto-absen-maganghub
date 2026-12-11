#!/bin/sh
# Deploy biasa di Hostinger: seluruh repo berada di public_html, update cukup git pull.
# .htaccess di root repo hanya mengizinkan index.php, CSS, JS, dan gambar; semua yang lain (termasuk .git
# dan portal/config.php) dijawab 403.
#
#   sh deploy/hostinger.sh update   tarik kode terbaru (default; pertama kali juga mengisi folder)
#   sh deploy/hostinger.sh init     buat portal/config.php (kata sandi DB diketik sendiri)
#   sh deploy/hostinger.sh check    periksa PHP, ekstensi, koneksi database, dan tabel
set -eu

DOMAIN_DIR="${DOMAIN_DIR:-$HOME/domains/botabsen.danovadigital.com}"
REPO_URL="${REPO_URL:-https://github.com/ranggamuktii/auto-absen-maganghub.git}"
APP_DIR="${APP_DIR:-$DOMAIN_DIR/public_html}"
BRANCH="${BRANCH:-main}"
PHP="${PHP:-php}"
PORTAL="$APP_DIR/portal"

say() { printf '\n== %s\n' "$*"; }

update() {
    say "Mengambil kode ($BRANCH) ke $APP_DIR"
    mkdir -p "$APP_DIR"
    if [ ! -d "$APP_DIR/.git" ]; then
        git -C "$APP_DIR" init --quiet
        git -C "$APP_DIR" remote add origin "$REPO_URL"
    fi
    git -C "$APP_DIR" fetch --quiet origin "$BRANCH"
    git -C "$APP_DIR" checkout --quiet -B "$BRANCH" "origin/$BRANCH" -f
    git -C "$APP_DIR" reset --quiet --hard "origin/$BRANCH"
    git -C "$APP_DIR" log -1 --format='Versi: %h %s'

    say "Memeriksa sintaks PHP"
    for f in "$APP_DIR"/index.php "$PORTAL"/*.php; do "$PHP" -l "$f" >/dev/null; done
    echo "ok"
    [ -f "$PORTAL/config.php" ] && migrate
    [ -f "$PORTAL/config.php" ] || echo "config.php belum ada. Jalankan: sh deploy/hostinger.sh init"
}

# upgrade.sql hanya berisi CREATE TABLE IF NOT EXISTS, jadi aman dijalankan berulang.
migrate() {
    say "Memperbarui tabel database"
    "$PHP" -r 'require $argv[1]."/bootstrap.php"; db()->exec(file_get_contents($argv[1]."/upgrade.sql")); echo "ok".PHP_EOL;' "$PORTAL"
}

init_config() {
    if [ -f "$PORTAL/config.php" ]; then
        echo "config.php sudah ada di $PORTAL. Hapus dulu jika ingin membuat ulang."; exit 1
    fi
    printf 'Nama database [u192460899_absen_monev]: '; read -r DB_NAME; DB_NAME="${DB_NAME:-u192460899_absen_monev}"
    printf 'Pengguna database [u192460899_botmaganghub]: '; read -r DB_USER; DB_USER="${DB_USER:-u192460899_botmaganghub}"
    printf 'Kata sandi database (tidak ditampilkan): '; stty -echo; read -r DB_PASS; stty echo; echo
    [ -n "$DB_PASS" ] || { echo "Kata sandi kosong."; exit 1; }
    DB_NAME="$DB_NAME" DB_USER="$DB_USER" DB_PASS="$DB_PASS" "$PHP" -r '
        $c = ["dsn" => "mysql:host=localhost;dbname=".getenv("DB_NAME").";charset=utf8mb4",
              "user" => getenv("DB_USER"), "password" => getenv("DB_PASS"),
              "key" => base64_encode(random_bytes(32))];
        file_put_contents($argv[1], "<?php\nreturn ".var_export($c, true).";\n");
    ' "$PORTAL/config.php"
    chmod 600 "$PORTAL/config.php"
    echo "Dibuat: $PORTAL/config.php"
    echo "PENTING: cadangkan nilai 'key' di file itu secara terpisah. Jika hilang, kredensial terjadwal tidak bisa dibuka."
}

check() {
    say "PHP"; "$PHP" -v | head -1
    say "Ekstensi"
    for e in pdo_mysql curl openssl mbstring dom session; do
        "$PHP" -m | grep -qi "^$e$" && echo "ok   $e" || echo "HILANG $e"
    done
    say "Database"
    "$PHP" -r '
        require $argv[1]."/bootstrap.php";
        config();
        $t = query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo "Terhubung. Tabel: ".($t ? implode(", ", $t) : "(kosong, impor portal/schema.sql di phpMyAdmin)").PHP_EOL;
        unseal(seal(["a", "b"], "x"), "x"); echo "Enkripsi ok".PHP_EOL;
    ' "$PORTAL"
    say "Cron"
    echo "Perintah cron (tipe PHP): $PORTAL/cron.php"
}

case "${1:-update}" in
    init) init_config ;;
    update) update ;;
    check) check ;;
    *) echo "Pakai: sh deploy/hostinger.sh [update|init|check]"; exit 1 ;;
esac
