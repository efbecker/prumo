<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Auth\Auth;
use Prumo\Core\Request;
use Prumo\Core\Session;
use Prumo\Core\View;

abstract class Controller
{
    public function __construct(protected Request $request)
    {
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], string $layout = 'layout'): void
    {
        View::render($template, $data, $layout);
    }

    protected function redirect(string $path): never
    {
        // Apenas caminhos internos: evita redirecionamento aberto.
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            $path = '/';
        }
        header('Location: ' . $path, true, 303);
        exit;
    }

    /** @param array<string,mixed> $data */
    protected function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    /** @return array<string,mixed> */
    protected function requireUser(): array
    {
        $user = Auth::user();
        if ($user === null) {
            if ($this->request->wantsJson()) {
                $this->json(['error' => 'Sessão expirada. Entre novamente.'], 401);
            }
            Session::flash('info', 'Entre com sua conta para continuar.');
            $this->redirect('/login');
        }
        return $user;
    }

    /** @return array<string,mixed> */
    protected function requireAdmin(): array
    {
        $user = $this->requireUser();
        if ($user['role'] !== 'admin') {
            View::error(403, 'Esta área é exclusiva do administrador da plataforma.');
            exit;
        }
        return $user;
    }

    protected function back(string $fallback): never
    {
        $this->redirect($fallback);
    }
}
