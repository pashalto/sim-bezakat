<?php
declare(strict_types=1);
// Explicitly restricted to the disposable local cluster used for this feature.
define('NO_SESSION', true);
require dirname(__DIR__).'/app/bootstrap.php';
require ROOT.'/app/profile.php';
if (!in_array('--allow-profile-test', $argv, true) || env('BEZAKAT_DB_HOST') !== '127.0.0.1' ||
    env('BEZAKAT_DB_PORT') !== '55912' || env('BEZAKAT_DB_NAME') !== 'sim_bezakat_dev') {
    fwrite(STDERR, "Use the isolated local test cluster on port 55912 and --allow-profile-test.\n"); exit(1);
}
$checks = 0;
function pg_profile_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    $checks++; echo 'PASS '.$label.PHP_EOL;
}
function test_profile(string $id): array {
    $overview = sql_json('SELECT sim_bezakat.portal_ringkasan(?) AS overview', [$id], 'overview');
    foreach ($overview['profiles'] as $profile) if ($profile['ownerId'] === $id) {
        return array_replace($profile, sql_json('SELECT sim_bezakat.portal_baca_profil(?) AS profile', [$id], 'profile'));
    }
    throw new RuntimeException('Missing fictional profile');
}
function pg_profile_reject(Closure $operation, string $state): bool {
    $db = database(); $db->exec('SAVEPOINT rejected_profile');
    try { $operation(); return false; }
    catch (Throwable $error) {
        return $error instanceof PortalError ? (string)$error->status === $state :
            ($error instanceof PDOException && ($error->errorInfo[0] ?? '') === $state);
    } finally {
        $db->exec('ROLLBACK TO SAVEPOINT rejected_profile');
        $db->exec('RELEASE SAVEPOINT rejected_profile');
    }
}
$db = database(); $db->beginTransaction();
try {
    $original = test_profile('-102'); $other = test_profile('-101');
    if ($original['studentNumber'] !== 'DEMO-NIM-B' || $other['studentNumber'] !== 'DEMO-NIM-A') {
        throw new RuntimeException('Requires disposable fictional seed data');
    }
    $overviewBefore = sql_json('SELECT sim_bezakat.portal_ringkasan(-101) AS overview', [], 'overview');
    $input = array_intersect_key($original, array_flip([
        'fullName','birthPlace','birthDate','gender','identityAddress','domicileType','domicileAddress',
        'guardianName','guardianContact','phone','instagram','tiktok','facebook','twitter',
        'universityId','studyProgram','studentNumber','studyLevel','profileVersion',
    ]));
    $input = array_replace($input, ['fullName'=>"Ayu O'Contoh",'birthPlace'=>'Bogor','identityAddress'=>'Alamat KTP fiktif',
        'domicileType'=>'Kos','domicileAddress'=>'Alamat domisili baru','guardianName'=>'Wali Uji',
        'guardianContact'=>'+62 000 123','phone'=>'+62 000 456','instagram'=>'@uji','tiktok'=>'@tiktok-uji',
        'facebook'=>'Akun Uji','twitter'=>'@x-uji','studyProgram'=>'Program Uji','studentNumber'=>'UJI-PROFILE-102','studyLevel'=>'D4']);
    $itb = null;
    foreach ($original['universityOptions'] ?? [] as $opt) {
        if (($opt['name'] ?? '') === 'Institut Teknologi Bandung (ITB)') { $itb = $opt; break; }
    }
    if ($itb !== null) {
        pg_profile_check(count($original['universityOptions']) >= 20, 'all 20 official universities available from PostgreSQL');
        $input['universityId'] = $itb['id'];
    }
    save_profile(['id'=>'-102','role'=>'awardee'], $input);
    $saved = test_profile('-102');
    foreach (array_diff(array_keys($input), ['profileVersion']) as $key) {
        pg_profile_check($saved[$key] === $input[$key], 'persistent '.$key);
    }
    if ($itb !== null) {
        pg_profile_check($saved['university'] === 'Institut Teknologi Bandung (ITB)', 'selected official university persisted');
        pg_profile_check(!in_array('Universitas Contoh Nusantara', array_column($saved['universityOptions'], 'name'), true), 'demo campus hidden after switching to official university');
    }
    pg_profile_check($saved['profileVersion'] === (string)((int)$input['profileVersion']+1), 'version incremented');
    pg_profile_check(test_profile('-101') === $other, 'other awardee untouched');
    $overviewAfter = sql_json('SELECT sim_bezakat.portal_ringkasan(-101) AS overview', [], 'overview');
    pg_profile_check($overviewAfter['reports'] === $overviewBefore['reports'], 'submitted report snapshots untouched');
    pg_profile_check($overviewAfter['academics'] === $overviewBefore['academics'], 'verified academics untouched');
    pg_profile_check(pg_profile_reject(fn()=>save_profile(['id'=>'-102','role'=>'awardee'], $input), '409'), 'stale version rejected');
    $input['profileVersion'] = $saved['profileVersion'];
    pg_profile_check(pg_profile_reject(fn()=>save_profile(['id'=>'-102','role'=>'awardee'], array_replace($input,['universityId'=>$other['universityId'],'studentNumber'=>'DEMO-NIM-A'])), '409'), 'duplicate NIM rejected');
    pg_profile_check(test_profile('-102') === $saved, 'duplicate rejection atomic');
    pg_profile_check(pg_profile_reject(fn()=>save_profile(['id'=>'-102','role'=>'awardee'], array_replace($input,['universityId'=>'99998'])), '422'), 'unknown university rejected');
    pg_profile_check(test_profile('-102') === $saved, 'unknown university rejection atomic');
    pg_profile_check(pg_profile_reject(fn()=>query_one('SELECT sim_bezakat.portal_simpan_profil(?,?::jsonb)', ['-2',json_encode($input)]), '42501'), 'SQL rejects staff actor');
    pg_profile_check(pg_profile_reject(fn()=>query_one('SELECT sim_bezakat.portal_simpan_profil(?,?::jsonb)', ['-102',json_encode($input+['ownerId'=>'-101'])]), '22023'), 'SQL rejects injected owner');
    pg_profile_check(pg_profile_reject(fn()=>query_one('SELECT sim_bezakat.portal_simpan_profil(?,?::jsonb)', ['-102',json_encode(array_replace($input,['gender'=>'X']))]), '22023'), 'SQL independently validates fields');
    pg_profile_check(pg_profile_reject(fn()=>$db->exec("UPDATE sim_bezakat.awardee SET nama_lengkap='blocked' WHERE id_awardee=-102"), '42501'), 'runtime role cannot update tables');
    $_GET['page']='profile';
    $session = portal_session(['id'=>'-102','role'=>'awardee']);
    pg_profile_check($session['state']['profiles']->{'-102'}['birthPlace'] === 'Bogor', 'PHP page receives saved private fields');
    $input['instagram']=''; $input['tiktok']='';
    save_profile(['id'=>'-102','role'=>'awardee'], $input);
    $cleared=test_profile('-102');
    pg_profile_check($cleared['instagram'] === '' && $cleared['tiktok'] === '' && $cleared['facebook'] === 'Akun Uji', 'social accounts clear independently');
    $submittedOwner = array_intersect_key($other, $input);
    $submittedOwner['fullName'] = 'Aulia Nama Terbaru';
    save_profile(['id'=>'-101','role'=>'awardee'], $submittedOwner);
    $submittedAfter = sql_json('SELECT sim_bezakat.portal_ringkasan(-101) AS overview', [], 'overview');
    pg_profile_check(test_profile('-101')['fullName'] === 'Aulia Nama Terbaru', 'submitted report owner can update current name');
    pg_profile_check($submittedAfter['reports'] === $overviewBefore['reports'], 'own submitted snapshots retain original identity');
    pg_profile_check($submittedAfter['academics'] === $overviewBefore['academics'], 'own verified academic history retained');
    $db->exec('SET CONSTRAINTS ALL IMMEDIATE');
    echo $checks.' PostgreSQL profile checks passed; all changes rolled back'.PHP_EOL;
} finally {
    $db->rollBack();
}
