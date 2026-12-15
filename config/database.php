<?php
declare(strict_types=1);

/**
 * Konfigurasi Koneksi MySQL (PDO) & Pengaturan Sistem
 * Al-Huda E-Presensi & SPK DCMSort - MTs Ma'arif Al-Huda Wonoroto Magelang
 */

date_default_timezone_set('Asia/Jakarta');

const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'alhuda_epresensi';
const DB_USER = 'root';
const DB_PASS = '';

const QR_INTERVAL_MS = 30000;
const QR_GRACE_WINDOW_MS = 5000;

function getQrHmacSecret(): string
{
    $env = getenv('QR_HMAC_SECRET');
    if (is_string($env) && strlen(trim($env)) >= 16) {
        return trim($env);
    }
    return hash('sha256', __DIR__ . '|alhuda-epresensi-mts-wonoroto-2026');
}

function getDbConnection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: DB_HOST;
    $port = getenv('DB_PORT') ?: DB_PORT;
    $name = getenv('DB_NAME') ?: DB_NAME;
    $user = getenv('DB_USER') ?: DB_USER;
    $pass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : DB_PASS;

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function sendJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function getClientIp(): string
{
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($parts[0]);
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
}

function nowMs(): int
{
    return (int) round(microtime(true) * 1000);
}
