<?php

declare(strict_types=1);

namespace Prumo\Controllers;

/**
 * Relógio de espera: temporizador visual (disco regressivo com cores de
 * semáforo) para transições e esperas do dia a dia. Funciona só no
 * navegador; as preferências ficam no próprio aparelho (localStorage).
 */
final class TimerController extends Controller
{
    public function index(): void
    {
        $this->requireUser();
        $this->view('timer/index', [
            'title'  => 'Relógio de espera',
            'config' => ['exitUrl' => '/painel'],
        ], 'games/layout');
    }
}
