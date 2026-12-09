# Memasang Agenda MagangHub di Hostinger

Panduan ini untuk pengelola domain. Untuk mengisi laporan atau mengubah jadwal pribadi, ikuti [panduan peserta](README.md).

## 1. Siapkan domain dan database

Aktifkan HTTPS dan pengalihan dari HTTP pada domain. Pilih PHP 8.2 atau lebih baru dan aktifkan `pdo_mysql`, `curl`, `openssl`, `mbstring`, `dom`, dan `session` pada PHP web dan CLI. Direktori sesi PHP harus dapat ditulis oleh akun hosting.

Buat database MySQL beserta pengguna khusus di hPanel. Pada **database baru**, impor [schema.sql](portal/schema.sql) melalui phpMyAdmin. Untuk operasi harian, aplikasi memakai izin SELECT, INSERT, UPDATE, dan DELETE pada database tersebut. [Dukungan database Hostinger](https://www.hostinger.com/support/which-databases-and-data-tools-are-supported-at-hostinger/)

## 2. Unggah berkas ke direktori domain

Gunakan susunan berikut. Salin seluruh isi direktori `portal/` dari repositori ke direktori privat dengan nama yang sama.

```text
domains/NAMA_DOMAIN/
├── public_html/
│   ├── .htaccess
│   ├── index.php
│   ├── portal.css
│   ├── portal.js
│   ├── DanovaMark-96.webp
│   └── maganghub-logo.png
└── portal/
    ├── config.example.php
    ├── config.php           ← dibuat pada langkah 3
    ├── cron.php
    └── …                    ← berkas portal lainnya
```

Unggah keenam berkas publik tersebut bersama-sama agar formulir, pilihan tema, dan logo dapat dimuat. JavaScript berjalan langsung di browser tanpa proses build.

### Cara cepat lewat SSH (disarankan)

Seluruh repo ditaruh langsung di `public_html` seperti deploy biasa. `.htaccess` di root repo hanya mengizinkan `index.php`, CSS, JS, dan gambar; berkas lain (termasuk `.git` dan `portal/config.php`) dijawab 403. Pastikan domain memakai server yang membaca `.htaccess`, lalu uji dengan membuka `/portal/config.php` yang harus menghasilkan 403.

```sh
cd ~/domains/NAMA_DOMAIN/public_html
git clone https://github.com/ranggamuktii/auto-absen-maganghub.git .   # jika folder kosong
# atau: sh deploy/hostinger.sh update (mengisi folder yang sudah berisi berkas)
sh deploy/hostinger.sh init     # buat portal/config.php (kata sandi DB diketik sendiri)
sh deploy/hostinger.sh check    # periksa ekstensi PHP, koneksi DB, dan tabel
```

Jalur cron: `domains/NAMA_DOMAIN/public_html/portal/cron.php`.

## 3. Hubungkan aplikasi

Salin [config.example.php](portal/config.example.php) menjadi `portal/config.php`. Isi `dsn` dengan host dan nama database dari hPanel, lalu isi `user` serta `password`. Pertahankan `charset=utf8mb4` pada DSN.

Jalankan perintah berikut di terminal tepercaya. Salin hasilnya ke `key` di berkas konfigurasi privat.

```sh
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Batasi akses baca konfigurasi ke akun hosting. Kunci dipakai untuk mengenkripsi kredensial SIAPkerja dalam sesi dan entri terjadwal. Cadangkan kunci terpisah dari database. Laporan dan koordinat ikut tersimpan dalam cadangan database.

## 4. Aktifkan penjadwal

Di hPanel, buka **Cron Jobs**, tambah satu tugas bertipe **PHP**, lalu arahkan ke `domains/NAMA_DOMAIN/portal/cron.php`. Sesuaikan jalur dengan awalan direktori home yang sudah ditampilkan pada formulir.

Jalankan setiap menit jika paket mendukungnya, atau gunakan interval terpendek yang tersedia. hPanel menggunakan UTC. Untuk interval yang berjalan sepanjang hari, portal sendiri memeriksa tanggal dan jam masing-masing peserta dalam WIB. Pilih **Run now** dan periksa **View Output**. Worker dapat selesai tanpa keluaran saat antrean kosong. [Panduan cron Hostinger](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/)

Jika berpindah dari instalasi sebelumnya, nonaktifkan pemicu absensi lama untuk akun yang sama sebelum mengaktifkan cron baru. Periksa tugas yang masih terpasang di komputer, hosting lama, dan layanan deployment sebelumnya.

## 5. Periksa pemasangan

1. Buka domain melalui HTTPS. Masuk, simpan draf, lalu buka kembali draf itu melalui **Ubah**.
2. Pada satu hari kerja, jadwalkan laporan aktual milik peserta. Sesudah cron berjalan, cocokkan hasilnya dengan riwayat resmi MagangHub.
3. Jika entri tetap **Terjadwal** setelah jamnya tiba, periksa jalur skrip, versi PHP CLI, dan waktu eksekusi terakhir di hPanel. Untuk **Gagal sebelum pengiriman**, peserta dapat masuk ulang dan menjadwalkan kembali. Untuk **Periksa hasil di MagangHub**, periksa riwayat resmi terlebih dulu. **Jadwal terlewat** berarti jendela pengiriman sudah ditutup.

## Memperbarui portal

Dengan SSH: `cd ~/domains/NAMA_DOMAIN/public_html && sh deploy/hostinger.sh update` (atau `git pull`). Tidak ada proses yang perlu di-restart: PHP memakai berkas baru pada permintaan berikutnya, dan cron memakai kode terbaru pada putaran berikutnya. `portal/config.php` tidak ikut Git sehingga tidak tertimpa.

Secara manual: cadangkan database dan konfigurasi privat, unggah berkas versi baru dengan mempertahankan `portal/config.php` dan kunci yang sedang digunakan. Impor skema awal hanya saat membuat database baru. Setelah pembaruan, periksa kembali login, penyimpanan draf, dan cron.
