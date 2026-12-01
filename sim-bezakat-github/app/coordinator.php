<?php
declare(strict_types=1);

function coordinator_dashboard(array $user, mixed $period): array {
    if ($user['role'] !== 'coordinator') throw new PortalError(403, 'Dashboard hanya tersedia untuk koordinator.');
    if ($period !== null && (!is_string($period) || !preg_match('/^-?[1-9][0-9]{0,17}$/D', $period))) {
        throw new PortalError(422, 'Periode monitoring tidak valid.');
    }
    try {
        return sql_json('SELECT sim_bezakat.portal_dashboard_koordinator(?,?) AS dashboard', [$user['id'],$period], 'dashboard');
    } catch (PDOException $error) {
        if (($error->errorInfo[0] ?? '') === '22023') throw new PortalError(404, 'Periode monitoring tidak ditemukan.');
        throw $error;
    }
}

function coordinator_selected_period(array $dashboard): ?array {
    foreach ($dashboard['periods'] as $period) if ($period['id'] === $dashboard['selectedPeriodId']) return $period;
    return null;
}

function coordinator_detail_url(array $awardee, ?string $period): string {
    return '/?'.http_build_query(['page'=>'coordinator-detail','awardee'=>$awardee['ownerId'],'monitoringPeriod'=>$period]);
}

function coordinator_status(array $awardee): string {
    if ($awardee['needsReview']) return 'Menunggu pemeriksaan koordinator';
    return match ($awardee['status']) {
        'empty'=>'Belum Mengisi', 'draf'=>'Draf', 'perlu_revisi'=>'Perlu revisi',
        'disetujui'=>'Disetujui', 'ditolak'=>'Ditolak',
        'diajukan'=>$awardee['coordinatorDecision'] === 'disetujui' ? 'Menunggu LAZ / Kemenag' : 'Sudah diajukan',
        default=>'Status belum tersedia',
    };
}

function coordinator_followups(array $dashboard): array {
    $tasks = [];
    foreach ($dashboard['awardees'] as $awardee) {
        if ($awardee['needsReview']) {
            $tasks[] = ['priority'=>0,'row'=>$awardee,'message'=>'Laporan dan dokumen pengajuan '.$awardee['submissionNumber'].' menunggu pemeriksaan koordinator.'];
        } elseif ($awardee['status'] === 'perlu_revisi') {
            $tasks[] = ['priority'=>1,'row'=>$awardee,'message'=>'Perbaikan laporan atau dokumen belum diajukan ulang.'];
        } elseif (!$awardee['hasSubmitted'] && $dashboard['selectedPeriodId'] !== null) {
            $tasks[] = ['priority'=>2,'row'=>$awardee,'message'=>$awardee['status']==='empty' ? 'Belum membuat laporan.' : 'Draf belum diajukan.'];
        }
        if (($awardee['academic']['status'] ?? '') === 'submitted') {
            $tasks[] = ['priority'=>0,'row'=>$awardee,'message'=>'KHS semester '.$awardee['academic']['semester'].' menunggu verifikasi koordinator.','anchor'=>'#akademik'];
        } elseif (($awardee['academic']['status'] ?? '') === 'revision') {
            $tasks[] = ['priority'=>1,'row'=>$awardee,'message'=>'KHS semester '.$awardee['academic']['semester'].' perlu revisi.','anchor'=>'#akademik'];
        }
    }
    usort($tasks, static fn($a,$b)=>[$a['priority'],$a['row']['fullName'],$a['row']['ownerId']] <=> [$b['priority'],$b['row']['fullName'],$b['row']['ownerId']]);
    return $tasks;
}
