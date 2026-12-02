<?php
$dashboard = $props['dashboard'];
$periodId = $dashboard['selectedPeriodId'];
$khsFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($khsFilter, ['all', 'submitted', 'approved', 'revision', 'missing'], true)) $khsFilter = 'all';
$riskOnly = ($_GET['risk'] ?? '') === '1';
$query = trim((string)($_GET['q'] ?? ''));
$summary = coordinator_academic_summary($dashboard);
$isPreview = !empty($GLOBALS['preview']);

$rows = [];
foreach ($dashboard['awardees'] as $row) {
    $academic = $row['academic'] ?? null;
    $status = $academic ? (string)($academic['status'] ?? 'submitted') : 'missing';
    if ($khsFilter !== 'all' && $status !== $khsFilter) continue;
    if ($riskOnly && !coordinator_academic_is_risk($academic)) continue;
    if (!coordinator_matches_query($row, $query)) continue;
    $rows[] = $row;
}
usort($rows, static function (array $a, array $b): int {
    $aRisk = coordinator_academic_is_risk($a['academic'] ?? null) ? 0 : 1;
    $bRisk = coordinator_academic_is_risk($b['academic'] ?? null) ? 0 : 1;
    $statusRank = static fn(?array $ac) => match ($ac['status'] ?? 'missing') {
        'submitted' => 0, 'revision' => 1, 'missing' => 2, default => 3,
    };
    return [$aRisk, $statusRank($a['academic'] ?? null), $a['fullName'], $a['ownerId']]
        <=> [$bRisk, $statusRank($b['academic'] ?? null), $b['fullName'], $b['ownerId']];
});
ob_start(); ?>
<?=view('PageHeading', [
    'eyebrow' => 'Pemantauan Akademik',
    'title' => 'Akademik & KHS Awardee',
    'description' => 'Rekap IPS dan IPK terbaru Awardee binaan, deteksi risiko akademik (IPS < 3,00), serta unduhan berkas KHS PDF.',
])?>
<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
<?php foreach ([
    ['users', 'Total Awardee Binaan', $summary['total'], 'Seluruh Awardee dalam cakupan Anda', 'emerald'],
    ['award', 'Rata-rata IPK', $summary['avgGpa'], 'Dari IPK terverifikasi atau unggahan terbaru', 'emerald'],
    ['alert', 'Perlu Perhatian (IPS < 3,00)', $summary['riskCount'], 'Evaluasi batas minimum IPS 3,00', 'rose'],
    ['clock', 'KHS Menunggu Verifikasi', $summary['pendingKhs'], 'Unggahan KHS terbaru belum diverifikasi', 'amber'],
] as [$icon, $title, $value, $note, $tone]) echo view('DashboardStat', [
    'icon' => $icon,
    'label' => $title,
    'value' => $value,
    'note' => $note,
    'tone' => $tone,
]); ?>
</div>
<form method="get" class="mb-5 flex flex-wrap items-center gap-3">
    <input type="hidden" name="page" value="academic">
    <?php if ($isPreview): ?>
    <input type="hidden" name="preview" value="1">
    <input type="hidden" name="role" value="<?=h((string)($_GET['role'] ?? 'coordinator'))?>">
    <?php endif ?>
    <?php if ($periodId): ?><input type="hidden" name="monitoringPeriod" value="<?=h($periodId)?>"><?php endif ?>
    <input type="search" name="q" value="<?=h($query)?>" placeholder="Cari nama, ID, kampus, prodi..." aria-label="Cari awardee akademik" class="form-input" style="width:240px;max-width:100%">
    <select name="status" aria-label="Filter status KHS" class="form-input" style="width:auto;max-width:100%">
        <option value="all" <?=$khsFilter === 'all' ? 'selected' : ''?>>Semua Status KHS</option>
        <option value="submitted" <?=$khsFilter === 'submitted' ? 'selected' : ''?>>Menunggu Verifikasi</option>
        <option value="approved" <?=$khsFilter === 'approved' ? 'selected' : ''?>>Terverifikasi</option>
        <option value="revision" <?=$khsFilter === 'revision' ? 'selected' : ''?>>Perlu Revisi</option>
        <option value="missing" <?=$khsFilter === 'missing' ? 'selected' : ''?>>Belum Diunggah</option>
    </select>
    <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-700">
        <input type="checkbox" name="risk" value="1" <?=$riskOnly ? 'checked' : ''?> class="h-4 w-4 accent-emerald-700">
        <span>Hanya IPS &lt; 3,00</span>
    </label>
    <button class="rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-emerald-900">Terapkan</button>
</form>
<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-5">
        <div>
            <h2 class="text-sm font-extrabold text-slate-800">Rekap Akademik & Berkas KHS</h2>
            <p class="mt-1 text-[10px] text-slate-400">Awardee dengan IPS di bawah 3,00 dan KHS menunggu verifikasi ditampilkan paling atas.</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-[9px] font-extrabold text-emerald-700"><?=h(count($rows))?> awardee</span>
    </div>
    <p class="px-5 pt-3 text-[10px] text-slate-500 sm:hidden">Geser tabel ke samping untuk melihat seluruh kolom.</p>
    <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" style="min-width:820px">
        <thead class="bg-slate-50 text-slate-500">
            <tr>
                <th class="px-5 py-3 font-bold">Awardee & ID Beasiswa</th>
                <th class="px-5 py-3 font-bold">Kampus & Program Studi</th>
                <th class="px-5 py-3 font-bold">Semester & IPS / IPK</th>
                <th class="px-5 py-3 font-bold">Status KHS Terbaru</th>
                <th class="px-5 py-3 font-bold">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach ($rows as $row):
            $academic = $row['academic'] ?? null;
            $isRisk = coordinator_academic_is_risk($academic);
            $detailUrl = coordinator_detail_url($row, $periodId, 'academic').'#akademik';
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
                    <p class="mt-1 text-[10px] text-slate-500"><?=h(trim(($row['studyLevel'] ? $row['studyLevel'].' · ' : '').($row['studyProgram'] ?: '—')))?></p>
                </td>
                <td class="px-5 py-4">
                <?php if ($academic): ?>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-extrabold text-slate-800">Semester <?=h($academic['semester'])?></span>
                        <?php if ($isRisk): ?>
                            <span class="rounded-full bg-rose-100 px-2.5 py-1 text-[9px] font-extrabold text-rose-700">Risiko IPS &lt; 3,00</span>
                        <?php endif ?>
                    </div>
                    <p class="mt-1 text-slate-600">IPS <?=h(str_replace('.', ',', (string)$academic['ips']))?> · IPK <?=h(str_replace('.', ',', (string)$academic['gpa']))?></p>
                    <?php if (($academic['verifiedSemester'] ?? null) !== null): ?>
                        <p class="mt-1 text-[10px] text-emerald-700">Terverifikasi Sem. <?=h($academic['verifiedSemester'])?> · IPK <?=h(str_replace('.', ',', (string)$academic['verifiedGpa']))?></p>
                    <?php endif ?>
                <?php else: ?>
                    <span class="text-slate-400">Belum ada data akademik</span>
                <?php endif ?>
                </td>
                <td class="px-5 py-4">
                <?php if ($academic): ?>
                    <?=view('StatusPill', ['status' => $academic['status']])?>
                    <p class="mt-1 max-w-xs truncate text-[10px] text-slate-500" title="<?=h($academic['name'])?>"><?=h($academic['name'])?></p>
                <?php else: ?>
                    <span class="text-[10px] text-slate-400">Belum diunggah</span>
                <?php endif ?>
                </td>
                <td class="px-5 py-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if ($academic && !empty($academic['id'])): ?>
                            <button type="button" data-khs-download="<?=h($academic['id'])?>" <?=$isPreview ? 'disabled' : ''?> class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                <?=view('Icon', ['name' => 'download', 'class' => 'h-3.5 w-3.5'])?>
                                <span>Unduh KHS</span>
                            </button>
                        <?php endif ?>
                        <a href="<?=h($detailUrl)?>" class="inline-flex whitespace-nowrap rounded-xl border border-emerald-200 px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-50">Lihat Detail</a>
                    </div>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (!$rows): ?>
            <tr><td colspan="5" class="p-8 text-center text-slate-500">Tidak ada data akademik yang sesuai dengan filter.</td></tr>
        <?php endif ?>
        </tbody>
    </table>
    </div>
</section>
<?php return new Html(ob_get_clean());
