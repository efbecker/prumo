<?php

declare(strict_types=1);

namespace Prumo\Core;

final class SecurityHeaders
{
    public static function send(): void
    {
        header_remove('X-Powered-By');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
            . "img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self'; connect-src 'self'; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), geolocation=(), microphone=(self), fullscreen=(self)');
        header('Cross-Origin-Opener-Policy: same-origin');
        // HSTS é enviado pelo Apache (VirtualHost :443) em todas as respostas.
    }
}
