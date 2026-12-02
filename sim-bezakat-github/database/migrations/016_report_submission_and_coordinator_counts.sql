-- Pengajuan laporan bulanan portal (atomik) & pemisahan metrik binaan aktif/status dashboard koordinator.
-- Terapkan sekali sebagai sim_bezakat_migrator setelah migrasi 015_universities_list.sql.
BEGIN;
SET LOCAL search_path = sim_bezakat, pg_catalog;
DO $$ BEGIN
  IF current_database() <> 'sim_bezakat_dev' OR current_user <> 'sim_bezakat_migrator'
     OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 15 THEN
    RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 15 dan role migrator';
  END IF;
END $$;

CREATE FUNCTION portal_ajukan_laporan(
  p_aktor bigint,
  p_periode bigint,
  p_versi integer,
  p_pernyataan boolean,
  p_catatan_perbaikan text DEFAULT NULL
) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, sim_bezakat, pg_temp AS $$
DECLARE
  laporan laporan_bulanan;
  periode periode_monitoring;
  s v_status_laporan;
  jawaban jsonb;
  v_ringkasan text;
  v_poin_sholat smallint;
  v_freq_sholat integer;
  v_qiyam integer;
  v_hafalan text;
  v_bacaan numeric(8,2);
  v_adaptasi smallint;
  v_stres smallint;
  v_catatan text;
  nomor_baru integer;
  waktu_baru timestamptz;
  draf_terbaru jsonb;
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM akun_pengguna
    WHERE id_akun = p_aktor AND peran = 'awardee' AND status_aktif
  ) THEN
    RAISE EXCEPTION 'Akses ditolak' USING ERRCODE = '42501';
  END IF;

  IF p_pernyataan IS DISTINCT FROM true THEN
    RAISE EXCEPTION 'Pernyataan kebenaran data wajib dicentang' USING ERRCODE = '22023';
  END IF;

  IF p_versi IS NULL OR p_versi < 0 THEN
    RAISE EXCEPTION 'Versi draf tidak valid' USING ERRCODE = '22023';
  END IF;

  v_catatan := nullif(btrim(coalesce(p_catatan_perbaikan, '')), '');
  IF v_catatan IS NOT NULL AND char_length(v_catatan) > 2000 THEN
    RAISE EXCEPTION 'Catatan perbaikan terlalu panjang' USING ERRCODE = '22023';
  END IF;

  SELECT * INTO periode FROM periode_monitoring WHERE id_periode_monitoring = p_periode;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Periode tidak ditemukan' USING ERRCODE = '22023';
  END IF;

  -- Kunci baris laporan agar klik ganda atau permintaan bersamaan tidak membuat pengajuan ganda.
  SELECT * INTO laporan FROM laporan_bulanan
  WHERE id_awardee = p_aktor AND id_periode_monitoring = p_periode
  FOR UPDATE;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Draf laporan belum tersimpan untuk periode ini' USING ERRCODE = '23514';
  END IF;

  IF laporan.versi_draf <> p_versi THEN
    RAISE EXCEPTION 'Draf berubah pada sesi lain' USING ERRCODE = '40001';
  END IF;

  SELECT * INTO s FROM v_status_laporan WHERE id_laporan_bulanan = laporan.id_laporan_bulanan;
  IF s.nomor_pengajuan = 0 THEN
    IF waktu_sekarang() < periode.tanggal_buka OR waktu_sekarang() >= periode.tanggal_tenggat_cutoff THEN
      RAISE EXCEPTION 'Pengajuan pertama di luar periode WIB' USING ERRCODE = '23514';
    END IF;
  ELSIF s.status_pengisian <> 'perlu_revisi' THEN
    RAISE EXCEPTION 'Laporan sudah diajukan dan menunggu pemeriksaan' USING ERRCODE = '23514';
  ELSIF v_catatan IS NULL THEN
    RAISE EXCEPTION 'Catatan perbaikan wajib diisi' USING ERRCODE = '22023';
  END IF;

  jawaban := coalesce(laporan.jawaban_tambahan->'portal'->'answers', '{}'::jsonb);
  IF jsonb_typeof(jawaban) <> 'object' THEN
    jawaban := '{}'::jsonb;
  END IF;

  v_ringkasan := nullif(btrim(coalesce(jawaban->>'executive_summary', laporan.ringkasan_refleksi_diri, '')), '');
  v_adaptasi := coalesce(
    substring(coalesce(jawaban->>'material', '') FROM '^([1-5])')::smallint,
    substring(coalesce(jawaban->>'schedule', '') FROM '^([1-5])')::smallint,
    laporan.skor_adaptasi_belajar
  );
  v_stres := coalesce(
    substring(coalesce(jawaban->>'stress', '') FROM '^([1-5])')::smallint,
    laporan.skor_kelola_stres
  );
  v_hafalan := nullif(btrim(coalesce(jawaban->>'memorization', laporan.hafalan_quran, '')), '');

  v_poin_sholat := coalesce(
    CASE jawaban->>'prayer_early'
      WHEN 'Kurang dari 10 kali' THEN 1::smallint
      WHEN '10–30 kali' THEN 2::smallint
      WHEN '31–60 kali' THEN 3::smallint
      WHEN '61–90 kali' THEN 4::smallint
      WHEN '91–120 kali' THEN 5::smallint
      WHEN 'Lebih dari 120 kali' THEN 5::smallint
      ELSE NULL
    END,
    laporan.poin_sholat_berjamaah
  );
  v_freq_sholat := coalesce(
    CASE jawaban->>'prayer_early'
      WHEN 'Kurang dari 10 kali' THEN 5
      WHEN '10–30 kali' THEN 20
      WHEN '31–60 kali' THEN 45
      WHEN '61–90 kali' THEN 75
      WHEN '91–120 kali' THEN 105
      WHEN 'Lebih dari 120 kali' THEN 130
      ELSE NULL
    END,
    laporan.frekuensi_sholat_berjamaah
  );
  v_qiyam := coalesce(
    CASE jawaban->>'night_prayer'
      WHEN 'Belum Ada' THEN 0
      WHEN '1–10 kali' THEN 5
      WHEN '11–20 kali' THEN 15
      WHEN '21–30 kali' THEN 25
      ELSE NULL
    END,
    laporan.frekuensi_qiyamullail
  );
  v_bacaan := coalesce(
    CASE jawaban->>'quran_reading'
      WHEN 'Belum Ada' THEN 0::numeric(8,2)
      WHEN 'Kurang dari 5 juz' THEN 3::numeric(8,2)
      WHEN '6–10 juz' THEN 8::numeric(8,2)
      WHEN '11–15 juz' THEN 13::numeric(8,2)
      WHEN '16–20 juz' THEN 18::numeric(8,2)
      WHEN '21–25 juz' THEN 23::numeric(8,2)
      WHEN '26–30 juz' THEN 28::numeric(8,2)
      ELSE NULL
    END,
    laporan.bacaan_juz
  );

  IF v_ringkasan IS NULL OR v_poin_sholat IS NULL OR v_qiyam IS NULL
     OR v_hafalan IS NULL OR v_adaptasi IS NULL OR v_stres IS NULL THEN
    RAISE EXCEPTION 'Evaluasi dan ringkasan laporan belum lengkap' USING ERRCODE = '23514';
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM v_berkas_keuangan_aktif
    WHERE id_laporan_bulanan = laporan.id_laporan_bulanan
      AND jenis_dokumen = 'periode_berjalan'
  ) THEN
    RAISE EXCEPTION 'Berkas keuangan periode berjalan wajib dilampirkan' USING ERRCODE = '23514';
  END IF;

  UPDATE laporan_bulanan
  SET ringkasan_refleksi_diri = v_ringkasan,
      poin_sholat_berjamaah = v_poin_sholat,
      frekuensi_sholat_berjamaah = v_freq_sholat,
      frekuensi_qiyamullail = v_qiyam,
      hafalan_quran = v_hafalan,
      bacaan_juz = v_bacaan,
      skor_adaptasi_belajar = v_adaptasi,
      skor_kelola_stres = v_stres,
      versi_draf = versi_draf + 1,
      diperbarui_pada = waktu_sekarang()
  WHERE id_laporan_bulanan = laporan.id_laporan_bulanan;

  -- Trigger pengajuan_siapan & pengajuan_lampiran otomatis mengisi nomor_pengajuan,
  -- waktu_pengumpulan, snapshot_laporan, snapshot_profil, dan pengajuan_berkas.
  INSERT INTO pengajuan_laporan(id_laporan_bulanan, diajukan_oleh, catatan_perbaikan)
  VALUES (laporan.id_laporan_bulanan, p_aktor, v_catatan)
  RETURNING nomor_pengajuan, waktu_pengumpulan INTO nomor_baru, waktu_baru;

  SELECT item INTO draf_terbaru
  FROM jsonb_array_elements(portal_daftar_draf(p_aktor)) AS item
  WHERE item->>'periodId' = p_periode::text;

  RETURN jsonb_build_object(
    'reportId', laporan.id_laporan_bulanan::text,
    'periodId', p_periode::text,
    'submissionNumber', nomor_baru,
    'submittedAt', waktu_baru,
    'status', 'diajukan',
    'draft', draf_terbaru
  );
END $$;

-- Hanya tampilkan rincian pemeriksaan untuk pengajuan terbaru agar pengajuan ulang revisi
-- tidak tertimpa status keputusan pengajuan lama, sambil mempertahankan seluruh riwayat.
CREATE OR REPLACE FUNCTION portal_daftar_pemeriksaan(p_aktor bigint) RETURNS jsonb
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog, sim_bezakat, pg_temp AS $$
SELECT coalesce(jsonb_agg(jsonb_build_object(
  'reportId', p.id_laporan_bulanan::text,
  'detail', p.rincian
)), '[]'::jsonb)
FROM pemeriksaan_laporan_portal p
JOIN laporan_bulanan l USING(id_laporan_bulanan)
JOIN v_status_laporan s ON s.id_laporan_bulanan = l.id_laporan_bulanan AND p.nomor_pengajuan = s.nomor_pengajuan
JOIN awardee a USING(id_awardee)
JOIN akun_pengguna u ON u.id_akun = p_aktor AND u.status_aktif
WHERE (u.peran = 'awardee' AND a.id_awardee = p_aktor)
   OR (u.peran = 'koordinator' AND a.id_koordinator = p_aktor)
$$;

-- Pisahkan metrik total binaan, binaan aktif (akun aktif & status beasiswa bukan nonaktif),
-- belum mengisi, draf, sudah mengajukan, dan menunggu pemeriksaan tanpa penghitungan ganda.
CREATE OR REPLACE FUNCTION portal_dashboard_koordinator(aktor bigint, periode bigint DEFAULT NULL)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER
SET search_path = pg_catalog, sim_bezakat, pg_temp AS $$
DECLARE pilihan bigint; aktif bigint; hasil jsonb; sekarang timestamptz := waktu_sekarang();
BEGIN
  IF NOT EXISTS(SELECT FROM akun_pengguna WHERE id_akun = aktor AND status_aktif AND peran = 'koordinator') THEN
    RAISE EXCEPTION 'Akses ditolak' USING ERRCODE = '42501';
  END IF;
  SELECT id_periode_monitoring INTO aktif FROM periode_monitoring
    WHERE sekarang >= tanggal_buka AND sekarang < tanggal_tenggat_cutoff ORDER BY tanggal_buka DESC LIMIT 1;
  pilihan := coalesce(periode, aktif, (SELECT id_periode_monitoring FROM periode_monitoring ORDER BY tahun_anggaran DESC, bulan DESC LIMIT 1));
  IF pilihan IS NOT NULL AND NOT EXISTS(SELECT FROM periode_monitoring WHERE id_periode_monitoring = pilihan) THEN
    RAISE EXCEPTION 'Periode tidak tersedia' USING ERRCODE = '22023';
  END IF;
  WITH scope AS (
    SELECT a.*, u.id_beasiswa, u.status_aktif, k.nama_kampus, z.nama_laz
    FROM awardee a JOIN akun_pengguna u ON u.id_akun = a.id_awardee
    JOIN perguruan_tinggi k USING(id_perguruan_tinggi) JOIN lembaga_penyantun z USING(id_lembaga)
    WHERE a.id_koordinator = aktor
  ), rows AS (
    SELECT a.id_awardee::text AS "ownerId", a.nama_lengkap AS "fullName", a.id_beasiswa AS "registrationNumber",
      a.nama_kampus AS university, a.nim AS "studentNumber", a.program_studi AS "studyProgram",
      a.jenjang_studi AS "studyLevel", a.nama_laz AS sponsor, a.status_awardee AS "scholarshipStatus",
      a.status_aktif AS "accountActive",
      (a.status_aktif AND a.status_awardee <> 'nonaktif') AS "isActive",
      l.id_laporan_bulanan::text AS "reportId",
      CASE WHEN l.id_laporan_bulanan IS NOT NULL THEN a.id_awardee::text || ':' || pilihan::text END AS "detailId",
      coalesce(s.kewajiban_pengumpulan_terpenuhi, false) AS "hasSubmitted",
      coalesce(s.nomor_pengajuan, 0) AS "submissionNumber", s.waktu_pengumpulan AS "submittedAt",
      CASE WHEN l.id_laporan_bulanan IS NULL THEN 'empty' ELSE s.status_pengisian END AS status,
      coalesce(s.nomor_pengajuan > 0 AND NOT EXISTS(
        SELECT FROM verifikasi_laporan v WHERE v.id_laporan_bulanan = l.id_laporan_bulanan
          AND v.nomor_pengajuan = s.nomor_pengajuan AND v.tahap_verifikasi = 'koordinator'
      ), false) AS "needsReview",
      (SELECT v.hasil_verifikasi FROM verifikasi_laporan v WHERE v.id_laporan_bulanan = l.id_laporan_bulanan
         AND v.nomor_pengajuan = s.nomor_pengajuan AND v.tahap_verifikasi = 'koordinator') AS "coordinatorDecision",
      coalesce((
        SELECT jsonb_agg(jsonb_build_object('id', b.id_berkas::text,
          'category', CASE b.jenis_dokumen WHEN 'periode_berjalan' THEN 'current' ELSE 'next' END,
          'name', b.nama_asli, 'size', b.ukuran_byte, 'version', b.versi,
          'status', coalesce(
            (SELECT r.rincian#>>ARRAY['finance', b.id_berkas::text, 'status']
               FROM pemeriksaan_laporan_portal r WHERE r.id_laporan_bulanan = l.id_laporan_bulanan
               AND r.nomor_pengajuan = s.nomor_pengajuan AND r.id_koordinator = aktor),
            CASE WHEN pb.id_berkas IS NULL THEN 'draft' WHEN s.status_pengisian = 'disetujui' THEN 'approved' ELSE 'submitted' END)))
        FROM v_berkas_keuangan_aktif b LEFT JOIN pengajuan_berkas pb ON pb.id_berkas = b.id_berkas AND pb.nomor_pengajuan = s.nomor_pengajuan
        WHERE b.id_laporan_bulanan = l.id_laporan_bulanan
      ), '[]'::jsonb) AS "financeDocuments",
      academic.value AS academic
    FROM scope a LEFT JOIN laporan_bulanan l ON l.id_awardee = a.id_awardee AND l.id_periode_monitoring = pilihan
    LEFT JOIN v_status_laporan s USING(id_laporan_bulanan)
    LEFT JOIN LATERAL (
      SELECT jsonb_build_object('id', va.id_versi_akademik::text, 'semester', r.semester_ke,
        'name', va.nama_berkas_khs, 'ips', va.ips, 'gpa', va.ipk_kumulatif,
        'status', CASE v.hasil_verifikasi WHEN 'terverifikasi' THEN 'approved' WHEN 'perlu_revisi' THEN 'revision' ELSE 'submitted' END,
        'verifiedIps', verified.ips, 'verifiedGpa', verified.ipk_kumulatif, 'verifiedSemester', verified.semester_ke) AS value
      FROM riwayat_akademik r JOIN versi_akademik va USING(id_riwayat_akademik)
      LEFT JOIN verifikasi_akademik v USING(id_versi_akademik)
      LEFT JOIN LATERAL (SELECT t.* FROM v_akademik_terverifikasi t
        WHERE t.id_awardee = a.id_awardee ORDER BY t.semester_ke DESC LIMIT 1) verified ON true
      WHERE r.id_awardee = a.id_awardee ORDER BY r.semester_ke DESC, va.versi DESC LIMIT 1
    ) academic ON true
  )
  SELECT jsonb_build_object(
    'activePeriodId', aktif::text, 'selectedPeriodId', pilihan::text, 'now', sekarang,
    'periods', coalesce((SELECT jsonb_agg(jsonb_build_object('id', p.id_periode_monitoring::text, 'month', p.bulan,
      'year', p.tahun_anggaran, 'opensAt', p.tanggal_buka, 'cutoff', p.tanggal_tenggat_cutoff,
      'deadline', p.tanggal_tenggat_cutoff - interval '1 minute') ORDER BY p.tahun_anggaran DESC, p.bulan DESC)
      FROM periode_monitoring p), '[]'::jsonb),
    'summary', (
      SELECT jsonb_build_object(
        'total', count(DISTINCT "ownerId"),
        'active', count(DISTINCT "ownerId") FILTER (WHERE "isActive"),
        'inactive', count(DISTINCT "ownerId") FILTER (WHERE NOT "isActive"),
        'submitted', count(DISTINCT "ownerId") FILTER (WHERE "hasSubmitted"),
        'notSubmitted', count(DISTINCT "ownerId") FILTER (WHERE NOT "hasSubmitted"),
        'empty', count(DISTINCT "ownerId") FILTER (WHERE status = 'empty'),
        'draft', count(DISTINCT "ownerId") FILTER (WHERE status = 'draf'),
        'pending', count(DISTINCT "ownerId") FILTER (WHERE "needsReview")
      ) FROM rows
    ),
    'awardees', coalesce((SELECT jsonb_agg(to_jsonb(rows) ORDER BY "fullName", "ownerId") FROM rows), '[]'::jsonb)
  ) INTO hasil;
  RETURN hasil;
END $$;

-- Sertakan status_aktif akun pada profil ringkasan tanpa mengubah kontrak kolom lama.
CREATE OR REPLACE FUNCTION portal_ringkasan(p_aktor bigint) RETURNS jsonb
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = pg_catalog, sim_bezakat, pg_temp AS $$
WITH actor AS (
  SELECT id_akun, peran FROM akun_pengguna WHERE id_akun = p_aktor AND status_aktif
), scope AS (
  SELECT a.* FROM awardee a JOIN actor u ON
    (u.peran = 'awardee' AND a.id_awardee = u.id_akun)
    OR (u.peran = 'koordinator' AND a.id_koordinator = u.id_akun)
    OR (u.peran = 'laz' AND EXISTS (SELECT 1 FROM pengelola_lembaga_zakat z
       WHERE z.id_pengelola_laz = u.id_akun AND z.id_lembaga = a.id_lembaga))
    OR u.peran = 'kemenag'
), profiles AS (
  SELECT a.id_awardee::text AS "ownerId", nama_lengkap AS "fullName",
    u.id_beasiswa AS "registrationNumber", nim AS "studentNumber", nama_kampus AS university,
    program_studi AS "studyProgram", nama_laz AS sponsor, status_awardee AS "scholarshipStatus",
    u.status_aktif AS "accountActive",
    CASE WHEN a.id_awardee = p_aktor THEN tanggal_lahir::text END AS "birthDate",
    CASE WHEN a.id_awardee = p_aktor THEN jenis_kelamin END AS gender,
    CASE WHEN a.id_awardee = p_aktor THEN alamat_domisili END AS "domicileAddress",
    CASE WHEN a.id_awardee = p_aktor THEN concat_ws(', ', akun_ig, akun_tiktok, akun_fb, akun_x) END AS "socialMedia",
    w.nama_wali AS "guardianName", w.nomor_telepon AS "guardianContact"
  FROM scope a JOIN akun_pengguna u ON u.id_akun = a.id_awardee
  JOIN perguruan_tinggi USING(id_perguruan_tinggi) JOIN lembaga_penyantun USING(id_lembaga)
  LEFT JOIN LATERAL (SELECT nama_wali, nomor_telepon FROM kontak_wali
    WHERE id_awardee = a.id_awardee AND a.id_awardee = p_aktor ORDER BY nomor_urut_kontak LIMIT 1) w ON true
), academics AS (
  SELECT DISTINCT ON (r.id_riwayat_akademik) r.id_awardee::text AS "ownerId", r.semester_ke AS semester,
    a.id_versi_akademik::text AS id, a.nama_berkas_khs AS name, a.ukuran_byte AS size, a.diajukan_pada AS "uploadedAt",
    CASE v.hasil_verifikasi WHEN 'terverifikasi' THEN 'approved' WHEN 'perlu_revisi' THEN 'revision' ELSE 'submitted' END AS status,
    v.catatan_pembinaan AS reason, t.ipk_kumulatif AS "verifiedGpa", t.ips AS "verifiedIps"
  FROM riwayat_akademik r JOIN scope USING(id_awardee) JOIN versi_akademik a USING(id_riwayat_akademik)
  LEFT JOIN verifikasi_akademik v USING(id_versi_akademik)
  LEFT JOIN v_akademik_terverifikasi t USING(id_riwayat_akademik)
  WHERE r.id_awardee = p_aktor ORDER BY r.id_riwayat_akademik, a.versi DESC
), reports AS (
  SELECT l.id_laporan_bulanan::text AS "reportId", l.id_awardee::text AS "ownerId",
    p.id_periode_monitoring::text AS "periodId", p.bulan AS month, p.tahun_anggaran AS year,
    s.status_pengisian AS status, s.waktu_pengumpulan AS "submittedAt",
    coalesce(l.jawaban_tambahan->'portal'->'answers', jsonb_strip_nulls(jsonb_build_object('executive_summary', l.ringkasan_refleksi_diri))) AS answers,
    coalesce(l.jawaban_tambahan->'portal'->'activities', '[]') AS activities,
    (SELECT jsonb_build_object('fullName', snapshot_profil->>'nama_lengkap', 'studentNumber', snapshot_profil->>'nim',
      'studyProgram', snapshot_profil->>'program_studi', 'registrationNumber', snapshot_profil->>'nomor_registrasi')
     FROM pengajuan_laporan WHERE id_laporan_bulanan = l.id_laporan_bulanan AND nomor_pengajuan = s.nomor_pengajuan) AS snapshot,
    coalesce((SELECT jsonb_agg(to_jsonb(doc)) FROM (
      SELECT DISTINCT ON (b.jenis_dokumen) b.id_berkas::text AS id,
        CASE b.jenis_dokumen WHEN 'periode_berjalan' THEN 'current' ELSE 'next' END AS category,
        nama_asli AS name, ukuran_byte AS size, diunggah_pada AS "uploadedAt", versi AS version,
        CASE WHEN pb.id_berkas IS NULL THEN 'draft' WHEN s.status_pengisian = 'disetujui' THEN 'approved' ELSE 'submitted' END AS status
      FROM v_berkas_keuangan_aktif b LEFT JOIN pengajuan_berkas pb ON pb.id_berkas = b.id_berkas AND pb.nomor_pengajuan = s.nomor_pengajuan
      WHERE b.id_laporan_bulanan = l.id_laporan_bulanan ORDER BY b.jenis_dokumen, versi DESC
    ) doc), '[]') AS "financeDocuments",
    coalesce((SELECT jsonb_agg(to_jsonb(ev) ORDER BY date) FROM (
      SELECT waktu_pengumpulan AS date, 'Awardee' AS actor, 'Pengajuan ' || nomor_pengajuan AS text
      FROM pengajuan_laporan WHERE id_laporan_bulanan = l.id_laporan_bulanan
      UNION ALL SELECT waktu_verifikasi, tahap_verifikasi, concat_ws(' · ', replace(hasil_verifikasi, '_', ' '), catatan_verifikasi)
      FROM verifikasi_laporan WHERE id_laporan_bulanan = l.id_laporan_bulanan
    ) ev), '[]') AS "reviewHistory"
  FROM laporan_bulanan l JOIN scope USING(id_awardee) JOIN periode_monitoring p USING(id_periode_monitoring)
  JOIN v_status_laporan s USING(id_laporan_bulanan)
)
SELECT jsonb_build_object(
  'profiles', coalesce((SELECT jsonb_agg(to_jsonb(profiles)) FROM profiles), '[]'),
  'reports', coalesce((SELECT jsonb_agg(to_jsonb(reports) ORDER BY year DESC, month DESC) FROM reports), '[]'),
  'academics', coalesce((SELECT jsonb_agg(to_jsonb(academics) ORDER BY semester) FROM academics), '[]'),
  'activePeriod', (SELECT jsonb_build_object('month', bulan, 'year', tahun_anggaran) FROM periode_monitoring
    WHERE waktu_sekarang() >= tanggal_buka AND waktu_sekarang() < tanggal_tenggat_cutoff),
  'institution', (SELECT nama_laz FROM pengelola_lembaga_zakat JOIN lembaga_penyantun USING(id_lembaga)
    WHERE id_pengelola_laz = p_aktor))
$$;

REVOKE ALL ON FUNCTION portal_ajukan_laporan(bigint,bigint,integer,boolean,text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_ajukan_laporan(bigint,bigint,integer,boolean,text) TO sim_bezakat_app;
REVOKE ALL ON FUNCTION portal_daftar_pemeriksaan(bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_daftar_pemeriksaan(bigint) TO sim_bezakat_app;
REVOKE ALL ON FUNCTION portal_dashboard_koordinator(bigint,bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_dashboard_koordinator(bigint,bigint) TO sim_bezakat_app;
REVOKE ALL ON FUNCTION portal_ringkasan(bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_ringkasan(bigint) TO sim_bezakat_app;
COMMENT ON FUNCTION portal_ajukan_laporan IS 'Pengajuan atomik laporan bulanan portal oleh awardee terautentikasi; memakai trigger pengajuan_laporan dan pengajuan_berkas yang ada.';
INSERT INTO schema_version(version) VALUES (16);
COMMIT;
