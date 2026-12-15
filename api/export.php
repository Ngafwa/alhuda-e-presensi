<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/DcmSortService.php';

try {
    $pdo = getDbConnection();
    AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER', 'VIEWER']);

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
        GROUP BY u.id, u.full_name, u.username, c.id, c.name
    ";
    $rows = $pdo->query($sql)->fetchAll();
    $dcmsort = DcmSortService::evaluate($rows);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Laporan_SPK_DCMSort_AlHuda_' . date('Ymd') . '.csv"');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM agar Excel langsung membaca karakter UTF-8 dengan rapi
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Peringkat',
        'NIS',
        'Nama Peserta Didik',
        'Kelas',
        'Alpha (C1)',
        'Terlambat (C2)',
        'Kehadiran % (C3)',
        'Izin/Sakit (C4)',
        'Utilitas Global U(a)',
        'Kelas DCMSort',
        'Kategori Prioritas',
        'Rekomendasi Pembinaan',
    ]);

    foreach ($dcmsort['rankings'] as $r) {
        fputcsv($out, [
            $r['rank'],
            $r['nis'],
            $r['fullName'],
            $r['className'],
            $r['alphaCount'],
            $r['terlambatCount'],
            $r['attendanceRate'],
            $r['izinSakitCount'],
            number_format((float) $r['globalUtility'], 4, '.', ''),
            $r['classCode'],
            $r['categoryLabel'],
            $r['recommendation'],
        ]);
    }
    fclose($out);
    exit;
} catch (Throwable $e) {
    sendJson(['error' => 'EXPORT_ERROR', 'message' => $e->getMessage()], 500);
}
