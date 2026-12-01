<?php
declare(strict_types=1);
$profile = $props['profile'] ?? [];
$preview = $GLOBALS['preview'] ?? false;
$editable = !$preview;
$field = static function(string $key, string $label, int $max = 150, bool $required = false, string $type = 'text') use ($profile): Html {
    return view('ProfileField', ['name'=>$key, 'label'=>$label, 'value'=>$profile[$key] ?? '',
        'maxlength'=>$max, 'required'=>$required, 'type'=>$type]);
};
$select = static function(string $name, string $label, array $options, string $value): Html {
    return tag('label', [], [tag('span', ['class'=>'mb-2 block text-[11px] font-bold text-slate-700'], [$label.' *']),
        tag('select', ['name'=>$name, 'required'=>true, 'value'=>$value, 'class'=>'form-input'],
            array_map(static fn($option)=>tag('option', ['value'=>$option['id'], 'disabled'=>!empty($option['disabled'])], [$option['name']]), $options))]);
};
$campuses = profile_university_options($profile, $preview);
$universitiesPendingMigration = profile_universities_pending_migration($profile, $preview);
$personal = [
    $field('fullName','Nama lengkap',150,true), $field('birthPlace','Tempat lahir'),
    $field('birthDate','Tanggal lahir',10,true,'date'),
    $select('gender','Jenis kelamin', [['id'=>'L','name'=>'Laki-laki'],['id'=>'P','name'=>'Perempuan']], $profile['gender'] ?? ''),
    $field('phone','Nomor telepon',40,true,'tel'),
    $field('identityAddress','Alamat sesuai KTP',2000,false,'textarea'),
    $field('domicileType','Jenis domisili',100), $field('domicileAddress','Alamat domisili',2000,true,'textarea'),
    $field('guardianName','Nama orang tua/wali',150,true), $field('guardianContact','Kontak orang tua/wali',40,true,'tel'),
    $field('instagram','Instagram',240), $field('tiktok','TikTok',240),
    $field('facebook','Facebook',240), $field('twitter','X / Twitter',240),
];
$academic = [
    $select('universityId','Perguruan tinggi', $campuses, $profile['universityId'] ?? ''),
    $field('studyProgram','Program studi',150,true), $field('studentNumber','NIM',100,true),
    $field('studyLevel','Jenjang studi',50,true),
];
foreach (['sponsor'=>'Dewan penyantun','registrationNumber'=>'ID beasiswa','gpaValue'=>'Indeks prestasi terakhir',
    'gpaType'=>'Jenis indeks','gpaSemester'=>'Semester acuan'] as $key=>$label) {
    $academic[] = view('ProfileField', ['label'=>$label,'value'=>$profile[$key] ?? '', 'readonly'=>true]);
}
$card = tag('aside', ['class'=>'rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm'], [
    tag('div', ['data-own-avatar'=>'Foto profil '.($profile['fullName'] ?? ''),
        'class'=>'relative mx-auto h-28 w-28 overflow-hidden rounded-3xl border-4 border-white bg-gradient-to-br from-emerald-100 to-amber-50 shadow-lg'], [
        !empty($profile['photoUrl']) ? tag('img', ['src'=>$profile['photoUrl'],'alt'=>'Foto profil','class'=>'h-full w-full object-cover']) :
            tag('span', ['class'=>'grid h-full w-full place-items-center text-2xl font-extrabold text-emerald-800'], [helper('initials', $profile['fullName'] ?? '')]),
    ]),
    tag('h2', ['class'=>'mt-5 text-lg font-extrabold'], [$profile['fullName'] ?? '']),
    tag('p', ['class'=>'mt-1 text-xs font-bold text-emerald-800'], [$profile['studyProgram'] ?? '']),
    tag('p', ['class'=>'mt-1 text-[10px] leading-4 text-slate-500'], [$profile['university'] ?? '']),
    tag('p', ['class'=>'mt-3 text-[10px] font-semibold text-slate-400'], [$profile['registrationNumber'] ?? '']),
    tag('label', ['class'=>'mt-5 inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-4 py-2.5 text-[10px] font-extrabold text-slate-600'], [
        view('Icon', ['name'=>'upload','class'=>'h-4 w-4']), 'Ubah Foto',
        tag('input', ['type'=>'file','accept'=>'image/jpeg,image/png,image/webp','data-photo-input'=>true,
            'aria-describedby'=>'photo-limit','disabled'=>$preview,'class'=>'sr-only']),
    ]),
    tag('p', ['id'=>'photo-limit','class'=>'mt-2 text-[10px] text-slate-500'], ['JPEG, PNG, atau WebP · Maksimal 2 MiB']),
    tag('p', ['role'=>'status','data-photo-status'=>true,'class'=>'text-xs text-slate-700']),
    tag('p', ['data-photo-name'=>true,'class'=>'mt-2 truncate text-[9px] text-slate-400'], [($profile['photoName'] ?? '') ?: 'Belum ada foto']),
]);
return tag('div', ['class'=>'min-w-0'], [
    view('PageHeading', ['eyebrow'=>'Data Awardee','title'=>'Profil','description'=>'Perbarui data diri, kontak wali, dan data kemahasiswaan.']),
    tag('div', ['class'=>'mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-[11px] leading-5 text-emerald-900'], [
        tag('p', ['class'=>'font-extrabold'], ['Simpan perubahan setelah mengedit profil.']),
        tag('p', [], ['Perubahan berlaku untuk laporan berikutnya. Kolom bertanda * wajib diisi.']),
    ]),
    tag('div', ['class'=>'mb-6 grid gap-6 xl:grid-cols-[.72fr_1.7fr]'], [$card,
        view('GpaChart', ['scholarshipStatus'=>$profile['scholarshipStatus'] ?? null,'history'=>$profile['gpaHistory'] ?? []]),
    ]),
    tag('form', ['data-profile-form'=>true,'class'=>'space-y-6','method'=>'post','action'=>'?page=profile'], [
        tag('input', ['type'=>'hidden','name'=>'profileVersion','value'=>$profile['profileVersion'] ?? '0']),
        tag('fieldset', ['disabled'=>!$editable,'class'=>'min-w-0 space-y-6'], [
            view('FormCard', ['title'=>'Identitas Diri','icon'=>'user','editable'=>true,
                'children'=>tag('div', ['class'=>'grid gap-5 sm:grid-cols-2'], $personal)]),
            view('FormCard', ['title'=>'Data Kemahasiswaan','icon'=>'book','editable'=>true,
                'children'=>fragment([tag('div', ['class'=>'grid gap-5 sm:grid-cols-2'], $academic),
                    tag('div', ['class'=>'mt-5'], [tag('p', ['class'=>'mb-3 text-[11px] font-bold text-slate-700'], ['Riwayat IPK Semester 1–8']),
                        tag('div', ['class'=>'grid grid-cols-2 gap-3 sm:grid-cols-4'], array_map(
                            static fn($value,$index)=>view('ProfileField', ['label'=>'Semester '.($index+1),
                                'value'=>$value ?? '', 'readonly'=>true]),
                            array_values($profile['gpaHistory'] ?? []), array_keys(array_values($profile['gpaHistory'] ?? []))
                        )),
                    ]),
                    tag('p', ['class'=>'mt-4 text-[11px] text-slate-500'], [
                        $universitiesPendingMigration
                            ? 'Daftar 20 perguruan tinggi akan aktif untuk disimpan setelah migrasi database 015 diterapkan. Nilai akademik diperbarui melalui verifikasi transkrip.'
                            : 'Perguruan tinggi dipilih dari daftar yang tersedia. Nilai akademik diperbarui melalui verifikasi transkrip.',
                    ])])]),
        ]),
        tag('p', ['data-profile-status'=>true,'role'=>'status','aria-live'=>'polite','class'=>'text-sm text-emerald-800'],
            [($_GET['saved'] ?? '') === '1' ? 'Profil berhasil disimpan.' : ($preview ? 'Masuk menggunakan akun awardee untuk mengedit profil.' : '')]),
        tag('div', ['class'=>'flex justify-end'], [tag('button', ['type'=>'submit','disabled'=>!$editable,
            'class'=>'flex items-center gap-2 rounded-xl bg-emerald-800 px-5 py-3 text-xs font-extrabold text-white shadow-lg shadow-emerald-200 hover:bg-emerald-900'], [
            view('Icon', ['name'=>'save','class'=>'h-4 w-4']), 'Simpan Perubahan',
        ])]),
    ]),
]);
