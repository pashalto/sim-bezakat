**#SIM BEZAKAT**
**Gambaran Umum**

SIM-BEZAKAT (Sistem Informasi Monitoring Bulanan Awardee Beasiswa Zakat) adalah portal pemantauan berbasis web untuk mengelola laporan bulanan, perkembangan akademik, laporan keuangan, dan profile penerima Beasiswa Zakat Indonesia. Proyek ini dikembangkan oleh Kelompok 2 berdasarkan rancangan Fase 1–3 (ERD, normalisasi UNF–3NF, dan 13 tabel relasional inti) serta memiliki deployment di sim-bezakat-source.vercel.app.

**Peran Pengguna & Keamanan**

Autentikasi menggunakan ID bisnis id_beasiswa (pola BZI-XXX-XXXXXXX) dengan pembatasan akses sesuai peran dan cakupan akun:

Awardee           — Mengisi draf laporan bulanan, mengunggah foto profil dan dokumen keuangan, melihat transkrip, rekapitulasi,
Koordinator       — Memantau awardee dalam cakupannya serta memeriksa, menyetujui, me-revisi serta mengekspor laporan menjadi pdf.
Pengelola LAZ     — Monitoring awardee dan rekapitulasi sesuai cakupan lembaga.
Pengelola Kemenag — Monitoring keseluruhan program dan rekapitulasi.

**Fitur Utama**

**Formulir Laporan Bulanan (8 Bagian, 72 Pertanyaan):**
Keluarga & Relasi (10 pertanyaan) — Hubungan & komunikasi dengan orang tua/wali, dosen, teman, dan mentor.
Akademik & Keseharian (11 pertanyaan) — Perkuliahan, keseharian, emosi, dan tantangan.
Pengembangan Diri & Target (11 pertanyaan) — Implementasi Talent Mapping serta target jangka pendek/panjang.
Organisasi & Kepanitiaan (7 pertanyaan) — Mendukung pencatatan multi-kegiatan terpisah.
Ketangguhan Ruhiyah (15 pertanyaan) — Refleksi ibadah dan kontribusi keagamaan.
Prestasi & Kompetensi (10 pertanyaan) — Capaian, rekognisi, dan peningkatan kompetensi.
Kepedulian Sosial (7 pertanyaan) — Aktivitas kemasyarakatan dan proyek sosial.
Ringkasan Asesmen (1 pertanyaan) — Pemeriksaan kelengkapan dan konfirmasi laporan.
**Penyimpanan & Pengosongan Draf:** Draf tersimpan ke PostgreSQL dengan pengecekan konflik versi (optimistic locking).
**Pemeriksaan Koordinator:** Review per bagian/dokumen, catatan persetujuan/penolakan, dan penyimpanan batch dalam satu transaksi database.
**Dokumen Keuangan & Profil Privat:** Unggah, unduh, dan hapus dokumen keuangan (PDF/Excel maks. 2 MiB) berversi tanpa menghapus riwayat pengajuan, serta unggah foto profil privat (JPEG/PNG/WebP maks. 2 MiB) yang disimpan langsung di PostgreSQL.
**Akademik & Rekapitulasi:** Riwayat transkrip/KHS (evaluasi berbasis IPS terverifikasi dengan batas 3,00), dashboard ringkasan, dan Cetak/Ekspor Laporan A4 (dapat disimpan sebagai PDF dari browser).


Buka [panduan menjalankan SIM-BEZAKAT](sim-bezakat-source/README.md) untuk mencoba demo tanpa database atau menyiapkan PostgreSQL lokal. Semua perintah dijalankan dari folder `sim-bezakat-source` yang berisi `package.json`.
