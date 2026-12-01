<?php
declare(strict_types=1);
define('NO_SESSION',true);
require dirname(__DIR__).'/app/bootstrap.php';

function synthetic_khs_pdf(): string {
    $stream="BT /F1 12 Tf 10 100 Td (KHS SINTETIS) Tj ET";
    $objects=[
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf="%PDF-1.4\n";$offsets=[0];
    foreach($objects as $index=>$object) {
        $offsets[]=strlen($pdf);
        $pdf.=($index+1)." 0 obj\n".$object."\nendobj\n";
    }
    $start=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";
    foreach(array_slice($offsets,1) as $offset) $pdf.=sprintf("%010d 00000 n \n",$offset);
    return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$start."\n%%EOF\n";
}
$pdf=synthetic_khs_pdf();
$input=['semester'=>'1','ips'=>'3.25','gpa'=>'3.50','name'=>'khs-sintetis.pdf','content'=>base64_encode($pdf)];
$checks=0;
function khs_check(bool $ok,string $label): void {
    global $checks;
    if(!$ok)throw new RuntimeException($label);
    $checks++;echo 'PASS '.$label.PHP_EOL;
}
function khs_reject(array $input,int $status): bool {
    try {validate_khs_upload($input);return false;}
    catch(PortalError $e) {return $e->status===$status;}
}
khs_check(validate_khs_upload($input)===$input,'synthetic PDF accepted');
khs_check(validate_khs_upload(array_replace($input,['ips'=>'3,25']))['ips']==='3.25','decimal comma normalized');
foreach(['0','4','4.00'] as $value) khs_check(validate_khs_upload(array_replace($input,['ips'=>$value]))['ips']===$value,'boundary IPS accepted');
foreach(['-1','4.01','NaN','3.001',''] as $value) khs_check(khs_reject(array_replace($input,['gpa'=>$value]),422),'invalid GPA rejected');
khs_check(khs_reject($input+['ownerId'=>'-102'],422),'injected owner rejected');
khs_check(khs_reject(array_replace($input,['semester'=>'0']),422),'invalid semester rejected');
khs_check(khs_reject(array_replace($input,['name'=>'khs.exe']),415),'wrong extension rejected');
khs_check(khs_reject(array_replace($input,['content'=>base64_encode('text')]),415),'renamed text rejected');
khs_check(khs_reject(array_replace($input,['content'=>base64_encode("%PDF-1.4\n%%EOF")]),415),'fake PDF signature rejected');
khs_check(khs_reject(array_replace($input,['content'=>base64_encode(substr($pdf,0,-30))]),415),'truncated PDF rejected');
khs_check(khs_reject(array_replace($input,['content'=>base64_encode(str_replace('startxref','startfail',$pdf))]),415),'missing cross reference rejected');
khs_check(khs_reject(array_replace($input,['content'=>base64_encode(str_repeat('a',2097153))]),413),'oversized PDF rejected');
khs_check(khs_reject(array_replace($input,['content'=>'']),413),'empty PDF rejected');
khs_check(khs_reject(array_replace($input,['content'=>'not-base64!']),422),'invalid transport rejected');
$profile=profile_from(['ownerId'=>'-101'],[
    ['ownerId'=>'-101','semester'=>1,'verifiedGpa'=>3.1],
    ['ownerId'=>'-101','semester'=>2,'verifiedGpa'=>null],
]);
khs_check($profile['gpaSemester']==='Semester 1' && $profile['gpaValue']==='3,10','unverified future semester cannot relabel verified graph value');
$html=view('TranscriptPage',['profile'=>$profile,'transcripts'=>[],'connected'=>true])->value;
khs_check(substr_count($html,'data-khs-semester=')===8,'eight semester cards rendered');
khs_check(str_contains($html,'data-khs-input'),'file picker present');
khs_check(!str_contains($html,'hanya dapat dibaca'),'upload page enabled');
if(PHP_SAPI==='cli' && ($argv[1]??'')==='--write-fixture') {
    file_put_contents($argv[2],$pdf);
}
echo $checks.' KHS checks passed'.PHP_EOL;
