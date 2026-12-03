<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Repositories\ChildRepository;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = $this->requireUser();
        $children = (new ChildRepository())->forParent((int) $user['id']);
        $this->view('dashboard', ['title' => 'Painel', 'children' => $children]);
    }
}
