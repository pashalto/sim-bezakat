<?php
// Imported original markup; native PHP rendering. Edit this view freely.
$period = $props['period'] ?? null;
$section = $props['section'] ?? null;
$confirmed = $props['confirmed'] ?? false;
$locked = $props['locked'] ?? false;
$readOnly = array_key_exists('readOnly', $props) ? (bool)$props['readOnly'] : (bool)$locked;
$question = jget(jget($section, 'questions'), 0);
$reportStatus = (string)jget($period, 'reportStatus');
$submittedAt = jget($period, 'submittedAt');
$financeDocs = (array)(jget($period, 'financeDocuments') ?? []);
$hasCurrentFinance = false;
foreach ($financeDocs as $doc) {
    if (($doc['category'] ?? '') === 'current') { $hasCurrentFinance = true; break; }
}
extract(view_context('SummaryStep', get_defined_vars()), EXTR_OVERWRITE);
$statusBanner = null;
if (in_array($reportStatus, ['submitted', 'approved', 'rejected'], true)) {
    $statusText = match ($reportStatus) {
        'approved' => 'Laporan bulanan ini telah disetujui.',
        'rejected' => 'Laporan bulanan ini ditolak.',
        default => 'Laporan bulanan telah diajukan dan sedang menunggu pemeriksaan koordinator.',
    };
    $statusBanner = tag('div', ['class' => 'mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs font-semibold text-emerald-900'], [
        tag('p', ['class' => 'font-extrabold'], [$statusText]),
        ($submittedAt ? tag('p', ['class' => 'mt-1 text-[10px] text-emerald-700'], ['Waktu pengumpulan: ', helper('formatDateTime', $submittedAt), ' WIB']) : null),
    ]);
}
$financeChecklistRow = tag('div', ['class' => 'flex items-center justify-between gap-2 rounded-xl bg-white px-3 py-2.5 sm:col-span-2'], [
    tag('span', ['class' => 'text-[10px] font-semibold text-slate-600'], ['Dokumen Keuangan Periode Berjalan (LPJ)']),
    tag('span', ['data-summary-finance' => 'current', 'class' => 'flex items-center gap-2 text-[9px] font-extrabold ' . ($hasCurrentFinance ? 'text-emerald-700' : 'text-amber-700')], [
        view('Icon', ['name' => ($hasCurrentFinance ? 'check' : 'clock'), 'class' => 'h-3.5 w-3.5', 'children' => fragment([])]),
        ($hasCurrentFinance ? 'Sudah diunggah' : 'Belum diunggah'),
        (!$hasCurrentFinance && !$readOnly ? tag('button', ['type' => 'button', 'data-nav' => 'finance', 'data-period' => jget($period, 'id'), 'class' => 'rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[9px] font-extrabold text-amber-800 hover:bg-amber-100'], ['Unggah LPJ']) : null),
    ]),
]);
$revisionBox = ($reportStatus === 'revision' && !$readOnly) ? tag('div', ['class' => 'mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4'], [
    tag('label', ['class' => 'block text-xs font-extrabold text-rose-900', 'for' => 'revision-note-input'], ['Catatan perbaikan untuk koordinator (wajib diisi saat mengirim ulang)']),
    tag('textarea', [
        'id' => 'revision-note-input',
        'data-revision-note' => '1',
        'rows' => 3,
        'maxlength' => 2000,
        'placeholder' => 'Jelaskan ringkas perbaikan yang telah dilakukan pada laporan atau dokumen keuangan...',
        'class' => 'form-input mt-2 resize-y bg-white',
    ], []),
]) : null;
return tag('div', [], [
    $statusBanner,
    view('QuestionInput', ['question' => $question,'number' => 1,'value' => jget(jget($period, 'answers'), jget($question, 'id')),'disabled' => $locked,'otherValue' => '','children' => fragment([])]),
    tag('div', ['class' => 'mt-7 rounded-2xl border border-slate-200 bg-slate-50 p-5'], [
        tag('p', ['class' => 'text-xs font-extrabold text-slate-800'], ['Pemeriksaan kelengkapan']),
        tag('div', ['class' => 'mt-4 grid gap-2 sm:grid-cols-2'], [
            jmethod(jmethod($GLOBALS['reportSections'], 'slice', 0, (-1)), 'map', jfn(get_defined_vars(), function($__scope, $item = null) {
                extract($__scope, EXTR_SKIP);
                $count = helper('answeredInSection', $period, $item);
                $total = jlen(jget($item, 'questions'));
                $complete = $total > 0 && $count >= $total;
                return tag('div', ['class' => 'flex items-center justify-between rounded-xl bg-white px-3 py-2.5'], [
                    tag('span', ['class' => 'text-[10px] font-semibold text-slate-600'], [jget($item, 'label')]),
                    tag('span', ['data-summary-section' => jget($item, 'key'), 'class' => 'flex items-center gap-1 text-[9px] font-extrabold ' . ($complete ? 'text-emerald-700' : 'text-amber-700')], [
                        view('Icon', ['name' => ($complete ? 'check' : 'clock'), 'class' => 'h-3.5 w-3.5', 'children' => fragment([])]),
                        ($complete ? 'Lengkap ('.$count.'/'.$total.')' : ($count.'/'.$total.' terisi')),
                    ]),
                ]);
            })),
            $financeChecklistRow,
        ]),
    ]),
    $revisionBox,
    tag('label', ['class' => 'mt-5 flex cursor-pointer items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs font-semibold leading-5 text-emerald-900'], [
        tag('input', ['type' => 'checkbox','checked' => ($confirmed || in_array($reportStatus, ['submitted', 'approved'], true)),'disabled' => $readOnly,'data-confirm-submit' => '1','class' => 'mt-0.5 h-4 w-4 accent-emerald-700'], []),
        'Saya menyatakan data yang diisi sesuai dengan kondisi dan kegiatan yang sebenarnya.',
    ]),
]);
