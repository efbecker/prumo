<?php

declare(strict_types=1);

namespace Prumo\Services;

use Prumo\Core\Env;

/**
 * Cifra segredos guardados no banco (ex.: senha SMTP) com AES-256-GCM.
 * A chave é derivada do APP_KEY do .env, que fica fora do banco: um dump do
 * PostgreSQL sozinho não revela a senha.
 */
final class SecretBox
{
    private const PREFIX = 'v1:';

    private static function key(): string
    {
        return hash_hmac('sha256', 'prumo:secretbox', Env::require('APP_KEY'), true);
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'prumo', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Falha ao cifrar o segredo.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '' || !str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'prumo');
        return $plain === false ? null : $plain;
    }
}
