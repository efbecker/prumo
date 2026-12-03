<?php

declare(strict_types=1);

namespace Prumo\Auth;

use Prumo\Core\Session;
use Prumo\Repositories\UserRepository;

/**
 * Autenticação: Argon2id, regeneração de sessão e usuário atual.
 */
final class Auth
{
    public const MIN_PASSWORD = 10;
    public const MAX_PASSWORD = 1024;

    /** @var array<string,mixed>|null|false false = ainda não carregado */
    private static array|null|false $user = false;

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536, // 64 MiB
            'time_cost'   => 4,
            'threads'     => 1,
        ]);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]);
    }

    /** @return list<string> mensagens de erro (vazia = senha aceita) */
    public static function validatePassword(string $password, string $confirm): array
    {
        $errors = [];
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            $errors[] = 'A senha precisa ter pelo menos ' . self::MIN_PASSWORD . ' caracteres.';
        }
        if (strlen($password) > self::MAX_PASSWORD) {
            $errors[] = 'A senha é longa demais.';
        }
        if ($password !== $confirm) {
            $errors[] = 'A confirmação não confere com a senha.';
        }
        return $errors;
    }

    /**
     * Tenta autenticar. Usa um hash fictício quando o e-mail não existe para
     * que o tempo de resposta não revele quais contas estão cadastradas.
     * @return array<string,mixed>|null
     */
    public static function attempt(string $email, string $password): ?array
    {
        $repo = new UserRepository();
        $user = $repo->findByEmailWithHash($email);

        static $dummy = null;
        $dummy ??= self::hashPassword('prumo-dummy-password');

        $valid = password_verify($password, $user['password_hash'] ?? $dummy);
        if (!$user || !$valid || !$user['is_active']) {
            return null;
        }
        if (self::needsRehash($user['password_hash'])) {
            $repo->updatePassword((int) $user['id'], self::hashPassword($password));
        }
        unset($user['password_hash']);
        return $user;
    }

    /** @param array<string,mixed> $user */
    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        Session::set('auth_at', time());
        (new UserRepository())->touchLogin((int) $user['id']);
        self::$user = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
    }

    /**
     * Usuário atual, relido do banco a cada requisição (papel e status
     * sempre atualizados — uma conta desativada perde o acesso na hora).
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$user !== false) {
            return self::$user;
        }
        $id = session_status() === PHP_SESSION_ACTIVE ? Session::get('user_id') : null;
        if (!is_int($id)) {
            return self::$user = null;
        }
        $user = (new UserRepository())->findById($id);
        if (!$user || !$user['is_active']) {
            Session::forget('user_id');
            return self::$user = null;
        }
        return self::$user = $user;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? null) === 'admin';
    }
}
