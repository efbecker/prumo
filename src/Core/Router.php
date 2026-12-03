<?php

declare(strict_types=1);

namespace Prumo\Core;

/**
 * Roteador minimalista: método + caminho, com parâmetros numéricos {id}.
 */
final class Router
{
    /** @var array<string, list<array{pattern:string, handler:array{0:class-string,1:string}}>> */
    private array $routes = [];

    /** @param array{0:class-string,1:string} $handler */
    public function get(string $path, array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param array{0:class-string,1:string} $handler */
    public function post(string $path, array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /** @param array{0:class-string,1:string} $handler */
    private function add(string $method, string $path, array $handler): void
    {
        $regex = preg_replace('#\{([a-z_]+)\}#', '(?P<$1>\d{1,18})', $path);
        $this->routes[$method][] = ['pattern' => '#^' . $regex . '$#', 'handler' => $handler];
    }

    public function dispatch(Request $request): void
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $path = $request->path();

        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['pattern'], $path, $m)) {
                $params = array_map('intval', array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
                [$class, $action] = $route['handler'];
                (new $class($request))->{$action}(...array_values($params));
                return;
            }
        }

        $allowed = [];
        foreach ($this->routes as $m => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route['pattern'], $path)) {
                    $allowed[] = $m;
                }
            }
        }
        if ($allowed) {
            http_response_code(405);
            header('Allow: ' . implode(', ', array_unique($allowed)));
            View::error(405, 'Método não permitido.');
            return;
        }
        View::error(404, 'Página não encontrada.');
    }
}
