<?php
declare(strict_types=1);

// Only these fields may cross the browser/PHP/database boundary.
function validate_profile(array $input): array {
    $limits = [
        'fullName'=>150, 'birthPlace'=>150, 'birthDate'=>10, 'gender'=>1,
        'identityAddress'=>2000, 'domicileType'=>100, 'domicileAddress'=>2000,
        'guardianName'=>150, 'guardianContact'=>40, 'phone'=>40,
        'instagram'=>240, 'tiktok'=>240, 'facebook'=>240, 'twitter'=>240,
        'universityId'=>19, 'studyProgram'=>150, 'studentNumber'=>100, 'studyLevel'=>50,
        'profileVersion'=>19,
    ];
    if (array_diff(array_keys($input), array_keys($limits)) || array_diff(array_keys($limits), array_keys($input))) {
        throw new PortalError(422, 'Isian profil tidak lengkap atau memuat kolom yang tidak diizinkan.');
    }
    foreach ($limits as $key=>$max) {
        if (!is_string($input[$key]) || !mb_check_encoding($input[$key], 'UTF-8')) {
            throw new PortalError(422, 'Isian profil harus berupa teks yang valid.');
        }
        $input[$key] = trim($input[$key]);
        if (mb_strlen($input[$key]) > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $input[$key])) {
            throw new PortalError(422, 'Isian profil terlalu panjang atau mengandung karakter tidak valid.');
        }
    }
    foreach (['fullName','domicileAddress','guardianName','guardianContact','phone','studyProgram','studentNumber','studyLevel'] as $key) {
        if ($input[$key] === '') throw new PortalError(422, 'Lengkapi kolom profil yang wajib diisi.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input['birthDate']);
    if (!$date || $date->format('Y-m-d') !== $input['birthDate'] || $date > new DateTimeImmutable('today') ||
        !in_array($input['gender'], ['L','P'], true)) {
        throw new PortalError(422, 'Tanggal lahir atau jenis kelamin tidak valid.');
    }
    foreach (['profileVersion','universityId'] as $key) {
        if (!preg_match('/^(?:0|[1-9][0-9]{0,17})$/D', $input[$key]) &&
            !($key === 'universityId' && preg_match('/^-[1-9][0-9]{0,17}$/D', $input[$key]))) {
            throw new PortalError(422, 'Versi profil atau perguruan tinggi tidak valid.');
        }
    }
    if ($input['universityId'] === '0') throw new PortalError(422, 'Pilih perguruan tinggi yang tersedia.');
    return $input;
}

function save_profile(array $user, array $input): void {
    if ($user['role'] !== 'awardee') throw new PortalError(403, 'Hanya awardee dapat mengubah profil miliknya.');
    $input = validate_profile($input);
    try {
        query_one('SELECT sim_bezakat.portal_simpan_profil(?,?::jsonb)', [
            $user['id'], json_encode($input, JSON_THROW_ON_ERROR),
        ]);
    } catch (PDOException $error) {
        $state = $error->errorInfo[0] ?? (string)$error->getCode();
        throw match ($state) {
            '23505' => new PortalError(409, 'NIM tersebut sudah terdaftar di perguruan tinggi yang dipilih.'),
            '40001' => new PortalError(409, 'Profil telah berubah di sesi lain. Muat ulang sebelum mengedit lagi.'),
            '22023','22007','22008','23514','23503' => new PortalError(422, 'Isian profil tidak valid. Periksa kembali data dan perguruan tinggi.'),
            default => $error,
        };
    }
}
