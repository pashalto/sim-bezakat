<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$activities = $props['activities'] ?? [];
$disabled = $props['disabled'] ?? false;
$evidenceImages = is_array($props['evidenceImages'] ?? null) ? $props['evidenceImages'] : [];

extract(view_context('ActivityEditor', get_defined_vars()), EXTR_OVERWRITE);
return tag('div', ['class' => 'rounded-2xl border border-dashed border-emerald-200 bg-emerald-50/40 p-4'], [
    tag('div', ['class' => 'flex items-center justify-between gap-4'], [
        tag('div', [], [
            tag('p', ['class' => 'text-xs font-extrabold text-emerald-900'], ['Daftar kegiatan']),
            tag('p', ['class' => 'mt-1 text-[10px] text-emerald-700/70'], ['Tambahkan lebih dari satu organisasi atau kepanitiaan bila diperlukan.']),
        ]),
        tag('button', ['disabled' => $disabled, 'data-action' => 'add-activity', 'class' => 'flex shrink-0 items-center gap-2 rounded-xl bg-emerald-800 px-3 py-2.5 text-[10px] font-extrabold text-white disabled:opacity-50'], [
            view('Icon', ['name' => 'plus', 'class' => 'h-3.5 w-3.5', 'children' => fragment([])]),
            'Tambah',
        ]),
    ]),
    (jtruth((jlen($activities) === 0))
        ? tag('p', ['class' => 'mt-5 rounded-xl bg-white p-4 text-center text-[10px] text-slate-400'], ['Belum ada kegiatan tambahan.'])
        : tag('div', ['class' => 'mt-5 space-y-4'], [
            jmethod($activities, 'map', jfn(get_defined_vars(), function($__scope, $activity = null, $index = null) {
                extract($__scope, EXTR_SKIP);
                $actId = jstr(jget($activity, 'id'));
                $fieldKey = 'activity:' . $actId;
                $actImgs = array_values(array_filter($evidenceImages, static fn($img) => (string)($img['fieldKey'] ?? '') === $fieldKey));
                $cards = [];
                foreach ($actImgs as $img) {
                    $src = !empty($img['url']) ? (string)$img['url'] : '/api.php?action=report-evidence&id='.rawurlencode((string)$img['id']).'&raw=1';
                    $cards[] = tag('div', ['data-evidence-card' => (string)$img['id'], 'class' => 'overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm'], [
                        tag('button', ['type' => 'button', 'data-evidence-preview' => $src, 'data-evidence-title' => (string)$img['name'], 'class' => 'block w-full overflow-hidden bg-slate-100', 'style' => 'height:96px'], [
                            tag('img', ['src' => $src, 'alt' => (string)$img['name'], 'class' => 'h-full w-full object-cover']),
                        ]),
                        tag('div', ['class' => 'flex items-center justify-between gap-2 p-2'], [
                            tag('span', ['class' => 'truncate text-[10px] font-semibold text-slate-600', 'title' => (string)$img['name']], [(string)$img['name']]),
                            (!$disabled ? tag('button', ['type' => 'button', 'data-evidence-remove' => (string)$img['id'], 'class' => 'shrink-0 text-[10px] font-extrabold text-rose-600'], ['Hapus']) : null),
                        ]),
                    ]);
                }
                return tag('div', ['data-activity-card' => $actId, 'class' => 'rounded-xl border border-emerald-100 bg-white p-4'], [
                    tag('div', ['class' => 'mb-4 flex items-center justify-between'], [
                        tag('p', ['class' => 'text-[11px] font-extrabold text-slate-700'], ['Kegiatan ', jadd($index, 1)]),
                        (!$disabled ? tag('button', ['data-action' => 'remove-activity', 'data-activity' => $actId, 'class' => 'text-[10px] font-bold text-rose-600'], ['Hapus']) : null),
                    ]),
                    tag('div', ['class' => 'grid gap-3 sm:grid-cols-2'], [
                        jmethod([['name', 'Nama organisasi/kegiatan'], ['type', 'Jenis atau bidang'], ['role', 'Jabatan/peran']], 'map', jfn(get_defined_vars(), function($__scope, $__arg0 = null) {
                            extract($__scope, EXTR_SKIP);
                            $key = $__arg0[0] ?? null;
                            $label = $__arg0[1] ?? null;
                            return tag('label', [], [
                                tag('span', ['class' => 'mb-1.5 block text-[9px] font-bold text-slate-500'], [$label]),
                                tag('input', ['disabled' => $disabled, 'value' => jstr(jget($activity, $key)), 'data-activity' => $actId, 'data-field' => $key, 'class' => 'form-input'], []),
                            ]);
                        })),
                        tag('div', ['class' => 'sm:col-span-2'], [
                            tag('span', ['class' => 'mb-1.5 block text-[9px] font-bold text-slate-500'], ['Bukti dokumentasi kegiatan (gambar PNG/JPG)']),
                            tag('div', ['data-evidence-uploader' => '1', 'data-field-key' => $fieldKey, 'data-locked' => $disabled ? '1' : '0', 'class' => 'rounded-xl border border-dashed border-slate-200 bg-slate-50 p-3'], [
                                (!$disabled ? tag('label', ['class' => 'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-[10px] font-extrabold text-emerald-800 hover:bg-emerald-50'], [
                                    view('Icon', ['name' => 'upload', 'class' => 'h-3.5 w-3.5', 'children' => fragment([])]),
                                    'Pilih Gambar (PNG/JPG)',
                                    tag('input', ['type' => 'file', 'accept' => 'image/png, image/jpeg', 'multiple' => true, 'data-evidence-input' => '1', 'class' => 'sr-only'], []),
                                ]) : null),
                                tag('p', ['data-evidence-status' => '1', 'role' => 'status', 'class' => 'mt-2 text-[10px] font-semibold text-slate-600'], []),
                                tag('div', ['data-evidence-grid' => '1', 'class' => 'mt-2 grid gap-2 sm:grid-cols-3'], $cards),
                                tag('p', ['data-evidence-empty' => '1', 'hidden' => (bool)$cards, 'class' => 'mt-1 text-[10px] text-slate-400'], ['Belum ada foto dokumentasi kegiatan.']),
                                (trim(jstr(jget($activity, 'evidence'))) !== '' ? tag('p', ['class' => 'mt-2 text-[10px] text-slate-500'], ['Catatan/tautan sebelumnya: ', jstr(jget($activity, 'evidence'))]) : null),
                            ]),
                        ]),
                        tag('label', ['class' => 'sm:col-span-2'], [
                            tag('span', ['class' => 'mb-1.5 block text-[9px] font-bold text-slate-500'], ['Deskripsi aktivitas']),
                            tag('textarea', ['disabled' => $disabled, 'rows' => 3, 'data-activity' => $actId, 'data-field' => 'description', 'class' => 'form-input resize-y'], [jget($activity, 'description')]),
                        ]),
                    ]),
                ]);
            })),
        ])
    ),
]);
