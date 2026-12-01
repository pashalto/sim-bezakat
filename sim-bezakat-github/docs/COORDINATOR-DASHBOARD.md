# Dashboard koordinator

Dashboard memakai fungsi PostgreSQL `portal_dashboard_koordinator`. PHP memasukkan ID koordinator dari sesi login. Fungsi menolak akun yang tidak aktif atau memiliki peran selain koordinator. Seluruh Awardee yang masih memiliki hubungan `awardee.id_koordinator` dengan akun tersebut dihitung, termasuk riwayat dengan status beasiswa nonaktif, sesuai pilihan pemilik proyek.

## Perhitungan dan periode

- Total adalah jumlah Awardee binaan, satu baris per Awardee.
- Sudah mengirim menggunakan riwayat pengajuan pada periode terpilih. Laporan yang sedang revisi tetap memenuhi kewajiban pengumpulan.
- Belum mengirim mencakup Awardee tanpa laporan dan laporan draf.
- Menunggu pemeriksaan menghitung pengajuan terakhir yang belum memiliki verifikasi tahap koordinator. Pengajuan yang sudah diperiksa koordinator dan menunggu LAZ/Kemenag tidak dihitung lagi.
- Periode aktif, tanggal buka, dan batas pengumpulan berasal dari `periode_monitoring`. Batas eksklusif tanggal 10 diubah menjadi tampilan tenggat tanggal 9 pukul 23.59 WIB.
- Jika tidak ada periode aktif, dashboard menjelaskan keadaannya dan memilih periode tersedia yang paling baru. Jika belum ada periode sama sekali, tiga angka terkait periode ditampilkan sebagai tanda pisah.
- Status KHS merujuk semester/versi terbaru, terpisah dari periode laporan bulanan. Nilai akademik terverifikasi ditampilkan dengan semester acuannya.

Daftar tindak lanjut mendahulukan pengajuan dan KHS yang menunggu pemeriksaan, kemudian revisi, lalu belum mengirim beserta tenggatnya. Semua laporan bulanan pada satu periode memiliki tenggat yang sama.

## Detail dan dokumen

Halaman `coordinator-detail` memeriksa kembali Awardee terhadap hasil query cakupan koordinator, termasuk ketika Awardee belum membuat laporan. Laporan yang sudah ada memakai komponen pemeriksaan `StaffPeriodDetail`. Halaman detail lama tetap menggunakan cakupan data portal yang sudah ada. Unduhan keuangan tetap melalui `portal_unduh_keuangan`, yang memeriksa hubungan koordinator dan Awardee di server.

Metadata KHS dan akademik terbaru dapat dilihat koordinator. Setelah migrasi 014, PDF KHS dan riwayat versinya dapat diunduh sesuai cakupan akun pada halaman detail. Antarmuka perubahan status KHS belum ditambahkan. Dokumen keuangan dan KHS yang hanya berasal dari seed belum memiliki isi fisik. Lihat [Unggah KHS](KHS-UPLOAD.md).

## Migrasi

Migrasi `013_coordinator_dashboard.sql` menambah satu fungsi baca terbatas, tanpa menambah kolom atau tabel. SQL lama dipertahankan. Jalankan sendiri setelah skema versi 12 tersedia, menggunakan host langsung Neon dan akun migrator.

Dari folder `sim-bezakat-github`, ganti hostname contoh di bawah dengan host langsung proyek, lalu masukkan password melalui prompt psql.

```powershell
$koneksiDashboard = 'host=YOUR-DIRECT-HOST.neon.tech port=5432 dbname=sim_bezakat_dev user=sim_bezakat_migrator sslmode=verify-full'
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiDashboard -c "SELECT current_database(), current_user; SELECT max(version) FROM sim_bezakat.schema_version;"
if ($LASTEXITCODE -ne 0) { throw 'Pemeriksaan target gagal.' }
# Lanjutkan setelah target sim_bezakat_dev, migrator, dan versi 12 terkonfirmasi.
psql -X -W -v ON_ERROR_STOP=1 -d $koneksiDashboard -f database/migrations/013_coordinator_dashboard.sql
if ($LASTEXITCODE -ne 0) { throw 'Migrasi dashboard gagal.' }
```

Jika skema sudah versi 13, lewati migrasi ini. Tidak diperlukan environment variable baru. Role aplikasi tetap `sim_bezakat_app` dan memperoleh EXECUTE hanya pada fungsi yang diperlukan.

## Pemeriksaan

```powershell
php tests/coordinator.php
php tests/render.php
php tests/validation.php
php tests/deployment.php
node --check public/assets/coordinator.js
```

Pengujian integrasi dilakukan pada PostgreSQL sementara dengan dua koordinator dan data Awardee fiktif. Uji browser mencakup desktop dan simulasi sentuh HP, pemisahan cakupan, filter periode dan refresh, detail Awardee tanpa laporan, unduh keuangan sesuai cakupan, keadaan kosong, serta kegagalan query yang menampilkan pesan tanpa kartu angka nol.

Atas permintaan pemilik proyek pada 1 Desember 2026, migrasi 013 berhasil diterapkan pada Neon setelah target sim_bezakat_dev, role migrator, dan skema 12 diperiksa. Skema akhir adalah versi 13. Pemeriksaan baca-saja terhadap dua koordinator aktif memastikan fungsi dapat dibaca, total sesuai jumlah baris, jumlah sudah/belum mengirim konsisten, dan seluruh baris sesuai hubungan koordinator–Awardee. Izin EXECUTE akun aplikasi juga terverifikasi. Tampilan Vercel untuk revisi ini belum diuji setelah deployment kode.
