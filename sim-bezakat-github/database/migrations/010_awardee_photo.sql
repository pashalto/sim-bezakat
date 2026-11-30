BEGIN;
SET LOCAL search_path = sim_bezakat, pg_catalog;
DO $$ BEGIN
  IF current_database() <> 'sim_bezakat_dev' OR current_user <> 'sim_bezakat_migrator'
     OR (SELECT max(version) FROM schema_version) IS DISTINCT FROM 9 THEN
    RAISE EXCEPTION 'Memerlukan sim_bezakat_dev versi 9 dan role migrator';
  END IF;
END $$;

-- One private object per awardee. Replacing the row replaces metadata and bytes atomically.
CREATE TABLE foto_profil_awardee (
  id_awardee bigint PRIMARY KEY REFERENCES awardee ON DELETE RESTRICT,
  nama_asli text NOT NULL CHECK (octet_length(nama_asli) BETWEEN 1 AND 240),
  mime_type text NOT NULL CHECK (mime_type IN ('image/jpeg','image/png','image/webp')),
  isi bytea NOT NULL CHECK (octet_length(isi) BETWEEN 1 AND 2097152),
  ukuran_byte integer GENERATED ALWAYS AS (octet_length(isi)) STORED,
  diperbarui_pada timestamptz NOT NULL DEFAULT clock_timestamp()
);
REVOKE ALL ON foto_profil_awardee FROM PUBLIC, sim_bezakat_app;

CREATE FUNCTION portal_simpan_foto(aktor bigint, nama text, mime text, gambar bytea)
RETURNS void LANGUAGE plpgsql SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
BEGIN
  IF NOT EXISTS (SELECT FROM akun_pengguna WHERE id_akun=aktor AND peran='awardee' AND status_aktif) THEN
    RAISE EXCEPTION 'Akses ditolak' USING ERRCODE='42501';
  END IF;
  INSERT INTO foto_profil_awardee(id_awardee,nama_asli,mime_type,isi)
  VALUES(aktor,nama,mime,gambar)
  ON CONFLICT(id_awardee) DO UPDATE SET nama_asli=EXCLUDED.nama_asli,
    mime_type=EXCLUDED.mime_type, isi=EXCLUDED.isi, diperbarui_pada=clock_timestamp();
END $$;

CREATE FUNCTION portal_baca_foto(aktor bigint)
RETURNS TABLE(nama text,mime text,konten text)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog,sim_bezakat,pg_temp AS $$
  SELECT f.nama_asli,f.mime_type,encode(f.isi,'base64')
    FROM foto_profil_awardee f JOIN akun_pengguna u ON u.id_akun=f.id_awardee
    WHERE f.id_awardee=aktor AND u.peran='awardee' AND u.status_aktif
$$;
REVOKE ALL ON FUNCTION portal_simpan_foto(bigint,text,text,bytea),portal_baca_foto(bigint) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION portal_simpan_foto(bigint,text,text,bytea),portal_baca_foto(bigint) TO sim_bezakat_app;
INSERT INTO schema_version(version) VALUES(10);
COMMIT;
