<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

final class UserRepository
{
    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        return Database::one(
            'SELECT id, name, email, role, is_active, last_login_at, created_at FROM users WHERE id = :id',
            ['id' => $id]
        );
    }

    /** @return array<string,mixed>|null inclui password_hash */
    public function findByEmailWithHash(string $email): ?array
    {
        return Database::one(
            'SELECT id, name, email, role, is_active, password_hash FROM users WHERE email = :email',
            ['email' => self::normalizeEmail($email)]
        );
    }

    public function emailExists(string $email): bool
    {
        return (bool) Database::one('SELECT 1 FROM users WHERE email = :email', ['email' => self::normalizeEmail($email)]);
    }

    /**
     * Cria o usuário. O PRIMEIRO usuário do sistema vira administrador.
     * Um advisory lock de transação serializa cadastros simultâneos, de modo
     * que nunca existam dois "primeiros usuários".
     */
    public function create(string $name, string $email, string $passwordHash, ?string $forceRole = null): array
    {
        return Database::transaction(function (\PDO $pdo) use ($name, $email, $passwordHash, $forceRole): array {
            $pdo->query("SELECT pg_advisory_xact_lock(hashtext('prumo:first-user'))");
            $hasUsers = (bool) $pdo->query('SELECT EXISTS (SELECT 1 FROM users)')->fetchColumn();
            $role = $forceRole ?? ($hasUsers ? 'parent' : 'admin');

            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (:name, :email, :hash, :role)
                 RETURNING id, name, email, role'
            );
            $stmt->execute([
                'name'  => $name,
                'email' => self::normalizeEmail($email),
                'hash'  => $passwordHash,
                'role'  => $role,
            ]);
            return $stmt->fetch();
        });
    }

    public function updatePassword(int $id, string $hash): void
    {
        Database::run('UPDATE users SET password_hash = :hash WHERE id = :id', ['hash' => $hash, 'id' => $id]);
    }

    public function touchLogin(int $id): void
    {
        Database::run('UPDATE users SET last_login_at = now() WHERE id = :id', ['id' => $id]);
    }

    public function setRole(int $id, string $role): void
    {
        Database::run('UPDATE users SET role = :role WHERE id = :id', ['role' => $role, 'id' => $id]);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
