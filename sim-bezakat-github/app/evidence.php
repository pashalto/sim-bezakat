<?php
declare(strict_types=1);

const EVIDENCE_IMAGE_LIMIT = 2097152;

function validate_evidence_field_key(string $key): string {
    if (preg_match('/^activity:[a-zA-Z0-9_-]{1,80}$/D', $key)) return $key;
    foreach ($GLOBALS['reportSections'] as $s) {
        foreach ($s['questions'] as $q) {
            if (($q['id'] ?? '') === $key && ($q['type'] ?? '') === 'images') return $key;
        }
    }
    throw new PortalError(422, 'Kolom dokumentasi gambar tidak dikenali.');
}

function validate_evidence_image(string $name, string $bytes): string {
    if ($bytes === '' || strlen($bytes) > EVIDENCE_IMAGE_LIMIT) {
        throw new PortalError(413, 'Ukuran setiap gambar dokumentasi maksimal 2 MiB.');
    }
    if (!mb_check_encoding($name, 'UTF-8') || strlen($name) > 240 || preg_match('~[[:cntrl:]/\\\\]~u', $name)) {
        throw new PortalError(422, 'Nama berkas gambar tidak valid.');
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $formats = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
    $mime = $formats[$ext] ?? null;
    $info = @getimagesizefromstring($bytes);
    if (!$mime || !$info || $info['mime'] !== $mime || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
        throw new PortalError(415, 'Hanya gambar berformat PNG atau JPG/JPEG yang diizinkan.');
    }
    $complete = match ($mime) {
        'image/png' => str_ends_with($bytes, "\x00\x00\x00\x00IEND\xae\x42\x60\x82"),
        'image/jpeg' => str_ends_with($bytes, "\xff\xd9"),
    };
    if (!$complete || !$info[0] || !$info[1]) {
        throw new PortalError(422, 'Gambar rusak atau tidak lengkap. Pilih gambar lain.');
    }
    return $mime;
}

function report_evidence(array $user, string $method): never {
    if ($method === 'GET') {
        $id = $_GET['id'] ?? null;
        if (!is_string($id) || !preg_match('/^-?[1-9][0-9]{0,17}$/D', $id)) {
            throw new PortalError(404, 'Gambar dokumentasi tidak ditemukan.');
        }
        $file = query_one('SELECT * FROM sim_bezakat.portal_unduh_bukti(?::bigint,?::bigint)', [$user['id'], $id]);
        if (($_GET['raw'] ?? '') === '1') {
            if (!$file || empty($file['konten']) || !in_array($file['mime'] ?? '', ['image/png','image/jpeg'], true)) {
                http_response_code(404);
                exit;
            }
            $bytes = base64_decode(preg_replace('/\s+/', '', (string)$file['konten']), true);
            if ($bytes === false || $bytes === '') { http_response_code(404); exit; }
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            http_response_code(200);
            header('Content-Type: '.$file['mime']);
            header('Content-Length: '.strlen($bytes));
            header('Cache-Control: private, max-age=300');
            echo $bytes;
            exit;
        }
        if (!$file) throw new PortalError(404, 'Gambar dokumentasi tidak tersedia atau di luar cakupan akun.');
        json_response($file);
    }

    if ($user['role'] !== 'awardee') {
        throw new PortalError(403, 'Hanya awardee yang dapat mengunggah atau menghapus dokumentasi laporan.');
    }

    if ($method === 'POST') {
        $input = request_body(2801000);
        if (array_diff(array_keys($input), ['periodId','fieldKey','name','content'])
            || !is_string($input['periodId'] ?? null) || !preg_match('/^-?\d{1,18}$/D', $input['periodId'])
            || !is_string($input['fieldKey'] ?? null)
            || !is_string($input['name'] ?? null)
            || !is_string($input['content'] ?? null)) {
            throw new PortalError(422, 'Data unggahan gambar tidak valid.');
        }
        $fieldKey = validate_evidence_field_key($input['fieldKey']);
        $bytes = base64_decode($input['content'], true);
        if ($bytes === false) throw new PortalError(422, 'Berkas gambar gagal dibaca.');
        $mime = validate_evidence_image($input['name'], $bytes);
        try {
            $image = sql_json(
                "SELECT sim_bezakat.portal_unggah_bukti(?::bigint,?::bigint,?::text,?::text,?::text,decode(?,'base64')) AS image",
                [$user['id'], $input['periodId'], $fieldKey, $input['name'], $mime, $input['content']],
                'image'
            );
        } catch (PDOException $e) {
            $state = $e->errorInfo[0] ?? (string)$e->getCode();
            if ($state === '42501') throw new PortalError(403, 'Akses ditolak.');
            if ($state === '23514') {
                if (str_contains($e->getMessage(), 'Maksimal 10')) {
                    throw new PortalError(422, 'Maksimal 10 gambar dokumentasi untuk setiap bagian.');
                }
                throw new PortalError(409, 'Unggahan gambar terkunci karena laporan sudah dikirim atau periode ditutup.');
            }
            if ($state === '22023') throw new PortalError(422, 'Gambar dokumentasi tidak valid.');
            throw $e;
        }
        json_response(['image' => $image], 201);
    }

    if ($method === 'DELETE') {
        $input = request_body();
        if (array_diff(array_keys($input), ['id'])
            || !is_string($input['id'] ?? null) || !preg_match('/^-?[1-9][0-9]{0,17}$/D', $input['id'])) {
            throw new PortalError(422, 'ID gambar dokumentasi tidak valid.');
        }
        try {
            $result = sql_json(
                'SELECT sim_bezakat.portal_hapus_bukti(?::bigint,?::bigint) AS result',
                [$user['id'], $input['id']],
                'result'
            );
        } catch (PDOException $e) {
            $state = $e->errorInfo[0] ?? (string)$e->getCode();
            if ($state === '42501') throw new PortalError(403, 'Akses ditolak.');
            if ($state === '23514') throw new PortalError(409, 'Penghapusan gambar terkunci karena laporan sudah dikirim atau periode ditutup.');
            if ($state === '22023') throw new PortalError(404, 'Gambar dokumentasi tidak ditemukan.');
            throw $e;
        }
        json_response($result);
    }

    header('Allow: GET, POST, DELETE');
    throw new PortalError(405, 'Metode tidak diizinkan.');
}
