<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$question = $props['question'] ?? null;
$number = $props['number'] ?? null;
$value = $props['value'] ?? null;
$disabled = $props['disabled'] ?? null;
$issue = $props['issue'] ?? null;
$otherValue = $props['otherValue'] ?? null;
$evidenceImages = is_array($props['evidenceImages'] ?? null) ? $props['evidenceImages'] : [];
$selected = (jtruth(is_array($value)) ? $value : []);
$hasOther = (jtruth(($value === 'Lainnya')) ? ($value === 'Lainnya') : (jtruth(is_array($value)) ? jmethod($value, 'includes', 'Lainnya') : null));
$qid = jstr(jget($question, 'id'));
$qtype = jstr(jget($question, 'type'));
extract(view_context('QuestionInput', get_defined_vars()), EXTR_OVERWRITE);

$imagesWidget = null;
if ($qtype === 'images') {
    $fieldImages = array_values(array_filter($evidenceImages, static fn($img) => (string)($img['fieldKey'] ?? '') === $qid));
    $noneChecked = is_string($value) && trim($value) === 'Tidak ada' && !$fieldImages;
    $legacyText = is_string($value) && trim($value) !== '' && trim($value) !== 'Tidak ada' ? trim($value) : '';
    $cards = [];
    foreach ($fieldImages as $img) {
        $src = !empty($img['url']) ? (string)$img['url'] : '/api.php?action=report-evidence&id='.rawurlencode((string)$img['id']).'&raw=1';
        $cards[] = tag('div', ['data-evidence-card' => (string)$img['id'], 'class' => 'overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm'], [
            tag('button', ['type' => 'button', 'data-evidence-preview' => $src, 'data-evidence-title' => (string)$img['name'], 'class' => 'block w-full overflow-hidden bg-slate-100', 'style' => 'height:120px'], [
                tag('img', ['src' => $src, 'alt' => (string)$img['name'], 'class' => 'h-full w-full object-cover']),
            ]),
            tag('div', ['class' => 'flex items-center justify-between gap-2 p-2'], [
                tag('span', ['class' => 'truncate text-[10px] font-semibold text-slate-600', 'title' => (string)$img['name']], [(string)$img['name']]),
                (!$disabled ? tag('button', ['type' => 'button', 'data-evidence-remove' => (string)$img['id'], 'class' => 'shrink-0 text-[10px] font-extrabold text-rose-600 hover:text-rose-700'], ['Hapus']) : null),
            ]),
        ]);
    }
    $imagesWidget = tag('div', [
        'data-evidence-uploader' => '1',
        'data-field-key' => $qid,
        'data-locked' => $disabled ? '1' : '0',
        'class' => 'rounded-xl border border-dashed border-slate-200 bg-slate-50 p-4',
    ], [
        (!$disabled ? tag('div', ['class' => 'flex flex-wrap items-center gap-3'], [
            tag('label', ['class' => 'inline-flex cursor-pointer items-center gap-2 rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-900'], [
                view('Icon', ['name' => 'upload', 'class' => 'h-4 w-4', 'children' => fragment([])]),
                'Pilih Gambar (PNG/JPG)',
                tag('input', ['type' => 'file', 'accept' => 'image/png, image/jpeg', 'multiple' => true, 'data-evidence-input' => '1', 'class' => 'sr-only'], []),
            ]),
            tag('span', ['class' => 'text-[10px] text-slate-500'], ['Bisa pilih banyak gambar sekaligus · PNG/JPG maks. 2 MiB per gambar']),
        ]) : null),
        tag('p', ['data-evidence-status' => '1', 'role' => 'status', 'aria-live' => 'polite', 'class' => 'mt-2 text-[10px] font-semibold text-slate-600'], []),
        tag('div', ['data-evidence-grid' => '1', 'class' => 'mt-3 grid gap-3 sm:grid-cols-2 sm:grid-cols-3'], $cards),
        tag('p', ['data-evidence-empty' => '1', 'hidden' => (bool)$cards, 'class' => 'mt-2 text-[10px] text-slate-400'], ['Belum ada gambar dokumentasi diunggah.']),
        ($legacyText !== '' ? tag('p', ['class' => 'mt-2 rounded-lg bg-white px-3 py-2 text-[10px] text-slate-600'], ['Catatan/tautan sebelumnya: ', $legacyText]) : null),
        tag('label', ['data-evidence-none-wrap' => '1', 'hidden' => (bool)$cards, 'class' => 'mt-3 inline-flex cursor-pointer items-center gap-2 text-[11px] font-semibold text-slate-600'], [
            tag('input', ['type' => 'checkbox', 'checked' => $noneChecked, 'disabled' => $disabled, 'data-evidence-none' => $qid, 'class' => 'h-4 w-4 accent-emerald-700'], []),
            'Tidak ada dokumentasi gambar untuk bagian ini',
        ]),
    ]);
}

return tag('fieldset', ['id' => ('question-' . $qid), 'class' => ('scroll-mt-28 rounded-xl p-4 transition ' . jstr((jtruth($issue) ? 'border border-rose-300 bg-rose-50/70' : 'border border-transparent')) . ''), 'disabled' => $disabled], [
    tag('legend', ['class' => 'flex gap-3 text-xs font-extrabold leading-5 text-slate-700'], [
        tag('span', ['class' => ('grid h-6 w-6 shrink-0 place-items-center rounded-lg text-[9px] ' . jstr((jtruth($issue) ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500')) . '')], [
            (jtruth($issue) ? view('Icon', ['name' => 'alert', 'class' => 'h-3.5 w-3.5', 'children' => fragment([])]) : $number),
        ]),
        tag('span', ['class' => 'pt-0.5'], [jget($question, 'label')]),
    ]),
    (jtruth(jget($question, 'hint')) ? tag('p', ['class' => 'ml-9 mt-1 text-[10px] leading-4 text-slate-400'], [jget($question, 'hint')]) : null),
    (jtruth($issue) ? tag('p', ['class' => 'ml-9 mt-2 text-[10px] font-extrabold text-rose-700'], ['Alasan: ', $issue]) : null),
    tag('div', ['class' => 'ml-9 mt-3'], [
        ($qtype === 'single' ? tag('div', ['class' => 'grid gap-2 sm:grid-cols-2'], [
            jmethod(jget($question, 'options'), 'map', jfn(get_defined_vars(), function($__scope, $option = null) {
                extract($__scope, EXTR_SKIP);
                return tag('label', ['class' => ('flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-[11px] font-semibold leading-4 transition ' . jstr((jtruth(($value === $option)) ? 'border-emerald-400 bg-emerald-50 text-emerald-900' : 'border-slate-200 text-slate-600 hover:border-emerald-200')) . ' ' . jstr((jtruth($disabled) ? 'cursor-not-allowed opacity-70' : '')) . '')], [
                    tag('input', ['type' => 'radio', 'checked' => ($value === $option), 'class' => 'mt-0.5 accent-emerald-700', 'data-question' => $qid, 'value' => $option, 'name' => $qid], []),
                    $option,
                ]);
            })),
        ]) : null),
        ($qtype === 'multi' ? tag('div', ['class' => 'grid gap-2 sm:grid-cols-2'], [
            jmethod(jget($question, 'options'), 'map', jfn(get_defined_vars(), function($__scope, $option = null) {
                extract($__scope, EXTR_SKIP);
                return tag('label', ['class' => ('flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-[11px] font-semibold leading-4 transition ' . jstr((jtruth(jmethod($selected, 'includes', $option)) ? 'border-emerald-400 bg-emerald-50 text-emerald-900' : 'border-slate-200 text-slate-600 hover:border-emerald-200')) . ' ' . jstr((jtruth($disabled) ? 'cursor-not-allowed opacity-70' : '')) . '')], [
                    tag('input', ['type' => 'checkbox', 'checked' => jmethod($selected, 'includes', $option), 'class' => 'mt-0.5 accent-emerald-700', 'data-question' => $qid, 'value' => $option, 'name' => $qid . '[]'], []),
                    $option,
                ]);
            })),
        ]) : null),
        ($qtype === 'textarea' ? tag('textarea', ['rows' => 4, 'class' => 'form-input resize-y', 'placeholder' => 'Tuliskan jawaban secara singkat dan jelas...', 'data-question' => $qid], [(jtruth((jtype($value) === 'string')) ? $value : '')]) : null),
        ($qtype === 'text' ? tag('input', ['value' => (jtruth((jtype($value) === 'string')) ? $value : ''), 'class' => 'form-input', 'placeholder' => 'Masukkan tautan atau keterangan...', 'data-question' => $qid], []) : null),
        $imagesWidget,
        tag('div', ['data-other' => $qid, 'hidden' => !$hasOther], [
            tag('label', ['class' => 'mt-3 block'], [
                tag('span', ['class' => 'mb-2 block text-[10px] font-bold text-slate-600'], ['Jelaskan pilihan lainnya']),
                tag('input', ['value' => $otherValue, 'class' => 'form-input', 'placeholder' => 'Tuliskan jawaban lainnya...', 'data-question' => $qid . '__other'], []),
            ]),
        ]),
    ]),
]);
