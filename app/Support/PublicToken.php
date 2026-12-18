<?php

namespace App\Support;

/**
 * Token of the public link of a work order: 32 random bytes in base64url (43
 * characters). Only its SHA-256 is searched; the token itself is stored
 * encrypted so the QR and the link can be printed again.
 */
final class PublicToken
{
    public const LENGTH = 43;

    /**
     * @return array{token: string, hash: string}
     */
    public static function generate(): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return ['token' => $token, 'hash' => self::hash($token)];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{'.self::LENGTH.'}\z/', $token) === 1;
    }
}
