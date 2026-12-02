<?php
declare(strict_types=1);
// Isolated integration test for report submission (016) & coordinator active binaan counts.
// Restricted strictly to the disposable local PostgreSQL cluster on port 55916.
define('NO_SESSION', true);
require dirname(__DIR__).'/app/bootstrap.php';

if (!in_array('--allow-submission-test', $argv, true) || env('BEZAKAT_DB_HOST') !== '127.0.0.1' ||
    env('BEZAKAT_DB_PORT') !== '55916' || env('BEZAKAT_DB_NAME') !== 'sim_bezakat_dev') {
    fwrite(STDERR, "Use the isolated disposable PostgreSQL cluster on port 55916 with --allow-submission-test.\n");
    exit(1);
}

$checks = 0;
function it_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    $checks++;
    echo 'PASS '.$label.PHP_EOL;
}
function it_reject(Closure $fn, array $expectedStates, string $label): void {
    try {
        $fn();
        throw new RuntimeException('FAIL (did not reject) '.$label);
    } catch (Throwable $e) {
        $code = $e instanceof PortalError ? (string)$e->status : ($e instanceof PDOException ? (string)($e->errorInfo[0] ?? $e->getCode()) : get_class($e));
        if (!in_array($code, $expectedStates, true)) {
            throw new RuntimeException('FAIL '.$label.' got='.$code.' msg='.$e->getMessage());
        }
        it_check(true, $label.' ['.$code.']');
    }
}
function complete_answers(): array {
    $answers = [];
    foreach ($GLOBALS['reportSections'] as $s) {
        foreach ($s['questions'] as $q) {
            if ($q['type'] === 'single') $answers[$q['id']] = $q['options'][0];
            elseif ($q['type'] === 'multi') $answers[$q['id']] = [$q['options'][0]];
            else $answers[$q['id']] = 'Jawaban lengkap uji untuk '.$q['id'];
        }
    }
    return $answers;
}

// IDs created by our isolated fixture setup:
// Koordinator K1 = 1001 (has 3 active awardees: 2001, 2002, 2003; 1 scholarship nonaktif: 2004; 1 account inactive: 2005)
// Koordinator K2 = 1002 (has 1 active awardee: 2006)
// Active period P1 = 3001; Extra closed/future period P2 = 3002
$k1 = ['id'=>'1001','role'=>'coordinator'];
$k2 = ['id'=>'1002','role'=>'coordinator'];
$a1 = ['id'=>'2001','role'=>'awardee'];
$a2 = ['id'=>'2002','role'=>'awardee'];
$a3 = ['id'=>'2003','role'=>'awardee'];
$p1 = '3001';

// 1. Before any reports exist: all 3 active awardees + 2 inactive appear for K1, separated from K2.
$dash0 = coordinator_dashboard($k1, $p1);
it_check($dash0['summary']['total'] === 5, 'K1 total binaan = 5 before any report');
it_check($dash0['summary']['active'] === 3, 'K1 active binaan = 3 before any report (independent of reports)');
it_check($dash0['summary']['inactive'] === 2, 'K1 inactive binaan = 2 (1 nonaktif + 1 account off)');
it_check($dash0['summary']['empty'] === 5, 'K1 empty (Belum Mengisi) = 5 initially');
it_check($dash0['summary']['draft'] === 0, 'K1 draft = 0 initially');
it_check($dash0['summary']['submitted'] === 0, 'K1 submitted = 0 initially');
it_check($dash0['summary']['pending'] === 0, 'K1 pending = 0 initially');
$ownerIdsK1 = array_column($dash0['awardees'], 'ownerId');
it_check(in_array('2001', $ownerIdsK1, true) && in_array('2002', $ownerIdsK1, true) && in_array('2003', $ownerIdsK1, true), 'all 3 active awardees appear before creating reports');
it_check(!in_array('2006', $ownerIdsK1, true), 'K2 awardee excluded from K1 dashboard');
foreach ($dash0['awardees'] as $row) {
    if (in_array($row['ownerId'], ['2001','2002','2003'], true)) {
        it_check($row['status'] === 'empty' && coordinator_status($row) === 'Belum Mengisi' && $row['isActive'] === true, 'active awardee '.$row['ownerId'].' shows Belum Mengisi');
    }
}
$dashK2 = coordinator_dashboard($k2, $p1);
it_check($dashK2['summary']['total'] === 1 && $dashK2['summary']['active'] === 1 && $dashK2['awardees'][0]['ownerId'] === '2006', 'K2 sees only own awardee 2006');

// 2. Save a draft for A1 (2001), do NOT submit.
$draftA1 = write_draft($a1, ['periodId'=>$p1,'version'=>0,'answers'=>['executive_summary'=>'Draf awal A1'],'activities'=>[]]);
it_check($draftA1['version'] === 1, 'A1 draft saved with version 1');
$dash1 = coordinator_dashboard($k1, $p1);
it_check($dash1['summary']['total'] === 5 && $dash1['summary']['active'] === 3, 'saving A1 draft keeps total=5, active=3');
it_check($dash1['summary']['empty'] === 4 && $dash1['summary']['draft'] === 1 && $dash1['summary']['submitted'] === 0, 'K1 separates empty=4, draft=1, submitted=0');

// 3. Test submission validations & failure preservation for A2 (2002).
$partialA2 = write_draft($a2, ['periodId'=>$p1,'version'=>0,'answers'=>['executive_summary'=>'Belum lengkap'],'activities'=>[]]);
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$partialA2['version'],'confirmed'=>true]), ['422'], 'incomplete answers rejected before submission');
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$partialA2['version'],'confirmed'=>false]), ['422'], 'unchecked confirmation rejected');
it_reject(fn()=>submit_report($k1, ['periodId'=>$p1,'version'=>$partialA2['version'],'confirmed'=>true]), ['403'], 'coordinator cannot submit report');
it_reject(fn()=>query_one('SELECT sim_bezakat.portal_ajukan_laporan(?::bigint,?::bigint,?::integer,?::boolean,?::text)', ['1001',$p1,'1','true',null]), ['42501'], 'SQL rejects non-awardee actor');
it_reject(fn()=>database()->exec("INSERT INTO sim_bezakat.pengajuan_laporan(id_laporan_bulanan,diajukan_oleh) VALUES(1,2002)"), ['42501'], 'sim_bezakat_app cannot directly insert pengajuan_laporan');

$fullAnswers = complete_answers();
$savedA2 = write_draft($a2, ['periodId'=>$p1,'version'=>$partialA2['version'],'answers'=>$fullAnswers,'activities'=>[['id'=>'act-1','name'=>'Panitia Zakat','type'=>'Sosial','role'=>'Ketua','description'=>'Koordinasi acara','evidence'=>'https://example.org/bukti']]]);
it_check($savedA2['version'] === 2, 'A2 full draft saved at version 2');

// Missing finance document must fail atomically and preserve all answers!
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$savedA2['version'],'confirmed'=>true]), ['422'], 'submission rejected when periode_berjalan finance doc missing');
$sessionA2Before = portal_session($a2);
it_check($sessionA2Before['state']['periods'][0]['reportStatus'] === 'draft' && count((array)$sessionA2Before['state']['periods'][0]['answers']) === 72, 'failed submission preserves all 72 answers and draft status');

// Upload two versions of finance docs (v1 then v2) + next-month plan to also verify no double-counting!
$pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\nxref\n0 1\n0000000000 65535 f \ntrailer<<>>\nstartxref\n25\n%%EOF";
query_one("SELECT * FROM sim_bezakat.portal_unggah_keuangan(?,?,?,'lpj-v1.pdf','application/pdf',decode(?,'base64'))", ['2002',$p1,'periode_berjalan',base64_encode($pdfBytes)]);
$finV2 = query_one("SELECT * FROM sim_bezakat.portal_unggah_keuangan(?,?,?,'lpj-v2.pdf','application/pdf',decode(?,'base64'))", ['2002',$p1,'periode_berjalan',base64_encode($pdfBytes)]);
query_one("SELECT * FROM sim_bezakat.portal_unggah_keuangan(?,?,?,'rencana-v1.pdf','application/pdf',decode(?,'base64'))", ['2002',$p1,'rencana_berikutnya',base64_encode($pdfBytes)]);
it_check((int)$finV2['version'] === 2, 'finance document versioned v2 uploaded');

// Stale draft version rejected
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>1,'confirmed'=>true]), ['409'], 'stale draft version rejected on submit');

// 4. Successful submission for A2!
$sub1 = submit_report($a2, ['periodId'=>$p1,'version'=>$savedA2['version'],'confirmed'=>true]);
it_check((int)$sub1['submissionNumber'] === 1 && !empty($sub1['submittedAt']) && $sub1['status'] === 'diajukan', 'A2 report submitted cleanly as submission #1');

// Prevent double submission (both stale version and fresh version)
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$savedA2['version'],'confirmed'=>true]), ['409'], 'double-click with same version rejected');
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$sub1['draft']['version'],'confirmed'=>true]), ['409'], 'second submit with fresh version rejected');

// Verify dashboard counts & CoordinatorDashboard HTML shows Periksa Laporan
$dash2 = coordinator_dashboard($k1, $p1);
it_check($dash2['summary']['total'] === 5 && $dash2['summary']['active'] === 3, 'after submission total=5, active=3 (no double count from docs/periods)');
it_check($dash2['summary']['empty'] === 3 && $dash2['summary']['draft'] === 1 && $dash2['summary']['submitted'] === 1 && $dash2['summary']['pending'] === 1, 'after A2 submit: empty=3, draft=1, submitted=1, pending=1');
$rowA2 = null;
foreach ($dash2['awardees'] as $r) if ($r['ownerId'] === '2002') $rowA2 = $r;
it_check($rowA2 !== null && $rowA2['needsReview'] === true && count($rowA2['financeDocuments']) === 2, 'A2 enters coordinator review queue with both active finance docs');
$dashHtml = view('CoordinatorDashboard', ['dashboard'=>$dash2])->value;
it_check(str_contains($dashHtml, 'Periksa Laporan') && str_contains($dashHtml, 'Binaan Aktif'), 'CoordinatorDashboard renders Binaan Aktif and Periksa Laporan action');

// Verify snapshot & reviewHistory in portal_session
$sessionA2After = portal_session($a2);
$periodA2 = null;
foreach ($sessionA2After['state']['periods'] as $p) if ($p['id'] === $p1) $periodA2 = $p;
it_check($periodA2['reportStatus'] === 'submitted' && !empty($periodA2['submittedAt']), 'awardee session reflects submitted status and timestamp');
it_check(!empty($periodA2['profileSnapshot']['fullName']), 'profile snapshot captured on submission');
it_check(count($periodA2['reviewHistory']) === 1, 'review history records Pengajuan 1');

// 5. Coordinator scope check + revision -> resubmission -> approval flow!
$reportIdA2 = $rowA2['reportId'];
$revBatch = [];
foreach ($GLOBALS['reportSections'] as $s) {
    $revBatch[] = $s['key'] === 'keluarga'
        ? ['operation'=>'revise-section','target'=>'keluarga','issues'=>[['questionId'=>'bullying_support','reason'=>'Perjelas jawaban dukungan.']]]
        : ['operation'=>'approve-section','target'=>$s['key'],'issues'=>[]];
}
foreach ($rowA2['financeDocuments'] as $doc) {
    $revBatch[] = ['operation'=>'approve-finance','target'=>$doc['id'],'issues'=>[]];
}
$revBatch[] = ['operation'=>'revise-report','target'=>'report','issues'=>[['questionId'=>'report','reason'=>'Perbaiki bagian Keluarga.']]];

// K2 cannot review K1's awardee!
it_reject(fn()=>review_reports($k2, ['reportId'=>$reportIdA2,'reviews'=>$revBatch]), ['42501'], 'K2 cannot review K1 awardee report');

// K1 requests revision
review_reports($k1, ['reportId'=>$reportIdA2,'reviews'=>$revBatch]);
$dashRev = coordinator_dashboard($k1, $p1);
it_check($dashRev['summary']['submitted'] === 1 && $dashRev['summary']['pending'] === 0, 'after revision request: still submitted=1, pending=0');

// A2 edits answer & resubmits
$sessRev = portal_session($a2);
$draftRev = null;
foreach ($sessRev['drafts'] as $d) if ($d['periodId'] === $p1) $draftRev = $d;
$fullAnswers['bullying_support'] = 'Sudah diperjelas sesuai catatan koordinator.';
$updatedRev = write_draft($a2, ['periodId'=>$p1,'version'=>$draftRev['version'],'answers'=>$fullAnswers,'activities'=>$savedA2['activities']]);

// Resubmit without revisionNote must fail
it_reject(fn()=>submit_report($a2, ['periodId'=>$p1,'version'=>$updatedRev['version'],'confirmed'=>true]), ['422'], 'resubmission without revisionNote rejected');

// Resubmit with revisionNote succeeds as submission #2!
$sub2 = submit_report($a2, ['periodId'=>$p1,'version'=>$updatedRev['version'],'confirmed'=>true,'revisionNote'=>'Sudah memperjelas jawaban bagian Keluarga.']);
it_check((int)$sub2['submissionNumber'] === 2 && $sub2['status'] === 'diajukan', 'A2 resubmitted cleanly as submission #2');

// Submission #2 must NOT inherit stale revision decision from submission #1!
$sessSub2 = portal_session($a2);
$periodSub2 = null;
foreach ($sessSub2['state']['periods'] as $p) if ($p['id'] === $p1) $periodSub2 = $p;
it_check($periodSub2['reportStatus'] === 'submitted', 'submission #2 status is submitted (not overwritten by stale #1 revision)');
it_check(count($periodSub2['reviewHistory']) === 3, 'review history retains Pengajuan 1, revisi koordinator, and Pengajuan 2');

$dashSub2 = coordinator_dashboard($k1, $p1);
it_check($dashSub2['summary']['pending'] === 1 && $dashSub2['summary']['total'] === 5 && $dashSub2['summary']['active'] === 3, 'submission #2 re-enters K1 pending queue with zero duplicate counts');

// K1 approves submission #2
$approveBatch = [];
foreach ($GLOBALS['reportSections'] as $s) $approveBatch[] = ['operation'=>'approve-section','target'=>$s['key'],'issues'=>[]];
foreach ($rowA2['financeDocuments'] as $doc) $approveBatch[] = ['operation'=>'approve-finance','target'=>$doc['id'],'issues'=>[]];
$approveBatch[] = ['operation'=>'approve-report','target'=>'report','issues'=>[]];
review_reports($k1, ['reportId'=>$reportIdA2,'reviews'=>$approveBatch]);
$dashDone = coordinator_dashboard($k1, $p1);
it_check($dashDone['summary']['pending'] === 0 && $dashDone['summary']['submitted'] === 1, 'after K1 approval pending=0, submitted=1');
foreach ($dashDone['awardees'] as $r) {
    if ($r['ownerId'] === '2002') {
        it_check($r['coordinatorDecision'] === 'disetujui' && coordinator_status($r) === 'Menunggu LAZ / Kemenag', 'A2 status advances cleanly to Menunggu LAZ / Kemenag');
    }
}

echo $checks.' PostgreSQL submission & coordinator checks passed'.PHP_EOL;
