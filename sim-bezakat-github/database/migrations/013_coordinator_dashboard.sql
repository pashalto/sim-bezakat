BEGIN;
SET LOCAL search_path=sim_bezakat,pg_catalog;
DO $$ BEGIN
 IF current_database()<>'sim_bezakat_dev' OR current_user<>'sim_bezakat_migrator'
    OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 12 THEN
   RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 12 dan role migrator';
 END IF;
END $$;

CREATE FUNCTION portal_dashboard_koordinator(aktor bigint, periode bigint DEFAULT NULL)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER
SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
DECLARE pilihan bigint; aktif bigint; hasil jsonb; sekarang timestamptz := waktu_sekarang();
BEGIN
 IF NOT EXISTS(SELECT FROM akun_pengguna WHERE id_akun=aktor AND status_aktif AND peran='koordinator') THEN
   RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501';
 END IF;
 SELECT id_periode_monitoring INTO aktif FROM periode_monitoring
   WHERE sekarang>=tanggal_buka AND sekarang<tanggal_tenggat_cutoff ORDER BY tanggal_buka DESC LIMIT 1;
 pilihan:=coalesce(periode,aktif,(SELECT id_periode_monitoring FROM periode_monitoring ORDER BY tahun_anggaran DESC,bulan DESC LIMIT 1));
 IF pilihan IS NOT NULL AND NOT EXISTS(SELECT FROM periode_monitoring WHERE id_periode_monitoring=pilihan) THEN
   RAISE EXCEPTION 'Periode tidak tersedia' USING ERRCODE='22023';
 END IF;
 WITH scope AS (
   SELECT a.*,u.id_beasiswa,u.status_aktif,k.nama_kampus,z.nama_laz
   FROM awardee a JOIN akun_pengguna u ON u.id_akun=a.id_awardee
   JOIN perguruan_tinggi k USING(id_perguruan_tinggi) JOIN lembaga_penyantun z USING(id_lembaga)
   WHERE a.id_koordinator=aktor
 ), rows AS (
   SELECT a.id_awardee::text AS "ownerId",a.nama_lengkap AS "fullName",a.id_beasiswa AS "registrationNumber",
     a.nama_kampus AS university,a.nim AS "studentNumber",a.program_studi AS "studyProgram",
     a.jenjang_studi AS "studyLevel",a.nama_laz AS sponsor,a.status_awardee AS "scholarshipStatus",
     a.status_aktif AS "accountActive",l.id_laporan_bulanan::text AS "reportId",
     CASE WHEN l.id_laporan_bulanan IS NOT NULL THEN a.id_awardee::text||':'||pilihan::text END AS "detailId",
     coalesce(s.kewajiban_pengumpulan_terpenuhi,false) AS "hasSubmitted",
     coalesce(s.nomor_pengajuan,0) AS "submissionNumber",s.waktu_pengumpulan AS "submittedAt",
     CASE WHEN l.id_laporan_bulanan IS NULL THEN 'empty' ELSE s.status_pengisian END AS status,
     coalesce(s.nomor_pengajuan>0 AND NOT EXISTS(
       SELECT FROM verifikasi_laporan v WHERE v.id_laporan_bulanan=l.id_laporan_bulanan
         AND v.nomor_pengajuan=s.nomor_pengajuan AND v.tahap_verifikasi='koordinator'
     ),false) AS "needsReview",
     (SELECT v.hasil_verifikasi FROM verifikasi_laporan v WHERE v.id_laporan_bulanan=l.id_laporan_bulanan
        AND v.nomor_pengajuan=s.nomor_pengajuan AND v.tahap_verifikasi='koordinator') AS "coordinatorDecision",
     coalesce((
       SELECT jsonb_agg(jsonb_build_object('id',b.id_berkas::text,
         'category',CASE b.jenis_dokumen WHEN 'periode_berjalan' THEN 'current' ELSE 'next' END,
         'name',b.nama_asli,'size',b.ukuran_byte,'version',b.versi,
         'status',coalesce(
           (SELECT r.rincian#>>ARRAY['finance',b.id_berkas::text,'status']
              FROM pemeriksaan_laporan_portal r WHERE r.id_laporan_bulanan=l.id_laporan_bulanan
              AND r.nomor_pengajuan=s.nomor_pengajuan AND r.id_koordinator=aktor),
           CASE WHEN pb.id_berkas IS NULL THEN 'draft' WHEN s.status_pengisian='disetujui' THEN 'approved' ELSE 'submitted' END)))
       FROM v_berkas_keuangan_aktif b LEFT JOIN pengajuan_berkas pb ON pb.id_berkas=b.id_berkas AND pb.nomor_pengajuan=s.nomor_pengajuan
       WHERE b.id_laporan_bulanan=l.id_laporan_bulanan
     ),'[]'::jsonb) AS "financeDocuments",
     academic.value AS academic
   FROM scope a LEFT JOIN laporan_bulanan l ON l.id_awardee=a.id_awardee AND l.id_periode_monitoring=pilihan
   LEFT JOIN v_status_laporan s USING(id_laporan_bulanan)
   LEFT JOIN LATERAL (
     SELECT jsonb_build_object('id',va.id_versi_akademik::text,'semester',r.semester_ke,
       'name',va.nama_berkas_khs,'ips',va.ips,'gpa',va.ipk_kumulatif,
       'status',CASE v.hasil_verifikasi WHEN 'terverifikasi' THEN 'approved' WHEN 'perlu_revisi' THEN 'revision' ELSE 'submitted' END,
       'verifiedIps',verified.ips,'verifiedGpa',verified.ipk_kumulatif,'verifiedSemester',verified.semester_ke) AS value
     FROM riwayat_akademik r JOIN versi_akademik va USING(id_riwayat_akademik)
     LEFT JOIN verifikasi_akademik v USING(id_versi_akademik)
     LEFT JOIN LATERAL (SELECT t.* FROM v_akademik_terverifikasi t
       WHERE t.id_awardee=a.id_awardee ORDER BY t.semester_ke DESC LIMIT 1) verified ON true
     WHERE r.id_awardee=a.id_awardee ORDER BY r.semester_ke DESC,va.versi DESC LIMIT 1
   ) academic ON true
 )
 SELECT jsonb_build_object(
   'activePeriodId',aktif::text,'selectedPeriodId',pilihan::text,'now',sekarang,
   'periods',coalesce((SELECT jsonb_agg(jsonb_build_object('id',p.id_periode_monitoring::text,'month',p.bulan,
     'year',p.tahun_anggaran,'opensAt',p.tanggal_buka,'cutoff',p.tanggal_tenggat_cutoff,
     'deadline',p.tanggal_tenggat_cutoff-interval '1 minute') ORDER BY p.tahun_anggaran DESC,p.bulan DESC)
      FROM periode_monitoring p),'[]'::jsonb),
   'summary',jsonb_build_object('total',(SELECT count(*) FROM rows),
     'submitted',(SELECT count(*) FROM rows WHERE "hasSubmitted"),
     'notSubmitted',(SELECT count(*) FROM rows WHERE NOT "hasSubmitted"),
     'pending',(SELECT count(*) FROM rows WHERE "needsReview")),
   'awardees',coalesce((SELECT jsonb_agg(to_jsonb(rows) ORDER BY "fullName","ownerId") FROM rows),'[]'::jsonb)
 ) INTO hasil;
 RETURN hasil;
END $$;
REVOKE ALL ON FUNCTION portal_dashboard_koordinator(bigint,bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_dashboard_koordinator(bigint,bigint) TO sim_bezakat_app;
COMMENT ON FUNCTION portal_dashboard_koordinator IS 'Aktor berasal dari sesi PHP; seluruh binaan, termasuk riwayat nonaktif; satu baris per awardee dan periode.';
INSERT INTO schema_version(version) VALUES(13);
COMMIT;
