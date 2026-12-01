<?php
$doc = $props['document'];
if ($GLOBALS['preview'] ?? false) return fragment([]);
if (empty($doc['available'])) return tag('span',['class'=>'text-[10px] text-slate-400'],['Isi PDF belum tersedia']);
return tag('button',[
    'type'=>'button','data-khs-download'=>$doc['id'],'class'=>'icon-action',
], [view('Icon',['name'=>'download','class'=>'h-3.5 w-3.5']), 'Unduh PDF']);
