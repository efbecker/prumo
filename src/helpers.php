<?php

declare(strict_types=1);

use Prumo\Core\Csrf;
use Prumo\Core\Env;

/** Escapa texto para HTML (UTF-8, aspas incluídas). */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Campo oculto com o token CSRF da sessão. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** URL absoluta da aplicação (para e-mails). */
function app_url(string $path = ''): string
{
    return rtrim(Env::get('APP_URL', 'http://localhost'), '/') . '/' . ltrim($path, '/');
}

/** Codifica dados para um bloco <script type="application/json"> com segurança. */
function json_for_html(mixed $data): string
{
    return json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
}
