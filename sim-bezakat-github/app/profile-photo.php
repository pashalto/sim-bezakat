<?php
declare(strict_types=1);

const PROFILE_PHOTO_LIMIT = 2097152;

function profile_photo(array $user, string $method): never {
    if ($user['role'] !== 'awardee') throw new PortalError(403, 'Foto profil hanya tersedia untuk akun awardee.');
    if ($method === 'GET') {
        $photo = query_one('SELECT * FROM sim_bezakat.portal_baca_foto(?)', [$user['id']]);
        json_response(['photo'=>$photo ?: null]);
    }
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        throw new PortalError(405, 'Metode tidak diizinkan.');
    }
    $input = request_body(2801000);
    $name = $input['name'] ?? null;
    if (array_diff(array_keys($input), ['name','content']) || !is_string($name) || trim($name) === '' ||
        strlen($name) > 240 || preg_match('~[[:cntrl:]/\\\\]~u', $name) || !is_string($input['content'] ?? null)) {
        throw new PortalError(422, 'Nama atau data foto tidak valid.');
    }
    $bytes = base64_decode($input['content'], true);
    if ($bytes === false || $bytes === '') throw new PortalError(422, 'Berkas foto kosong atau tidak dapat dibaca.');
    if (strlen($bytes) > PROFILE_PHOTO_LIMIT) throw new PortalError(413, 'Ukuran foto maksimal 2 MiB.');

    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $formats = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];
    $mime = $formats[$extension] ?? null;
    $info = @getimagesizefromstring($bytes);
    if (!$mime || !$info || $info['mime'] !== $mime || (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
        throw new PortalError(415, 'Pilih gambar JPEG, PNG, atau WebP dengan ekstensi yang sesuai.');
    }
    $complete = match ($mime) {
        'image/jpeg' => str_ends_with($bytes, "\xff\xd9"),
        'image/png' => str_ends_with($bytes, "\x00\x00\x00\x00IEND\xae\x42\x60\x82"),
        'image/webp' => unpack('V', substr($bytes, 4, 4))[1] === strlen($bytes) - 8,
    };
    if (!$complete || !$info[0] || !$info[1]) throw new PortalError(422, 'Gambar tidak lengkap atau rusak.');
    query_one("SELECT sim_bezakat.portal_simpan_foto(?,?,?,decode(?,'base64'))",
        [$user['id'], $name, $mime, $input['content']]);
    json_response(['ok'=>true]);
}
