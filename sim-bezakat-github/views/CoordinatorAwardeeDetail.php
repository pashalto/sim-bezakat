<?php
$row = $props['row'];
$dashboard = $props['dashboard'];
$academic = $row['academic'];
$profile = profile_from($row);
$hasVerifiedGpa = $academic && ($academic['verifiedGpa'] ?? null) !== null && $academic['verifiedGpa'] !== '';
$profile['gpaValue'] = $hasVerifiedGpa ? number_format((float)$academic['verifiedGpa'], 2, ',', '') : '';
$profile['gpaType'] = 'IPK terverifikasi';
$profile['gpaSemester'] = isset($academic['verifiedSemester']) && $academic['verifiedSemester'] !== null ? 'Semester '.$academic['verifiedSemester'] : '';
$isPreview = !empty($GLOBALS['preview']);
$canVerifyKhs = !$isPreview && $academic && ($academic['status'] ?? '') === 'submitted' && !empty($academic['id']);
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
        <p class="mt-2 text-xs text-slate-600">IPS <?=h(str_replace('.',',',(string)$academic['ips']))?> · IPK <?=h(str_replace('.',',',(string)$academic['gpa']))?></p>
        <div class="mt-3"><?=view('StatusPill',['status'=>$academic['status']])?></div>
        <p class="mt-3 break-words text-xs text-slate-600">KHS · <?=h($academic['name'])?></p>
        <?php if(!empty($academic['reason'])): ?><p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-[10px] font-semibold text-rose-700">Catatan: <?=h($academic['reason'])?></p><?php endif ?>
        <?php if(($academic['verifiedSemester'] ?? null) !== null): ?><p class="mt-3 text-xs font-semibold text-emerald-800">Terverifikasi semester <?=h($academic['verifiedSemester'])?> · IPS <?=h(str_replace('.',',',(string)$academic['verifiedIps']))?> · IPK <?=h(str_replace('.',',',(string)$academic['verifiedGpa']))?></p><?php endif ?>
        <?php if($canVerifyKhs): ?>
        <div class="mt-4 border-t border-slate-100 pt-4" data-khs-verify-box="<?=h($academic['id'])?>">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-khs-approve="<?=h($academic['id'])?>" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-800 px-3.5 py-2 text-xs font-extrabold text-white hover:bg-emerald-900 disabled:opacity-50"><?=view('Icon',['name'=>'check','class'=>'h-3.5 w-3.5'])?><span>ACC / Verifikasi</span></button>
                <button type="button" data-khs-revise-open="<?=h($academic['id'])?>" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 px-3.5 py-2 text-xs font-extrabold text-rose-700 hover:bg-rose-50 disabled:opacity-50">Tolak / Minta Revisi</button>
            </div>
            <div data-khs-revise-form="<?=h($academic['id'])?>" hidden class="mt-3 rounded-xl border border-rose-200 bg-rose-50 p-3">
                <label class="block text-[10px] font-extrabold text-rose-900">Catatan revisi KHS (wajib diisi)</label>
                <textarea rows="2" maxlength="1000" data-khs-revise-note class="form-input mt-2 bg-white text-xs" placeholder="Contoh: Lampiran PDF KHS kurang jelas atau nilai IPK tidak sesuai..."></textarea>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" data-khs-revise-submit="<?=h($academic['id'])?>" class="rounded-lg bg-rose-700 px-3 py-2 text-[10px] font-extrabold text-white hover:bg-rose-800 disabled:opacity-50">Kirim Permintaan Revisi</button>
                    <button type="button" data-khs-revise-cancel="<?=h($academic['id'])?>" class="rounded-lg border border-rose-200 bg-white px-3 py-2 text-[10px] font-extrabold text-rose-700">Batal</button>
                </div>
            </div>
        </div>
        <?php endif ?>
        <?php else: ?><p class="mt-4 text-xs text-slate-500">Belum ada catatan akademik atau KHS.</p><?php endif ?>
    </section>
</div>
<?=view('KhsRecords',['transcripts'=>$props['khs'] ?? [],'canVerify'=>!$isPreview])?>
<?php if($props['report']): echo view('StaffPeriodDetail',array_merge($props,['period'=>$props['report'],'profile'=>$props['profile'],'persistReview'=>true])); else: ?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-sm font-extrabold">Laporan Bulanan</h2>
    <p class="mt-3 text-xs text-slate-500">Belum Mengisi<?=$dashboard['selectedPeriodId']?' pada periode terpilih.':'. Periode monitoring belum tersedia.'?></p>
</section>
<?php endif; return new Html(ob_get_clean());
