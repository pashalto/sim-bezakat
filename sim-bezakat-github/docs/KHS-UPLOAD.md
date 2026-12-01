# Unggah KHS PDF

Kartu Transkrip Semester menyediakan isian IPS/IPK manual, pemilih PDF, dan tombol Kirim KHS. PDF maksimal 2 MiB diperiksa di PHP berdasarkan ukuran, MIME fileinfo, signature PDF, akhir dokumen, dan penunjuk cross-reference. Pemeriksaan ini memvalidasi struktur dasar PDF. Angka di dalam PDF tidak dibaca atau direkap otomatis.

Unggahan berhasil langsung menjadi pengajuan akademik berstatus menunggu verifikasi. Awardee dapat mengganti KHS dengan versi baru, termasuk ketika versi sebelumnya sudah terverifikasi. Versi dan hasil verifikasi terdahulu tetap tersimpan. Grafik memakai view nilai terverifikasi yang sudah tersedia. Semester unggahan yang belum terverifikasi tidak mengganti semester acuan grafik.

## Penyimpanan dan akses

Metadata memakai tabel lama `riwayat_akademik` dan `versi_akademik`. Hasil pemeriksaan tetap memakai `verifikasi_akademik`. Migrasi 014 menambah tabel privat `isi_berkas_khs` untuk byte PDF dan tiga fungsi aplikasi terbatas untuk unggah, daftar, serta unduh. Fungsi pembantu cakupan dipanggil oleh fungsi database tersebut.

Metadata dan byte tersimpan dalam transaksi yang sama. Penguncian mengikuti urutan awardee lalu riwayat semester agar unggahan bersamaan dan verifikasi memperoleh versi yang konsisten. Tabel isi dan versi bersifat tetap.

Aktor berasal dari sesi PHP. Awardee hanya mengakses dokumen sendiri. Koordinator membaca binaannya, LAZ membaca Awardee lembaganya, dan Kemenag mengikuti cakupan monitoringnya. Semua unggahan memakai CSRF dan parameter SQL terikat. Role aplikasi tetap tanpa hak baca/tulis langsung tabel KHS.

Daftar Transkrip menampilkan versi terakhir per semester beserta riwayat yang dapat diunduh. Detail koordinator dan halaman detail monitoring juga menampilkan dokumen KHS sesuai cakupan. Metadata seed yang belum memiliki isi ditandai dengan pesan Isi PDF belum tersedia. Antarmuka verifikasi KHS merupakan alur pengelolaan terpisah dan belum ditambahkan pada tugas unggah ini.

Koneksi PostgreSQL yang sudah dipakai aplikasi juga digunakan untuk KHS. Tidak diperlukan bucket atau environment variable tambahan. PHP memerlukan ekstensi fileinfo yang tersedia pada runtime proyek. Isi berkas disimpan secara permanen di PostgreSQL; ukuran database bertambah sesuai seluruh versi yang diunggah.

## Migrasi Neon

Jalankan sendiri dari folder `sim-bezakat-github`. Pilih host langsung dan branch Neon yang dipakai aplikasi. Isi hostname contoh di bawah dengan host proyek. Password dimasukkan lewat prompt psql.

```powershell
$koneksiKhs = 'host=YOUR-DIRECT-HOST.neon.tech port=5432 dbname=sim_bezakat_dev user=sim_bezakat_migrator sslmode=verify-full'
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiKhs -c "SELECT current_database(), current_user; SELECT max(version) FROM sim_bezakat.schema_version;"
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan target gagal.' }
# Lanjutkan setelah hasil menunjukkan sim_bezakat_dev, sim_bezakat_migrator, dan versi 13.
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiKhs -f database/migrations/014_private_khs.sql
if ($LASTEXITCODE -ne 0) { throw 'Migrasi KHS gagal. Periksa pesan sebelum melanjutkan.' }
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiKhs -c "SELECT max(version) FROM sim_bezakat.schema_version;"
```

Hasil akhir adalah versi 14. Jika sudah versi 14, lewati migrasi ini. Setelah kode dideploy, uji memakai akun fiktif, pilih semester, isi IPS/IPK, unggah PDF, lalu unduh setelah masuk kembali.

## Pemeriksaan lokal

```powershell
php tests/khs.php
php tests/render.php
php tests/validation.php
php tests/profile.php
php tests/coordinator.php
php tests/deployment.php
php tests/finance-delete.php
node --check public/assets/khs.js
```

Pengujian integrasi menggunakan dua proses PHP, Chrome desktop/simulasi sentuh HP, PDF sintetis, dan PostgreSQL sementara terisolasi. Pemeriksaan meliputi unggah, perubahan versi, riwayat, refresh/login ulang, kesamaan isi unduhan, validasi berkas/nilai, CSRF, penolakan akses antar-awardee, cakupan pemeriksa, serta unggahan bersamaan.

Lima versi fisik yang dihasilkan memiliki ukuran dan SHA-256 sesuai isi database. Hasil verifikasi akademik dan status beasiswa tetap sama setelah unggahan. Nilai IPK terverifikasi tetap digunakan meskipun versi baru berstatus menunggu verifikasi. Migrasi 014 dan fitur KHS pada Neon/Vercel belum dijalankan atau diuji dalam pekerjaan lokal ini.
