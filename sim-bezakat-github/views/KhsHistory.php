<?php
$history = $props['history'] ?? [];
if (count($history)<2) return fragment([]);
ob_start(); ?>
<details class="mt-4 rounded-xl border border-slate-200 p-3">
    <summary class="cursor-pointer text-[10px] font-bold text-emerald-800">Riwayat versi (<?=count($history)?>)</summary>
    <div class="mt-3 space-y-3">
    <?php foreach($history as $version): ?>
        <div class="space-y-2 border-t border-slate-100 pt-3">
            <p class="break-words text-[10px] font-bold text-slate-700">Versi <?=h($version['version'])?> · <?=h($version['name'])?></p>
            <p class="text-[10px] text-slate-600">Nilai diajukan · IPS <?=h($version['ips'])?> · IPK <?=h($version['gpa'])?></p>
            <p class="text-[9px] text-slate-500"><?=h(helper('formatDateTime',$version['uploadedAt']))?> WIB</p>
            <?=view('StatusPill',['status'=>$version['status']])?>
            <?php if(!empty($version['reason'])): ?><p class="text-[10px] text-rose-700"><?=h($version['reason'])?></p><?php endif ?>
            <div><?=view('KhsDownload',['document'=>$version])?></div>
        </div>
    <?php endforeach ?>
    </div>
</details>
<?php return new Html(ob_get_clean());
