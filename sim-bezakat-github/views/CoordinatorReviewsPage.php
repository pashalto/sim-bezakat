<?php
$dashboard = $props['dashboard'];
$period = coordinator_selected_period($dashboard);
$periodId = $dashboard['selectedPeriodId'];
$label = $period ? helper('periodLabel', $period['month'], $period['year']) : 'Periode belum tersedia';
$deadline = $period ? helper('formatDateTime', $period['deadline']) : null;
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'pending', 'revision', 'not_submitted', 'done'], true)) $statusFilter = 'all';
$query = trim((string)($_GET['q'] ?? ''));
$counts = coordinator_review_summary($dashboard);
$rows = coordinator_review_queue($dashboard, $statusFilter, $query);
$isPreview = !empty($GLOBALS['preview']);
ob_start(); ?>
<?=view('PageHeading', [
    'eyebrow' => 'Pemeriksaan Koordinator',
    'title' => 'Pemeriksaan Laporan Bulanan',
    'description' => 'Antrean prioritas laporan bulanan Awardee binaan yang menunggu pemeriksaan, perlu revisi, atau belum dikirim.',
])?>
<form method="get" data-monitoring-filter class="mb-5 flex flex-wrap items-center gap-3">
    <input type="hidden" name="page" value="reviews">
    <?php if ($isPreview): ?>
    <input type="hidden" name="preview" value="1">
    <input type="hidden" name="role" value="<?=h((string)($_GET['role'] ?? 'coordinator'))?>">
    <?php endif ?>
    <input type="hidden" name="status" value="<?=h($statusFilter)?>">
    <label class="text-xs font-bold text-slate-700" for="monitoring-period">Periode monitoring</label>
    <select id="monitoring-period" name="monitoringPeriod" class="form-input" style="width:auto;max-width:100%" <?=$period ? '' : 'disabled'?>>
    <?php foreach ($dashboard['periods'] as $item): ?>
        <option value="<?=h($item['id'])?>" <?=$item['id'] === $periodId ? 'selected' : ''?>><?=h(helper('periodLabel', $item['month'], $item['year']))?><?=$item['id'] === $dashboard['activePeriodId'] ? ' · Aktif' : ''?></option>
    <?php endforeach ?>
    <?php if (!$period): ?><option>Belum ada periode monitoring</option><?php endif ?>
    </select>
    <input type="search" name="q" value="<?=h($query)?>" placeholder="Cari nama, ID beasiswa, kampus..." aria-label="Cari awardee" class="form-input" style="width:240px;max-width:100%">
    <button class="rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-900">Tampilkan</button>
    <span role="status" data-monitoring-loading class="text-xs text-slate-500"></span>
</form>
<p class="mb-5 text-xs text-slate-500"><?=h($label)?><?=$deadline ? ' · Tenggat '.$deadline.' WIB' : ''?></p>
<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
<?php foreach ([
    ['pending', 'clock', 'Menunggu Pemeriksaan', 'Prioritas utama untuk segera diperiksa', 'amber'],
    ['revision', 'alert', 'Perlu Revisi', 'Menunggu perbaikan ulang dari Awardee', 'rose'],
    ['not_submitted', 'file', 'Belum Mengirim', 'Belum mengisi atau masih berupa draf', 'rose'],
    ['done', 'check', 'Sudah Diperiksa', 'Disetujui, ditolak, atau lanjut ke LAZ/Kemenag', 'emerald'],
] as [$key, $icon, $title, $note, $tone]) echo view('DashboardStat', [
    'icon' => $icon,
    'label' => $title,
    'value' => $period ? $counts[$key] : '—',
    'note' => $note,
    'tone' => $tone,
]); ?>
</div>
<div class="mb-5 flex flex-wrap gap-2">
<?php foreach ([
    'all' => 'Semua',
    'pending' => 'Menunggu Pemeriksaan',
    'revision' => 'Perlu Revisi',
    'not_submitted' => 'Belum Mengirim',
    'done' => 'Sudah Diperiksa',
] as $key => $tabLabel):
    $activeTab = $statusFilter === $key;
    $tabUrl = coordinator_query_base(['page' => 'reviews', 'monitoringPeriod' => $periodId, 'status' => $key, 'q' => $query]);
?>
    <a href="<?=h($tabUrl)?>" class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-extrabold transition <?=$activeTab ? 'bg-emerald-800 text-white shadow-sm' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'?>">
        <span><?=h($tabLabel)?></span>
        <span class="rounded-full px-2 py-1 text-[9px] <?=$activeTab ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'?>"><?=h($counts[$key])?></span>
    </a>
<?php endforeach ?>
</div>
<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-5">
        <div>
            <h2 class="text-sm font-extrabold text-slate-800">Daftar Antrean Pemeriksaan</h2>
            <p class="mt-1 text-[10px] text-slate-400">Diurutkan otomatis: menunggu pemeriksaan, perlu revisi, belum mengirim, lalu selesai diperiksa.</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-[9px] font-extrabold text-emerald-700"><?=h(count($rows))?> awardee</span>
    </div>
    <p class="px-5 pt-3 text-[10px] text-slate-500 sm:hidden">Geser tabel ke samping untuk melihat seluruh kolom.</p>
    <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" style="min-width:780px">
        <thead class="bg-slate-50 text-slate-500">
            <tr>
                <th class="px-5 py-3 font-bold">Awardee & ID Beasiswa</th>
                <th class="px-5 py-3 font-bold">Kampus</th>
                <th class="px-5 py-3 font-bold">Status Pemeriksaan</th>
                <th class="px-5 py-3 font-bold">Dokumen Keuangan</th>
                <th class="px-5 py-3 font-bold">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($rows as $row):
            $bucket = coordinator_review_bucket($row);
            $pillTone = match ($bucket) {
                'pending' => 'bg-amber-50 text-amber-700',
                'revision' => 'bg-rose-50 text-rose-700',
                'not_submitted' => 'bg-slate-100 text-slate-600',
                default => 'bg-emerald-50 text-emerald-700',
            };
            $docCount = count($row['financeDocuments'] ?? []);
            $needsAction = in_array($bucket, ['pending', 'revision'], true);
            $detailUrl = coordinator_detail_url($row, $periodId, 'reviews');
        ?>
            <tr>
                <td class="px-5 py-4">
                    <div class="flex items-center gap-3">
                        <?=view('Avatar', ['name' => $row['fullName'], 'photoUrl' => awardee_photo_url($row), 'size' => 'small'])?>
                        <div>
                            <p class="font-extrabold text-slate-800"><?=h($row['fullName'])?></p>
                            <p class="mt-1 text-[10px] text-slate-500"><?=h($row['registrationNumber'])?></p>
                        </div>
                    </div>
                </td>
                <td class="px-5 py-4">
                    <p class="text-slate-700"><?=h($row['university'])?></p>
                    <p class="mt-1 text-[10px] text-slate-500"><?=h($row['studyProgram'] ?: ('Beasiswa '.$row['scholarshipStatus']))?></p>
                </td>
                <td class="px-5 py-4">
                    <span class="inline-flex rounded-full px-2.5 py-1 text-[9px] font-extrabold <?=$pillTone?>"><?=h(coordinator_status($row))?></span>
                    <?php if (!empty($row['submittedAt'])): ?>
                        <p class="mt-1 text-[10px] text-slate-500">Pengajuan ke-<?=h($row['submissionNumber'])?> · <?=h(helper('formatDateTime', $row['submittedAt']))?></p>
                    <?php elseif ($bucket === 'not_submitted' && $deadline): ?>
                        <p class="mt-1 text-[10px] text-amber-700">Tenggat <?=h($deadline)?> WIB</p>
                    <?php endif ?>
                </td>
                <td class="px-5 py-4">
                    <p class="font-semibold text-slate-700"><?=h($docCount)?>/2 berkas diunggah</p>
                    <p class="mt-1 text-[10px] text-slate-400">LPJ berjalan & rencana berikutnya</p>
                </td>
                <td class="px-5 py-4">
                    <a href="<?=h($detailUrl)?>" class="inline-flex whitespace-nowrap rounded-xl px-3.5 py-2 text-xs font-extrabold transition <?=$needsAction ? 'bg-emerald-800 text-white hover:bg-emerald-900' : 'border border-emerald-200 text-emerald-800 hover:bg-emerald-50'?>">
                        <?=$needsAction ? 'Periksa Laporan' : 'Lihat Detail'?>
                    </a>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?>
            <tr><td colspan="5" class="p-8 text-center text-slate-500">Tidak ada data laporan yang sesuai dengan filter saat ini.</td></tr>
        <?php endif ?>
        </tbody>
    </table>
    </div>
</section>
<?php return new Html(ob_get_clean());
