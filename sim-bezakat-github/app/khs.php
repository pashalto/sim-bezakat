<?php
declare(strict_types=1);

const KHS_LIMIT = 2097152;

function validate_khs_pdf(string $name,string $bytes): void {
    if ($bytes === '' || strlen($bytes) > KHS_LIMIT) throw new PortalError(413,'PDF harus berisi data, maksimal 2 MiB.');
    if (!mb_check_encoding($name,'UTF-8') || strlen($name)>240 || preg_match('~[[:cntrl:]/\\\\]~u',$name) ||
        strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf') throw new PortalError(415,'Pilih berkas KHS dengan ekstensi .pdf.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if ($mime !== 'application/pdf' || !preg_match('/^%PDF-(?:1\.[0-9]|2\.0)\b/',$bytes) ||
        !preg_match('/startxref\s+([0-9]+)\s+%%EOF\s*\z/',substr($bytes,-2048),$match)) {
        throw new PortalError(415,'Isi berkas tidak dikenali sebagai PDF lengkap. Pilih PDF KHS yang dapat dibuka.');
    }
    $offset = (int)$match[1];
    $xref = substr($bytes,$offset,8192);
    if ($offset<1 || $offset>=strlen($bytes) ||
        (!preg_match('/^xref\b/',$xref) && !preg_match('~^\d+\s+\d+\s+obj\b(?:(?!stream|endobj).)*?/Type\s*/XRef\b~s',$xref))) {
        throw new PortalError(415,'Struktur PDF rusak. Ekspor ulang KHS sebagai PDF, lalu coba lagi.');
    }
}

function validate_khs_upload(array $input): array {
    if (array_diff(array_keys($input),['semester','ips','gpa','name','content']) ||
        !is_string($input['semester'] ?? null) || !preg_match('/^[1-9][0-9]{0,9}$/D',$input['semester']) ||
        (int)$input['semester']>2147483647 || !is_string($input['name'] ?? null) || !is_string($input['content'] ?? null)) {
        throw new PortalError(422,'Semester atau data berkas tidak valid.');
    }
    foreach (['ips','gpa'] as $key) {
        if (!is_string($input[$key] ?? null)) throw new PortalError(422,'Isi IPS dan IPK secara manual, masing-masing 0 sampai 4.');
        $input[$key] = str_replace(',','.',trim($input[$key]));
        if (!preg_match('/^(?:[0-3](?:\.[0-9]{1,2})?|4(?:\.0{1,2})?)$/D',$input[$key])) {
            throw new PortalError(422,'IPS dan IPK harus antara 0 dan 4, dengan maksimal dua angka desimal.');
        }
    }
    $bytes = base64_decode($input['content'],true);
    if ($bytes === false) throw new PortalError(422,'Berkas gagal dibaca. Pilih kembali PDF.');
    validate_khs_pdf($input['name'],$bytes);
    return $input;
}

function khs_upload(array $user): never {
    if ($user['role'] !== 'awardee') throw new PortalError(403,'Hanya awardee dapat mengunggah KHS miliknya.');
    $input = validate_khs_upload(request_body(2801000));
    $result = query_one("SELECT * FROM sim_bezakat.portal_unggah_khs(?,?,?,'application/pdf',decode(?,'base64'),?,?)",
        [$user['id'],$input['semester'],$input['name'],$input['content'],$input['ips'],$input['gpa']]);
    json_response($result,201);
}

function khs_download(array $user): never {
    $id = $_GET['id'] ?? null;
    if (!is_string($id) || !preg_match('/^-?[1-9][0-9]{0,17}$/D',$id)) throw new PortalError(404,'Dokumen KHS tidak tersedia.');
    $file = query_one('SELECT * FROM sim_bezakat.portal_unduh_khs(?,?)',[$user['id'],$id]);
    if (!$file) throw new PortalError(404,'Berkas KHS belum tersedia atau berada di luar cakupan akun.');
    json_response($file);
}

function khs_records(array $user,string $owner): array {
    return sql_json('SELECT sim_bezakat.portal_daftar_khs(?,?) AS khs',[$user['id'],$owner],'khs');
}

function validate_khs_verify(array $input): array {
    if (array_diff(array_keys($input), ['versionId','decision','note'])
        || !is_string($input['versionId'] ?? null) || !preg_match('/^-?[1-9][0-9]{0,17}$/D', $input['versionId'])
        || !in_array($input['decision'] ?? null, ['approved','revision'], true)) {
        throw new PortalError(422, 'Data verifikasi KHS tidak valid.');
    }
    $note = $input['note'] ?? '';
    if (!is_string($note) || mb_strlen($note) > 1000) {
        throw new PortalError(422, 'Catatan verifikasi maksimal 1000 karakter.');
    }
    $note = trim($note);
    if ($input['decision'] === 'revision' && $note === '') {
        throw new PortalError(422, 'Tulis catatan revisi KHS terlebih dahulu.');
    }
    return ['versionId'=>$input['versionId'], 'decision'=>$input['decision'], 'note'=>$note];
}

function khs_verify(array $user): never {
    if ($user['role'] !== 'coordinator') throw new PortalError(403, 'Hanya koordinator yang dapat memverifikasi KHS.');
    $input = validate_khs_verify(request_body());
    $hasil = $input['decision'] === 'approved' ? 'terverifikasi' : 'perlu_revisi';
    try {
        $result = sql_json(
            'SELECT sim_bezakat.portal_verifikasi_khs(?::bigint,?::bigint,?::text,?::text) AS verification',
            [$user['id'], $input['versionId'], $hasil, $input['note'] !== '' ? $input['note'] : null],
            'verification'
        );
    } catch (PDOException $e) {
        $state = $e->errorInfo[0] ?? (string)$e->getCode();
        if ($state === '40001') throw new PortalError(409, 'Versi KHS ini sudah diverifikasi sebelumnya.');
        if ($state === '42501') throw new PortalError(403, 'Awardee tidak berada dalam binaan Anda.');
        if ($state === '22023') throw new PortalError(422, 'Data verifikasi KHS tidak valid atau dokumen tidak ditemukan.');
        if ($state === '23514') throw new PortalError(409, 'Hanya versi KHS terbaru pada semester ini yang dapat diverifikasi.');
        throw $e;
    }
    json_response(['verification'=>$result]);
}
