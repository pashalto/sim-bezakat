<?php
declare(strict_types=1);

/**
 * Daftar perguruan tinggi resmi untuk pilihan profil awardee.
 * Harus selaras dengan database/migrations/015_universities_list.sql.
 */
function university_catalog(): array {
    return [
        ['code' => 'PTN-IPB', 'name' => 'Institut Pertanian Bogor (IPB)', 'city' => 'Bogor'],
        ['code' => 'PTN-ITB', 'name' => 'Institut Teknologi Bandung (ITB)', 'city' => 'Bandung'],
        ['code' => 'PTN-ITS', 'name' => 'Institut Teknologi Sepuluh Nopember', 'city' => 'Surabaya'],
        ['code' => 'PTN-UNAIR', 'name' => 'Universitas Airlangga', 'city' => 'Surabaya'],
        ['code' => 'PTN-UB', 'name' => 'Universitas Brawijaya', 'city' => 'Malang'],
        ['code' => 'PTN-UNDIP', 'name' => 'Universitas Diponegoro', 'city' => 'Semarang'],
        ['code' => 'PTN-UGM', 'name' => 'Universitas Gadjah Mada', 'city' => 'Yogyakarta'],
        ['code' => 'PTN-UNHAS', 'name' => 'Universitas Hasanuddin', 'city' => 'Makassar'],
        ['code' => 'PTN-UI', 'name' => 'Universitas Indonesia', 'city' => 'Depok'],
        ['code' => 'PTN-UNPAD', 'name' => 'Universitas Padjadjaran', 'city' => 'Sumedang'],
        ['code' => 'PTN-UPI', 'name' => 'Universitas Pendidikan Indonesia', 'city' => 'Bandung'],
        ['code' => 'PTKIN-UINAM', 'name' => 'Universitas Islam Negeri Alauddin Makassar', 'city' => 'Makassar'],
        ['code' => 'PTKIN-UINIB', 'name' => 'Universitas Islam Negeri Imam Bonjol Padang', 'city' => 'Padang'],
        ['code' => 'PTKIN-UINMALANG', 'name' => 'Universitas Islam Negeri Maulana Malik Ibrahim', 'city' => 'Malang'],
        ['code' => 'PTKIN-UINSAIZU', 'name' => 'Universitas Islam Negeri Profesor Kiai Haji Saifuddin Zuhri Purwokerto', 'city' => 'Purwokerto'],
        ['code' => 'PTKIN-UINSA', 'name' => 'Universitas Islam Negeri Sunan Ampel', 'city' => 'Surabaya'],
        ['code' => 'PTKIN-UINSGD', 'name' => 'Universitas Islam Negeri Sunan Gunung Djati', 'city' => 'Bandung'],
        ['code' => 'PTKIN-UINSUKA', 'name' => 'Universitas Islam Negeri Sunan Kalijaga', 'city' => 'Yogyakarta'],
        ['code' => 'PTKIN-UINJKT', 'name' => 'Universitas Islam Negeri Syarif Hidayatullah', 'city' => 'Tangerang Selatan'],
        ['code' => 'PTKIN-UINWS', 'name' => 'Universitas Islam Negeri Walisongo Semarang', 'city' => 'Semarang'],
    ];
}

function university_name_key(string $name): string {
    return mb_strtolower(trim($name), 'UTF-8');
}

function profile_universities_pending_migration(array $profile, bool $preview = false): bool {
    if ($preview || !isset($profile['universityOptions']) || !is_array($profile['universityOptions'])) {
        return false;
    }
    $present = [];
    foreach ($profile['universityOptions'] as $option) {
        if (is_array($option) && isset($option['name']) && is_string($option['name'])) {
            $present[university_name_key($option['name'])] = true;
        }
    }
    foreach (university_catalog() as $campus) {
        if (!isset($present[university_name_key($campus['name'])])) {
            return true;
        }
    }
    return false;
}

function profile_university_options(array $profile, bool $preview = false): array {
    $options = [];
    $seenNames = [];
    $usedIds = [];
    $raw = (!$preview && isset($profile['universityOptions']) && is_array($profile['universityOptions']))
        ? $profile['universityOptions']
        : [];

    foreach ($raw as $option) {
        if (!is_array($option)) continue;
        $id = (string)($option['id'] ?? '');
        $name = trim((string)($option['name'] ?? ''));
        if ($id === '' || $name === '') continue;
        $options[] = ['id' => $id, 'name' => $name];
        $seenNames[university_name_key($name)] = true;
        $usedIds[$id] = true;
    }

    if (!$options) {
        $currentId = (string)($profile['universityId'] ?? '');
        $currentName = trim((string)($profile['university'] ?? ''));
        if ($currentName !== '') {
            $options[] = ['id' => $currentId, 'name' => $currentName];
            $seenNames[university_name_key($currentName)] = true;
            if ($currentId !== '') $usedIds[$currentId] = true;
        }
    }

    // Jika database terhubung belum menjalankan migrasi 015, tampilkan kampus yang belum
    // tersedia sebagai opsi nonaktif agar foreign key awardee tetap terjaga.
    $markDisabled = !$preview && $raw !== [];
    $nextFallbackId = 1;
    foreach (university_catalog() as $campus) {
        $key = university_name_key($campus['name']);
        if (isset($seenNames[$key])) continue;
        if ($markDisabled) {
            $id = '__pending_' . $campus['code'];
        } else {
            while (isset($usedIds[(string)$nextFallbackId])) $nextFallbackId++;
            $id = (string)$nextFallbackId;
            $usedIds[$id] = true;
            $nextFallbackId++;
        }
        $options[] = [
            'id' => $id,
            'name' => $campus['name'],
            'disabled' => $markDisabled,
        ];
        $seenNames[$key] = true;
    }

    usort($options, static function (array $a, array $b): int {
        return strcasecmp($a['name'], $b['name']) ?: strcmp($a['id'], $b['id']);
    });
    return $options;
}
