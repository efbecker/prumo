<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Session;
use Prumo\Mail\Mailer;
use Prumo\Services\MailSettings;

/**
 * Admin > E-mail: servidor SMTP externo (Gmail, Microsoft 365, SendGrid,
 * Mailgun, Amazon SES, Zoho...) ou Postfix local quando o host fica vazio.
 */
final class AdminEmailController extends Controller
{
    public function show(): void
    {
        $this->requireAdmin();
        $cfg = MailSettings::load();
        unset($cfg['password']); // nunca volta para o navegador
        $this->view('admin/email', [
            'title'  => 'E-mail (SMTP)',
            'smtp'   => $cfg,
            'sender' => MailSettings::sender(MailSettings::load()),
        ]);
    }

    public function update(): void
    {
        $admin = $this->requireAdmin();
        [$cfg, $errors] = MailSettings::fromInput($_POST);
        if ($errors) {
            foreach ($errors as $error) {
                Session::flash('error', $error);
            }
            Session::flashInput(array_diff_key($_POST, ['password' => 1]));
            $this->redirect('/admin/email');
        }
        MailSettings::save($cfg, (int) $admin['id']);
        if ($this->request->post('clear_password') === '1') {
            MailSettings::clearPassword((int) $admin['id']);
        }
        Session::flash('success', $cfg['host'] !== ''
            ? 'Configuração salva. Os e-mails agora saem por ' . $cfg['host'] . '.'
            : 'Configuração salva. Sem host SMTP, os e-mails saem pelo Postfix local.');
        $this->redirect('/admin/email');
    }

    /** Teste com os valores do formulário, mesmo sem salvar. Responde JSON. */
    public function test(): void
    {
        $this->requireAdmin();
        $to = trim((string) ($this->request->post('test_to') ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->json(['ok' => false, 'message' => 'Informe um e-mail de destino válido.', 'transcript' => []], 422);
        }
        [$cfg, $errors] = MailSettings::fromInput($_POST);
        if ($errors) {
            $this->json(['ok' => false, 'message' => implode(' ', $errors), 'transcript' => []], 422);
        }
        @set_time_limit(max(30, (int) $cfg['timeout'] * 4));
        $result = (new Mailer())->test($cfg, $to);
        $this->json($result, $result['ok'] ? 200 : 502);
    }
}
