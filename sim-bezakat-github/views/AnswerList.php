<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$period = $props['period'] ?? null;
$section = $props['section'] ?? null;
$evidenceImages = is_array(jget($period, 'evidenceImages')) ? jget($period, 'evidenceImages') : [];
$activities = is_array(jget($period, 'activities')) ? jget($period, 'activities') : [];
$renderGallery = static function(array $imgs): ?Html {
    if (!$imgs) return null;
    $items = [];
    foreach ($imgs as $img) {
        $src = !empty($img['url']) ? (string)$img['url'] : '/api.php?action=report-evidence&id='.rawurlencode((string)$img['id']).'&raw=1';
        $items[] = tag('button', [
            'type' => 'button',
            'data-evidence-preview' => $src,
            'data-evidence-title' => (string)($img['name'] ?? 'Dokumentasi'),
            'class' => 'overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-sm hover:border-emerald-400',
        ], [
            tag('div', ['class' => 'w-full overflow-hidden bg-slate-100', 'style' => 'height:110px'], [
                tag('img', ['src' => $src, 'alt' => (string)($img['name'] ?? 'Dokumentasi'), 'class' => 'h-full w-full object-cover']),
            ]),
            tag('p', ['class' => 'truncate px-2.5 py-1.5 text-[10px] font-semibold text-slate-600', 'title' => (string)($img['name'] ?? '')], [(string)($img['name'] ?? 'Gambar')]),
        ]);
    }
    return tag('div', ['class' => 'mt-2 grid gap-2 sm:grid-cols-2 sm:grid-cols-3'], $items);
};

extract(view_context('AnswerList', get_defined_vars()), EXTR_OVERWRITE);
$items = jmethod(jget($section, 'questions'), 'map', jfn(get_defined_vars(), function($__scope, $question = null) {
    extract($__scope, EXTR_SKIP);
    $qid = jstr(jget($question, 'id'));
    $value = jget(jget($period, 'answers'), $qid);
    $issue = jmethod(jget(jget(jget($period, 'sectionReviews'), jget($section, 'key')), 'issues'), 'find', jfn(get_defined_vars(), function($__scope, $item = null) {
        extract($__scope, EXTR_SKIP);
        return (jget($item, 'questionId') === jget($question, 'id'));
    }));
    $body = [];
    if (jget($question, 'type') === 'images') {
        $fieldImgs = array_values(array_filter($evidenceImages, static fn($img) => (string)($img['fieldKey'] ?? '') === $qid));
        $gallery = $renderGallery($fieldImgs);
        if ($gallery) {
            $body[] = tag('p', ['class' => 'text-[10px] font-bold text-emerald-700'], [count($fieldImgs).' gambar dokumentasi (klik gambar untuk memperbesar)']);
            $body[] = $gallery;
        }
        $textVal = is_string($value) ? trim($value) : '';
        if ($textVal !== '') {
            $body[] = tag('p', ['class' => ($gallery ? 'mt-2 text-[10px] text-slate-500' : '')], [$textVal]);
        } elseif (!$gallery) {
            $body[] = 'Belum ada gambar dokumentasi';
        }
    } else {
        $body[] = helper('formatAnswer', $value);
        $otherVal = jget(jget($period, 'answers'), $qid.'__other');
        if (is_string($otherVal) && trim($otherVal) !== '') {
            $body[] = tag('p', ['class' => 'mt-1 text-[10px] text-slate-500'], ['Lainnya: ', trim($otherVal)]);
        }
    }
    return tag('div', ['class' => ('rounded-lg p-3 ' . jstr((jtruth($issue) ? 'border border-rose-200 bg-rose-50' : 'bg-slate-50')) . '')], [
        tag('dt', ['class' => 'text-[9px] font-bold leading-4 text-slate-400'], [jget($question, 'label')]),
        tag('dd', ['class' => 'mt-1 text-[11px] font-semibold leading-5 text-slate-700'], $body),
        (jtruth($issue) ? tag('p', ['class' => 'mt-2 text-[9px] font-extrabold text-rose-700'], [jget($issue, 'reason')]) : null),
    ]);
}));

if (jget($section, 'key') === 'organisasi' && $activities) {
    $actCards = [];
    foreach ($activities as $idx => $act) {
        $actId = (string)($act['id'] ?? '');
        $actImgs = array_values(array_filter($evidenceImages, static fn($img) => (string)($img['fieldKey'] ?? '') === 'activity:'.$actId));
        $actCards[] = tag('div', ['class' => 'rounded-lg border border-slate-200 bg-white p-3'], [
            tag('p', ['class' => 'text-[11px] font-extrabold text-slate-800'], ['Kegiatan '.($idx + 1).': '.((string)($act['name'] ?? '') ?: '—')]),
            tag('p', ['class' => 'mt-1 text-[10px] text-slate-500'], [trim(((string)($act['type'] ?? '') ?: '—').' · '.((string)($act['role'] ?? '') ?: '—'))]),
            (!empty($act['description']) ? tag('p', ['class' => 'mt-1.5 text-[11px] text-slate-700'], [(string)$act['description']]) : null),
            (!empty($act['evidence']) ? tag('p', ['class' => 'mt-1 text-[10px] text-slate-500'], ['Tautan/catatan: ', (string)$act['evidence']]) : null),
            $renderGallery($actImgs),
        ]);
    }
    $items[] = tag('div', ['class' => 'rounded-lg bg-slate-50 p-3'], [
        tag('dt', ['class' => 'text-[9px] font-bold leading-4 text-slate-400'], ['Daftar kegiatan tambahan ('.count($activities).')']),
        tag('dd', ['class' => 'mt-2 space-y-2'], $actCards),
    ]);
}

return tag('dl', ['class' => 'space-y-4'], $items);
