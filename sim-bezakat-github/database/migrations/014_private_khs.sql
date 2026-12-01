BEGIN;
SET LOCAL search_path=sim_bezakat,pg_catalog;
DO $$ BEGIN
 IF current_database()<>'sim_bezakat_dev' OR current_user<>'sim_bezakat_migrator'
    OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 13 THEN
   RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 13 dan role migrator';
 END IF;
END $$;

CREATE TABLE isi_berkas_khs (
 id_versi_akademik bigint PRIMARY KEY REFERENCES versi_akademik ON DELETE RESTRICT,
 isi bytea NOT NULL CHECK(octet_length(isi) BETWEEN 1 AND 2097152)
);
REVOKE ALL ON isi_berkas_khs FROM PUBLIC,sim_bezakat_app;
CREATE TRIGGER isi_khs_tetap BEFORE UPDATE OR DELETE ON isi_berkas_khs
 FOR EACH ROW EXECUTE FUNCTION tolak_perubahan();

CREATE FUNCTION portal_unggah_khs(aktor bigint, semester integer, nama text, mime text, gambar bytea, nilai_ips numeric, nilai_ipk numeric)
RETURNS TABLE(id text, version integer)
LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
DECLARE riwayat bigint; versi_id bigint; nomor integer;
BEGIN
 PERFORM a.id_awardee FROM awardee a JOIN akun_pengguna u ON u.id_akun=a.id_awardee
   WHERE a.id_awardee=aktor AND u.status_aktif AND u.peran='awardee' FOR UPDATE OF a;
 IF NOT FOUND THEN RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501'; END IF;
 IF semester IS NULL OR semester<1 OR nilai_ips IS NULL OR nilai_ipk IS NULL
   OR nilai_ips NOT BETWEEN 0 AND 4 OR nilai_ipk NOT BETWEEN 0 AND 4
   OR nilai_ips<>round(nilai_ips,2) OR nilai_ipk<>round(nilai_ipk,2)
   OR mime IS DISTINCT FROM 'application/pdf' THEN
   RAISE EXCEPTION 'Semester atau nilai tidak valid' USING ERRCODE='22023';
 END IF;
 INSERT INTO riwayat_akademik(id_awardee,semester_ke) VALUES(aktor,semester)
 ON CONFLICT(id_awardee,semester_ke) DO NOTHING;
 SELECT id_riwayat_akademik INTO riwayat FROM riwayat_akademik
   WHERE id_awardee=aktor AND semester_ke=semester FOR UPDATE;
 INSERT INTO versi_akademik(id_riwayat_akademik,ips,ipk_kumulatif,nama_berkas_khs,mime_type,ukuran_byte,tautan_berkas_khs,sha256,diajukan_oleh)
 VALUES(riwayat,nilai_ips,nilai_ipk,nama,mime,octet_length(gambar),'private/khs/'||gen_random_uuid(),encode(sha256(gambar),'hex'),aktor)
 RETURNING id_versi_akademik,versi INTO versi_id,nomor;
 INSERT INTO isi_berkas_khs VALUES(versi_id,gambar);
 RETURN QUERY SELECT versi_id::text,nomor;
END $$;

CREATE FUNCTION portal_cakupan_khs(aktor bigint,pemilik bigint) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
 SELECT EXISTS(SELECT FROM awardee a JOIN akun_pengguna u ON u.id_akun=aktor AND u.status_aktif
 WHERE a.id_awardee=pemilik AND (
   (u.peran='awardee' AND a.id_awardee=aktor) OR
   (u.peran='koordinator' AND a.id_koordinator=aktor) OR
   (u.peran='laz' AND EXISTS(SELECT FROM pengelola_lembaga_zakat z WHERE z.id_pengelola_laz=aktor AND z.id_lembaga=a.id_lembaga)) OR
   u.peran='kemenag'))
$$;
REVOKE ALL ON FUNCTION portal_cakupan_khs(bigint,bigint) FROM PUBLIC;

CREATE FUNCTION portal_daftar_khs(aktor bigint,pemilik bigint) RETURNS jsonb
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
DECLARE hasil jsonb;
BEGIN
 IF NOT portal_cakupan_khs(aktor,pemilik) THEN RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501'; END IF;
 WITH versions AS (
   SELECT r.semester_ke AS semester, r.id_riwayat_akademik,
     a.id_versi_akademik::text AS id, a.versi AS version,a.ips AS ips,a.ipk_kumulatif AS gpa,
     a.nama_berkas_khs AS name,a.ukuran_byte AS size,a.diajukan_pada AS "uploadedAt",
     CASE v.hasil_verifikasi WHEN 'terverifikasi' THEN 'approved' WHEN 'perlu_revisi' THEN 'revision' ELSE 'submitted' END AS status,
     v.catatan_pembinaan AS reason,
     EXISTS(SELECT FROM isi_berkas_khs f WHERE f.id_versi_akademik=a.id_versi_akademik) AS available,
     t.ips AS "verifiedIps", t.ipk_kumulatif AS "verifiedGpa",pemilik::text AS "ownerId"
   FROM riwayat_akademik r JOIN versi_akademik a USING(id_riwayat_akademik)
   LEFT JOIN verifikasi_akademik v USING(id_versi_akademik)
   LEFT JOIN v_akademik_terverifikasi t USING(id_riwayat_akademik)
   WHERE r.id_awardee=pemilik
 ), latest AS (
   SELECT DISTINCT ON (semester) * FROM versions ORDER BY semester,version DESC
 )
 SELECT coalesce(jsonb_agg(to_jsonb(l)-'id_riwayat_akademik'||jsonb_build_object(
   'history',(SELECT coalesce(jsonb_agg(to_jsonb(v)-'id_riwayat_akademik' ORDER BY version DESC),'[]'::jsonb)
     FROM versions v WHERE v.semester=l.semester)
 ) ORDER BY semester),'[]'::jsonb) INTO hasil FROM latest l;
 RETURN hasil;
END $$;

CREATE FUNCTION portal_unduh_khs(aktor bigint,versi_id bigint)
RETURNS TABLE(nama text,mime text,konten text)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
 SELECT v.nama_berkas_khs,v.mime_type,encode(f.isi,'base64')
 FROM versi_akademik v JOIN riwayat_akademik r USING(id_riwayat_akademik)
 JOIN isi_berkas_khs f USING(id_versi_akademik)
 WHERE v.id_versi_akademik=versi_id AND portal_cakupan_khs(aktor,r.id_awardee)
$$;
REVOKE ALL ON FUNCTION portal_unggah_khs(bigint,integer,text,text,bytea,numeric,numeric),
 portal_daftar_khs(bigint,bigint),portal_unduh_khs(bigint,bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_unggah_khs(bigint,integer,text,text,bytea,numeric,numeric),
 portal_daftar_khs(bigint,bigint),portal_unduh_khs(bigint,bigint) TO sim_bezakat_app;
INSERT INTO schema_version(version) VALUES(14);
COMMIT;
