BEGIN;
SET LOCAL search_path = sim_bezakat, pg_catalog;
DO $$ BEGIN
  IF current_database() <> 'sim_bezakat_dev' OR current_user <> 'sim_bezakat_migrator'
     OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 14 THEN
    RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 14 dan role migrator';
  END IF;
END $$;

-- Selaraskan sequence ID positif sebelum memasukkan daftar perguruan tinggi resmi.
SELECT setval(
  pg_get_serial_sequence('sim_bezakat.perguruan_tinggi', 'id_perguruan_tinggi'),
  GREATEST(coalesce((SELECT max(id_perguruan_tinggi) FROM perguruan_tinggi), 0), 0) + 1,
  false
);

INSERT INTO perguruan_tinggi (kode_kampus, nama_kampus, kota_kabupaten)
SELECT v.kode_kampus, v.nama_kampus, v.kota_kabupaten
FROM (VALUES
  ('PTN-IPB', 'Institut Pertanian Bogor (IPB)', 'Bogor'),
  ('PTN-ITB', 'Institut Teknologi Bandung (ITB)', 'Bandung'),
  ('PTN-ITS', 'Institut Teknologi Sepuluh Nopember', 'Surabaya'),
  ('PTN-UNAIR', 'Universitas Airlangga', 'Surabaya'),
  ('PTN-UB', 'Universitas Brawijaya', 'Malang'),
  ('PTN-UNDIP', 'Universitas Diponegoro', 'Semarang'),
  ('PTN-UGM', 'Universitas Gadjah Mada', 'Yogyakarta'),
  ('PTN-UNHAS', 'Universitas Hasanuddin', 'Makassar'),
  ('PTN-UI', 'Universitas Indonesia', 'Depok'),
  ('PTN-UNPAD', 'Universitas Padjadjaran', 'Sumedang'),
  ('PTN-UPI', 'Universitas Pendidikan Indonesia', 'Bandung'),
  ('PTKIN-UINAM', 'Universitas Islam Negeri Alauddin Makassar', 'Makassar'),
  ('PTKIN-UINIB', 'Universitas Islam Negeri Imam Bonjol Padang', 'Padang'),
  ('PTKIN-UINMALANG', 'Universitas Islam Negeri Maulana Malik Ibrahim', 'Malang'),
  ('PTKIN-UINSAIZU', 'Universitas Islam Negeri Profesor Kiai Haji Saifuddin Zuhri Purwokerto', 'Purwokerto'),
  ('PTKIN-UINSA', 'Universitas Islam Negeri Sunan Ampel', 'Surabaya'),
  ('PTKIN-UINSGD', 'Universitas Islam Negeri Sunan Gunung Djati', 'Bandung'),
  ('PTKIN-UINSUKA', 'Universitas Islam Negeri Sunan Kalijaga', 'Yogyakarta'),
  ('PTKIN-UINJKT', 'Universitas Islam Negeri Syarif Hidayatullah', 'Tangerang Selatan'),
  ('PTKIN-UINWS', 'Universitas Islam Negeri Walisongo Semarang', 'Semarang')
) AS v(kode_kampus, nama_kampus, kota_kabupaten)
WHERE NOT EXISTS (
  SELECT 1 FROM perguruan_tinggi p
  WHERE p.kode_kampus = v.kode_kampus
     OR lower(btrim(p.nama_kampus)) = lower(btrim(v.nama_kampus))
);

-- Sembunyikan kampus demo dari daftar pilihan kecuali masih dipakai oleh akun saat ini.
CREATE OR REPLACE FUNCTION portal_baca_profil(aktor bigint)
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
      FROM perguruan_tinggi p
      WHERE p.kode_kampus <> 'DEMO-PT' OR p.id_perguruan_tinggi = a.id_perguruan_tinggi)
  )
  FROM awardee a JOIN akun_pengguna u ON u.id_akun=a.id_awardee
  WHERE a.id_awardee=aktor AND u.peran='awardee' AND u.status_aktif
$$;

REVOKE ALL ON FUNCTION portal_baca_profil(bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_baca_profil(bigint) TO sim_bezakat_app;
INSERT INTO schema_version(version) VALUES(15);
COMMIT;
