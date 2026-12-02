<?php
$transcripts = $props['transcripts'] ?? [];
$canVerify = !empty($props['canVerify']);
ob_start(); ?>
<section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-sm font-extrabold text-slate-800">Dokumen KHS</h2>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
    <?php foreach($transcripts as $doc):
        $docCanVerify = $canVerify && (($doc['status'] ?? '') === 'submitted') && !empty($doc['id']);
    ?>
        <div class="rounded-xl border border-slate-200 p-4" data-khs-verify-box="<?=h($doc['id'] ?? '')?>">
            <p class="text-xs font-bold">Semester <?=h($doc['semester'])?> · Versi <?=h($doc['version'])?></p>
            <?php if(isset($doc['ips']) || isset($doc['gpa'])): ?>
            <p class="mt-1 text-[11px] font-semibold text-slate-700">IPS <?=h(str_replace('.',',',(string)($doc['ips'] ?? '—')))?> · IPK <?=h(str_replace('.',',',(string)($doc['gpa'] ?? '—')))?></p>
            <?php endif ?>
            <p class="mt-2 break-words text-xs text-slate-600"><?=h($doc['name'])?></p>
            <p class="mt-2 text-[10px] text-slate-500"><?=h(helper('formatDateTime',$doc['uploadedAt']))?> WIB</p>
            <div class="mt-2"><?=view('StatusPill',['status'=>$doc['status']])?></div>
            <?php if(!empty($doc['reason'])): ?>
            <p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-[10px] font-semibold text-rose-700">Catatan: <?=h($doc['reason'])?></p>
            <?php endif ?>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <?=view('KhsDownload',['document'=>$doc])?>
                <?php if($docCanVerify): ?>
                <button type="button" data-khs-approve="<?=h($doc['id'])?>" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-800 px-3 py-2 text-xs font-extrabold text-white hover:bg-emerald-900 disabled:opacity-50"><?=view('Icon',['name'=>'check','class'=>'h-3.5 w-3.5'])?><span>ACC / Verifikasi</span></button>
                <button type="button" data-khs-revise-open="<?=h($doc['id'])?>" class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 px-3 py-2 text-xs font-extrabold text-rose-700 hover:bg-rose-50 disabled:opacity-50">Tolak / Minta Revisi</button>
                <?php endif ?>
            </div>
            <?php if($docCanVerify): ?>
            <div data-khs-revise-form="<?=h($doc['id'])?>" hidden class="mt-3 rounded-xl border border-rose-200 bg-rose-50 p-3">
                <label class="block text-[10px] font-extrabold text-rose-900">Catatan revisi KHS (wajib diisi)</label>
                <textarea rows="2" maxlength="1000" data-khs-revise-note class="form-input mt-2 bg-white text-xs" placeholder="Tuliskan alasan penolakan/revisi KHS..."></textarea>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" data-khs-revise-submit="<?=h($doc['id'])?>" class="rounded-lg bg-rose-700 px-3 py-2 text-[10px] font-extrabold text-white hover:bg-rose-800 disabled:opacity-50">Kirim Permintaan Revisi</button>
                    <button type="button" data-khs-revise-cancel="<?=h($doc['id'])?>" class="rounded-lg border border-rose-200 bg-white px-3 py-2 text-[10px] font-extrabold text-rose-700">Batal</button>
                </div>
            </div>
            <?php endif ?>
            <?=view('KhsHistory',['history'=>$doc['history'] ?? []])?>
        </div>
    <?php endforeach ?>
    <?php if(!$transcripts): ?><p class="text-xs text-slate-500">Belum ada dokumen KHS.</p><?php endif ?>
    </div>
</section>
<?php return new Html(ob_get_clean());
