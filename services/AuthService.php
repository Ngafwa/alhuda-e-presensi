<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Layanan Autentikasi PHP Session & Audit Log Keamanan
 */
class AuthService
{
    public static function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 43200,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function currentUser(PDO $pdo): ?array
    {
        self::startSecureSession();
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT id, full_name, username, email, role, is_active, token_version
             FROM users
             WHERE id = :id AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || (int) $user['token_version'] !== (int) ($_SESSION['token_version'] ?? 0)) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'fullName' => (string) $user['full_name'],
            'username' => (string) $user['username'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }

    public static function requireAuth(PDO $pdo, array $allowedRoles = []): array
    {
        $user = self::currentUser($pdo);
        if (!$user) {
            sendJson([
                'error' => 'UNAUTHORIZED',
                'message' => 'Sesi tidak valid atau telah berakhir. Silakan masuk kembali.',
            ], 401);
        }

        if (!empty($allowedRoles) && !in_array($user['role'], $allowedRoles, true)) {
            sendJson([
                'error' => 'FORBIDDEN',
                'message' => 'Anda tidak memiliki hak akses untuk fitur ini.',
            ], 403);
        }

        return $user;
    }

    public static function logAudit(PDO $pdo, array $entry): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs
             (session_id, user_id, action, reason_code, detail, token_snippet, client_ip, user_agent, device_hash, created_at)
             VALUES
             (:session_id, :user_id, :action, :reason_code, :detail, :token_snippet, :client_ip, :user_agent, :device_hash, :created_at)'
        );
        $stmt->execute([
            ':session_id' => $entry['sessionId'] ?? null,
            ':user_id' => $entry['userId'] ?? null,
            ':action' => (string) ($entry['action'] ?? 'SYSTEM_EVENT'),
            ':reason_code' => (string) ($entry['reasonCode'] ?? 'INFO'),
            ':detail' => (string) ($entry['detail'] ?? ''),
            ':token_snippet' => $entry['tokenSnippet'] ?? null,
            ':client_ip' => getClientIp(),
            ':user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
            ':device_hash' => $entry['deviceHash'] ?? null,
            ':created_at' => nowMs(),
        ]);
    }
}
