<?php

declare(strict_types=1);

/**
 * Front controller: toda requisição dinâmica passa por aqui.
 */

// Servidor embutido do PHP (desenvolvimento): entrega arquivos estáticos direto,
// exceto dentro de uploads/ quando a extensão não é de imagem.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (preg_match('#^/assets/v[0-9a-f]{8,40}/(.+)$#', $path, $m)) {
        $asset = realpath(__DIR__ . '/assets/' . $m[1]);
        if ($asset !== false && is_file($asset) && str_starts_with($asset, __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR)) {
            $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png'];
            header('Content-Type: ' . ($types[pathinfo($asset, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
            readfile($asset);
            return true;
        }
    }
    $file = realpath(__DIR__ . $path);
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR)
        && !preg_match('/\.(php|phtml|phar|htaccess)$/i', $file)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

use Prumo\Core\Csrf;
use Prumo\Core\Request;
use Prumo\Core\SecurityHeaders;
use Prumo\Core\Session;
use Prumo\Core\View;

SecurityHeaders::send();
header('Cache-Control: no-store, private');

$request = new Request();

try {
    Session::start();

    // CSRF obrigatório em TODO método que altera estado.
    if (!in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
        && !Csrf::validate(Csrf::fromRequest($request))) {
        if ($request->wantsJson()) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Sessão expirada. Recarregue a página.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        Session::flash('error', 'O formulário expirou. Tente novamente.');
        // Volta para a página de origem (mesmo host) ou para o início.
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $refHost = parse_url($ref, PHP_URL_HOST) . (($p = parse_url($ref, PHP_URL_PORT)) ? ':' . $p : '');
        $back = $refHost === ($_SERVER['HTTP_HOST'] ?? null) ? (parse_url($ref, PHP_URL_PATH) ?: '/') : '/';
        if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
            $back = '/';
        }
        header('Location: ' . $back, true, 303);
        exit;
    }

    /** @var \Prumo\Core\Router $router */
    $router = require dirname(__DIR__) . '/src/routes.php';
    $router->dispatch($request);
} catch (\Throwable $e) {
    error_log('[prumo] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        View::error(500, \Prumo\Core\Env::get('APP_ENV') === 'development'
            ? $e->getMessage()
            : 'Algo não saiu como esperado. Tente novamente em instantes.');
    }
}
