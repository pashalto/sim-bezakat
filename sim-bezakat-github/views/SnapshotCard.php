<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$profile = $props['profile'] ?? null;
$current = $props['current'] ?? false;
$gpaVal = trim(jstr(jget($profile, 'gpaValue')));
$gpaType = trim(jstr(jget($profile, 'gpaType'))) ?: 'IPK terverifikasi';
$gpaSem = trim(jstr(jget($profile, 'gpaSemester')));
$gpaDisplay = $gpaVal !== ''
    ? ($gpaType . ' ' . $gpaVal . ($gpaSem !== '' ? ' · ' . $gpaSem : ''))
    : 'Belum terverifikasi';

extract(view_context('SnapshotCard', get_defined_vars()), EXTR_OVERWRITE);
return tag('section', ['class' => 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm'], [
    tag('div', ['class' => 'flex items-center gap-3'], [
        view('Avatar', ['name' => jget($profile, 'fullName'), 'photoUrl' => jget($profile, 'photoUrl'), 'children' => fragment([])]),
        tag('div', [], [
            tag('h2', ['class' => 'text-xs font-extrabold'], [(jtruth($current) ? 'Profil awardee' : 'Profil saat pengiriman')]),
            tag('p', ['class' => 'mt-1 text-[9px] text-slate-400'], [(jtruth($current) ? 'Data saat ini' : 'Snapshot periode')]),
        ]),
    ]),
    tag('dl', ['class' => 'mt-5 space-y-3'], [
        jmethod([
            ['Nama', jget($profile, 'fullName')],
            ['Perguruan tinggi', jget($profile, 'university')],
            ['Program studi', jget($profile, 'studyProgram')],
            ['NIM', jget($profile, 'studentNumber')],
            ['Registrasi', jget($profile, 'registrationNumber')],
            ['Indeks prestasi', $gpaDisplay],
        ], 'map', jfn(get_defined_vars(), function($__scope, $__arg0 = null) {
            extract($__scope, EXTR_SKIP);
            $label = $__arg0[0] ?? null;
            $value = $__arg0[1] ?? null;
            return tag('div', ['class' => 'border-t border-slate-100 pt-3'], [
                tag('dt', ['class' => 'text-[8px] font-bold uppercase tracking-wide text-slate-400'], [$label]),
                tag('dd', ['class' => 'mt-1 text-[10px] font-semibold leading-4 text-slate-700'], [(jtruth($value) ? $value : '—')]),
            ]);
        })),
    ]),
]);
