<?php

declare(strict_types=1);

namespace Prumo\Auth;

use Prumo\Core\Database;
use Prumo\Core\Env;

/**
 * Limitação de tentativas persistida no PostgreSQL (tabela login_attempts).
 * Funciona entre processos/servidores e sobrevive a reinícios do Apache.
 *
 * O e-mail nunca é gravado em claro: usa-se HMAC-SHA256 com APP_KEY.
 */
final class RateLimiter
{
    /**
     * Limites por ação: [máx. por identificador, máx. por IP, janela em minutos, conta só falhas?]
     * @var array<string, array{0:int,1:int,2:int,3:bool}>
     */
    private const LIMITS = [
        'login'    => [5, 30, 15, true],
        'forgot'   => [3, 10, 30, false],
        'register' => [0, 5, 60, false],
        'reset'    => [0, 10, 30, true],
    ];

    public static function identifier(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), Env::require('APP_KEY'));
    }

    public function tooManyAttempts(string $action, ?string $identifier, string $ip): bool
    {
        [$maxIdent, $maxIp, $window, $failuresOnly] = self::LIMITS[$action];
        $failureClause = $failuresOnly ? 'AND success = FALSE' : '';
        $interval = $window . ' minutes';

        if ($identifier !== null && $maxIdent > 0) {
            $count = (int) Database::one(
                "SELECT count(*) AS n FROM login_attempts
                  WHERE action = :action AND identifier = :ident {$failureClause}
                    AND attempted_at > now() - CAST(:interval AS interval)",
                ['action' => $action, 'ident' => $identifier, 'interval' => $interval]
            )['n'];
            if ($count >= $maxIdent) {
                return true;
            }
        }

        $count = (int) Database::one(
            "SELECT count(*) AS n FROM login_attempts
              WHERE action = :action AND ip_address = CAST(:ip AS inet) {$failureClause}
                AND attempted_at > now() - CAST(:interval AS interval)",
            ['action' => $action, 'ip' => $ip, 'interval' => $interval]
        )['n'];
        return $count >= $maxIp;
    }

    public function hit(string $action, ?string $identifier, string $ip, bool $success): void
    {
        Database::run(
            'INSERT INTO login_attempts (action, identifier, ip_address, success)
             VALUES (:action, :ident, CAST(:ip AS inet), :success)',
            ['action' => $action, 'ident' => $identifier, 'ip' => $ip, 'success' => $success ? 't' : 'f']
        );
    }

    /** Após login bem-sucedido, zera as falhas daquele identificador. */
    public function clearFailures(string $action, string $identifier): void
    {
        Database::run(
            'DELETE FROM login_attempts WHERE action = :action AND identifier = :ident AND success = FALSE',
            ['action' => $action, 'ident' => $identifier]
        );
    }

    public static function windowMinutes(string $action): int
    {
        return self::LIMITS[$action][2];
    }

    /** Limpeza periódica (bin/maintenance.php). */
    public static function purgeOld(): int
    {
        return Database::run("DELETE FROM login_attempts WHERE attempted_at < now() - interval '2 days'")->rowCount();
    }
}
