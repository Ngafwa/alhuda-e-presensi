<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Layanan Kriptografi Dynamic QR Code berbasis HMAC-SHA256
 * Menggunakan rotasi slot waktu 30 detik + grace window 5 detik
 * dan perbandingan tanda tangan waktu-konstan (hash_equals).
 */
class QrCryptoService
{
    public static function computeSignature(
        string $sessionSalt,
        int $sessionId,
        int $classId,
        int $slot,
        string $nonce
    ): string {
        $payload = sprintf('v1|%d|%d|%d|%s|%s', $sessionId, $classId, $slot, $nonce, $sessionSalt);
        return hash_hmac('sha256', $payload, getQrHmacSecret());
    }

    public static function issueSessionToken(PDO $pdo, array $session, int $currentMs): array
    {
        $slot = intdiv($currentMs, QR_INTERVAL_MS);
        $currentSlot = isset($session['current_slot']) ? (int) $session['current_slot'] : null;
        $nonce = (string) ($session['current_nonce'] ?? '');

        if ($currentSlot !== $slot || $nonce === '') {
            $newNonce = bin2hex(random_bytes(5));
            $prevSlot = $currentSlot;
            $prevNonce = $nonce !== '' ? $nonce : null;
            $prevValidUntil = $currentSlot !== null ? (($currentSlot + 1) * QR_INTERVAL_MS) + QR_GRACE_WINDOW_MS : null;

            $stmt = $pdo->prepare(
                'UPDATE attendance_sessions
                 SET current_slot = :slot,
                     current_nonce = :nonce,
                     prev_slot = :prev_slot,
                     prev_nonce = :prev_nonce,
                     prev_slot_valid_until = :prev_until
                 WHERE id = :id'
            );
            $stmt->execute([
                ':slot' => $slot,
                ':nonce' => $newNonce,
                ':prev_slot' => $prevSlot,
                ':prev_nonce' => $prevNonce,
                ':prev_until' => $prevValidUntil,
                ':id' => (int) $session['id'],
            ]);
            $nonce = $newNonce;
        }

        $sig = self::computeSignature(
            (string) $session['session_salt'],
            (int) $session['id'],
            (int) $session['class_id'],
            $slot,
            $nonce
        );

        $token = sprintf('v1.%d.%d.%s.%s', (int) $session['id'], $slot, $nonce, $sig);
        $expiresAtMs = ($slot + 1) * QR_INTERVAL_MS;

        return [
            'token' => $token,
            'slot' => $slot,
            'expiresAtMs' => $expiresAtMs,
            'remainingMs' => max(0, $expiresAtMs - $currentMs),
        ];
    }

    public static function parseToken(string $token): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 5 || $parts[0] !== 'v1') {
            return null;
        }
        if (!ctype_digit($parts[1]) || !ctype_digit($parts[2])) {
            return null;
        }
        if (!preg_match('/^[a-f0-9]{10}$/i', $parts[3]) || !preg_match('/^[a-f0-9]{64}$/i', $parts[4])) {
            return null;
        }

        return [
            'sessionId' => (int) $parts[1],
            'slot' => (int) $parts[2],
            'nonce' => strtolower($parts[3]),
            'signature' => strtolower($parts[4]),
        ];
    }

    public static function verifySignature(string $expectedHex, string $providedHex): bool
    {
        if (strlen($expectedHex) !== 64 || strlen($providedHex) !== 64) {
            return false;
        }
        return hash_equals(strtolower($expectedHex), strtolower($providedHex));
    }
}
