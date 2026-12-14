<?php

declare(strict_types=1);

use Prumo\Controllers\AdminBrandingController;
use Prumo\Controllers\AdminEmailController;
use Prumo\Controllers\AuthController;
use Prumo\Controllers\ChildController;
use Prumo\Controllers\ContentController;
use Prumo\Controllers\DashboardController;
use Prumo\Controllers\GameController;
use Prumo\Controllers\MediaController;
use Prumo\Controllers\PasswordController;
use Prumo\Controllers\TimerController;
use Prumo\Core\Router;

$router = new Router();

// Autenticação
$router->get('/', [AuthController::class, 'home']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/cadastro', [AuthController::class, 'showRegister']);
$router->post('/cadastro', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/esqueci-senha', [PasswordController::class, 'showForgot']);
$router->post('/esqueci-senha', [PasswordController::class, 'forgot']);
$router->get('/redefinir-senha', [PasswordController::class, 'showReset']);
$router->post('/redefinir-senha', [PasswordController::class, 'reset']);

// Área do responsável
$router->get('/painel', [DashboardController::class, 'index']);
$router->get('/criancas/nova', [ChildController::class, 'create']);
$router->post('/criancas', [ChildController::class, 'store']);
$router->get('/criancas/{id}/editar', [ChildController::class, 'edit']);
$router->post('/criancas/{id}', [ChildController::class, 'update']);
$router->post('/criancas/{id}/excluir', [ChildController::class, 'destroy']);
$router->get('/criancas/{id}/relogio', [ChildController::class, 'timers']);
$router->post('/criancas/{id}/relogio', [ChildController::class, 'saveTimers']);
$router->get('/criancas/{id}/evolucao', [ChildController::class, 'report']);
$router->get('/criancas/{id}/evolucao.csv', [ChildController::class, 'exportCsv']);

// Mídia personalizada (privada)
$router->get('/criancas/{child}/midias', [MediaController::class, 'index']);
$router->post('/criancas/{child}/midias', [MediaController::class, 'store']);
$router->post('/midias/{id}/excluir', [MediaController::class, 'destroy']);
$router->get('/media/{id}', [MediaController::class, 'serve']);

// Atividades criadas pela família (editor)
$router->get('/conteudos', [ContentController::class, 'index']);
$router->get('/conteudos/novo', [ContentController::class, 'create']);
$router->post('/conteudos', [ContentController::class, 'store']);
$router->get('/conteudos/{id}/editar', [ContentController::class, 'edit']);
$router->post('/conteudos/{id}', [ContentController::class, 'update']);
$router->post('/conteudos/{id}/excluir', [ContentController::class, 'destroy']);
$router->post('/conteudos/{id}/midias', [ContentController::class, 'storeMedia']);

// Jogos
$router->get('/criancas/{child}/jogar/sequencias', [GameController::class, 'sequences']);
$router->get('/criancas/{child}/jogar/rotinas', [GameController::class, 'routines']);
$router->get('/criancas/{child}/jogar/detetive', [GameController::class, 'detective']);
$router->get('/criancas/{child}/jogar/pausa-calma', [GameController::class, 'calm']);
$router->get('/criancas/{child}/jogar/turnos', [GameController::class, 'turns']);
$router->post('/api/criancas/{child}/sessoes', [GameController::class, 'storeSession']);

// Relógio de espera (temporizador visual)
$router->get('/temporizador', [TimerController::class, 'index']);

// Administração
$router->get('/admin/branding', [AdminBrandingController::class, 'show']);
$router->post('/admin/branding', [AdminBrandingController::class, 'update']);
$router->post('/admin/branding/restaurar', [AdminBrandingController::class, 'reset']);
$router->get('/admin/email', [AdminEmailController::class, 'show']);
$router->post('/admin/email', [AdminEmailController::class, 'update']);
$router->post('/admin/email/teste', [AdminEmailController::class, 'test']);

return $router;
