#!/bin/sh
# Pasang atau perbarui portal di Hostinger lewat SSH.
#   sh deploy/hostinger.sh init     buat portal/config.php (sekali saja, kata sandi diketik sendiri)
#   sh deploy/hostinger.sh update   tarik kode terbaru dan salin ke domain (default)
#   sh deploy/hostinger.sh check    periksa PHP, ekstensi, koneksi database, dan tabel
set -eu

DOMAIN_DIR="${DOMAIN_DIR:-$HOME/domains/botabsen.danovadigital.com}"
REPO_URL="${REPO_URL:-https://github.com/ranggamuktii/auto-absen-maganghub.git}"
APP_DIR="${APP_DIR:-$HOME/apps/auto-absen-maganghub}"
BRANCH="${BRANCH:-main}"
PUBLIC="$DOMAIN_DIR/public_html"
PRIVATE="$DOMAIN_DIR/portal"
PHP="${PHP:-php}"

say() { printf '\n== %s\n' "$*"; }

sync_code() {
    say "Mengambil kode ($BRANCH)"
    if [ -d "$APP_DIR/.git" ]; then
        git -C "$APP_DIR" fetch --quiet origin "$BRANCH"
        git -C "$APP_DIR" reset --hard "origin/$BRANCH"
    else
        mkdir -p "$(dirname "$APP_DIR")"
        git clone --quiet --branch "$BRANCH" "$REPO_URL" "$APP_DIR"
    fi
    git -C "$APP_DIR" log -1 --format='Versi: %h %s'

    say "Memeriksa sintaks PHP"
    for f in "$APP_DIR"/index.php "$APP_DIR"/portal/*.php; do "$PHP" -l "$f" >/dev/null; done

    say "Menyalin berkas publik ke public_html"
    mkdir -p "$PUBLIC" "$PRIVATE"
    for f in .htaccess index.php portal.css portal.js DanovaMark-96.webp maganghub-logo.png; do
        cp "$APP_DIR/$f" "$PUBLIC/$f"
    done

    say "Menyalin kode privat ke portal (config.php tidak disentuh)"
    for f in "$APP_DIR"/portal/*.php "$APP_DIR"/portal/schema.sql; do
        [ "$(basename "$f")" = config.php ] && continue
        cp "$f" "$PRIVATE/"
    done
    chmod 700 "$PRIVATE"
}

init_config() {
    if [ -f "$PRIVATE/config.php" ]; then
        echo "config.php sudah ada di $PRIVATE. Hapus dulu jika ingin membuat ulang."; exit 1
    fi
    mkdir -p "$PRIVATE"
    printf 'Nama database [u192460899_absen_monev]: '; read -r DB_NAME; DB_NAME="${DB_NAME:-u192460899_absen_monev}"
    printf 'Pengguna database [u192460899_botmaganghub]: '; read -r DB_USER; DB_USER="${DB_USER:-u192460899_botmaganghub}"
    printf 'Kata sandi database (tidak ditampilkan): '; stty -echo; read -r DB_PASS; stty echo; echo
    [ -n "$DB_PASS" ] || { echo "Kata sandi kosong."; exit 1; }
    DB_NAME="$DB_NAME" DB_USER="$DB_USER" DB_PASS="$DB_PASS" "$PHP" -r '
        $c = ["dsn" => "mysql:host=localhost;dbname=".getenv("DB_NAME").";charset=utf8mb4",
              "user" => getenv("DB_USER"), "password" => getenv("DB_PASS"),
              "key" => base64_encode(random_bytes(32))];
        file_put_contents($argv[1], "<?php\nreturn ".var_export($c, true).";\n");
    ' "$PRIVATE/config.php"
    chmod 600 "$PRIVATE/config.php"
    echo "Dibuat: $PRIVATE/config.php"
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
        $t = query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo "Terhubung. Tabel: ".($t ? implode(", ", $t) : "(kosong, impor portal/schema.sql di phpMyAdmin)").PHP_EOL;
    ' "$PRIVATE"
}

case "${1:-update}" in
    init) init_config ;;
    update) sync_code; say "Selesai"; [ -f "$PRIVATE/config.php" ] || echo "config.php belum ada. Jalankan: sh deploy/hostinger.sh init" ;;
    check) check ;;
    *) echo "Pakai: sh deploy/hostinger.sh [init|update|check]"; exit 1 ;;
esac
