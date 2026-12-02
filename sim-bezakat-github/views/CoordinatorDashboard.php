<?php
$dashboard = $props['dashboard'];
$period = coordinator_selected_period($dashboard);
$periodId = $dashboard['selectedPeriodId'];
$label = $period ? helper('periodLabel',$period['month'],$period['year']) : 'Periode belum tersedia';
$deadline = $period ? helper('formatDateTime',$period['deadline']) : null;
$tasks = coordinator_followups($dashboard);
$metrics = coordinator_dashboard_metrics($dashboard);
ob_start(); ?>
<?=view('PageHeading',['eyebrow'=>'Koordinator Beasiswa','title'=>'Dashboard Awardee Binaan',
    'description'=>'Pantau pengajuan dan perkembangan Awardee yang menjadi binaan Anda.'])?>
<form method="get" data-monitoring-filter class="mb-6 flex flex-wrap items-center gap-3">
    <input type="hidden" name="page" value="dashboard">
    <?php if(!empty($GLOBALS['preview'])): ?>
    <input type="hidden" name="preview" value="1">
    <input type="hidden" name="role" value="<?=h((string)($_GET['role'] ?? 'coordinator'))?>">
    <?php endif ?>
    <label class="text-xs font-bold text-slate-700" for="monitoring-period">Periode monitoring</label>
    <select id="monitoring-period" name="monitoringPeriod" class="form-input" style="width:auto;max-width:100%" <?=$period ? '' : 'disabled'?>>
    <?php foreach($dashboard['periods'] as $item): ?>
        <option value="<?=h($item['id'])?>" <?=$item['id']===$periodId?'selected':''?>><?=h(helper('periodLabel',$item['month'],$item['year']))?><?=$item['id']===$dashboard['activePeriodId']?' · Aktif':''?></option>
    <?php endforeach ?>
    <?php if(!$period): ?><option>Belum ada periode monitoring</option><?php endif ?>
    </select>
    <button class="rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-extrabold text-white" <?=$period ? '' : 'disabled'?>>Tampilkan</button>
    <span role="status" data-monitoring-loading class="text-xs text-slate-500"></span>
</form>
<?php if(!$dashboard['activePeriodId']): ?><p class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800">Tidak ada periode aktif. Anda tetap dapat memilih periode yang tersedia.</p><?php endif ?>
<p class="mb-4 text-xs text-slate-500"><?=h($label)?><?=$deadline?' · Tenggat '.$deadline.' WIB':''?></p>
<div class="mb-6 grid gap-4 sm:grid-cols-2 sm:grid-cols-3">
<?php foreach([
    ['total','users','Total Binaan','Seluruh Awardee dalam cakupan Anda','emerald',false],
    ['active','check','Binaan Aktif','Akun aktif dan status beasiswa berjalan','emerald',false],
    ['submitted','file','Sudah Mengajukan','Pernah diajukan pada periode terpilih','emerald',true],
    ['empty','alert','Belum Mengisi','Belum membuat laporan periode ini','rose',true],
    ['draft','save','Draf','Sudah menyimpan draf, belum diajukan','amber',true],
    ['pending','clock','Menunggu Pemeriksaan','Pengajuan terkini menunggu koordinator','amber',true],
] as [$key,$icon,$title,$note,$tone,$periodScoped]) echo view('DashboardStat',['icon'=>$icon,'label'=>$title,'value'=>$period || !$periodScoped ? $metrics[$key] : '—','note'=>$note,'tone'=>$tone]); ?>
</div>
<section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 p-5">
        <h2 class="text-sm font-extrabold text-slate-800">Awardee Binaan</h2>
        <div class="flex flex-wrap items-center gap-2">
            <a class="rounded-lg border border-slate-200 px-3 py-1.5 text-[10px] font-bold text-slate-600 hover:bg-slate-50" href="<?=h(coordinator_query_base(['page'=>'academic','monitoringPeriod'=>$periodId]))?>">Akademik &amp; KHS</a>
            <a class="rounded-lg border border-slate-200 px-3 py-1.5 text-[10px] font-bold text-slate-600 hover:bg-slate-50" href="<?=h(coordinator_query_base(['page'=>'finance-monitoring','monitoringPeriod'=>$periodId]))?>">Keuangan Awardee</a>
        </div>
    </div>
    <p class="px-5 pb-3 text-[10px] text-slate-500 sm:hidden">Geser tabel ke samping untuk melihat seluruh kolom.</p>
    <div class="overflow-x-auto">
    <table class="w-full text-left text-xs" style="min-width:760px" data-awardee-table>
        <thead class="bg-slate-50 text-slate-500"><tr>
        <?php foreach(['Nama dan ID Beasiswa','Kampus','Status Laporan','Status Dokumen',''] as $heading): ?><th class="px-5 py-3 font-bold"><?=h($heading)?></th><?php endforeach ?>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
        <?php foreach($dashboard['awardees'] as $row): ?>
        <tr data-owner="<?=h($row['ownerId'])?>">
            <td class="px-5 py-4"><div class="flex items-center gap-3"><?=view('Avatar',['name'=>$row['fullName'],'photoUrl'=>awardee_photo_url($row),'size'=>'small'])?><div><p class="font-extrabold text-slate-800"><?=h($row['fullName'])?></p><p class="mt-1 text-[10px] text-slate-500"><?=h($row['registrationNumber'])?></p></div></div></td>
            <td class="px-5 py-4"><p><?=h($row['university'])?></p><p class="mt-1 text-[10px] text-slate-500">Beasiswa <?=h($row['scholarshipStatus'])?><?=$row['accountActive']?'':' · Akun nonaktif'?></p></td>
            <td class="px-5 py-4"><span class="font-semibold text-emerald-800"><?=h(coordinator_status($row))?></span></td>
            <td class="px-5 py-4">
            <?php foreach(['current'=>'LPJ periode berjalan','next'=>'Rencana berikutnya'] as $category=>$title):
                $doc = null;foreach($row['financeDocuments'] as $d) if($d['category']===$category){$doc=$d;break;} ?>
                <div class="mb-2 flex flex-wrap items-center gap-2"><span class="text-[10px] text-slate-600"><?=h($title)?></span><?=$doc ? view('StatusPill',['status'=>$doc['status']]) : tag('span',['class'=>'text-[10px] text-slate-400'],['Belum diunggah'])?></div>
            <?php endforeach ?>
            <div class="flex flex-wrap items-center gap-2"><span class="text-[10px] text-slate-600">KHS<?=$row['academic']?' · Semester '.h($row['academic']['semester']):''?></span><?=$row['academic']?view('StatusPill',['status'=>$row['academic']['status']]):tag('span',['class'=>'text-[10px] text-slate-400'],['Belum diunggah'])?></div>
            </td>
            <td class="px-5 py-4"><a class="inline-flex whitespace-nowrap rounded-xl px-3 py-2 font-bold <?=$row['needsReview']?'bg-emerald-800 text-white hover:bg-emerald-900':'border border-emerald-200 text-emerald-800 hover:bg-emerald-50'?>" href="<?=h(coordinator_detail_url($row,$periodId))?>"><?=$row['needsReview']?'Periksa Laporan':'Lihat Detail'?></a></td>
        </tr>
        <?php endforeach ?>
        <?php if(!$dashboard['awardees']): ?><tr><td colspan="5" class="p-8 text-center text-slate-500">Belum ada Awardee binaan.</td></tr><?php endif ?>
        </tbody>
    </table>
    </div>
</section>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-extrabold text-slate-800">Tindak Lanjut</h2>
        <a class="text-xs font-bold text-emerald-800 hover:text-emerald-700" href="<?=h(coordinator_query_base(['page'=>'reviews','monitoringPeriod'=>$periodId]))?>">Buka Pemeriksaan Laporan</a>
    </div>
    <div class="mt-4 space-y-3">
    <?php foreach($tasks as $task): $row=$task['row']; ?>
        <div class="flex flex-col gap-3 rounded-xl border border-slate-100 p-4 sm:flex-row sm:items-center">
            <div class="flex-1"><p class="text-xs font-extrabold text-slate-800"><?=h($row['fullName'])?></p><p class="mt-1 text-xs text-slate-600"><?=h($task['message'])?></p>
            <?php if($task['priority']===2 && $period):
                $now=new DateTimeImmutable($dashboard['now']);$cutoff=new DateTimeImmutable($period['cutoff']);$opens=new DateTimeImmutable($period['opensAt']);
                $due = $now < $opens ? 'Pengumpulan belum dibuka.' : ($now >= $cutoff ? 'Tenggat telah lewat.' : 'Sisa '.max(1,(int)ceil(($cutoff->getTimestamp()-$now->getTimestamp())/86400)).' hari.');
            ?><p class="mt-1 text-[10px] text-amber-700"><?=h($due)?> Tenggat <?=h($deadline)?> WIB.</p><?php endif ?>
            </div>
            <a class="w-fit rounded-xl border border-emerald-200 px-3 py-2 text-xs font-bold text-emerald-800" href="<?=h(coordinator_detail_url($row,$periodId).($task['anchor']??''))?>">Lihat Detail</a>
        </div>
    <?php endforeach ?>
    <?php if(!$tasks): ?><p class="rounded-xl bg-slate-50 p-5 text-center text-xs text-slate-500">Tidak ada tindak lanjut saat ini.</p><?php endif ?>
    </div>
</section>
<?php return new Html(ob_get_clean());
