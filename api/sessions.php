<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/AuthService.php';
require_once __DIR__ . '/../services/QrCryptoService.php';

try {
    $pdo = getDbConnection();
    $action = (string) ($_GET['action'] ?? 'list');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    // Daftar sesi presensi aktif & terbaru
    if ($action === 'list' && $method === 'GET') {
        AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER', 'VIEWER', 'STUDENT']);
        $rows = $pdo->query(
            "SELECT
                s.id,
                s.class_id AS classId,
                c.name AS className,
                s.subject_name AS subjectName,
                s.status,
                s.opened_at AS openedAt,
                s.closes_at AS closesAt,
                s.late_after_minutes AS lateAfterMinutes,
                u.full_name AS teacherName,
                (SELECT COUNT(*) FROM attendance_records ar WHERE ar.session_id = s.id AND ar.status IN ('HADIR','TERLAMBAT')) AS presentCount,
                (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id = s.class_id) AS totalStudents
             FROM attendance_sessions s
             INNER JOIN classes c ON c.id = s.class_id
             INNER JOIN users u ON u.id = s.teacher_id
             ORDER BY s.opened_at DESC
             LIMIT 25"
        )->fetchAll();
        sendJson(['sessions' => $rows, 'serverNowMs' => nowMs()]);
    }

    // Membuka sesi presensi baru (Admin / Guru)
    if ($action === 'open' && $method === 'POST') {
        $user = AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER']);
        $body = readJsonBody();
        $classId = (int) ($body['classId'] ?? 0);
        $subjectName = trim((string) ($body['subjectName'] ?? 'Presensi Harian'));
        $durationMinutes = max(10, min(240, (int) ($body['durationMinutes'] ?? 45)));
        $lateAfterMinutes = max(5, min(60, (int) ($body['lateAfterMinutes'] ?? 15)));

        if ($classId <= 0 || $subjectName === '') {
            sendJson(['error' => 'VALIDATION_ERROR', 'message' => 'Kelas dan nama sesi wajib diisi.'], 400);
        }

        $now = nowMs();
        $closesAt = $now + ($durationMinutes * 60 * 1000);
        $salt = bin2hex(random_bytes(24));

        $stmt = $pdo->prepare(
            "INSERT INTO attendance_sessions
             (class_id, teacher_id, subject_name, status, opened_at, late_after_minutes, closes_at, session_salt)
             VALUES (:class_id, :teacher_id, :subject, 'ACTIVE', :opened_at, :late_min, :closes_at, :salt)"
        );
        $stmt->execute([
            ':class_id' => $classId,
            ':teacher_id' => $user['id'],
            ':subject' => $subjectName,
            ':opened_at' => $now,
            ':late_min' => $lateAfterMinutes,
            ':closes_at' => $closesAt,
            ':salt' => $salt,
        ]);

        $sessionId = (int) $pdo->lastInsertId();
        $session = $pdo->query("SELECT * FROM attendance_sessions WHERE id = {$sessionId}")->fetch();
        $qr = QrCryptoService::issueSessionToken($pdo, $session, $now);

        sendJson([
            'sessionId' => $sessionId,
            'qr' => $qr,
            'message' => 'Sesi presensi berhasil dibuka.',
        ], 201);
    }

    // Mengambil token Dynamic QR HMAC-SHA256 terbaru untuk sesi aktif
    if ($action === 'qr' && $method === 'GET') {
        AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER']);
        $sessionId = (int) ($_GET['sessionId'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM attendance_sessions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $sessionId]);
        $session = $stmt->fetch();

        if (!$session || $session['status'] !== 'ACTIVE') {
            sendJson(['error' => 'SESSION_NOT_ACTIVE', 'message' => 'Sesi presensi tidak aktif.'], 404);
        }

        $qr = QrCryptoService::issueSessionToken($pdo, $session, nowMs());
        sendJson(['sessionId' => $sessionId, 'qr' => $qr]);
    }

    // Pemindaian presensi siswa (via NIS oleh petugas/guru atau token QR oleh siswa)
    if ($action === 'scan' && $method === 'POST') {
        $actor = AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER', 'STUDENT']);
        $body = readJsonBody();
        $sessionId = (int) ($body['sessionId'] ?? 0);
        $qrToken = trim((string) ($body['qrToken'] ?? ''));
        $nisInput = trim((string) ($body['nis'] ?? ''));
        $statusOverride = strtoupper(trim((string) ($body['status'] ?? '')));
        $note = trim((string) ($body['note'] ?? ''));

        $now = nowMs();

        // Mode 1: Siswa memindai Dynamic QR Code
        if ($qrToken !== '') {
            $parsed = QrCryptoService::parseToken($qrToken);
            if (!$parsed) {
                AuthService::logAudit($pdo, [
                    'userId' => $actor['id'],
                    'action' => 'SCAN_REJECTED',
                    'reasonCode' => 'MALFORMED_TOKEN',
                    'detail' => 'Format token QR tidak valid.',
                    'tokenSnippet' => substr($qrToken, 0, 32),
                ]);
                sendJson(['error' => 'MALFORMED_TOKEN', 'message' => 'Format token QR tidak valid.'], 400);
            }

            $stmt = $pdo->prepare('SELECT * FROM attendance_sessions WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $parsed['sessionId']]);
            $session = $stmt->fetch();
            if (!$session || $session['status'] !== 'ACTIVE') {
                sendJson(['error' => 'SESSION_CLOSED', 'message' => 'Sesi presensi sudah ditutup.'], 400);
            }

            $expectedSig = QrCryptoService::computeSignature(
                (string) $session['session_salt'],
                (int) $session['id'],
                (int) $session['class_id'],
                $parsed['slot'],
                $parsed['nonce']
            );
            if (!QrCryptoService::verifySignature($expectedSig, $parsed['signature'])) {
                AuthService::logAudit($pdo, [
                    'sessionId' => (int) $session['id'],
                    'userId' => $actor['id'],
                    'action' => 'SCAN_REJECTED',
                    'reasonCode' => 'INVALID_SIGNATURE',
                    'detail' => 'Tanda tangan HMAC-SHA256 tidak valid.',
                    'tokenSnippet' => substr($qrToken, 0, 32),
                ]);
                sendJson(['error' => 'INVALID_SIGNATURE', 'message' => 'Tanda tangan QR tidak valid.'], 403);
            }

            $validCurrent = ((int) $session['current_slot'] === $parsed['slot']
                && (string) $session['current_nonce'] === $parsed['nonce']);
            $validGrace = ((int) $session['prev_slot'] === $parsed['slot']
                && (string) $session['prev_nonce'] === $parsed['nonce']
                && $now <= (int) $session['prev_slot_valid_until']);

            if (!$validCurrent && !$validGrace) {
                AuthService::logAudit($pdo, [
                    'sessionId' => (int) $session['id'],
                    'userId' => $actor['id'],
                    'action' => 'SCAN_REJECTED',
                    'reasonCode' => 'TOKEN_EXPIRED',
                    'detail' => 'Token QR kedaluwarsa (melebihi rotasi 30 detik + 5 detik grace window).',
                    'tokenSnippet' => substr($qrToken, 0, 32),
                ]);
                sendJson(['error' => 'TOKEN_EXPIRED', 'message' => 'Token QR sudah kedaluwarsa. Pindai kode terbaru.'], 400);
            }

            $sessionId = (int) $session['id'];
            $studentId = $actor['id'];
            $lateLimitMs = (int) $session['opened_at'] + ((int) $session['late_after_minutes'] * 60 * 1000);
            $finalStatus = $now > $lateLimitMs ? 'TERLAMBAT' : 'HADIR';
        } else {
            // Mode 2: Petugas Piket / Guru memindai NIS atau input manual status
            if (!in_array($actor['role'], ['ADMIN', 'TEACHER'], true)) {
                sendJson(['error' => 'FORBIDDEN', 'message' => 'Hanya guru/admin yang dapat mencatat presensi via NIS.'], 403);
            }
            if ($sessionId <= 0 || $nisInput === '') {
                sendJson(['error' => 'VALIDATION_ERROR', 'message' => 'Sesi dan NIS siswa wajib diisi.'], 400);
            }

            $sStmt = $pdo->prepare('SELECT * FROM attendance_sessions WHERE id = :id LIMIT 1');
            $sStmt->execute([':id' => $sessionId]);
            $session = $sStmt->fetch();
            if (!$session) {
                sendJson(['error' => 'NOT_FOUND', 'message' => 'Sesi presensi tidak ditemukan.'], 404);
            }

            $uStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE LOWER(username) = LOWER(:nis) AND role = 'STUDENT' LIMIT 1");
            $uStmt->execute([':nis' => $nisInput]);
            $student = $uStmt->fetch();
            if (!$student) {
                sendJson(['error' => 'STUDENT_NOT_FOUND', 'message' => 'NIS siswa tidak ditemukan.'], 404);
            }

            $studentId = (int) $student['id'];
            $allowedStatuses = ['HADIR', 'TERLAMBAT', 'IZIN', 'SAKIT', 'ALPHA'];
            if (in_array($statusOverride, $allowedStatuses, true)) {
                $finalStatus = $statusOverride;
            } else {
                $lateLimitMs = (int) $session['opened_at'] + ((int) $session['late_after_minutes'] * 60 * 1000);
                $finalStatus = $now > $lateLimitMs ? 'TERLAMBAT' : 'HADIR';
            }
        }

        $upsert = $pdo->prepare(
            "INSERT INTO attendance_records
             (session_id, student_id, status, scanned_at, marked_by_user_id, note, client_ip, updated_at)
             VALUES (:sid, :uid, :status, :scanned_at, :marked_by, :note, :ip, :updated_at)
             ON DUPLICATE KEY UPDATE
               status = VALUES(status),
               marked_by_user_id = VALUES(marked_by_user_id),
               note = VALUES(note),
               updated_at = VALUES(updated_at)"
        );
        $upsert->execute([
            ':sid' => $sessionId,
            ':uid' => $studentId,
            ':status' => $finalStatus,
            ':scanned_at' => in_array($finalStatus, ['HADIR', 'TERLAMBAT'], true) ? $now : null,
            ':marked_by' => $actor['id'],
            ':note' => $note !== '' ? $note : null,
            ':ip' => getClientIp(),
            ':updated_at' => $now,
        ]);

        sendJson([
            'success' => true,
            'status' => $finalStatus,
            'message' => "Presensi berhasil dicatat sebagai {$finalStatus}.",
        ]);
    }

    // Menutup sesi presensi & otomatis menandai ALPHA bagi siswa yang belum presensi
    if ($action === 'close' && $method === 'POST') {
        $actor = AuthService::requireAuth($pdo, ['ADMIN', 'TEACHER']);
        $body = readJsonBody();
        $sessionId = (int) ($body['sessionId'] ?? 0);

        $stmt = $pdo->prepare('SELECT * FROM attendance_sessions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $sessionId]);
        $session = $stmt->fetch();
        if (!$session || $session['status'] !== 'ACTIVE') {
            sendJson(['error' => 'SESSION_NOT_ACTIVE', 'message' => 'Sesi tidak ditemukan atau sudah ditutup.'], 404);
        }

        $now = nowMs();
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE attendance_sessions SET status = 'CLOSED', closed_at = :closed_at WHERE id = :id")
            ->execute([':closed_at' => $now, ':id' => $sessionId]);

        $autoAlpha = $pdo->prepare(
            "INSERT IGNORE INTO attendance_records
             (session_id, student_id, status, scanned_at, marked_by_user_id, note, updated_at)
             SELECT :sid, ce.student_id, 'ALPHA', NULL, :marked_by, 'Otomatis Alpha saat sesi ditutup', :updated_at
             FROM class_enrollments ce
             WHERE ce.class_id = :class_id"
        );
        $autoAlpha->execute([
            ':sid' => $sessionId,
            ':marked_by' => $actor['id'],
            ':updated_at' => $now,
            ':class_id' => (int) $session['class_id'],
        ]);
        $pdo->commit();

        sendJson([
            'success' => true,
            'autoAlphaCount' => $autoAlpha->rowCount(),
            'message' => 'Sesi ditutup dan siswa yang belum hadir ditandai ALPHA otomatis.',
        ]);
    }

    sendJson(['error' => 'NOT_FOUND', 'message' => 'Endpoint sesi tidak ditemukan.'], 404);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJson(['error' => 'SERVER_ERROR', 'message' => $e->getMessage()], 500);
}
