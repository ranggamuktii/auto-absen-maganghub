# Agenda MagangHub

Dashboard aktif berjalan di Vercel. Antarmuka ada di [public/index.html](public/index.html), API peserta menggunakan Python di [main.py](main.py), dan jadwal produksi didefinisikan di [vercel.json](vercel.json).

## Lihat tampilan terlebih dahulu

Buka alamat proyek Vercel lalu pilih **Lihat demo tanpa akun**, atau tambahkan `?demo=1` pada URL untuk langsung masuk ke dashboard contoh. Anda bisa membuka **Pengaturan**, mencoba **Mode malam**, dan menjelajahi **Riwayat**. Data demo diproses di browser dan pengiriman absensi disimulasikan.

Untuk pratinjau lokal, jalankan perintah berikut dari direktori proyek dengan Python yang sudah memiliki dependensi dari `requirements.txt`.

```sh
python main.py dev --port 3000
```

Buka [halaman masuk](http://127.0.0.1:3000/) atau [dashboard demo](http://127.0.0.1:3000/?demo=1). Halaman yang dirender sama dengan berkas statis untuk Vercel.

## Menggunakan akun peserta

1. Masuk dengan akun SIAPkerja Anda.
2. Pada **Pengaturan**, isi laporan, lokasi, dan jam absensi dalam WIB. Simpan setelah isian sesuai dengan pekerjaan hari itu.
3. Periksa status dan logbook pada **Riwayat**. Pemrosesan otomatis mengikuti waktu eksekusi cron yang terpasang. Jadwal Vercel yang dipulihkan adalah Senin–Jumat pukul 13.30 WIB (06.30 UTC).

## Deployment

Gunakan direktori repositori sebagai root proyek Vercel. Pertahankan environment variables untuk integrasi SIAPkerja dan database PostgreSQL yang sudah dipakai deployment. Endpoint cron memerlukan `CRON_SECRET`. Gunakan Preview Deployment untuk mengecek login, aset, dan demo sebelum mempromosikan perubahan ke produksi.

Versi PHP/MySQL disiapkan untuk migrasi berikutnya. Berkas dan instruksi khusus Hostinger tersedia di [panduan Hostinger](PORTAL_HOSTINGER.md).

Proyek ini menggunakan [lisensi MIT](LICENSE).
