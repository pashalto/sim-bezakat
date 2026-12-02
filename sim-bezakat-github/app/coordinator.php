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

function coordinator_query_base(array $params): string {
    if (!empty($GLOBALS['preview'])) {
        $params['preview'] = '1';
        $params['role'] = (string)($_GET['role'] ?? 'coordinator');
    }
    return '/?'.http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
}

function coordinator_detail_url(array $awardee, ?string $period, ?string $from = null): string {
    return coordinator_query_base([
        'page' => 'coordinator-detail',
        'awardee' => $awardee['ownerId'],
        'monitoringPeriod' => $period,
        'from' => $from,
    ]);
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

function coordinator_review_bucket(array $awardee): string {
    if (!empty($awardee['needsReview'])) return 'pending';
    if (($awardee['status'] ?? '') === 'perlu_revisi') return 'revision';
    if (empty($awardee['hasSubmitted'])) return 'not_submitted';
    return 'done';
}

function coordinator_matches_query(array $awardee, string $query): bool {
    $q = mb_strtolower(trim($query));
    if ($q === '') return true;
    $haystack = mb_strtolower(implode(' ', [
        (string)($awardee['fullName'] ?? ''),
        (string)($awardee['registrationNumber'] ?? ''),
        (string)($awardee['university'] ?? ''),
        (string)($awardee['studyProgram'] ?? ''),
    ]));
    return str_contains($haystack, $q);
}

function coordinator_review_summary(array $dashboard): array {
    $counts = ['all' => 0, 'pending' => 0, 'revision' => 0, 'not_submitted' => 0, 'done' => 0];
    foreach ($dashboard['awardees'] as $row) {
        $counts['all']++;
        $counts[coordinator_review_bucket($row)]++;
    }
    return $counts;
}

function coordinator_review_queue(array $dashboard, string $status = 'all', string $query = ''): array {
    $order = ['pending' => 0, 'revision' => 1, 'not_submitted' => 2, 'done' => 3];
    $rows = [];
    foreach ($dashboard['awardees'] as $row) {
        $bucket = coordinator_review_bucket($row);
        if ($status !== 'all' && $bucket !== $status) continue;
        if (!coordinator_matches_query($row, $query)) continue;
        $rows[] = $row;
    }
    usort($rows, static fn($a, $b) => [
        $order[coordinator_review_bucket($a)],
        (string)($a['fullName'] ?? ''),
        (string)($a['ownerId'] ?? ''),
    ] <=> [
        $order[coordinator_review_bucket($b)],
        (string)($b['fullName'] ?? ''),
        (string)($b['ownerId'] ?? ''),
    ]);
    return $rows;
}

function coordinator_academic_ips_value(?array $academic): ?float {
    if (!$academic) return null;
    $raw = $academic['verifiedIps'] ?? $academic['ips'] ?? null;
    if ($raw === null || $raw === '') return null;
    return (float)str_replace(',', '.', (string)$raw);
}

function coordinator_academic_gpa_value(?array $academic): ?float {
    if (!$academic) return null;
    $raw = $academic['verifiedGpa'] ?? $academic['gpa'] ?? null;
    if ($raw === null || $raw === '') return null;
    return (float)str_replace(',', '.', (string)$raw);
}

function coordinator_academic_is_risk(?array $academic): bool {
    $ips = coordinator_academic_ips_value($academic);
    return $ips !== null && $ips > 0.0 && $ips < 3.0;
}

function coordinator_academic_summary(array $dashboard): array {
    $total = count($dashboard['awardees']);
    $gpaSum = 0.0; $gpaCount = 0; $risk = 0; $pending = 0; $revision = 0; $missing = 0;
    foreach ($dashboard['awardees'] as $row) {
        $academic = $row['academic'] ?? null;
        if (!$academic) { $missing++; continue; }
        $gpa = coordinator_academic_gpa_value($academic);
        if ($gpa !== null && $gpa > 0.0) { $gpaSum += $gpa; $gpaCount++; }
        if (coordinator_academic_is_risk($academic)) $risk++;
        if (($academic['status'] ?? '') === 'submitted') $pending++;
        elseif (($academic['status'] ?? '') === 'revision') $revision++;
    }
    return [
        'total' => $total,
        'avgGpa' => $gpaCount ? number_format($gpaSum / $gpaCount, 2, ',', '') : '—',
        'riskCount' => $risk,
        'pendingKhs' => $pending,
        'revisionKhs' => $revision,
        'missingKhs' => $missing,
    ];
}

function coordinator_finance_doc(array $row, string $category): ?array {
    foreach (($row['financeDocuments'] ?? []) as $doc) {
        if (($doc['category'] ?? '') === $category) return $doc;
    }
    return null;
}

function coordinator_finance_bucket(array $row): string {
    $current = coordinator_finance_doc($row, 'current');
    $next = coordinator_finance_doc($row, 'next');
    $statuses = array_filter([$current['status'] ?? null, $next['status'] ?? null]);
    if (in_array('revision', $statuses, true) || in_array('rejected', $statuses, true)) return 'revision';
    if (in_array('submitted', $statuses, true) || in_array('review', $statuses, true)) return 'pending';
    if ($current && $next) return 'complete';
    return 'incomplete';
}

function coordinator_finance_summary(array $dashboard): array {
    $summary = ['total' => count($dashboard['awardees']), 'complete' => 0, 'pending' => 0, 'revision' => 0, 'incomplete' => 0];
    foreach ($dashboard['awardees'] as $row) {
        $current = coordinator_finance_doc($row, 'current');
        $next = coordinator_finance_doc($row, 'next');
        if ($current && $next) $summary['complete']++;
        else $summary['incomplete']++;
        $statuses = array_filter([$current['status'] ?? null, $next['status'] ?? null]);
        if (in_array('revision', $statuses, true) || in_array('rejected', $statuses, true)) $summary['revision']++;
        elseif (in_array('submitted', $statuses, true) || in_array('review', $statuses, true)) $summary['pending']++;
    }
    return $summary;
}

function coordinator_dashboard_metrics(array $dashboard): array {
    $summary = $dashboard['summary'] ?? [];
    $seen = [];
    $total = 0; $active = 0; $inactive = 0; $submitted = 0; $notSubmitted = 0; $empty = 0; $draft = 0; $pending = 0;
    foreach (($dashboard['awardees'] ?? []) as $row) {
        $ownerId = (string)($row['ownerId'] ?? '');
        if ($ownerId !== '' && isset($seen[$ownerId])) continue;
        if ($ownerId !== '') $seen[$ownerId] = true;
        $total++;
        $isActive = array_key_exists('isActive', $row)
            ? (bool)$row['isActive']
            : (!empty($row['accountActive']) && (($row['scholarshipStatus'] ?? 'aktif') !== 'nonaktif'));
        if ($isActive) $active++; else $inactive++;
        if (!empty($row['hasSubmitted'])) $submitted++; else $notSubmitted++;
        $st = (string)($row['status'] ?? 'empty');
        if ($st === 'empty') $empty++;
        elseif ($st === 'draf') $draft++;
        if (!empty($row['needsReview'])) $pending++;
    }
    return [
        'total' => isset($summary['total']) ? (int)$summary['total'] : $total,
        'active' => isset($summary['active']) ? (int)$summary['active'] : $active,
        'inactive' => isset($summary['inactive']) ? (int)$summary['inactive'] : $inactive,
        'submitted' => isset($summary['submitted']) ? (int)$summary['submitted'] : $submitted,
        'notSubmitted' => isset($summary['notSubmitted']) ? (int)$summary['notSubmitted'] : $notSubmitted,
        'empty' => isset($summary['empty']) ? (int)$summary['empty'] : $empty,
        'draft' => isset($summary['draft']) ? (int)$summary['draft'] : $draft,
        'pending' => isset($summary['pending']) ? (int)$summary['pending'] : $pending,
    ];
}

function coordinator_preview_dashboard(array $state, ?array $activePeriod, ?string $selectedPeriod): array {
    $periodsMap = [];
    foreach (($state['periods'] ?? []) as $p) {
        $key = sprintf('%04d-%02d', (int)$p['year'], (int)$p['month']);
        if (!isset($periodsMap[$key])) {
            $nextMonth = strtotime(sprintf('%04d-%02d-10 00:00:00', (int)$p['year'], (int)$p['month']).' +1 month');
            $periodsMap[$key] = [
                'id' => $key,
                'month' => (int)$p['month'],
                'year' => (int)$p['year'],
                'opensAt' => sprintf('%04d-%02d-01T00:00:00+07:00', (int)$p['year'], (int)$p['month']),
                'cutoff' => date('c', $nextMonth),
                'deadline' => date('c', $nextMonth - 60),
            ];
        }
    }
    krsort($periodsMap);
    $periods = array_values($periodsMap);
    $activeKey = $activePeriod ? sprintf('%04d-%02d', (int)$activePeriod['year'], (int)$activePeriod['month']) : null;
    $activeId = ($activeKey && isset($periodsMap[$activeKey])) ? $activeKey : ($periods[0]['id'] ?? null);
    $selectedId = ($selectedPeriod && isset($periodsMap[$selectedPeriod])) ? $selectedPeriod : $activeId;
    $statusMap = ['draft' => 'draf', 'submitted' => 'diajukan', 'review' => 'diajukan', 'revision' => 'perlu_revisi', 'approved' => 'disetujui', 'rejected' => 'ditolak'];
    $awardees = [];
    foreach (($state['profiles'] ?? []) as $ownerId => $profile) {
        $match = null;
        foreach (($state['periods'] ?? []) as $p) {
            if ((string)$p['ownerId'] === (string)$ownerId && sprintf('%04d-%02d', (int)$p['year'], (int)$p['month']) === $selectedId) {
                $match = $p;
                break;
            }
        }
        $latestAcademic = null; $verifiedAcademic = null;
        foreach (($state['transcripts'] ?? []) as $t) {
            if ((string)($t['ownerId'] ?? '') !== (string)$ownerId) continue;
            if (!$latestAcademic || (int)$t['semester'] >= (int)$latestAcademic['semester']) $latestAcademic = $t;
            if (($t['status'] ?? '') === 'approved' && (!$verifiedAcademic || (int)$t['semester'] >= (int)$verifiedAcademic['semester'])) $verifiedAcademic = $t;
        }
        $academic = $latestAcademic ? [
            'id' => (string)($latestAcademic['id'] ?? 'khs-preview'),
            'semester' => (int)$latestAcademic['semester'],
            'name' => (string)($latestAcademic['fileName'] ?? ('KHS_Semester_'.$latestAcademic['semester'].'.pdf')),
            'ips' => isset($latestAcademic['ips']) ? number_format((float)$latestAcademic['ips'], 2, '.', '') : (isset($latestAcademic['gpa']) ? number_format((float)$latestAcademic['gpa'], 2, '.', '') : '3.50'),
            'gpa' => isset($latestAcademic['gpa']) ? number_format((float)$latestAcademic['gpa'], 2, '.', '') : '3.50',
            'status' => (string)($latestAcademic['status'] ?? 'submitted'),
            'verifiedIps' => $verifiedAcademic ? number_format((float)($verifiedAcademic['ips'] ?? $verifiedAcademic['gpa'] ?? 0), 2, '.', '') : null,
            'verifiedGpa' => $verifiedAcademic ? number_format((float)($verifiedAcademic['gpa'] ?? 0), 2, '.', '') : null,
            'verifiedSemester' => $verifiedAcademic ? (int)$verifiedAcademic['semester'] : null,
        ] : null;
        $rawStatus = $match ? ($statusMap[$match['reportStatus'] ?? 'draft'] ?? 'draf') : 'empty';
        $hasSubmitted = $match && (!empty($match['submittedAt']) || in_array($rawStatus, ['diajukan', 'perlu_revisi', 'disetujui', 'ditolak'], true));
        $needsReview = $rawStatus === 'diajukan';
        $awardees[] = [
            'ownerId' => (string)$ownerId,
            'fullName' => (string)($profile['fullName'] ?? $ownerId),
            'registrationNumber' => (string)($profile['registrationNumber'] ?? ''),
            'university' => (string)($profile['university'] ?? ''),
            'studentNumber' => (string)($profile['studentNumber'] ?? ''),
            'studyProgram' => (string)($profile['studyProgram'] ?? ''),
            'studyLevel' => (string)($profile['studyLevel'] ?? 'S1'),
            'sponsor' => (string)($profile['sponsor'] ?? ''),
            'scholarshipStatus' => (string)($profile['scholarshipStatus'] ?? 'aktif'),
            'accountActive' => array_key_exists('accountActive', $profile) ? (bool)$profile['accountActive'] : true,
            'isActive' => (array_key_exists('accountActive', $profile) ? (bool)$profile['accountActive'] : true) && ((string)($profile['scholarshipStatus'] ?? 'aktif') !== 'nonaktif'),
            'reportId' => $match['reportId'] ?? ($match['id'] ?? null),
            'detailId' => $match['id'] ?? null,
            'hasSubmitted' => $hasSubmitted,
            'submissionNumber' => $hasSubmitted ? 1 : 0,
            'submittedAt' => $match['submittedAt'] ?? null,
            'status' => $rawStatus,
            'needsReview' => $needsReview,
            'coordinatorDecision' => $rawStatus === 'disetujui' ? 'disetujui' : null,
            'financeDocuments' => $match['financeDocuments'] ?? [],
            'academic' => $academic,
        ];
    }
    usort($awardees, static fn($a, $b) => [$a['fullName'], $a['ownerId']] <=> [$b['fullName'], $b['ownerId']]);
    $activeCount = count(array_filter($awardees, static fn($r) => !empty($r['isActive'])));
    $submitted = count(array_filter($awardees, static fn($r) => $r['hasSubmitted']));
    $emptyCount = count(array_filter($awardees, static fn($r) => $r['status'] === 'empty'));
    $draftCount = count(array_filter($awardees, static fn($r) => $r['status'] === 'draf'));
    $pending = count(array_filter($awardees, static fn($r) => $r['needsReview']));
    return [
        'activePeriodId' => $activeId,
        'selectedPeriodId' => $selectedId,
        'now' => date('c'),
        'periods' => $periods,
        'summary' => [
            'total' => count($awardees),
            'active' => $activeCount,
            'inactive' => count($awardees) - $activeCount,
            'submitted' => $submitted,
            'notSubmitted' => count($awardees) - $submitted,
            'empty' => $emptyCount,
            'draft' => $draftCount,
            'pending' => $pending,
        ],
        'awardees' => $awardees,
    ];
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
