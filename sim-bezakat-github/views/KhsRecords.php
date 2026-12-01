<?php
$transcripts = $props['transcripts'] ?? [];
ob_start(); ?>
<section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-sm font-extrabold text-slate-800">Dokumen KHS</h2>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
    <?php foreach($transcripts as $doc): ?>
        <div class="rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-bold">Semester <?=h($doc['semester'])?> · Versi <?=h($doc['version'])?></p>
            <p class="mt-2 break-words text-xs text-slate-600"><?=h($doc['name'])?></p>
            <p class="mt-2 text-[10px] text-slate-500"><?=h(helper('formatDateTime',$doc['uploadedAt']))?> WIB</p>
            <div class="mt-2"><?=view('StatusPill',['status'=>$doc['status']])?></div>
            <div class="mt-3"><?=view('KhsDownload',['document'=>$doc])?></div>
            <?=view('KhsHistory',['history'=>$doc['history']])?>
        </div>
    <?php endforeach ?>
    <?php if(!$transcripts): ?><p class="text-xs text-slate-500">Belum ada dokumen KHS.</p><?php endif ?>
    </div>
</section>
<?php return new Html(ob_get_clean());
