<?php
$transcripts = $props['transcripts'] ?? [];
$preview = $GLOBALS['preview'] ?? false;
$bySemester = [];
foreach($transcripts as $doc) $bySemester[(int)$doc['semester']]=$doc;
$semesters = array_unique(array_merge(range(1,8),array_keys($bySemester)));
sort($semesters,SORT_NUMERIC);
$latestSemester = $transcripts ? max(array_keys($bySemester)) : null;
ob_start(); ?>
<div class="min-w-0">
<?=view('PageHeading',['eyebrow'=>'Dokumen Akademik','title'=>'Transkrip Semester',
    'description'=>'Unggah transkrip nilai setiap kali semester baru selesai. Dokumen lama tetap tersimpan sebagai riwayat.',
    'action'=>tag('div',['class'=>'rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs font-bold text-slate-600'],['Semester tercatat: ',$latestSemester ?? '—'])])?>
<div class="mb-6 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
    <?=view('Icon',['name'=>'book','class'=>'mt-0.5 h-5 w-5 shrink-0 text-emerald-700'])?>
    <p class="text-[11px] leading-5 text-emerald-900"><?=$preview?'Masuk sebagai awardee untuk mengunggah KHS.':'Pilih PDF KHS maksimal 2 MiB dan isi IPS serta IPK secara manual. Unggahan baru menunggu verifikasi. Grafik dan evaluasi beasiswa memakai nilai yang telah terverifikasi.'?></p>
</div>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
<?php foreach($semesters as $semester): $doc=$bySemester[$semester] ?? null; ?>
<section data-khs-semester="<?=h($semester)?>" class="rounded-2xl border bg-white p-5 shadow-sm <?=($doc['status'] ?? '')==='revision'?'border-rose-300':'border-slate-200'?>">
    <div class="flex items-start justify-between">
        <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-xs font-extrabold text-emerald-800">S<?=h($semester)?></span>
        <?=$doc ? view('StatusPill',['status'=>$doc['status']]) : tag('span',['class'=>'text-[9px] text-slate-400'],['Belum ada KHS'])?>
    </div>
    <h2 class="mt-4 text-sm font-extrabold text-slate-800">Semester <?=h($semester)?></h2>
    <?php if($doc): ?>
    <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3">
        <p class="break-words text-[10px] font-extrabold text-slate-700"><?=h($doc['name'])?></p>
        <p class="mt-1 text-[9px] text-slate-500">Versi <?=h($doc['version'] ?? 1)?> · <?=h(helper('formatFileSize',$doc['size']))?></p>
        <p class="mt-1 text-[9px] text-slate-500"><?=h(helper('formatDateTime',$doc['uploadedAt']))?> WIB</p>
        <?php if(isset($doc['verifiedIps'],$doc['verifiedGpa'])): ?><p class="mt-2 text-[10px] font-semibold text-emerald-800">Terverifikasi · IPS <?=h(number_format((float)$doc['verifiedIps'],2,',','.'))?> · IPK <?=h(number_format((float)$doc['verifiedGpa'],2,',','.'))?></p><?php endif ?>
        <?php if(!empty($doc['reason'])): ?><p class="mt-2 text-[10px] text-rose-700"><?=h($doc['reason'])?></p><?php endif ?>
    </div>
    <div class="mt-3"><?=view('KhsDownload',['document'=>$doc])?></div>
    <?=view('KhsHistory',['history'=>$doc['history'] ?? []])?>
    <?php else: ?><p class="mt-4 rounded-xl bg-slate-50 p-3 text-center text-[9px] text-slate-400">Belum ada transkrip</p><?php endif ?>
    <form data-khs-upload data-semester="<?=h($semester)?>" class="mt-4 space-y-3">
        <fieldset <?=$preview?'disabled':''?> class="min-w-0 space-y-3">
            <div class="grid grid-cols-2 gap-2">
            <?php foreach(['ips'=>'IPS','gpa'=>'IPK'] as $name=>$label): ?>
                <label class="min-w-0"><span class="mb-1 block text-[10px] font-bold text-slate-700"><?=$label?></span>
                <input type="number" name="<?=$name?>" required min="0" max="4" step="0.01" class="form-input" aria-label="<?=$label?> semester <?=h($semester)?>" placeholder="0–4" value="<?=h($doc[$name] ?? '')?>">
                </label>
            <?php endforeach ?>
            </div>
            <label class="icon-action cursor-pointer">
                <?=view('Icon',['name'=>'upload','class'=>'h-3.5 w-3.5'])?>
                <?=$doc?'Ganti PDF':'Unggah PDF'?>
                <input type="file" required accept=".pdf,application/pdf" class="sr-only" data-khs-input aria-label="PDF KHS semester <?=h($semester)?>" aria-describedby="khs-limit-<?=h($semester)?>">
            </label>
            <p id="khs-limit-<?=h($semester)?>" class="text-[9px] text-slate-400">PDF · Maksimal 2 MiB</p>
            <p data-khs-name class="break-words text-[10px] text-slate-600"></p>
            <button disabled class="w-full rounded-lg bg-emerald-800 px-3 py-2 text-[10px] font-extrabold text-white disabled:opacity-50">Kirim KHS</button>
        </fieldset>
        <p role="status" aria-live="polite" class="text-[10px] font-semibold text-slate-700"></p>
    </form>
</section>
<?php endforeach ?>
</div></div>
<?php return new Html(ob_get_clean());
