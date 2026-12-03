<?php

declare(strict_types=1);

namespace Prumo\Mail;

use Prumo\Core\Env;
use Prumo\Core\View;
use Prumo\Services\BrandingService;
use Prumo\Services\MailSettings;

/**
 * Envio de e-mails transacionais: por um servidor SMTP externo configurado
 * no painel (Admin > E-mail) ou, sem configuração, pelo Postfix local
 * (binário sendmail). Sem APIs proprietárias. Mensagem MIME montada à mão:
 *
 *   multipart/related
 *     ├─ multipart/alternative (text/plain + text/html)
 *     └─ logotipo inline (Content-ID: <logo@prumo>)
 */
final class Mailer
{
    public function sendTemplate(string $to, string $subject, string $template, array $data = []): bool
    {
        $brand = BrandingService::instance();
        $logoFile = $brand->logoFileForEmail();
        $data += [
            'platformName' => $brand->get('platform_name'),
            'hasLogo'      => $logoFile !== null,
        ];
        $html = View::capture('emails/layout', $data + [
            'body' => View::capture('emails/' . $template, $data),
        ]);
        $text = View::capture('emails/' . $template . '_text', $data);

        $inline = [];
        if ($logoFile !== null) {
            $inline[] = ['cid' => 'logo@prumo', 'path' => $logoFile, 'mime' => 'image/png'];
        }
        return $this->send($to, $subject, $html, $text, $inline);
    }

    /**
     * @param list<array{cid:string,path:string,mime:string}> $inline
     */
    public function send(string $to, string $subject, string $html, string $text, array $inline = []): bool
    {
        try {
            $this->deliver(MailSettings::load(), $to, $subject, $html, $text, $inline);
            return true;
        } catch (\Throwable $e) {
            error_log('[prumo][mail] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Envia um e-mail de teste com uma configuração (salva ou não).
     * @param array<string,mixed> $cfg
     * @return array{ok:bool, message:string, transcript:list<string>, transport:string}
     */
    public function test(array $cfg, string $to): array
    {
        $platform = BrandingService::instance()->get('platform_name') ?: 'Prumo';
        $html = '<p>Este é um e-mail de teste de <strong>' . e($platform) . '</strong>.</p>'
            . '<p>Se você recebeu esta mensagem, o envio está funcionando.</p>';
        $text = "Este é um e-mail de teste de {$platform}.\nSe você recebeu esta mensagem, o envio está funcionando.\n";
        $transport = $cfg['host'] !== '' ? 'smtp' : 'postfix';
        try {
            $this->deliver($cfg, $to, 'E-mail de teste', $html, $text);
            return ['ok' => true, 'message' => 'Mensagem aceita pelo servidor.', 'transcript' => $this->lastTranscript, 'transport' => $transport];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'transcript' => $this->lastTranscript, 'transport' => $transport];
        }
    }

    /** @var list<string> */
    private array $lastTranscript = [];

    /**
     * Monta a mensagem MIME e entrega pelo SMTP externo (se configurado)
     * ou pelo Postfix local.
     * @param array<string,mixed> $cfg
     * @param list<array{cid:string,path:string,mime:string}> $inline
     */
    private function deliver(array $cfg, string $to, string $subject, string $html, string $text, array $inline = []): void
    {
        $this->lastTranscript = [];
        $to = self::cleanHeader($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Destinatário inválido.');
        }
        [$from, $fromName] = MailSettings::sender($cfg);
        $from = self::cleanHeader($from);
        $fromName = self::cleanHeader($fromName);
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);

        $outer = 'rel_' . bin2hex(random_bytes(12));
        $alt = 'alt_' . bin2hex(random_bytes(12));

        $headers = [
            'From: ' . mb_encode_mimeheader($fromName, 'UTF-8', 'Q') . " <{$from}>",
            "To: {$to}",
            'Subject: ' . mb_encode_mimeheader(self::cleanHeader($subject), 'UTF-8', 'Q'),
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
            'X-Auto-Response-Suppress: All',
        ];

        $altPart = "--{$alt}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($text) . "\r\n"
            . "--{$alt}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($html) . "\r\n"
            . "--{$alt}--\r\n";

        if ($inline === []) {
            $headers[] = "Content-Type: multipart/alternative; boundary=\"{$alt}\"";
            $body = $altPart;
        } else {
            $headers[] = "Content-Type: multipart/related; boundary=\"{$outer}\"; type=\"multipart/alternative\"";
            $body = "--{$outer}\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n" . $altPart;
            foreach ($inline as $file) {
                $data = @file_get_contents($file['path']);
                if ($data === false) {
                    continue;
                }
                $body .= "--{$outer}\r\n"
                    . "Content-Type: {$file['mime']}\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . "Content-ID: <{$file['cid']}>\r\n"
                    . "Content-Disposition: inline; filename=\"logo.png\"\r\n\r\n"
                    . chunk_split(base64_encode($data), 76, "\r\n");
            }
            $body .= "--{$outer}--\r\n";
        }

        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;

        if ($cfg['host'] !== '') {
            $client = new SmtpClient(
                (string) $cfg['host'], (int) $cfg['port'], (string) $cfg['security'], (int) $cfg['timeout'],
                (string) $cfg['username'], (string) $cfg['password'], (bool) $cfg['verify_tls']
            );
            try {
                $client->send($from, [$to], $message);
            } finally {
                $this->lastTranscript = $client->transcript();
            }
            return;
        }

        if (Env::get('MAIL_TRANSPORT', 'sendmail') === 'log') {
            $this->lastTranscript[] = '* MAIL_TRANSPORT=log: mensagem gravada em storage/logs/mail.log';
            // Modo de desenvolvimento: grava a mensagem em storage/logs/mail.log
            if (!file_put_contents(PRUMO_ROOT . '/storage/logs/mail.log', $message . "\r\n\r\n", FILE_APPEND | LOCK_EX)) {
                throw new \RuntimeException('Falha ao gravar storage/logs/mail.log');
            }
            return;
        }

        $this->pipeToSendmail($message, $from);
    }

    private function pipeToSendmail(string $message, string $from): void
    {
        $binary = Env::get('SENDMAIL_PATH', '/usr/sbin/sendmail');
        $this->lastTranscript[] = '* Entregando ao Postfix local via ' . $binary;
        if (!is_executable($binary)) {
            throw new \RuntimeException('sendmail não encontrado em ' . $binary . ' (o Postfix está instalado?)');
        }
        // Comando em array: sem shell, sem injeção de argumentos.
        $process = proc_open([$binary, '-t', '-i', '-f', $from], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('Falha ao iniciar o sendmail.');
        }
        // O sendmail do Postfix espera quebras de linha Unix.
        fwrite($pipes[0], str_replace("\r\n", "\n", $message));
        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            throw new \RuntimeException('sendmail retornou ' . $code . ': ' . trim((string) $stderr));
        }
        $this->lastTranscript[] = '* Mensagem entregue à fila do Postfix (acompanhe com: journalctl -u postfix -f)';
    }

    private static function cleanHeader(?string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', (string) $value));
    }
}
