# Edit profil awardee

Halaman Profil menyimpan nama, tempat/tanggal lahir, jenis kelamin, nomor telepon, alamat, kontak wali utama, empat akun media sosial, perguruan tinggi, program studi, NIM, dan jenjang studi. Kolom bertanda * wajib diisi. Tempat lahir, alamat KTP, jenis domisili, dan media sosial boleh kosong.

Perguruan tinggi dipilih dari daftar yang sudah ada. ID beasiswa, dewan penyantun, koordinator, status beasiswa, dan nilai akademik dikelola melalui alurnya masing-masing. Menyimpan profil mempertahankan snapshot pada laporan yang sudah dikirim. Foto menggunakan endpoint foto yang sudah ada.

## Memasang pada Neon

1. Pastikan target `sim_bezakat_dev`, akun `sim_bezakat_migrator`, dan versi skema `11`. Gunakan koneksi langsung Neon dengan TLS `verify-full` seperti migrasi sebelumnya.
2. Dari folder `sim-bezakat-github`, ganti hostname contoh dengan host langsung Neon yang digunakan proyek. Masukkan password migrator melalui prompt `psql`.

```powershell
$koneksiProfil = 'host=YOUR-DIRECT-HOST.neon.tech port=5432 dbname=sim_bezakat_dev user=sim_bezakat_migrator sslmode=verify-full'
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiProfil -c "SELECT current_database(), current_user; SELECT max(version) AS versi_skema FROM sim_bezakat.schema_version;"
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan koneksi gagal.' }
# Lanjutkan setelah hasil menunjukkan target sim_bezakat_dev, migrator, dan versi 11.
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiProfil -f database/migrations/012_edit_awardee_profile.sql
if ($LASTEXITCODE -ne 0) { throw 'Migrasi profil gagal. Periksa pesan sebelum melanjutkan.' }
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiProfil -c "SELECT max(version) AS versi_skema FROM sim_bezakat.schema_version;"
```

3. Hasil akhirnya versi `12`. Jika sudah versi 12, lewati migrasi ini. Setelah migrasi berhasil, commit dan push kode agar Vercel memakai versi terbaru.
4. Masuk sebagai awardee, buka Profil, edit nama/alamat, lalu klik **Simpan Perubahan**. Buka ulang halaman dan masuk kembali untuk memeriksa hasilnya. Periksa kedua akun awardee untuk memastikan masing-masing menyimpan datanya sendiri.

### Memasang daftar 20 perguruan tinggi (migrasi 015)

Setelah skema berada pada versi `14`, jalankan migrasi `015_universities_list.sql` sebagai `sim_bezakat_migrator` untuk mengisi 20 perguruan tinggi resmi ke tabel `perguruan_tinggi` dan menyembunyikan kampus demo dari pilihan setelah awardee beralih ke kampus resmi:

```powershell
$koneksiProfil = 'host=YOUR-DIRECT-HOST.neon.tech port=5432 dbname=sim_bezakat_dev user=sim_bezakat_migrator sslmode=verify-full'
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiProfil -f database/migrations/015_universities_list.sql
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiProfil -c "SELECT max(version) AS versi_skema FROM sim_bezakat.schema_version;"
```

Hasil akhirnya versi `15`.

Migrasi menambah `tempat_lahir`, `alamat_ktp`, dan `jenis_domisili` karena ketiga isian sudah ada pada formulir tetapi belum mempunyai kolom pada ERD yang diimplementasikan. Kolom `versi_profil` mendeteksi perubahan dari tab lain. Nama dan data kuliah tetap memakai `awardee`, nomor telepon memakai `akun_pengguna`, serta wali utama memakai baris pertama `kontak_wali`. Semuanya disimpan dalam satu transaksi. Dua fungsi terbatas memeriksa aktor yang diambil dari sesi PHP. Pengiriman ID pengguna lain, peran, ID beasiswa atau nilai akademik ditolak. Konflik NIM atau perubahan profil dari tab lain menampilkan pesan tanpa menimpa data.

## Pemeriksaan lokal

```powershell
php tests/profile.php
node --check public/assets/profile.js
node tests/profile-browser.cjs
php tests/render.php
php tests/validation.php
php tests/deployment.php
php tests/finance-delete.php
```

Uji transaksi PostgreSQL memakai `php tests/profile-postgres.php --allow-profile-test` pada cluster lokal terisolasi port 55912 yang berisi migrasi sampai 012 dan seed fiktif. Skrip menolak host/port selain target uji dan melakukan rollback pada akhir pemeriksaan.

Pengujian integrasi lokal pada 1 Desember 2026 memakai Chrome desktop dan simulasi sentuh 390 piksel, PHP, serta cluster PostgreSQL sementara. Penyimpanan, refresh, logout/login, nama header/sidebar, dua awardee, penolakan NIM duplikat dengan isian tetap ada, CSRF, dan unggah foto setelah menyimpan profil berhasil diperiksa. Tabel PostgreSQL menunjukkan perubahan kedua akun secara terpisah. Script `profile-browser.cjs` menguji logika JavaScript dengan simulasi DOM. Koneksi Neon dan deployment Vercel untuk revisi profil ini belum diuji.
