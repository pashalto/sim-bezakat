<?php
declare(strict_types=1);
define('NO_SESSION', true);
require dirname(__DIR__).'/app/bootstrap.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line): never {throw new ErrorException($message,0,$severity,$file,$line);});
$count=0;
function check(bool $value,string $label): void {global $count;if(!$value)throw new RuntimeException('FAIL '.$label);$count++;echo "PASS $label\n";}
function rejected(Closure $fn,int $status=400): bool {try{$fn();return false;}catch(PortalError $e){return $e->status===$status;}}
$valid=['periodId'=>'9007199254740993','version'=>0,'answers'=>[],'activities'=>[]];
check(validate_draft($valid)===$valid,'bigint ID remains a string');
check(rejected(fn()=>validate_draft($valid+['ownerId'=>'other'])),'server-owned fields rejected');
check(rejected(fn()=>validate_draft(array_replace($valid,['version'=>1.2]))),'non-integer version rejected');
check(rejected(fn()=>validate_draft(array_replace($valid,['version'=>-1]))),'negative version rejected');
check(rejected(fn()=>validate_draft(array_replace($valid,['periodId'=>'1 OR 1=1']))),'invalid ID rejected');
check(rejected(fn()=>validate_draft(array_replace($valid,['answers'=>['unknown'=>'x']]))),'unknown question rejected');
$text=null;$multi=null;$other=null;foreach($GLOBALS['reportSections'] as $s)foreach($s['questions'] as $q){if($q['type']==='textarea')$text=$q;if($q['type']==='multi')$multi=$q;if(in_array('Lainnya',$q['options']??[],true))$other=$q;}
check(rejected(fn()=>validate_draft(array_replace($valid,['answers'=>[$text['id']=>str_repeat('a',5001)]]))),'text length enforced');
check(rejected(fn()=>validate_draft(array_replace($valid,['answers'=>[$multi['id']=>['not an option']]]))),'unknown multiple choice rejected');
check(rejected(fn()=>validate_draft(array_replace($valid,['answers'=>[$multi['id']=>[$multi['options'][0],$multi['options'][0]]]]))),'duplicate choices rejected');
check(validate_draft(array_replace($valid,['answers'=>[$other['id'].'__other'=>'Keterangan']]))['answers'][$other['id'].'__other']==='Keterangan','other text preserved');
check(rejected(fn()=>validate_draft(array_replace($valid,['activities'=>[['id'=>'x','name'=>'x']]]))),'activity allowlist enforced');
$activity=['id'=>'a','name'=>'Organisasi','type'=>'Sosial','role'=>'Anggota','description'=>'Kegiatan','evidence'=>'https://example.org'];
check(validate_draft(array_replace($valid,['activities'=>[$activity]]))['activities'][0]===$activity,'activity valid');
check(rejected(fn()=>write_draft(['role'=>'coordinator'], $valid),403),'coordinator cannot save awardee drafts');
check(rejected(fn()=>write_draft(['role'=>'ministry'], $valid,true),403),'ministry cannot clear drafts');
check(rejected(fn()=>review_reports(['role'=>'awardee'],[]),403),'awardee cannot review');
$batch=['reportId'=>'1','reviews'=>[['operation'=>'approve-section','target'=>$GLOBALS['reportSections'][0]['key']],['operation'=>'approve-report','target'=>'report']]];
check(count(validate_reviews($batch))===2,'review batch valid');
check(rejected(fn()=>validate_reviews(array_replace($batch,['reviews'=>[$batch['reviews'][0],$batch['reviews'][0],$batch['reviews'][1]]]))),'duplicate review targets rejected');
check(rejected(fn()=>validate_reviews(array_replace($batch,['reviews'=>[['operation'=>'revise-section','target'=>$GLOBALS['reportSections'][0]['key'],'issues'=>[]],$batch['reviews'][1]]]))),'revision reason required');
check(rejected(fn()=>validate_reviews(array_replace($batch,['reviews'=>[['operation'=>'revise-section','target'=>$GLOBALS['reportSections'][0]['key'],'issues'=>[['questionId'=>$text['id'],'reason'=>'Perbaiki']]],$batch['reviews'][1]]]))),'revision question must belong to section');
$fixture=json_decode(file_get_contents(__DIR__.'/preview-fixture.json'),true,512,JSON_THROW_ON_ERROR);
foreach($fixture['state']['periods'] as $p){check(in_array(finance_status($p),['draft','submitted','review','revision','approved','rejected'],true),'finance status '.$p['id']);}
check(!str_contains((string)tag('p',[],['<script>alert(1)</script>']),'<script>'),'HTML escaped');
check(!str_contains((string)tag('a',['href'=>'javascript:alert(1)'],['link']),'javascript:'),'unsafe link rejected');
check(json_encode(normalize_draft(['answers'=>[]]))==='{"answers":{}}','empty answer JSON shape preserved');
$bcrypt=json_decode(file_get_contents(__DIR__.'/bcrypt-fixture.json'),true,512,JSON_THROW_ON_ERROR);
check(password_verify($bcrypt['password'],$bcrypt['hash']),'bcryptjs 2b compatibility');
check(password_verify($bcrypt['password'],str_replace('$2b$','$2a$',$bcrypt['hash'])),'bcryptjs 2a compatibility');
check(rejected(fn()=>validate_submit_input(['periodId'=>'-1','version'=>1,'confirmed'=>false]),422),'submit requires confirmation statement');
check(rejected(fn()=>validate_submit_input(['periodId'=>'-1','version'=>1,'confirmed'=>true,'extra'=>'x']),400),'submit rejects unknown fields');
check(rejected(fn()=>submit_report(['id'=>'-2','role'=>'coordinator'],['periodId'=>'-1','version'=>1,'confirmed'=>true]),403),'coordinator cannot submit awardee report');
check(count(missing_report_questions([]))>0,'empty answers fail completeness check');
$mig016=file_get_contents(ROOT.'/database/migrations/016_report_submission_and_coordinator_counts.sql');
foreach(['prayer_early','night_prayer','quran_reading'] as $qid){
    $found=null;foreach($GLOBALS['reportSections'] as $s)foreach($s['questions'] as $q)if($q['id']===$qid)$found=$q;
    $allMatched=$found!==null;
    foreach(($found['options']??[]) as $opt)if(!str_contains($mig016,"'$opt'"))$allMatched=false;
    check($allMatched,'migration 016 maps every option of '.$qid);
}
require_once ROOT.'/app/evidence.php';
check(validate_khs_verify(['versionId'=>'10','decision'=>'approved'])['decision']==='approved','KHS approve accepted without note');
check(rejected(fn()=>validate_khs_verify(['versionId'=>'10','decision'=>'revision','note'=>'']),422),'KHS revision requires note');
check(validate_khs_verify(['versionId'=>'10','decision'=>'revision','note'=>'Perjelas PDF'])['note']==='Perjelas PDF','KHS revision accepted with note');
check(validate_evidence_field_key('organization_evidence')==='organization_evidence','evidence field allows organization_evidence');
check(validate_evidence_field_key('activity:act-123')==='activity:act-123','evidence field allows activity key');
check(rejected(fn()=>validate_evidence_field_key('executive_summary'),422),'evidence field rejects non-image question');
$png1x1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
check(validate_evidence_image('bukti.png', $png1x1)==='image/png','valid PNG evidence image accepted');
check(rejected(fn()=>validate_evidence_image('bukti.webp', $png1x1),415),'WebP evidence image rejected (PNG/JPG only)');
check(rejected(fn()=>validate_evidence_image('bukti.png', substr($png1x1, 0, -4)),422),'truncated PNG evidence image rejected');
check(str_contains(awardee_photo_url(['ownerId'=>'2001','hasPhoto'=>true,'photoVersion'=>'123']), 'action=profile-photo&owner=2001&raw=1&v=123'),'awardee photo URL built when hasPhoto true');
check(awardee_photo_url(['ownerId'=>'2001','hasPhoto'=>false])==='','awardee photo URL empty when no photo');
check(str_contains(view('Avatar',['name'=>'Nadia Contoh','photoUrl'=>'/api.php?action=profile-photo&owner=2001&raw=1'])->value, '<img '),'Avatar renders img when photoUrl provided');
check(!str_contains(view('Avatar',['name'=>'Nadia Contoh'])->value, '<img ') && str_contains(view('Avatar',['name'=>'Nadia Contoh'])->value, 'NC'),'Avatar falls back to initials without photoUrl');
$qImgHtml = view('QuestionInput',['question'=>['id'=>'organization_evidence','label'=>'Bukti','type'=>'images','hint'=>'Unggah'],'number'=>7,'value'=>'','disabled'=>false,'evidenceImages'=>[]])->value;
check(str_contains($qImgHtml,'accept="image/png, image/jpeg"') && str_contains($qImgHtml,'multiple') && str_contains($qImgHtml,'Pilih Gambar (PNG/JPG)'),'unlocked images question renders PNG/JPG multi-uploader');
$khsBtnHtml = view('KhsRecords',['transcripts'=>[['id'=>'99','semester'=>4,'version'=>1,'ips'=>'3.75','gpa'=>'3.80','name'=>'khs4.pdf','uploadedAt'=>'2026-12-01T10:00:00+07:00','status'=>'submitted','history'=>[]]],'canVerify'=>true])->value;
check(str_contains($khsBtnHtml,'ACC / Verifikasi') && str_contains($khsBtnHtml,'Tolak / Minta Revisi'),'KhsRecords renders ACC and Revisi buttons for submitted KHS');
echo "$count checks passed\n";
