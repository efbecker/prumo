<?php

declare(strict_types=1);

namespace Prumo\Mail;

/**
 * Cliente SMTP mínimo (sem dependências) para provedores externos.
 * Suporta STARTTLS (587), SSL/TLS implícito (465) e conexão sem TLS,
 * AUTH PLAIN/LOGIN e registra a conversa completa (senha ocultada).
 */
final class SmtpClient
{
    public const SECURITY = ['starttls', 'ssl', 'none'];

    /** @var resource|null */
    private $socket = null;

    /** @var list<string> */
    private array $transcript = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $security = 'starttls',
        private int $timeout = 15,
        private string $username = '',
        private string $password = '',
        private bool $verifyTls = true,
    ) {
    }

    /** @return list<string> */
    public function transcript(): array
    {
        return $this->transcript;
    }

    /**
     * Envia uma mensagem MIME completa (cabeçalhos + corpo, com CRLF).
     * @param list<string> $recipients
     * @throws SmtpException
     */
    public function send(string $from, array $recipients, string $message): void
    {
        try {
            $this->connect();
            $this->expect(220);
            $caps = $this->ehlo();

            if ($this->security === 'starttls') {
                if (!str_contains(strtoupper($caps), 'STARTTLS')) {
                    throw new SmtpException('O servidor não oferece STARTTLS. Tente "SSL/TLS" na porta 465.');
                }
                $this->command('STARTTLS', 220);
                $this->enableCrypto();
                $caps = $this->ehlo();
            }

            if ($this->username !== '') {
                $this->authenticate($caps);
            }

            $this->command('MAIL FROM:<' . $from . '>', 250);
            foreach ($recipients as $rcpt) {
                $this->command('RCPT TO:<' . $rcpt . '>', [250, 251]);
            }
            $this->command('DATA', 354);
            // Normaliza quebras de linha e aplica "dot-stuffing" (RFC 5321 §4.5.2).
            $body = preg_replace("/\r\n|\r|\n/", "\r\n", $message);
            $body = preg_replace('/^\./m', '..', (string) $body);
            $this->write(rtrim((string) $body, "\r\n") . "\r\n.\r\n", '[conteúdo da mensagem: ' . strlen((string) $body) . ' bytes]');
            $this->expect(250);
            $this->command('QUIT', [221, 250]);
        } finally {
            if (is_resource($this->socket)) {
                fclose($this->socket);
            }
            $this->socket = null;
        }
    }

    private function connect(): void
    {
        $context = stream_context_create(['ssl' => $this->sslOptions()]);
        $scheme = $this->security === 'ssl' ? 'ssl' : 'tcp';
        $target = "{$scheme}://{$this->host}:{$this->port}";
        $this->transcript[] = "* Conectando a {$target} (timeout {$this->timeout}s)";
        $socket = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new SmtpException("Não foi possível conectar a {$this->host}:{$this->port} — {$errstr} ({$errno})");
        }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;
    }

    /** @return array<string,mixed> */
    private function sslOptions(): array
    {
        return [
            'peer_name'         => $this->host,
            'verify_peer'       => $this->verifyTls,
            'verify_peer_name'  => $this->verifyTls,
            'allow_self_signed' => !$this->verifyTls,
            'SNI_enabled'       => true,
        ];
    }

    private function enableCrypto(): void
    {
        foreach ($this->sslOptions() as $k => $v) {
            stream_context_set_option($this->socket, 'ssl', $k, $v);
        }
        $ok = @stream_socket_enable_crypto(
            $this->socket,
            true,
            STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
        );
        if ($ok !== true) {
            $err = error_get_last()['message'] ?? 'falha no handshake TLS';
            throw new SmtpException('Falha ao iniciar TLS: ' . $err
                . ($this->verifyTls ? ' (se o certificado do servidor for autoassinado, desmarque "Validar certificado TLS")' : ''));
        }
        $this->transcript[] = '* TLS ativado';
    }

    private function ehlo(): string
    {
        $name = gethostname() ?: 'localhost';
        if (!preg_match('/^[A-Za-z0-9.-]+$/', $name)) {
            $name = 'localhost';
        }
        return $this->command('EHLO ' . $name, 250);
    }

    private function authenticate(string $caps): void
    {
        $upper = strtoupper($caps);
        if (preg_match('/AUTH[ =][^\r\n]*PLAIN/', $upper)) {
            $token = base64_encode("\0" . $this->username . "\0" . $this->password);
            $this->command('AUTH PLAIN ' . $token, 235, 'AUTH PLAIN [credenciais ocultas]');
            return;
        }
        if (preg_match('/AUTH[ =][^\r\n]*LOGIN/', $upper)) {
            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($this->username), 334, '[usuário em base64]');
            $this->command(base64_encode($this->password), 235, '[senha oculta]');
            return;
        }
        throw new SmtpException('O servidor não anunciou AUTH PLAIN nem AUTH LOGIN'
            . ($this->security === 'none' ? ' (muitos servidores só aceitam login com TLS ativo).' : '.'));
    }

    /**
     * @param int|list<int> $expected
     */
    private function command(string $line, int|array $expected, ?string $logAs = null): string
    {
        $this->write($line . "\r\n", $logAs ?? $line);
        return $this->expect($expected);
    }

    private function write(string $data, string $logAs): void
    {
        $this->transcript[] = 'C: ' . $logAs;
        $len = strlen($data);
        for ($written = 0; $written < $len; $written += $n) {
            $n = @fwrite($this->socket, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new SmtpException('Conexão encerrada pelo servidor durante o envio.');
            }
        }
    }

    /**
     * @param int|list<int> $expected
     */
    private function expect(int|array $expected): string
    {
        $expected = (array) $expected;
        $response = '';
        while (true) {
            $line = fgets($this->socket, 1024);
            if ($line === false) {
                $meta = stream_get_meta_data($this->socket);
                throw new SmtpException($meta['timed_out'] ? 'Tempo esgotado aguardando o servidor SMTP.' : 'O servidor encerrou a conexão.');
            }
            $this->transcript[] = 'S: ' . rtrim($line);
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new SmtpException('Resposta inesperada do servidor: ' . trim(strtok($response, "\n") ?: $response));
        }
        return $response;
    }
}
