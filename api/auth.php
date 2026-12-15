<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/AuthService.php';

try {
    $pdo = getDbConnection();
    $action = (string) ($_GET['action'] ?? 'me');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'login' && $method === 'POST') {
        $body = readJsonBody();
        $identifier = trim((string) ($body['identifier'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($identifier === '' || $password === '') {
            sendJson([
                'error' => 'VALIDATION_ERROR',
                'message' => 'Username/NIS dan kata sandi wajib diisi.',
            ], 400);
        }

        $stmt = $pdo->prepare(
            'SELECT id, full_name, username, email, password_hash, role, is_active, token_version
             FROM users
             WHERE LOWER(username) = LOWER(:id1) OR LOWER(email) = LOWER(:id2)
             LIMIT 1'
        );
        $stmt->execute([':id1' => $identifier, ':id2' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            AuthService::logAudit($pdo, [
                'action' => 'LOGIN_FAILED',
                'reasonCode' => 'BAD_CREDENTIALS',
                'detail' => 'Percobaan login gagal untuk identitas "' . substr($identifier, 0, 60) . '".',
            ]);
            sendJson([
                'error' => 'BAD_CREDENTIALS',
                'message' => 'Identitas atau kata sandi salah.',
            ], 401);
        }

        if ((int) $user['is_active'] !== 1) {
            sendJson([
                'error' => 'ACCOUNT_INACTIVE',
                'message' => 'Akun Anda sedang dinonaktifkan.',
            ], 403);
        }

        $hash = (string) $user['password_hash'];
        $trimmedPass = trim($password);
        $valid = password_verify($password, $hash)
            || ($trimmedPass !== '' && $trimmedPass !== $password && password_verify($trimmedPass, $hash));

        if (!$valid) {
            AuthService::logAudit($pdo, [
                'userId' => (int) $user['id'],
                'action' => 'LOGIN_FAILED',
                'reasonCode' => 'BAD_CREDENTIALS',
                'detail' => 'Kata sandi tidak cocok untuk pengguna ' . $user['username'] . '.',
            ]);
            sendJson([
                'error' => 'BAD_CREDENTIALS',
                'message' => 'Identitas atau kata sandi salah.',
            ], 401);
        }

        AuthService::startSecureSession();
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['token_version'] = (int) $user['token_version'];

        sendJson([
            'user' => [
                'id' => (int) $user['id'],
                'fullName' => (string) $user['full_name'],
                'username' => (string) $user['username'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role'],
            ],
            'serverNowMs' => nowMs(),
        ]);
    }

    if ($action === 'logout' && $method === 'POST') {
        $user = AuthService::currentUser($pdo);
        if ($user) {
            $pdo->prepare('UPDATE users SET token_version = token_version + 1 WHERE id = :id')
                ->execute([':id' => $user['id']]);
        }
        AuthService::startSecureSession();
        $_SESSION = [];
        session_destroy();
        sendJson(['success' => true]);
    }

    if ($action === 'me' && $method === 'GET') {
        $user = AuthService::currentUser($pdo);
        sendJson([
            'user' => $user,
            'serverNowMs' => nowMs(),
        ]);
    }

    sendJson(['error' => 'NOT_FOUND', 'message' => 'Aksi autentikasi tidak ditemukan.'], 404);
} catch (Throwable $e) {
    sendJson([
        'error' => 'SERVER_ERROR',
        'message' => 'Gagal memproses permintaan autentikasi: ' . $e->getMessage(),
    ], 500);
}
