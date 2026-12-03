<?php

declare(strict_types=1);

namespace Prumo\Core;

/**
 * Proteção CSRF por token sincronizado (um por sessão).
 * Formulários enviam o campo "_csrf"; chamadas fetch() enviam o cabeçalho
 * "X-CSRF-Token" (ou "_csrf" no corpo JSON, para navigator.sendBeacon).
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY]) || !is_string($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function rotate(): void
    {
        $_SESSION[self::KEY] = bin2hex(random_bytes(32));
    }

    public static function validate(?string $candidate): bool
    {
        $token = $_SESSION[self::KEY] ?? null;
        return is_string($token) && is_string($candidate) && $candidate !== ''
            && hash_equals($token, $candidate);
    }

    /** Extrai o token da requisição atual (formulário, cabeçalho ou JSON). */
    public static function fromRequest(Request $request): ?string
    {
        $header = $request->header('X-CSRF-Token');
        if ($header !== null) {
            return $header;
        }
        $post = $request->post('_csrf');
        if (is_string($post)) {
            return $post;
        }
        $json = $request->json();
        return isset($json['_csrf']) && is_string($json['_csrf']) ? $json['_csrf'] : null;
    }
}
