<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/DcmSortService.php';

try {
    $pdo = getDbConnection();
    $user = AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER', 'VIEWER']);

    $classIdParam = isset($_GET['classId']) && $_GET['classId'] !== '' ? (int) $_GET['classId'] : null;

    // Daftar kelas untuk filter dropdown
    $classesStmt = $pdo->query('SELECT id, code, name, academic_year AS academicYear FROM classes ORDER BY name ASC');
    $classes = $classesStmt->fetchAll();

    // Agregasi presensi per siswa dari MySQL untuk perhitungan SPK DCMSort
    $sql = "
        SELECT
            u.id AS studentId,
            u.full_name AS fullName,
            u.username AS nis,
            c.id AS classId,
            c.name AS className,
            COUNT(ar.id) AS totalSessions,
            SUM(CASE WHEN ar.status = 'HADIR' THEN 1 ELSE 0 END) AS hadirCount,
            SUM(CASE WHEN ar.status = 'TERLAMBAT' THEN 1 ELSE 0 END) AS terlambatCount,
            SUM(CASE WHEN ar.status = 'IZIN' THEN 1 ELSE 0 END) AS izinCount,
            SUM(CASE WHEN ar.status = 'SAKIT' THEN 1 ELSE 0 END) AS sakitCount,
            SUM(CASE WHEN ar.status = 'ALPHA' THEN 1 ELSE 0 END) AS alphaCount
        FROM users u
        INNER JOIN class_enrollments ce ON ce.student_id = u.id
        INNER JOIN classes c ON c.id = ce.class_id
        LEFT JOIN attendance_sessions s ON s.class_id = c.id
        LEFT JOIN attendance_records ar ON ar.session_id = s.id AND ar.student_id = u.id
        WHERE u.role = 'STUDENT' AND u.is_active = 1
    ";
    $params = [];
    if ($classIdParam !== null) {
        $sql .= ' AND c.id = :class_id';
        $params[':class_id'] = $classIdParam;
    }
    $sql .= ' GROUP BY u.id, u.full_name, u.username, c.id, c.name ORDER BY u.full_name ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $studentAgg = $stmt->fetchAll();

    // Hitung SPK DCMSort di backend PHP
    $dcmsort = DcmSortService::evaluate($studentAgg);

    // Hitung KPI ringkasan kehadiran global
    $kpi = [
        'totalStudents' => count($studentAgg),
        'totalRecords' => 0,
        'hadir' => 0,
        'terlambat' => 0,
        'izin' => 0,
        'sakit' => 0,
        'alpha' => 0,
        'attendanceRate' => 0.0,
    ];
    foreach ($studentAgg as $row) {
        $kpi['totalRecords'] += (int) $row['totalSessions'];
        $kpi['hadir'] += (int) $row['hadirCount'];
        $kpi['terlambat'] += (int) $row['terlambatCount'];
        $kpi['izin'] += (int) $row['izinCount'];
        $kpi['sakit'] += (int) $row['sakitCount'];
        $kpi['alpha'] += (int) $row['alphaCount'];
    }
    if ($kpi['totalRecords'] > 0) {
        $kpi['attendanceRate'] = round((($kpi['hadir'] + $kpi['terlambat']) / $kpi['totalRecords']) * 100, 1);
    }

    // Ringkasan per kelas
    $classSummarySql = "
        SELECT
            c.id,
            c.code,
            c.name,
            COUNT(DISTINCT ce.student_id) AS studentCount,
            COUNT(ar.id) AS totalRecords,
            SUM(CASE WHEN ar.status IN ('HADIR', 'TERLAMBAT') THEN 1 ELSE 0 END) AS presentCount,
            SUM(CASE WHEN ar.status = 'ALPHA' THEN 1 ELSE 0 END) AS alphaCount
        FROM classes c
        LEFT JOIN class_enrollments ce ON ce.class_id = c.id
        LEFT JOIN attendance_sessions s ON s.class_id = c.id
        LEFT JOIN attendance_records ar ON ar.session_id = s.id
        GROUP BY c.id, c.code, c.name
        ORDER BY c.name ASC
    ";
    $classSummaries = $pdo->query($classSummarySql)->fetchAll();
    foreach ($classSummaries as &$cs) {
        $tot = (int) $cs['totalRecords'];
        $pres = (int) $cs['presentCount'];
        $cs['attendanceRate'] = $tot > 0 ? round(($pres / $tot) * 100, 1) : 0.0;
    }
    unset($cs);

    // Log audit keamanan terbaru
    $auditSql = "
        SELECT
            a.id,
            a.action,
            a.reason_code AS reasonCode,
            a.detail,
            a.client_ip AS clientIp,
            a.created_at AS createdAt,
            u.full_name AS userName,
            u.username AS userNis
        FROM audit_logs a
        LEFT JOIN users u ON u.id = a.user_id
        ORDER BY a.created_at DESC
        LIMIT 20
    ";
    $auditLogs = $pdo->query($auditSql)->fetchAll();

    sendJson([
        'user' => $user,
        'classes' => $classes,
        'kpi' => $kpi,
        'classSummaries' => $classSummaries,
        'dcmsort' => $dcmsort,
        'auditLogs' => $auditLogs,
        'serverNowMs' => nowMs(),
    ]);
} catch (Throwable $e) {
    sendJson([
        'error' => 'SERVER_ERROR',
        'message' => 'Gagal memuat dashboard DCMSort: ' . $e->getMessage(),
    ], 500);
}
