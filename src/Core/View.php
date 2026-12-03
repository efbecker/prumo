<?php

declare(strict_types=1);

namespace Prumo\Core;

use Prumo\Auth\Auth;
use Prumo\Services\BrandingService;

/**
 * Renderização de templates PHP (diretório templates/, fora da raiz pública).
 */
final class View
{
    /** @param array<string,mixed> $data */
    public static function render(string $template, array $data = [], string $layout = 'layout'): void
    {
        $content = self::capture($template, $data);
        if ($layout === '') {
            echo $content;
            return;
        }
        echo self::capture($layout, $data + [
            'content' => $content,
            'title'   => $data['title'] ?? '',
        ]);
    }

    /** @param array<string,mixed> $data */
    public static function capture(string $template, array $data = []): string
    {
        $file = PRUMO_ROOT . '/templates/' . $template . '.php';
        if (!preg_match('#^[a-z0-9_/-]+$#', $template) || !is_file($file)) {
            throw new \RuntimeException("Template inexistente: {$template}");
        }
        $data += self::shared();
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** @return array<string,mixed> */
    private static function shared(): array
    {
        static $shared = null;
        if ($shared === null) {
            $shared = [
                'brand'       => BrandingService::instance()->all(),
                'currentUser' => Auth::user(),
                'flash'       => session_status() === PHP_SESSION_ACTIVE ? Session::pullFlash() : [],
                'old'         => session_status() === PHP_SESSION_ACTIVE ? Session::pullOldInput() : [],
            ];
        }
        return $shared;
    }

    public static function error(int $status, string $message): void
    {
        http_response_code($status);
        if ((new Request())->wantsJson()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            self::render('errors/error', ['title' => (string) $status, 'status' => $status, 'message' => $message]);
        } catch (\Throwable) {
            echo '<!doctype html><meta charset="utf-8"><title>' . $status . '</title><p>' . e($message) . '</p>';
        }
    }
}
