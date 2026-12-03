<?php

declare(strict_types=1);

namespace Prumo\Auth;

use Prumo\Core\Database;

/**
 * Tokens de redefinição de senha.
 *  - token = random_bytes(32) em hexadecimal (256 bits), enviado só por e-mail;
 *  - no banco fica apenas SHA-256(token);
 *  - expira em 30 minutos e é invalidado no primeiro uso.
 */
final class PasswordReset
{
    public const TTL_MINUTES = 30;

    /** Cria um token novo (invalidando os anteriores) e o devolve em claro. */
    public function create(int $userId, string $ip): string
    {
        $token = bin2hex(random_bytes(32));
        Database::transaction(function (\PDO $pdo) use ($userId, $ip, $token): void {
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = :uid AND used_at IS NULL')
                ->execute(['uid' => $userId]);
            $pdo->prepare(
                "INSERT INTO password_resets (user_id, token_hash, expires_at, requested_ip)
                 VALUES (:uid, :hash, now() + interval '" . self::TTL_MINUTES . " minutes', CAST(:ip AS inet))"
            )->execute(['uid' => $userId, 'hash' => hash('sha256', $token), 'ip' => $ip]);
        });
        return $token;
    }

    public static function isWellFormed(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
    }

    /** @return array<string,mixed>|null registro válido (não usado e não expirado) */
    public function findValid(string $token): ?array
    {
        if (!self::isWellFormed($token)) {
            return null;
        }
        return Database::one(
            'SELECT pr.id, pr.user_id, u.email, u.name
               FROM password_resets pr
               JOIN users u ON u.id = pr.user_id AND u.is_active
              WHERE pr.token_hash = :hash AND pr.used_at IS NULL AND pr.expires_at > now()',
            ['hash' => hash('sha256', $token)]
        );
    }

    /**
     * Consome o token e grava a nova senha de forma atômica.
     * Retorna o id do usuário ou null se o token for inválido/expirado.
     */
    public function consume(string $token, string $newPasswordHash): ?int
    {
        if (!self::isWellFormed($token)) {
            return null;
        }
        return Database::transaction(function (\PDO $pdo) use ($token, $newPasswordHash): ?int {
            $stmt = $pdo->prepare(
                'SELECT id, user_id FROM password_resets
                  WHERE token_hash = :hash AND used_at IS NULL AND expires_at > now()
                  FOR UPDATE'
            );
            $stmt->execute(['hash' => hash('sha256', $token)]);
            $row = $stmt->fetch();
            if (!$row) {
                return null;
            }
            $pdo->prepare('UPDATE password_resets SET used_at = now() WHERE id = :id')->execute(['id' => $row['id']]);
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = :uid AND id <> :id')
                ->execute(['uid' => $row['user_id'], 'id' => $row['id']]);
            $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :uid')
                ->execute(['hash' => $newPasswordHash, 'uid' => $row['user_id']]);
            return (int) $row['user_id'];
        });
    }

    public static function purgeOld(): int
    {
        return Database::run(
            "DELETE FROM password_resets WHERE expires_at < now() - interval '1 day' OR used_at < now() - interval '1 day'"
        )->rowCount();
    }
}
