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

/**
 * Versão dos arquivos estáticos (CSS/JS): muda sempre que algum deles muda.
 * Vai no caminho (/assets/v<versão>/...) para que os imports relativos dos
 * módulos JS herdem a mesma versão e nenhum cache sirva arquivo antigo.
 */
function asset_version(): string
{
    static $version = null;
    if ($version === null) {
        $stamp = '';
        foreach (['css', 'js'] as $dir) {
            $base = PRUMO_ROOT . '/public/assets/' . $dir;
            if (!is_dir($base)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $stamp .= $file->getPathname() . ':' . $file->getMTime() . ':' . $file->getSize() . ';';
            }
        }
        $version = substr(md5($stamp), 0, 10);
    }
    return $version;
}

/** URL versionada de um arquivo em public/assets (ex.: asset('css/app.css')). */
function asset(string $path): string
{
    return '/assets/v' . asset_version() . '/' . ltrim($path, '/');
}
