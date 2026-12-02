<?php
$dashboard = $props['dashboard'];
$period = coordinator_selected_period($dashboard);
$periodId = $dashboard['selectedPeriodId'];
$label = $period ? helper('periodLabel', $period['month'], $period['year']) : 'Periode belum tersedia';
$deadline = $period ? helper('formatDateTime', $period['deadline']) : null;
$financeFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($financeFilter, ['all', 'complete', 'incomplete', 'pending', 'revision'], true)) $financeFilter = 'all';
$query = trim((string)($_GET['q'] ?? ''));
$summary = coordinator_finance_summary($dashboard);
$isPreview = !empty($GLOBALS['preview']);

$rows = [];
foreach ($dashboard['awardees'] as $row) {
    $current = coordinator_finance_doc($row, 'current');
    $next = coordinator_finance_doc($row, 'next');
    $isComplete = $current && $next;
    $statuses = array_filter([$current['status'] ?? null, $next['status'] ?? null]);
    $hasRevision = in_array('revision', $statuses, true) || in_array('rejected', $statuses, true);
    $hasPending = !$hasRevision && (in_array('submitted', $statuses, true) || in_array('review', $statuses, true));
    $matchStatus = match ($financeFilter) {
        'complete' => $isComplete,
        'incomplete' => !$isComplete,
        'pending' => $hasPending,
        'revision' => $hasRevision,
        default => true,
    };
    if (!$matchStatus) continue;
    if (!coordinator_matches_query($row, $query)) continue;
    $rows[] = $row;
}
$bucketOrder = ['pending' => 0, 'revision' => 1, 'incomplete' => 2, 'complete' => 3];
usort($rows, static fn($a, $b) => [
    $bucketOrder[coordinator_finance_bucket($a)],
    $a['fullName'],
    $a['ownerId'],
] <=> [
    $bucketOrder[coordinator_finance_bucket($b)],
    $b['fullName'],
    $b['ownerId'],
]);
ob_start(); ?>
<?=view('PageHeading', [
    'eyebrow' => 'Pemantauan Keuangan',
    'title' => 'Keuangan Awardee',
    'description' => 'Pantau kelengkapan berkas LPJ periode berjalan dan rencana keuangan bulan berikutnya untuk setiap Awardee binaan.',
])?>
<form method="get" data-monitoring-filter class="mb-5 flex flex-wrap items-center gap-3">
    <input type="hidden" name="page" value="finance-monitoring">
    <?php if ($isPreview): ?>
    <input type="hidden" name="preview" value="1">
    <input type="hidden" name="role" value="<?=h((string)($_GET['role'] ?? 'coordinator'))?>">
    <?php endif ?>
    <label class="text-xs font-bold text-slate-700" for="monitoring-period">Periode monitoring</label>
    <select id="monitoring-period" name="monitoringPeriod" class="form-input" style="width:auto;max-width:100%" <?=$period ? '' : 'disabled'?>>
    <?php foreach ($dashboard['periods'] as $item): ?>
        <option value="<?=h($item['id'])?>" <?=$item['id'] === $periodId ? 'selected' : ''?>><?=h(helper('periodLabel', $item['month'], $item['year']))?><?=$item['id'] === $dashboard['activePeriodId'] ? ' · Aktif' : ''?></option>
    <?php endforeach ?>
    <?php if (!$period): ?><option>Belum ada periode monitoring</option><?php endif ?>
    </select>
    <select name="status" aria-label="Filter status dokumen keuangan" class="form-input" style="width:auto;max-width:100%">
        <option value="all" <?=$financeFilter === 'all' ? 'selected' : ''?>>Semua Status</option>
        <option value="pending" <?=$financeFilter === 'pending' ? 'selected' : ''?>>Menunggu Pemeriksaan</option>
        <option value="revision" <?=$financeFilter === 'revision' ? 'selected' : ''?>>Perlu Revisi</option>
        <option value="incomplete" <?=$financeFilter === 'incomplete' ? 'selected' : ''?>>Belum Lengkap</option>
        <option value="complete" <?=$financeFilter === 'complete' ? 'selected' : ''?>>Dokumen Lengkap</option>
    </select>
    <input type="search" name="q" value="<?=h($query)?>" placeholder="Cari nama, ID beasiswa, kampus..." aria-label="Cari awardee keuangan" class="form-input" style="width:220px;max-width:100%">
    <button class="rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-900">Tampilkan</button>
    <span role="status" data-monitoring-loading class="text-xs text-slate-500"></span>
</form>
<p class="mb-5 text-xs text-slate-500"><?=h($label)?><?=$deadline ? ' · Tenggat '.$deadline.' WIB' : ''?></p>
<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
<?php foreach ([
    ['check', 'Dokumen Lengkap', $period ? $summary['complete'] : '—', 'LPJ berjalan & rencana berikutnya sudah diunggah', 'emerald'],
    ['clock', 'Menunggu Pemeriksaan', $period ? $summary['pending'] : '—', 'Dokumen keuangan menunggu tinjauan koordinator', 'amber'],
    ['alert', 'Perlu Revisi', $period ? $summary['revision'] : '—', 'Ada dokumen keuangan perlu diperbaiki/ditolak', 'rose'],
    ['wallet', 'Belum Lengkap', $period ? $summary['incomplete'] : '—', 'Salah satu atau kedua berkas belum diunggah', 'rose'],
] as [$icon, $title, $value, $note, $tone]) echo view('DashboardStat', [
    'icon' => $icon,
    'label' => $title,
    'value' => $value,
    'note' => $note,
    'tone' => $tone,
]); ?>
</div>
<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-5">
        <div>
            <h2 class="text-sm font-extrabold text-slate-800">Daftar Dokumen Keuangan Awardee</h2>
            <p class="mt-1 text-[10px] text-slate-400">Unduh berkas PDF/Excel secara langsung atau buka halaman pemeriksaan lengkap.</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-[9px] font-extrabold text-emerald-700"><?=h(count($rows))?> awardee</span>
    </div>
    <p class="px-5 pt-3 text-[10px] text-slate-500 sm:hidden">Geser tabel ke samping untuk melihat seluruh kolom.</p>
    <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" style="min-width:860px">
        <thead class="bg-slate-50 text-slate-500">
            <tr>
                <th class="px-5 py-3 font-bold">Awardee & ID Beasiswa</th>
                <th class="px-5 py-3 font-bold">LPJ Periode Berjalan</th>
                <th class="px-5 py-3 font-bold">Rencana Bulan Berikutnya</th>
                <th class="px-5 py-3 font-bold">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($rows as $row):
            $current = coordinator_finance_doc($row, 'current');
            $next = coordinator_finance_doc($row, 'next');
            $detailUrl = coordinator_detail_url($row, $periodId, 'finance-monitoring');
        ?>
            <tr>
                <td class="px-5 py-4">
                    <div class="flex items-center gap-3">
                        <?=view('Avatar', ['name' => $row['fullName'], 'photoUrl' => awardee_photo_url($row), 'size' => 'small'])?>
                        <div>
                            <p class="font-extrabold text-slate-800"><?=h($row['fullName'])?></p>
                            <p class="mt-1 text-[10px] text-slate-500"><?=h($row['registrationNumber'])?> · <?=h($row['university'])?></p>
                        </div>
                    </div>
                </td>
                <?php foreach ([$current, $next] as $doc): ?>
                <td class="px-5 py-4">
                    <?php if ($doc): ?>
                        <div class="flex flex-wrap items-center gap-2">
                            <?=view('StatusPill', ['status' => $doc['status']])?>
                            <?php if (!empty($doc['version'])): ?>
                                <span class="text-[10px] font-semibold text-slate-400">v<?=h($doc['version'])?></span>
                            <?php endif ?>
                        </div>
                        <p class="mt-1 max-w-xs truncate text-[10px] text-slate-600" title="<?=h($doc['name'])?>"><?=h($doc['name'])?></p>
                        <?php if (!empty($doc['id'])): ?>
                            <button type="button" data-finance-download="<?=h($doc['id'])?>" <?=$isPreview ? 'disabled' : ''?> class="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-[10px] font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                <?=view('Icon', ['name' => 'download', 'class' => 'h-3.5 w-3.5'])?>
                                <span>Unduh</span>
                            </button>
                        <?php endif ?>
                    <?php else: ?>
                        <span class="text-[10px] text-slate-400">Belum diunggah</span>
                    <?php endif ?>
                </td>
                <?php endforeach ?>
                <td class="px-5 py-4">
                    <a href="<?=h($detailUrl)?>" class="inline-flex whitespace-nowrap rounded-xl border border-emerald-200 px-3.5 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-50">Periksa Dokumen</a>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?>
            <tr><td colspan="4" class="p-8 text-center text-slate-500">Tidak ada data dokumen keuangan yang sesuai dengan filter.</td></tr>
        <?php endif ?>
        </tbody>
    </table>
    </div>
</section>
<?php return new Html(ob_get_clean());
