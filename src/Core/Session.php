<?php

declare(strict_types=1);

namespace Prumo\Core;

/**
 * Sessão PHP endurecida: cookie HttpOnly + Secure + SameSite=Strict,
 * modo estrito (rejeita IDs não emitidos pelo servidor), expiração por
 * inatividade e tempo absoluto.
 */
final class Session
{
    private const IDLE_TIMEOUT = 7200;      // 2 h sem atividade
    private const ABSOLUTE_TIMEOUT = 43200; // 12 h no máximo

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = Env::bool('SESSION_SECURE', Env::get('APP_ENV', 'production') !== 'development');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.cookie_samesite', 'Strict');
        ini_set('session.gc_maxlifetime', (string) self::ABSOLUTE_TIMEOUT);

        // O prefixo __Host- obriga Secure, Path=/ e ausência de Domain.
        session_name($secure ? '__Host-prumo' : 'prumo_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        session_start();

        $now = time();
        $created = $_SESSION['_created'] ?? $now;
        $last = $_SESSION['_last'] ?? $now;
        if (($now - $last) > self::IDLE_TIMEOUT || ($now - $created) > self::ABSOLUTE_TIMEOUT) {
            self::destroy();
            session_start();
            $created = $now;
        }
        $_SESSION['_created'] = $created;
        $_SESSION['_last'] = $now;
    }

    /** Novo ID de sessão (chamar após login, logout e troca de privilégio). */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
        Csrf::rotate();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?: 'Strict',
            ]);
        }
        session_destroy();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Mensagem de uso único entre requisições. */
    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function pullFlash(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }

    /** @param array<string,mixed> $input */
    public static function flashInput(array $input): void
    {
        unset($input['password'], $input['password_confirm'], $input['_csrf']);
        $_SESSION['_old'] = $input;
    }

    /** @return array<string,mixed> */
    public static function pullOldInput(): array
    {
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
        return $old;
    }
}
