<?php
declare(strict_types=1);
function public_user(array $r): array {
    [$role,$label]=match($r['peran']) {
        'awardee'=>['awardee','Awardee'], 'koordinator'=>['coordinator','Koordinator Beasiswa'],
        'laz'=>['institution','Pengelola LAZ'], 'kemenag'=>['ministry','Pengelola Kemenag'],
        default=>throw new PortalError(403,'Peran akun tidak dikenal.'),
    };
    return ['id'=>(string)$r['id_akun'],'username'=>$r['id_beasiswa'],'name'=>$r['nama'],'role'=>$role,'roleLabel'=>$label];
}
function current_user(): array {
    if (empty($_SESSION['accountId']) || time()-($_SESSION['signedAt']??0)>28800) throw new PortalError(401,'Silakan masuk terlebih dahulu.');
    $r=query_one('SELECT * FROM sim_bezakat.v_portal_akun WHERE id_akun=?',[$_SESSION['accountId']]);
    if (!$r || !db_bool($r['status_aktif'])) { unset($_SESSION['accountId']); throw new PortalError(401,'Akun tidak aktif atau sesi berakhir.'); }
    return public_user($r);
}
function login(array $v): array {
    if (!is_string($v['idBeasiswa']??null) || !is_string($v['password']??null) || strlen($v['password'])>72) throw new PortalError(400,'Isi ID beasiswa dan kata sandi.');
    $id=strtoupper(trim($v['idBeasiswa']));
    // Match the actual v2 schema. The demo-only BZI-001 coordinator is not a valid DB ID.
    if (!preg_match('/^BZI-251-000[0-9]{4}$/D',$id) || $id==='BZI-251-0000000') throw new PortalError(401,'ID beasiswa atau kata sandi tidak sesuai.');
    $attemptToken=login_attempt_begin($id);$success=false;
    try {
        $r=query_one('SELECT * FROM sim_bezakat.v_portal_akun WHERE id_beasiswa=?',[$id]);
        // bcryptjs hashes are compatible with PHP password_verify ($2a/$2b/$2y).
        $hash=$r['password_hash']??'$2y$12$C6UzMDM.H6dfI/f/IKcEe.5oG.4C25FG0jtqf0ePOlCWMLvhqYOCi';
        $valid=password_verify($v['password'],$hash);
        if (!$r || !db_bool($r['status_aktif']) || !str_starts_with($hash,'$2') || !$valid) throw new PortalError(401,'ID beasiswa atau kata sandi tidak sesuai.');
        $success=true;
    } finally { login_attempt_end($attemptToken,$id,$success); }
    session_regenerate_id(true);$_SESSION['accountId']=(string)$r['id_akun'];$_SESSION['signedAt']=time();unset($_SESSION['csrf']);csrf();
    return public_user($r);
}
function awardee_photo_url(array $fields): string {
    if (!empty($fields['photoUrl']) && is_string($fields['photoUrl'])) return $fields['photoUrl'];
    if (empty($GLOBALS['preview']) && !empty($fields['hasPhoto']) && !empty($fields['ownerId'])) {
        $ver = !empty($fields['photoVersion']) ? '&v='.rawurlencode((string)$fields['photoVersion']) : '';
        return '/api.php?action=profile-photo&owner='.rawurlencode((string)$fields['ownerId']).'&raw=1'.$ver;
    }
    return '';
}
function profile_from(array $fields, array $academics=[]): array {
    $p=array_fill_keys(['ownerId','fullName','photoName','photoUrl','birthPlace','birthDate','gender','identityAddress','domicileType','domicileAddress','guardianName','guardianContact','socialMedia','university','studyProgram','studentNumber','sponsor','registrationNumber','gpaValue','gpaSemester'],'');
    $p['gpaType']='IPK terverifikasi';$p['gpaHistory']=[];
    foreach($fields as $k=>$v) if($v!==null) $p[$k]=$v;
    $p['photoUrl']=awardee_photo_url($p);
    usort($academics, static fn($a,$b)=>((int)($a['semester']??0))<=>((int)($b['semester']??0)));
    foreach($academics as $r) if((string)$r['ownerId']===(string)$p['ownerId']) {
        if(($r['verifiedGpa']??null)!==null){$p['gpaSemester']='Semester '.$r['semester'];$p['gpaHistory'][(int)$r['semester']-1]=$r['verifiedGpa'];$p['gpaValue']=number_format((float)$r['verifiedGpa'],2,',','');}
    }
    if($p['gpaHistory']) {for($i=0;$i<=max(array_keys($p['gpaHistory']));$i++)$p['gpaHistory'][$i]??=null;ksort($p['gpaHistory']);}
    return $p;
}
function portal_session(array $user): array {
    $row=query_one("SELECT sim_bezakat.portal_ringkasan(?) AS overview, CASE WHEN ?='awardee' THEN sim_bezakat.portal_daftar_draf(?) ELSE '[]'::jsonb END AS drafts, CASE WHEN ? IN ('awardee','coordinator') THEN sim_bezakat.portal_daftar_pemeriksaan(?) ELSE '[]'::jsonb END AS reviews",[$user['id'],$user['role'],$user['id'],$user['role'],$user['id']]);
    $overview=json_decode($row['overview'],true,512,JSON_THROW_ON_ERROR);$drafts=array_map('normalize_draft',json_decode($row['drafts'],true,512,JSON_THROW_ON_ERROR));$reviews=json_decode($row['reviews'],true,512,JSON_THROW_ON_ERROR);
    if ($user['role'] === 'awardee') $overview['academics'] = khs_records($user,$user['id']);
    $profiles=[];foreach($overview['profiles'] as $p)$profiles[$p['ownerId']]=profile_from($p,$overview['academics']);
    // Extra private fields and campus choices are needed only on the edit page.
    if ($user['role'] === 'awardee' && ($_GET['page'] ?? '') === 'profile' && isset($profiles[$user['id']])) {
        $details = sql_json('SELECT sim_bezakat.portal_baca_profil(?) AS profile', [$user['id']], 'profile');
        $profiles[$user['id']] = array_replace($profiles[$user['id']], $details ?? []);
    }
    $source=$user['role']==='awardee'?array_map(fn($d)=>array_merge($d,['ownerId'=>$user['id']]),$drafts):$overview['reports'];$periods=[];
    $statuses=['draf'=>'draft','perlu_revisi'=>'revision','disetujui'=>'approved','ditolak'=>'rejected','diajukan'=>'submitted'];
    foreach($source as $entry){
        $details=null;$review=null;
        foreach($overview['reports'] as $r)if((string)$r['ownerId']===(string)$entry['ownerId']&&(string)$r['periodId']===(string)$entry['periodId']){$details=$r;break;}
        foreach($reviews as $r)if((string)$r['reportId']===(string)($details['reportId']??'')){$review=$r['detail'];break;}
        $status=$statuses[$entry['status']]??'draft';if($status==='submitted')$status=$review['decision']['status']??$status;
        $finance=$details['financeDocuments']??[];
        foreach($finance as &$doc)if(isset($review['finance'][$doc['id']])){$fr=$review['finance'][$doc['id']];$doc['status']=$fr['status'];$doc['reason']=implode('; ',array_filter(array_column($fr['issues']??[],'reason')));}unset($doc);
        $ownerProfile = $profiles[(string)$entry['ownerId']] ?? [];
        $snapshotData = isset($details['snapshot'])
            ? profile_from(array_merge($ownerProfile, $details['snapshot'], ['ownerId'=>$entry['ownerId']]), $overview['academics'])
            : null;
        $periods[]=['id'=>$user['role']==='awardee'?(string)$entry['periodId']:$entry['ownerId'].':'.$entry['periodId'],'reportId'=>$details['reportId']??null,'ownerId'=>(string)$entry['ownerId'],'month'=>$entry['month'],'year'=>$entry['year'],'reportStatus'=>$status,'answers'=>$entry['answers']?:new stdClass(),'activities'=>$entry['activities'],'evidenceImages'=>$details['evidenceImages']??[],'sectionReviews'=>$review['sections']??new stdClass(),'financeDocuments'=>$finance,'reviewHistory'=>$details['reviewHistory']??[],'submittedAt'=>$details['submittedAt']??null,'profileSnapshot'=>$snapshotData];
    }
    $user['scope']=array_map('strval',array_keys($profiles));$user['institution']=$overview['institution']??null;
    return ['user'=>$user,'state'=>['profiles'=>(object)$profiles,'periods'=>$periods,'transcripts'=>$overview['academics']],'drafts'=>$drafts,'activePeriod'=>$overview['activePeriod']];
}
function valid_target(array $v): bool {
    return is_string($v['periodId']??null)&&preg_match('/^-?\d{1,18}$/D',$v['periodId'])&&is_int($v['version']??null)&&$v['version']>=0&&$v['version']<=2147483646;
}
function validate_draft(array $v): array {
    if(array_diff(array_keys($v),['periodId','version','answers','activities'])||!valid_target($v)||!is_array($v['answers']??null)||!is_array($v['activities']??null)||!array_is_list($v['activities'])||count($v['activities'])>30)throw new PortalError(400,'Isian draf tidak valid.');
    $definitions=[];foreach($GLOBALS['reportSections'] as $s)foreach($s['questions'] as $q)$definitions[$q['id']]=$q;
    foreach($v['answers'] as $key=>$answer){
        $other=str_ends_with((string)$key,'__other');$q=$definitions[$other?substr($key,0,-7):$key]??null;
        if(!$q||($other&&!in_array('Lainnya',$q['options']??[],true)))throw new PortalError(400,'Pertanyaan tidak dikenali.');
        if($other||in_array($q['type'],['text','textarea','images'],true)){
            if(!is_string($answer)||mb_strlen($answer)>5000)throw new PortalError(400,'Teks terlalu panjang atau tidak valid.');
        }elseif($q['type']==='multi'){
            if(!is_array($answer)||!array_is_list($answer)||count($answer)>30||count(array_unique($answer,SORT_REGULAR))!==count($answer))throw new PortalError(400,'Pilihan jamak tidak valid.');
            foreach($answer as $a)if(!is_string($a)||!in_array($a,$q['options']??[],true)||(count($answer)>1&&in_array($a,$GLOBALS['exclusiveOptions'],true)))throw new PortalError(400,'Pilihan jamak tidak valid.');
        }elseif(!is_string($answer)||($answer!==''&&!in_array($answer,$q['options']??[],true)))throw new PortalError(400,'Pilihan tidak valid.');
    }
    foreach($v['activities'] as $a){
        if(!is_array($a))throw new PortalError(400,'Kegiatan tidak valid.');$keys=array_keys($a);sort($keys);
        if($keys!==['description','evidence','id','name','role','type'])throw new PortalError(400,'Kegiatan tidak valid.');
        foreach($a as $x)if(!is_string($x)||mb_strlen($x)>5000)throw new PortalError(400,'Kegiatan tidak valid.');
    }
    return $v;
}
function write_draft(array $user,array $v,bool $clear=false): mixed {
    if($user['role']!=='awardee')throw new PortalError(403,'Hanya awardee dapat mengubah draf miliknya.');
    if($clear){
        if(!valid_target($v)||array_diff(array_keys($v),['periodId','version']))throw new PortalError(400,'Periode atau versi draf tidak valid.');
        return sql_json('SELECT sim_bezakat.portal_hapus_isian_draf(?,?,?) AS draft',[$user['id'],$v['periodId'],$v['version']],'draft');
    }
    validate_draft($v);
    return sql_json('SELECT sim_bezakat.portal_simpan_draf(?,?,?,?::jsonb,?::jsonb) AS draft',[$user['id'],$v['periodId'],$v['version'],json_encode((object)$v['answers'],JSON_THROW_ON_ERROR),json_encode($v['activities'],JSON_THROW_ON_ERROR)],'draft');
}
function validate_submit_input(array $v): array {
    if (array_diff(array_keys($v), ['periodId','version','confirmed','revisionNote']) || !valid_target($v)) {
        throw new PortalError(400, 'Permintaan pengajuan laporan tidak valid.');
    }
    if (($v['confirmed'] ?? null) !== true) {
        throw new PortalError(422, 'Centang pernyataan kebenaran data sebelum mengirim laporan.');
    }
    $note = $v['revisionNote'] ?? null;
    if ($note !== null && (!is_string($note) || mb_strlen($note) > 2000)) {
        throw new PortalError(422, 'Catatan perbaikan maksimal 2000 karakter.');
    }
    return ['periodId'=>$v['periodId'], 'version'=>$v['version'], 'confirmed'=>true, 'revisionNote'=>$note !== null ? trim($note) : ''];
}
function missing_report_questions(array $answers, array $sectionReviews = [], string $reportStatus = 'draft', array $evidenceImages = []): array {
    $evidenceByField = [];
    foreach ($evidenceImages as $img) {
        if (!empty($img['fieldKey'])) $evidenceByField[(string)$img['fieldKey']] = true;
    }
    $missing = [];
    foreach ($GLOBALS['reportSections'] as $section) {
        if ($reportStatus === 'revision' && (($sectionReviews[$section['key']]['status'] ?? '') === 'approved')) {
            continue;
        }
        foreach ($section['questions'] as $index => $q) {
            $value = $answers[$q['id']] ?? null;
            $options = $q['options'] ?? [];
            $filled = match ($q['type']) {
                'single' => is_string($value) && in_array($value, $options, true),
                'multi' => is_array($value) && (bool)array_intersect($value, $options),
                'images' => !empty($evidenceByField[$q['id']]) || (is_string($value) && (bool)preg_match('/[^\s\x{feff}]/u', $value)),
                default => is_string($value) && (bool)preg_match('/[^\s\x{feff}]/u', $value),
            };
            if (!$filled) {
                $missing[] = ['section'=>$section['label'], 'number'=>$index + 1, 'field'=>$q['id'], 'label'=>$q['label']];
                continue;
            }
            if ($options && in_array('Lainnya', (array)$value, true)) {
                $other = $answers[$q['id'].'__other'] ?? null;
                if (!is_string($other) || !preg_match('/[^\s\x{feff}]/u', $other)) {
                    $missing[] = ['section'=>$section['label'], 'number'=>$index + 1, 'field'=>$q['id'].'__other', 'label'=>'Keterangan Lainnya · '.$q['label']];
                }
            }
        }
    }
    return $missing;
}
function submit_report(array $user, array $v): array {
    if ($user['role'] !== 'awardee') throw new PortalError(403, 'Hanya awardee dapat mengajukan laporan miliknya.');
    $input = validate_submit_input($v);
    $session = portal_session($user);
    $draft = null;
    foreach ($session['drafts'] as $d) {
        if ((string)$d['periodId'] === $input['periodId']) { $draft = $d; break; }
    }
    if (!$draft) throw new PortalError(404, 'Periode laporan tidak ditemukan atau di luar cakupan akun.');
    $period = null;
    foreach ($session['state']['periods'] as $p) {
        if ((string)$p['id'] === $input['periodId']) { $period = $p; break; }
    }
    if (!$period) throw new PortalError(404, 'Data laporan tidak ditemukan.');
    $status = $period['reportStatus'];
    if ($status === 'draft') {
        if (empty($draft['isOpen'])) throw new PortalError(409, 'Periode pengumpulan laporan belum dibuka atau sudah ditutup.');
    } elseif ($status === 'revision') {
        if ($input['revisionNote'] === '') throw new PortalError(422, 'Catatan perbaikan wajib diisi saat mengirim ulang revisi.');
    } else {
        throw new PortalError(409, 'Laporan sudah diajukan atau terkunci.');
    }
    if ((int)$draft['version'] !== $input['version']) {
        throw new PortalError(409, 'Draf sudah berubah di sesi lain. Muat ulang halaman sebelum mengirim laporan.');
    }
    $answers = json_decode(json_encode($period['answers'], JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    $reviews = json_decode(json_encode($period['sectionReviews'], JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    $missing = missing_report_questions(is_array($answers) ? $answers : [], is_array($reviews) ? $reviews : [], $status, $period['evidenceImages'] ?? []);
    if ($missing) {
        $first = $missing[0];
        throw new PortalError(422, 'Laporan belum lengkap: '.$first['section'].', pertanyaan '.$first['number'].' ('.$first['label'].').');
    }
    $hasCurrentFinance = false;
    foreach (($period['financeDocuments'] ?? []) as $doc) {
        if (($doc['category'] ?? '') === 'current') { $hasCurrentFinance = true; break; }
    }
    if (!$hasCurrentFinance) {
        throw new PortalError(422, 'Dokumen keuangan periode berjalan (LPJ) wajib diunggah terlebih dahulu di menu Keuangan.');
    }
    try {
        $result = sql_json(
            'SELECT sim_bezakat.portal_ajukan_laporan(?::bigint,?::bigint,?::integer,?::boolean,?::text) AS submission',
            [$user['id'], $input['periodId'], (string)$input['version'], 'true', $input['revisionNote'] !== '' ? $input['revisionNote'] : null],
            'submission'
        );
    } catch (PDOException $e) {
        $state = $e->errorInfo[0] ?? (string)$e->getCode();
        $msg = $e->getMessage();
        if ($state === '40001') throw new PortalError(409, 'Draf sudah berubah di sesi lain. Muat ulang halaman sebelum mengirim laporan.');
        if ($state === '42501') throw new PortalError(403, 'Akun tidak mempunyai akses untuk mengajukan laporan ini.');
        if ($state === '22023') {
            if (str_contains($msg, 'Catatan perbaikan')) throw new PortalError(422, 'Catatan perbaikan wajib diisi saat mengirim ulang revisi.');
            if (str_contains($msg, 'Pernyataan')) throw new PortalError(422, 'Centang pernyataan kebenaran data sebelum mengirim laporan.');
            throw new PortalError(422, 'Data pengajuan laporan tidak valid.');
        }
        if ($state === '23514') {
            if (str_contains($msg, 'Berkas keuangan')) throw new PortalError(422, 'Dokumen keuangan periode berjalan (LPJ) wajib diunggah terlebih dahulu di menu Keuangan.');
            if (str_contains($msg, 'di luar periode')) throw new PortalError(409, 'Periode pengumpulan laporan belum dibuka atau sudah ditutup.');
            if (str_contains($msg, 'sudah diajukan') || str_contains($msg, 'permintaan revisi')) throw new PortalError(409, 'Laporan sudah diajukan dan tidak dapat dikirim ulang tanpa permintaan revisi.');
            if (str_contains($msg, 'belum lengkap')) throw new PortalError(422, 'Isian laporan belum lengkap. Lengkapi seluruh bagian sebelum mengirim laporan.');
            if (str_contains($msg, 'belum tersimpan')) throw new PortalError(409, 'Simpan draf terlebih dahulu sebelum mengirim laporan.');
            throw new PortalError(409, 'Laporan tidak dapat diajukan saat ini.');
        }
        throw $e;
    }
    if (!is_array($result)) throw new PortalError(503, 'Pengajuan laporan belum berhasil diproses.');
    if (isset($result['draft']) && is_array($result['draft'])) $result['draft'] = normalize_draft($result['draft']);
    return $result;
}
function validate_reviews(array $v): array {
    $ops=['approve-report','revise-report','reject-report','approve-section','revise-section','approve-finance','revise-finance'];
    if(!is_string($v['reportId']??null)||!preg_match('/^-?\d{1,18}$/D',$v['reportId'])||!is_array($v['reviews']??null)||!array_is_list($v['reviews'])||count($v['reviews'])<2||count($v['reviews'])>50)throw new PortalError(400,'Batch pemeriksaan tidak valid.');
    $sections=array_column($GLOBALS['reportSections'],'key');$keys=[];$reportCount=0;$clean=[];
    foreach($v['reviews'] as $r){
        if(!is_array($r)||!in_array($r['operation']??null,$ops,true)||!is_string($r['target']??null)||mb_strlen($r['target'])>80)throw new PortalError(400,'Target pemeriksaan tidak valid.');
        $op=$r['operation'];$target=$r['target'];$kind=str_ends_with($op,'section')?'section':(str_ends_with($op,'finance')?'finance':'report');
        if($kind==='section'&&!in_array($target,$sections,true))throw new PortalError(400,'Bagian laporan tidak dikenal.');
        $keys[]=$target.':'.$kind;if($target==='report')$reportCount++;
        $issues=[];
        if(str_starts_with($op,'revise')||$op==='reject-report'){
            if(!is_array($r['issues']??null)||count($r['issues'])<1||count($r['issues'])>40)throw new PortalError(400,'Catatan revisi wajib diisi.');
            foreach($r['issues'] as $issue){
                if(!is_array($issue)||!is_string($issue['questionId']??null)||!is_string($issue['reason']??null)||mb_strlen($issue['questionId'])>100||!trim($issue['reason'])||mb_strlen($issue['reason'])>500)throw new PortalError(400,'Rincian revisi tidak valid.');
                if($op==='revise-section'){$section=$GLOBALS['reportSections'][array_search($target,$sections,true)];if(!in_array($issue['questionId'],array_column($section['questions'],'id'),true))throw new PortalError(400,'Isian revisi tidak termasuk bagian yang dipilih.');}
                $issues[]=['questionId'=>$issue['questionId'],'reason'=>trim($issue['reason'])];
            }
        }
        $clean[]=['operation'=>$op,'target'=>$target,'issues'=>$issues];
    }
    if(count(array_unique($keys))!==count($keys)||$reportCount!==1)throw new PortalError(400,'Target pemeriksaan tidak boleh ganda.');
    return $clean;
}
function review_reports(array $user,array $v): void {
    if($user['role']!=='coordinator')throw new PortalError(403,'Hanya koordinator dapat memeriksa laporan.');
    $reviews=validate_reviews($v);$db=database();$db->beginTransaction();
    try{foreach($reviews as $r)query_one('SELECT sim_bezakat.portal_simpan_pemeriksaan(?,?,?,?,?::jsonb) AS detail',[$user['id'],$v['reportId'],$r['operation'],$r['target'],json_encode($r['issues'],JSON_THROW_ON_ERROR)]);$db->commit();}
    catch(Throwable $e){$db->rollBack();throw $e;}
}
