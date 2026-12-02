<?php
$row = $props['row'];
$dashboard = $props['dashboard'];
$academic = $row['academic'];
$profile = profile_from($row);
$profile['gpaValue'] = $academic['verifiedGpa'] ?? '';
$profile['gpaType'] = 'IPK terverifikasi';
$profile['gpaSemester'] = isset($academic['verifiedSemester']) ? 'Semester '.$academic['verifiedSemester'] : '';
$backPage = (string)($_GET['from'] ?? 'dashboard');
$backLabels = [
    'dashboard' => 'Kembali ke dashboard',
    'reviews' => 'Kembali ke Pemeriksaan Laporan',
    'academic' => 'Kembali ke Akademik & KHS',
    'finance-monitoring' => 'Kembali ke Keuangan Awardee',
];
if (!isset($backLabels[$backPage])) $backPage = 'dashboard';
$backUrl = coordinator_query_base(['page' => $backPage, 'monitoringPeriod' => $dashboard['selectedPeriodId']]);
ob_start(); ?>
<a class="mb-5 inline-flex text-xs font-bold text-emerald-800" href="<?=h($backUrl)?>"><?=h($backLabels[$backPage])?></a>
<div class="mb-6 grid gap-6 xl:grid-cols-2">
    <?=view('SnapshotCard',['profile'=>$profile,'current'=>true])?>
    <section id="akademik" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-extrabold text-slate-800">Akademik terbaru</h2>
        <?php if($academic): ?>
        <p class="mt-4 text-xs font-bold">Semester <?=h($academic['semester'])?></p>
        <p class="mt-2 text-xs text-slate-600">IPS <?=h($academic['ips'])?> · IPK <?=h($academic['gpa'])?></p>
        <div class="mt-3"><?=view('StatusPill',['status'=>$academic['status']])?></div>
        <p class="mt-3 break-words text-xs text-slate-600">KHS · <?=h($academic['name'])?></p>

        <?php if($academic['verifiedSemester'] !== null): ?><p class="mt-3 text-xs text-emerald-800">Terverifikasi semester <?=h($academic['verifiedSemester'])?> · IPS <?=h($academic['verifiedIps'])?> · IPK <?=h($academic['verifiedGpa'])?></p><?php endif ?>
        <?php else: ?><p class="mt-4 text-xs text-slate-500">Belum ada catatan akademik atau KHS.</p><?php endif ?>
    </section>
</div>
<?=view('KhsRecords',['transcripts'=>$props['khs'] ?? []])?>
<?php if($props['report']): echo view('StaffPeriodDetail',array_merge($props,['period'=>$props['report'],'profile'=>$props['profile'],'persistReview'=>true])); else: ?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-sm font-extrabold">Laporan Bulanan</h2>
    <p class="mt-3 text-xs text-slate-500">Belum Mengisi<?=$dashboard['selectedPeriodId']?' pada periode terpilih.':'. Periode monitoring belum tersedia.'?></p>
</section>
<?php endif; return new Html(ob_get_clean());
