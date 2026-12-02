<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
// Keep error HTTP status available until page data and views have finished rendering.
ob_start();
$page=(string)($_GET['page']??'dashboard');
$preview=env('VERCEL')!=='1'&&isset($_GET['preview'])&&env('BEZAKAT_ENABLE_PREVIEW')==='1'&&in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true);
$GLOBALS['preview']=$preview;
$data=null;$GLOBALS['pageError']='';
try {
    if($preview){
        $fixture=json_decode(file_get_contents(ROOT.'/tests/preview-fixture.json'),true,512,JSON_THROW_ON_ERROR);
        $role=(string)($_GET['role']??'awardee');$user=null;
        foreach($fixture['accounts'] as $a)if($a['role']===$role){$user=$a;break;}
        if(!$user)throw new PortalError(400,'Peran pratinjau tidak dikenal.');
        $state=$fixture['state'];$scope=$user['role']==='awardee'?[$user['id']]:($user['scope']??array_keys($state['profiles']));
        $user['scope']=$scope;$state['profiles']=array_intersect_key($state['profiles'],array_flip($scope));
        $state['periods']=array_values(array_filter($state['periods'],fn($p)=>in_array($p['ownerId'],$scope,true)));
        $drafts=array_map(fn($p)=>['periodId'=>$p['id'],'version'=>0,'isOpen'=>$p['month']===$fixture['activePeriod']['month']&&$p['year']===$fixture['activePeriod']['year']],$state['periods']);
        $data=['user'=>$user,'state'=>$state,'drafts'=>$drafts,'activePeriod'=>$fixture['activePeriod']];
    }elseif(!empty($_SESSION['accountId']))$data=portal_session(current_user());
}catch(Throwable $e){[$status,$message]=failure($e);if($status!==401)$GLOBALS['pageError']=$message;}
$GLOBALS['portalData']=$data;
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="<?=h(csrf())?>"><title>SIM-BEZAKAT</title><link rel="icon" href="/favicon.svg"><link rel="stylesheet" href="/assets/portal.css"><link rel="stylesheet" href="/assets/native.css"><script src="/assets/portal.js" defer></script><?php if ($page === 'profile'): ?><script src="/assets/profile.js" defer></script><?php endif ?><?php if (in_array($page, ['finance','recap-detail','staff-detail','coordinator-detail','transcript','academic','finance-monitoring'],true)): ?><script src="/assets/finance.js" defer></script><?php endif ?><?php if (!$preview && ($data['user']['role'] ?? '') === 'awardee'): ?><script src="/assets/profile-photo.js" defer></script><?php endif ?><?php if (($data['user']['role'] ?? '') === 'coordinator' && in_array($page, ['dashboard','reviews','academic','finance-monitoring'], true)): ?><script src="/assets/coordinator.js" defer></script><?php endif ?><?php if (in_array($page,['transcript','coordinator-detail','staff-detail','academic'],true)): ?><script src="/assets/khs.js" defer></script><?php endif ?><?php if (in_array($page,['report','recap-detail','staff-detail','coordinator-detail'],true)): ?><script src="/assets/evidence.js" defer></script><?php endif ?></head>
<body class="min-h-screen bg-white text-zinc-950 antialiased"><div id="root" tabindex="-1">
<?php if(!$data): echo view('LoginPage'); else:
    $account=$data['user'];$state=$data['state'];$profiles=(array)$state['profiles'];$periods=$state['periods'];$activePeriod=$data['activePeriod'];
    $allowed=$account['role']==='awardee'
        ? ['dashboard','profile','transcript','report','finance','recap','recap-detail']
        : ($account['role']==='coordinator'
            ? ['dashboard','reviews','academic','finance-monitoring','awardees','monitoring','staff-detail','coordinator-detail','account']
            : ['dashboard','awardees','monitoring','staff-detail','coordinator-detail','account']);
    if(!in_array($page,$allowed,true)){$page='forbidden';http_response_code(403);}
    $current=null;$selected=null;$profile=$profiles[$account['id']]??null;
    foreach($periods as $p){if($p['ownerId']===$account['id']&&$activePeriod&&$p['month']===$activePeriod['month']&&$p['year']===$activePeriod['year'])$current=$p;if($p['id']===($_GET['period']??''))$selected=$p;}
    if(isset($_GET['period'])&&!$selected){$page='forbidden';http_response_code(404);}
    $editing=$selected??$current;
    $GLOBALS['editingPeriod']=$editing;
    $coordinatorDashboard=null;$coordinatorError=null;
    if($account['role']==='coordinator'){
        try{
            $coordinatorDashboard=$preview
                ? coordinator_preview_dashboard($state,$activePeriod,is_string($_GET['monitoringPeriod']??null)?$_GET['monitoringPeriod']:null)
                : coordinator_dashboard($account,$_GET['monitoringPeriod'] ?? null);
        }catch(Throwable $e){$coordinatorError=$e;}
    }
?>
<div class="min-h-screen bg-[#f5f6f1] text-slate-900">
<button id="menu-backdrop" aria-label="Tutup menu" class="fixed inset-0 z-30 bg-slate-950/30 backdrop-blur-sm lg:hidden" hidden></button>
<?=view('Sidebar',['account'=>$account,'active'=>$page,'open'=>false,'pendingCount'=>(int)($coordinatorDashboard['summary']['pending'] ?? 0)])?>
<div class="lg:pl-[252px]">
<?=view('Header',['account'=>$account,'period'=>$activePeriod])?>
<main class="mx-auto max-w-[1480px] p-5 sm:p-7 lg:p-9" id="portal-main">
<?php
try {
    $props=['account'=>$account,'profile'=>$profile,'periods'=>$periods,'profiles'=>$profiles,'connected'=>true,'referencePeriod'=>$activePeriod??['month'=>0,'year'=>(int)date('Y')]];
    if($page==='forbidden')echo view('AccessDenied');
    elseif($account['role']==='awardee'){
        switch($page){
            case 'dashboard':
                if($current&&$profile)echo view('AwardeeDashboard',$props+['currentPeriod'=>$current]);
                else{echo view('PageHeading',['eyebrow'=>'Periode aktif','title'=>'Belum ada periode terbuka','description'=>'Laporan sebelumnya dapat dibuka melalui menu Rekapitulasi.']);echo tag('div',['class'=>'mt-6 max-w-md'],[view('AllowanceConfirmationCard')]);}break;
            case 'profile':if($profile)echo view('ProfilePage',$props);break;
            case 'transcript':echo view('TranscriptPage',$props+['transcripts'=>array_values(array_filter($state['transcripts'],fn($t)=>$t['ownerId']===$account['id']))]);break;
            case 'report':if($editing){echo view('MonthlyReportPage',$props+['period'=>$editing,'isActivePeriod'=>$current&&$editing['id']===$current['id'],'persistDraft'=>true,'clearDraft'=>true]);}else echo view('PageHeading',['eyebrow'=>'Laporan Bulanan','title'=>'Belum ada periode terbuka','description'=>'Laporan sebelumnya dapat dibuka melalui Rekapitulasi.']);break;
            case 'finance':if($editing)echo view('FinancePage',$props+['period'=>$editing,'isActivePeriod'=>$current && $editing['id']===$current['id']]);else echo view('PageHeading',['eyebrow'=>'Keuangan','title'=>'Belum ada periode terbuka','description'=>'Dokumen sebelumnya dapat dibuka melalui Rekapitulasi.']);break;
            case 'recap':echo view('RecapPage',$props);break;
            case 'recap-detail':if($selected)echo view('PeriodDetail',array_merge($props,['period'=>$selected,'profile'=>$selected['profileSnapshot']??$profile,'openReport'=>true]));else echo view('AccessDenied');break;
        }
    }else{
        switch($page){
            case 'dashboard':
                if ($account['role'] !== 'coordinator') { echo view('StaffDashboard',$props); break; }
                if ($coordinatorError) throw $coordinatorError;
                echo view('CoordinatorDashboard',['dashboard'=>$coordinatorDashboard]);
                break;
            case 'reviews':
                if ($account['role'] !== 'coordinator') throw new PortalError(403,'Akses pemeriksaan laporan hanya untuk koordinator.');
                if ($coordinatorError) throw $coordinatorError;
                echo view('CoordinatorReviewsPage',['dashboard'=>$coordinatorDashboard]);
                break;
            case 'academic':
                if ($account['role'] !== 'coordinator') throw new PortalError(403,'Akses akademik binaan hanya untuk koordinator.');
                if ($coordinatorError) throw $coordinatorError;
                echo view('CoordinatorAcademicPage',['dashboard'=>$coordinatorDashboard]);
                break;
            case 'finance-monitoring':
                if ($account['role'] !== 'coordinator') throw new PortalError(403,'Akses keuangan binaan hanya untuk koordinator.');
                if ($coordinatorError) throw $coordinatorError;
                echo view('CoordinatorFinancePage',['dashboard'=>$coordinatorDashboard]);
                break;
            case 'coordinator-detail':
                if ($account['role'] !== 'coordinator') throw new PortalError(403,'Akses detail tidak tersedia.');
                if ($coordinatorError) throw $coordinatorError;
                $dashboard = $coordinatorDashboard;
                $owner = $_GET['awardee'] ?? null;
                $row = null;
                foreach ($dashboard['awardees'] as $item) if ($item['ownerId'] === $owner) { $row=$item; break; }
                if (!$row) throw new PortalError(404,'Awardee tidak ditemukan dalam binaan Anda.');
                $editing = null;
                foreach ($periods as $item) if ($item['id'] === $row['detailId']) { $editing=$item;break; }
                $GLOBALS['editingPeriod'] = $editing;
                $khsList = $preview ? array_values(array_filter($state['transcripts'] ?? [], fn($t) => ($t['ownerId'] ?? '') === $row['ownerId'])) : khs_records($account,$row['ownerId']);
                echo view('CoordinatorAwardeeDetail',array_merge($props,['dashboard'=>$dashboard,'row'=>$row,'report'=>$editing,
                    'profile'=>$profiles[$row['ownerId']],'khs'=>$khsList]));
                break;
            case 'awardees':case 'monitoring':echo view('AwardeeMatrix',$props);break;
            case 'staff-detail':
                if ($selected) {
                    echo view('StaffPeriodDetail',array_merge($props,['period'=>$selected,'profile'=>$profiles[$selected['ownerId']],'persistReview'=>true]));
                    echo view('KhsRecords',['transcripts'=>$preview ? [] : khs_records($account,$selected['ownerId']),'canVerify'=>!$preview && $account['role']==='coordinator']);
                } else echo view('AccessDenied');
                break;
            case 'account':echo view('StaffAccountPage',$props);break;
        }
    }
}catch(Throwable $e){
    [$status,$message] = failure($e);
    http_response_code($status);
    $sqlstate = $e instanceof PDOException ? ($e->errorInfo[0] ?? '') : '';
    error_log('bezakat.view page='.$page.' sqlstate='.(preg_match('/^[A-Z0-9]{5}$/D',(string)$sqlstate) ? $sqlstate : 'none'),4);
    echo tag('div',['role'=>'alert','class'=>'rounded-xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-800'],[
        tag('p',[],[$page === 'dashboard' && $account['role'] === 'coordinator' ? 'Data dashboard belum dapat dimuat. Periksa koneksi atau migrasi dashboard, lalu coba lagi.' : $message]),
        tag('a',['href'=>($_SERVER['REQUEST_URI'] ?? '/'),'class'=>'mt-3 inline-flex font-extrabold'],['Coba lagi']),
    ]);
}
?>
</main></div></div>
<template id="activity-template"><?=view('ActivityEditor',['activities'=>[['id'=>'__new__','name'=>'','type'=>'','role'=>'','description'=>'','evidence'=>'']],'disabled'=>false])?></template>
<script type="application/json" id="portal-data"><?=json_encode(['user'=>$account,'page'=>$page,'period'=>$editing,'drafts'=>$data['drafts'],'sections'=>$GLOBALS['reportSections'],'exclusiveOptions'=>$GLOBALS['exclusiveOptions'],'preview'=>$preview],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)?></script>
<?php endif; ?>
</div>
<dialog id="evidence-lightbox-dialog" aria-labelledby="evidence-lightbox-title" class="fixed inset-0 m-auto w-[calc(100%_-_2rem)] max-w-3xl rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-900/70">
    <div class="mb-3 flex items-center justify-between gap-3">
        <p id="evidence-lightbox-title" data-lightbox-title class="truncate text-xs font-extrabold text-slate-800">Dokumentasi</p>
        <button type="button" data-action="close-dialog" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-extrabold text-slate-600 hover:bg-slate-50">Tutup</button>
    </div>
    <div class="flex max-h-[75vh] items-center justify-center overflow-auto rounded-xl bg-slate-100 p-2">
        <img data-lightbox-img src="" alt="Pratinjau dokumentasi" class="max-h-[70vh] w-auto rounded-lg object-contain">
    </div>
</dialog>
<div id="toast" role="status" class="fixed right-5 top-5 z-[70] max-w-sm rounded-2xl border border-emerald-200 bg-white px-4 py-3 text-xs font-semibold text-slate-700 shadow-xl" hidden></div></body></html>
