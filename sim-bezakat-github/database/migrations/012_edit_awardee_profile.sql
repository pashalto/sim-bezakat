BEGIN;
SET LOCAL search_path = sim_bezakat, pg_catalog;
DO $$ BEGIN
  IF current_database() <> 'sim_bezakat_dev' OR current_user <> 'sim_bezakat_migrator'
     OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 11 THEN
    RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 11 dan role migrator';
  END IF;
END $$;

ALTER TABLE awardee
  ADD COLUMN tempat_lahir text NOT NULL DEFAULT '',
  ADD COLUMN alamat_ktp text NOT NULL DEFAULT '',
  ADD COLUMN jenis_domisili text NOT NULL DEFAULT '',
  ADD COLUMN versi_profil bigint NOT NULL DEFAULT 0 CHECK (versi_profil >= 0);

-- Private details are fetched only for the awardee authenticated by PHP.
CREATE FUNCTION portal_baca_profil(aktor bigint)
RETURNS jsonb LANGUAGE sql STABLE SECURITY DEFINER
SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
  SELECT jsonb_build_object(
    'profileVersion', a.versi_profil::text, 'birthPlace', a.tempat_lahir,
    'identityAddress', a.alamat_ktp, 'domicileType', a.jenis_domisili,
    'phone', u.nomor_telepon, 'instagram', coalesce(a.akun_ig,''),
    'tiktok', coalesce(a.akun_tiktok,''), 'facebook', coalesce(a.akun_fb,''),
    'twitter', coalesce(a.akun_x,''), 'studyLevel', a.jenjang_studi,
    'universityId', a.id_perguruan_tinggi::text,
    'universityOptions', (SELECT jsonb_agg(jsonb_build_object(
      'id',p.id_perguruan_tinggi::text,'name',p.nama_kampus) ORDER BY p.nama_kampus,p.id_perguruan_tinggi)
      FROM perguruan_tinggi p)
  )
  FROM awardee a JOIN akun_pengguna u ON u.id_akun=a.id_awardee
  WHERE a.id_awardee=aktor AND u.peran='awardee' AND u.status_aktif
$$;

CREATE FUNCTION portal_simpan_profil(aktor bigint, isian jsonb)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER
SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
DECLARE profil awardee%ROWTYPE; wali smallint; k text; batas integer;
BEGIN
  IF NOT EXISTS (SELECT FROM akun_pengguna WHERE id_akun=aktor AND peran='awardee' AND status_aktif FOR UPDATE) THEN
    RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501';
  END IF;
  SELECT * INTO profil FROM awardee WHERE id_awardee=aktor FOR UPDATE;
  IF NOT FOUND THEN RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501'; END IF;
  IF jsonb_typeof(isian) IS DISTINCT FROM 'object' THEN
    RAISE EXCEPTION 'Isian profil tidak valid' USING ERRCODE='22023';
  END IF;
  IF (SELECT count(*) FROM jsonb_object_keys(isian)) <> 19 OR EXISTS (
    SELECT FROM jsonb_object_keys(isian) AS kolom(kunci) WHERE kunci NOT IN (
      'fullName','birthPlace','birthDate','gender','identityAddress','domicileType','domicileAddress',
      'guardianName','guardianContact','phone','instagram','tiktok','facebook','twitter',
      'universityId','studyProgram','studentNumber','studyLevel','profileVersion')
  ) THEN RAISE EXCEPTION 'Kolom tidak diizinkan' USING ERRCODE='22023'; END IF;
  FOR k,batas IN SELECT * FROM (VALUES
    ('fullName',150),('birthPlace',150),('birthDate',10),('gender',1),('identityAddress',2000),
    ('domicileType',100),('domicileAddress',2000),('guardianName',150),('guardianContact',40),('phone',40),
    ('instagram',240),('tiktok',240),('facebook',240),('twitter',240),('universityId',19),
    ('studyProgram',150),('studentNumber',100),('studyLevel',50),('profileVersion',19)
  ) AS batas_isian(kunci,maksimum) LOOP
    IF jsonb_typeof(isian->k) IS DISTINCT FROM 'string' OR length(isian->>k)>batas
       OR (isian->>k) ~ '[\x01-\x08\x0b\x0c\x0e-\x1f\x7f]' THEN
      RAISE EXCEPTION 'Isian profil tidak valid' USING ERRCODE='22023';
    END IF;
  END LOOP;
  FOREACH k IN ARRAY ARRAY['fullName','domicileAddress','guardianName','guardianContact','phone','studyProgram','studentNumber','studyLevel'] LOOP
    IF btrim(isian->>k)='' THEN RAISE EXCEPTION 'Isian wajib kosong' USING ERRCODE='22023'; END IF;
  END LOOP;
  IF (isian->>'gender') NOT IN ('L','P') OR (isian->>'birthDate') !~ '^\d{4}-\d{2}-\d{2}$'
     OR (isian->>'birthDate')::date > current_date
     OR (isian->>'universityId') !~ '^-?[1-9][0-9]{0,17}$'
     OR (isian->>'profileVersion') !~ '^(0|[1-9][0-9]{0,17})$' THEN
    RAISE EXCEPTION 'Isian profil tidak valid' USING ERRCODE='22023';
  END IF;
  IF profil.versi_profil <> (isian->>'profileVersion')::bigint THEN
    RAISE EXCEPTION 'Profil berubah pada sesi lain' USING ERRCODE='40001';
  END IF;
  UPDATE awardee SET nama_lengkap=btrim(isian->>'fullName'), tempat_lahir=btrim(isian->>'birthPlace'),
    tanggal_lahir=(isian->>'birthDate')::date, jenis_kelamin=isian->>'gender',
    alamat_ktp=btrim(isian->>'identityAddress'), jenis_domisili=btrim(isian->>'domicileType'),
    alamat_domisili=btrim(isian->>'domicileAddress'), id_perguruan_tinggi=(isian->>'universityId')::bigint,
    program_studi=btrim(isian->>'studyProgram'), nim=btrim(isian->>'studentNumber'),
    jenjang_studi=btrim(isian->>'studyLevel'), akun_ig=nullif(btrim(isian->>'instagram'),''),
    akun_tiktok=nullif(btrim(isian->>'tiktok'),''), akun_fb=nullif(btrim(isian->>'facebook'),''),
    akun_x=nullif(btrim(isian->>'twitter'),''), versi_profil=versi_profil+1
  WHERE id_awardee=aktor;
  UPDATE akun_pengguna SET nomor_telepon=btrim(isian->>'phone') WHERE id_akun=aktor;
  SELECT nomor_urut_kontak INTO wali FROM kontak_wali WHERE id_awardee=aktor ORDER BY nomor_urut_kontak LIMIT 1 FOR UPDATE;
  IF wali IS NULL THEN
    RAISE EXCEPTION 'Kontak wali belum tersedia' USING ERRCODE='23514';
  END IF;
  UPDATE kontak_wali SET nama_wali=btrim(isian->>'guardianName'),nomor_telepon=btrim(isian->>'guardianContact')
  WHERE id_awardee=aktor AND nomor_urut_kontak=wali;
END $$;

REVOKE ALL ON FUNCTION portal_baca_profil(bigint),portal_simpan_profil(bigint,jsonb) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_baca_profil(bigint),portal_simpan_profil(bigint,jsonb) TO sim_bezakat_app;
COMMENT ON FUNCTION portal_simpan_profil IS 'Aktor berasal dari sesi PHP. Perubahan atomik profil sendiri, tanpa mengubah snapshot laporan atau nilai akademik.';
INSERT INTO schema_version(version) VALUES(12);
COMMIT;
