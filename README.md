# Agenda MagangHub

Portal PHP untuk menyusun laporan harian dan menjadwalkan absensi. Setiap peserta masuk dengan akun SIAPkerja sendiri. Laporan, lokasi kerja, dan jam pengiriman disimpan per peserta dan per tanggal.

## Mulai sebagai peserta

Di Laragon, nyalakan Apache lalu buka [Agenda MagangHub lokal](http://auto-absen-maganghub.test/). Halaman masuk dan agenda dirender oleh [portal/view.php](portal/view.php) melalui [index.php](index.php).

Alamat lama `/public/index.html` mengarahkan peserta ke portal yang sama. Jika masih menjalankan server Python lama, atur `PORTAL_URL` ke alamat portal PHP Anda atau gunakan tujuan bawaan Laragon di atas.

1. Masuk ke portal dengan akun SIAPkerja, lalu pilih tanggal kerja dalam tujuh hari kalender mulai hari ini.
2. Isi laporan sesuai kegiatan. Jika tugas hari itu masih berubah, pilih **Simpan draf**. Anda bisa kembali melalui **Jadwal dan riwayat → Ubah**.
3. Saat laporan siap, lengkapi lokasi, koordinat, aktivitas (minimal 100 karakter), pembelajaran, dan kendala. Pilih jam antara **13.00 dan 20.00 WIB**, lalu tekan **Jadwalkan pengiriman**.
4. Periksa status di **Jadwal dan riwayat**. Laporan diproses pada putaran cron setelah jam pilihan. Jika jam tersebut sudah lewat saat disimpan, jadwal hari ini diproses pada putaran berikutnya selama jendela pengiriman masih terbuka.

| Kebutuhan | Cara memakai agenda |
| --- | --- |
| Kegiatan Senin dan Selasa sama | Pilih kedua tanggal dan jadwalkan sekali. Setelah tersimpan, masing-masing tanggal bisa diubah sendiri. |
| Tugas hari ini baru jelas pukul 15.00 | Simpan draf untuk hari ini. Setelah tugas diketahui, lengkapi laporan dan jadwalkan pukul 15.00 WIB. |
| Ingin memakai laporan minggu lalu | Pada laporan asal, pilih **Salin ke tanggal lain**, sesuaikan isi dan pilih tanggal baru. |
| Rencana kerja berubah | Buka **Ubah** pada entri terjadwal. Pilih **Simpan draf** untuk menariknya dari antrean sebelum diproses. |

Jika statusnya **Periksa hasil di MagangHub**, buka riwayat resmi sebelum melakukan pengiriman manual. Portal menahan percobaan ulang ketika hasil pengiriman belum pasti.

## Pasang portal

Portal memakai PHP 8.2+, MySQL/InnoDB, HTTPS, dan satu cron PHP untuk seluruh peserta. Berkas publik dan konfigurasi privat ditempatkan di direktori terpisah. Langkah pemasangan, pembaruan, dan pemeriksaan pertama tersedia di [panduan Hostinger](PORTAL_HOSTINGER.md).

## Uji pengembangan

Jalankan `php tests/portal.php` dengan `PORTAL_TEST_DSN` berisi DSN server MySQL pengujian tanpa `dbname`, misalnya `mysql:host=127.0.0.1;port=3306;charset=utf8mb4`. Atur `PORTAL_TEST_USER` dan `PORTAL_TEST_PASSWORD` untuk akun uji yang dapat membuat dan menghapus database sementara. Pengujian memakai simulasi MagangHub untuk memeriksa isolasi peserta, perubahan draf, serta pengambilan antrean oleh dua worker.

Proyek ini menggunakan [lisensi MIT](LICENSE).
