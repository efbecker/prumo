<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Auth\Auth;
use Prumo\Auth\PasswordReset;
use Prumo\Auth\RateLimiter;
use Prumo\Core\Session;
use Prumo\Mail\Mailer;
use Prumo\Repositories\UserRepository;

final class PasswordController extends Controller
{
    private const GENERIC = 'Se houver uma conta com este e-mail, enviamos um link para criar uma nova senha. '
        . 'Confira também a caixa de spam. O link vale por 30 minutos.';

    public function showForgot(): void
    {
        $this->view('auth/forgot', ['title' => 'Esqueci minha senha'], 'auth/layout');
    }

    public function forgot(): void
    {
        $email = $this->request->string('email', 254);
        $ip = $this->request->ip();
        $limiter = new RateLimiter();
        $ident = RateLimiter::identifier($email);

        if ($limiter->tooManyAttempts('forgot', $ident, $ip)) {
            // Mesma resposta genérica: não revela nada, apenas não envia.
            Session::flash('info', self::GENERIC);
            $this->redirect('/login');
        }
        $limiter->hit('forgot', $ident, $ip, true);

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $user = (new UserRepository())->findByEmailWithHash($email);
            if ($user && $user['is_active']) {
                $token = (new PasswordReset())->create((int) $user['id'], $ip);
                (new Mailer())->sendTemplate($user['email'], 'Redefinição de senha', 'reset', [
                    'name' => $user['name'],
                    'resetUrl' => app_url('/redefinir-senha?token=' . $token),
                    'ttl' => PasswordReset::TTL_MINUTES,
                ]);
            }
        }

        Session::flash('info', self::GENERIC);
        $this->redirect('/login');
    }

    public function showReset(): void
    {
        $token = $this->request->query('token');
        $token = is_string($token) ? $token : '';
        $valid = (new PasswordReset())->findValid($token) !== null;
        // Evita que o token vaze via cabeçalho Referer.
        header('Referrer-Policy: no-referrer');
        $this->view('auth/reset', ['title' => 'Nova senha', 'token' => $token, 'valid' => $valid], 'auth/layout');
    }

    public function reset(): void
    {
        $token = $this->request->string('token', 64);
        $password = (string) ($this->request->post('password') ?? '');
        $confirm = (string) ($this->request->post('password_confirm') ?? '');
        $ip = $this->request->ip();
        $limiter = new RateLimiter();

        if ($limiter->tooManyAttempts('reset', null, $ip)) {
            Session::flash('error', 'Muitas tentativas. Aguarde alguns minutos.');
            $this->redirect('/login');
        }

        $errors = Auth::validatePassword($password, $confirm);
        if ($errors) {
            foreach ($errors as $error) {
                Session::flash('error', $error);
            }
            $this->redirect('/redefinir-senha?token=' . (PasswordReset::isWellFormed($token) ? $token : ''));
        }

        $userId = (new PasswordReset())->consume($token, Auth::hashPassword($password));
        $limiter->hit('reset', null, $ip, $userId !== null);

        if ($userId === null) {
            Session::flash('error', 'Este link expirou ou já foi usado. Peça um novo.');
            $this->redirect('/esqueci-senha');
        }

        Session::regenerate();
        Session::flash('success', 'Senha alterada! Agora é só entrar com a nova senha.');
        $this->redirect('/login');
    }
}
