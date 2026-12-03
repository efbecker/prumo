<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Auth\Auth;
use Prumo\Auth\RateLimiter;
use Prumo\Core\Session;
use Prumo\Mail\Mailer;
use Prumo\Repositories\UserRepository;

final class AuthController extends Controller
{
    public function home(): void
    {
        $this->redirect(Auth::user() ? '/painel' : '/login');
    }

    public function showLogin(): void
    {
        if (Auth::user()) {
            $this->redirect('/painel');
        }
        $this->view('auth/login', ['title' => 'Entrar'], 'auth/layout');
    }

    public function login(): void
    {
        $email = $this->request->string('email', 254);
        $password = (string) ($this->request->post('password') ?? '');
        $ip = $this->request->ip();
        $limiter = new RateLimiter();
        $ident = RateLimiter::identifier($email);

        if ($limiter->tooManyAttempts('login', $ident, $ip)) {
            Session::flashInput(['email' => $email]);
            Session::flash('error', 'Muitas tentativas seguidas. Por segurança, aguarde '
                . RateLimiter::windowMinutes('login') . ' minutos e tente de novo.');
            $this->redirect('/login');
        }

        $user = is_string($password) && strlen($password) <= Auth::MAX_PASSWORD ? Auth::attempt($email, $password) : null;
        $limiter->hit('login', $ident, $ip, $user !== null);

        if ($user === null) {
            Session::flashInput(['email' => $email]);
            Session::flash('error', 'E-mail ou senha incorretos.');
            $this->redirect('/login');
        }

        $limiter->clearFailures('login', $ident);
        Auth::login($user);
        Session::flash('success', 'Olá, ' . $user['name'] . '!');
        $this->redirect('/painel');
    }

    public function showRegister(): void
    {
        if (Auth::user()) {
            $this->redirect('/painel');
        }
        $this->view('auth/register', ['title' => 'Criar conta'], 'auth/layout');
    }

    public function register(): void
    {
        $name = $this->request->string('name', 120);
        $email = $this->request->string('email', 254);
        $password = (string) ($this->request->post('password') ?? '');
        $confirm = (string) ($this->request->post('password_confirm') ?? '');
        $ip = $this->request->ip();
        $limiter = new RateLimiter();

        if ($limiter->tooManyAttempts('register', null, $ip)) {
            Session::flash('error', 'Muitos cadastros a partir desta rede. Tente novamente mais tarde.');
            $this->redirect('/cadastro');
        }

        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors[] = 'Informe seu nome.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Informe um e-mail válido.';
        }
        $errors = [...$errors, ...Auth::validatePassword($password, $confirm)];

        $repo = new UserRepository();
        if (!$errors && $repo->emailExists($email)) {
            $errors[] = 'Já existe uma conta com este e-mail. Se esqueceu a senha, use "Esqueci minha senha".';
        }

        $limiter->hit('register', null, $ip, !$errors);

        if ($errors) {
            Session::flashInput(['name' => $name, 'email' => $email]);
            foreach ($errors as $error) {
                Session::flash('error', $error);
            }
            $this->redirect('/cadastro');
        }

        try {
            $user = $repo->create($name, $email, Auth::hashPassword($password));
        } catch (\PDOException $e) {
            if ($e->getCode() === '23505') { // violação de unicidade (corrida)
                Session::flash('error', 'Já existe uma conta com este e-mail.');
                $this->redirect('/cadastro');
            }
            throw $e;
        }

        (new Mailer())->sendTemplate($user['email'], 'Bem-vindo(a)!', 'welcome', [
            'name' => $user['name'],
            'loginUrl' => app_url('/login'),
        ]);

        Auth::login($user);
        if ($user['role'] === 'admin') {
            Session::flash('success', 'Conta criada! Como primeira pessoa cadastrada, você é o administrador da plataforma.');
        } else {
            Session::flash('success', 'Conta criada! Comece cadastrando o perfil da criança.');
        }
        $this->redirect('/painel');
    }

    public function logout(): void
    {
        Auth::logout();
        Session::start();
        Session::flash('info', 'Você saiu da sua conta.');
        $this->redirect('/login');
    }
}
