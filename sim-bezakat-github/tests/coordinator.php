<?php
declare(strict_types=1);
define('NO_SESSION',true);
require dirname(__DIR__).'/app/bootstrap.php';
$checks=0;
function coordinator_check(bool $condition,string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
    echo 'PASS '.$label.PHP_EOL;
}
$base=['ownerId'=>'-101','fullName'=>'Contoh','status'=>'draf','hasSubmitted'=>false,
    'needsReview'=>false,'coordinatorDecision'=>null,'submissionNumber'=>0,'academic'=>null];
coordinator_check(coordinator_status($base)==='Draf','draft label distinct from absent report');
coordinator_check(coordinator_status(array_replace($base,['status'=>'empty']))==='Belum Mengisi','absent report label');
coordinator_check(coordinator_status(array_replace($base,['status'=>'diajukan','hasSubmitted'=>true,'coordinatorDecision'=>'disetujui']))==='Menunggu LAZ / Kemenag','later stage label');
$pending=array_replace($base,['needsReview'=>true,'hasSubmitted'=>true,'submissionNumber'=>2]);
$revision=array_replace($base,['status'=>'perlu_revisi','hasSubmitted'=>true]);
$tasks=coordinator_followups(['awardees'=>[$base,$revision,$pending],'selectedPeriodId'=>'-1']);
coordinator_check(array_column($tasks,'priority')===[0,1,2],'pending before revision before deadline');
coordinator_check(count(coordinator_followups(['awardees'=>[],'selectedPeriodId'=>null]))===0,'empty followups');
coordinator_check(str_contains(coordinator_detail_url($base,'-2'),'awardee=-101'),'detail owner retained');
coordinator_check(str_contains(coordinator_detail_url($base,'-2'),'monitoringPeriod=-2'),'detail period retained');
foreach ([['role'=>'awardee'],['role'=>'institution'],['role'=>'ministry']] as $user) {
    try {coordinator_dashboard($user,null);coordinator_check(false,'role denied');}
    catch (PortalError $error) {coordinator_check($error->status===403,'non coordinator role denied');}
}
try {coordinator_dashboard(['role'=>'coordinator'],['-1']);coordinator_check(false,'invalid period');}
catch(PortalError $error) {coordinator_check($error->status===422,'array period denied');}
$empty=['selectedPeriodId'=>null,'activePeriodId'=>null,'periods'=>[],'awardees'=>[],
    'summary'=>['total'=>0,'submitted'=>0,'notSubmitted'=>0,'pending'=>0]];
$html=view('CoordinatorDashboard',['dashboard'=>$empty])->value;
coordinator_check(str_contains($html,'Tidak ada tindak lanjut saat ini.'),'exact empty followup copy');
coordinator_check(str_contains($html,'Belum ada Awardee binaan.'),'empty roster copy');
coordinator_check(str_contains($html,'Tidak ada periode aktif.'),'no active period copy');
coordinator_check(substr_count($html,'—')===3,'metrics without a period remain unavailable');
$base['fullName']='<script>alert(1)</script>';
coordinator_check(!str_contains(h($base['fullName']),'<script>'),'awardee names escaped');
echo $checks.' coordinator checks passed'.PHP_EOL;
