<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/AuthService.php';

try {
    $pdo = getDbConnection();
    $action = (string) ($_GET['action'] ?? 'users');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    AuthService::requireAuth($pdo, ['ADMIN']);

    if ($action === 'users' && $method === 'GET') {
        $rows = $pdo->query(
            "SELECT u.id, u.full_name AS fullName, u.username, u.email, u.role, u.is_active AS isActive,
                    c.name AS className
             FROM users u
             LEFT JOIN class_enrollments ce ON ce.student_id = u.id
             LEFT JOIN classes c ON c.id = ce.class_id
             ORDER BY u.role ASC, u.full_name ASC"
        )->fetchAll();
        sendJson(['users' => $rows]);
    }

    if ($action === 'create_user' && $method === 'POST') {
        $body = readJsonBody();
        $fullName = trim((string) ($body['fullName'] ?? ''));
        $username = trim((string) ($body['username'] ?? ''));
        $email = trim(strtolower((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');
        $role = strtoupper(trim((string) ($body['role'] ?? 'STUDENT')));
        $classId = isset($body['classId']) && $body['classId'] !== '' ? (int) $body['classId'] : null;

        if ($fullName === '' || $username === '' || $email === '' || strlen($password) < 6) {
            sendJson(['error' => 'VALIDATION_ERROR', 'message' => 'Data pengguna belum lengkap (sandi minimal 6 karakter).'], 400);
        }
        if (!in_array($role, ['ADMIN', 'TEACHER', 'STUDENT', 'VIEWER'], true)) {
            sendJson(['error' => 'VALIDATION_ERROR', 'message' => 'Peran pengguna tidak valid.'], 400);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $salt = bin2hex(random_bytes(20));

        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, username, email, password_hash, role, is_active, card_salt)
             VALUES (:name, :user, :email, :hash, :role, 1, :salt)'
        );
        $stmt->execute([
            ':name' => $fullName,
            ':user' => $username,
            ':email' => $email,
            ':hash' => $hash,
            ':role' => $role,
            ':salt' => $salt,
        ]);
        $userId = (int) $pdo->lastInsertId();

        if ($role === 'STUDENT' && $classId !== null && $classId > 0) {
            $pdo->prepare('INSERT IGNORE INTO class_enrollments (class_id, student_id) VALUES (:cid, :uid)')
                ->execute([':cid' => $classId, ':uid' => $userId]);
        }

        sendJson(['success' => true, 'userId' => $userId, 'message' => 'Pengguna baru berhasil ditambahkan.'], 201);
    }

    sendJson(['error' => 'NOT_FOUND', 'message' => 'Endpoint admin tidak ditemukan.'], 404);
} catch (Throwable $e) {
    sendJson(['error' => 'SERVER_ERROR', 'message' => $e->getMessage()], 500);
}
