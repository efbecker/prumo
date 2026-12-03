<?php

declare(strict_types=1);

namespace Prumo\Services;

use Prumo\Core\Env;
use Prumo\Repositories\SettingsRepository;

/**
 * Configuração de envio de e-mail (tabela site_settings, chaves smtp_*).
 * Sem host SMTP configurado, o envio de e-mails fica desativado.
 */
final class MailSettings
{
    public const PORTS = [587, 465, 25, 2525];

    /** @return array{host:string,port:int,security:string,timeout:int,username:string,password:string,has_password:bool,from_email:string,from_name:string,verify_tls:bool} */
    public static function load(): array
    {
        try {
            $s = (new SettingsRepository())->all();
        } catch (\Throwable) {
            $s = [];
        }
        $password = SecretBox::decrypt($s['smtp_password'] ?? null);
        return [
            'host'         => (string) ($s['smtp_host'] ?? ''),
            'port'         => (int) ($s['smtp_port'] ?? 587) ?: 587,
            'security'     => in_array($s['smtp_security'] ?? '', ['starttls', 'ssl', 'none'], true) ? $s['smtp_security'] : 'starttls',
            'timeout'      => max(3, min(120, (int) ($s['smtp_timeout'] ?? 15) ?: 15)),
            'username'     => (string) ($s['smtp_username'] ?? ''),
            'password'     => (string) $password,
            'has_password' => $password !== null && $password !== '',
            'from_email'   => (string) ($s['smtp_from_email'] ?? ''),
            'from_name'    => (string) ($s['smtp_from_name'] ?? ''),
            'verify_tls'   => ($s['smtp_verify_tls'] ?? '1') !== '0',
        ];
    }

    /**
     * Valida dados do formulário. Senha vazia = manter a senha salva.
     * @param array<string,mixed> $in
     * @return array{0: array<string,mixed>, 1: list<string>}
     */
    public static function fromInput(array $in): array
    {
        $current = self::load();
        $errors = [];
        $host = trim((string) ($in['host'] ?? ''));
        $port = (int) ($in['port'] ?? 587);
        $security = (string) ($in['security'] ?? 'starttls');
        $timeout = (int) ($in['timeout'] ?? 15);
        $fromEmail = trim((string) ($in['from_email'] ?? ''));
        $fromName = trim(str_replace(["\r", "\n"], '', (string) ($in['from_name'] ?? '')));
        $password = (string) ($in['password'] ?? '');

        if ($host !== '' && !preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$|^\[?[0-9a-fA-F:.]+\]?$/', $host)) {
            $errors[] = 'Host SMTP inválido.';
        }
        if ($port < 1 || $port > 65535) {
            $errors[] = 'Porta inválida.';
        }
        if (!in_array($security, ['starttls', 'ssl', 'none'], true)) {
            $errors[] = 'Tipo de segurança inválido.';
        }
        if ($timeout < 3 || $timeout > 120) {
            $errors[] = 'O timeout deve ficar entre 3 e 120 segundos.';
        }
        if ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'E-mail do remetente inválido.';
        }
        if ($host !== '' && $fromEmail === '') {
            $errors[] = 'Informe o e-mail do remetente (From) usado no provedor SMTP.';
        }
        if (mb_strlen($fromName) > 80) {
            $errors[] = 'Nome do remetente muito longo.';
        }

        return [[
            'host'         => $host,
            'port'         => $port,
            'security'     => $security,
            'timeout'      => $timeout,
            'username'     => mb_substr(trim((string) ($in['username'] ?? '')), 0, 254),
            'password'     => $password !== '' ? $password : $current['password'],
            'new_password' => $password !== '',
            'from_email'   => $fromEmail,
            'from_name'    => $fromName,
            'verify_tls'   => !empty($in['verify_tls']),
        ], $errors];
    }

    /** @param array<string,mixed> $cfg */
    public static function save(array $cfg, int $userId): void
    {
        $repo = new SettingsRepository();
        $repo->set('smtp_host', $cfg['host'], $userId);
        $repo->set('smtp_port', (string) $cfg['port'], $userId);
        $repo->set('smtp_security', $cfg['security'], $userId);
        $repo->set('smtp_timeout', (string) $cfg['timeout'], $userId);
        $repo->set('smtp_username', $cfg['username'], $userId);
        if ($cfg['new_password']) {
            $repo->set('smtp_password', SecretBox::encrypt($cfg['password']), $userId);
        }
        $repo->set('smtp_from_email', $cfg['from_email'], $userId);
        $repo->set('smtp_from_name', $cfg['from_name'], $userId);
        $repo->set('smtp_verify_tls', $cfg['verify_tls'] ? '1' : '0', $userId);
    }

    public static function clearPassword(int $userId): void
    {
        (new SettingsRepository())->set('smtp_password', null, $userId);
    }

    /** Remetente efetivo: SMTP > .env > padrão. @return array{0:string,1:string} */
    public static function sender(array $cfg): array
    {
        $email = $cfg['host'] !== '' && $cfg['from_email'] !== '' ? $cfg['from_email'] : (string) Env::get('MAIL_FROM', 'no-reply@localhost');
        // Nome padrão: o nome da plataforma definido no painel de Branding.
        $name = $cfg['from_name'] !== '' ? $cfg['from_name']
            : (BrandingService::instance()->get('platform_name') ?: (string) Env::get('MAIL_FROM_NAME', 'Prumo'));
        return [$email, $name];
    }
}
