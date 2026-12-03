<?php

declare(strict_types=1);

namespace Prumo\Services;

use Prumo\Repositories\SettingsRepository;

/**
 * Identidade visual da plataforma (tabela site_settings).
 *
 * Arquivos enviados ficam em public/uploads/branding/ com nomes aleatórios;
 * o Apache bloqueia qualquer execução de script nesse diretório.
 * Sem arquivo customizado, usa os SVGs padrão de public/assets/img/.
 */
final class BrandingService
{
    public const DEFAULTS = [
        'platform_name'     => 'Prumo',
        'platform_subtitle' => 'Atividades terapêuticas com calma e previsibilidade',
        'login_welcome'     => 'Que bom ter você aqui. Cada pequeno passo conta.',
        'logo_path'         => null,
        'favicon_path'      => null,
        'banner_path'       => null,
        'banner_luminance'  => null,
    ];

    public const FALLBACK = [
        'logo'    => '/assets/img/default-logo.svg',
        'favicon' => '/assets/img/default-favicon.svg',
        'banner'  => '/assets/img/default-banner.svg',
    ];

    public const LIMITS = ['platform_name' => 60, 'platform_subtitle' => 140, 'login_welcome' => 400];

    private const MAX_BYTES = 5 * 1024 * 1024;

    private static ?self $instance = null;

    /** @var array<string,?string>|null */
    private ?array $cache = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public static function uploadDir(): string
    {
        return PRUMO_ROOT . '/public/uploads/branding';
    }

    /** @return array<string,mixed> configurações + URLs resolvidas */
    public function all(): array
    {
        if ($this->cache === null) {
            try {
                $stored = (new SettingsRepository())->all();
            } catch (\Throwable) {
                $stored = []; // banco indisponível: usa padrões
            }
            $this->cache = array_merge(self::DEFAULTS, array_filter($stored, static fn ($v) => $v !== null && $v !== ''));
        }
        $s = $this->cache;
        $lum = $s['banner_luminance'] !== null ? (float) $s['banner_luminance'] : 0.75;
        return $s + [
            'logo_url'      => $this->url('logo'),
            'favicon_url'   => $this->url('favicon'),
            'favicon_type'  => $this->faviconType(),
            'banner_url'    => $this->url('banner'),
            // Fundo claro → texto escuro; fundo escuro → texto claro.
            'banner_tone'   => $lum >= 0.45 ? 'light' : 'dark',
            'has_logo'      => $s['logo_path'] !== null,
            'has_favicon'   => $s['favicon_path'] !== null,
            'has_banner'    => $s['banner_path'] !== null,
        ];
    }

    public function get(string $key): string
    {
        return (string) ($this->all()[$key] ?? '');
    }

    private function url(string $asset): string
    {
        $file = $this->cache[$asset . '_path'] ?? null;
        if ($file !== null && self::isSafeName($file) && is_file(self::uploadDir() . '/' . $file)) {
            return '/uploads/branding/' . rawurlencode($file);
        }
        return self::FALLBACK[$asset];
    }

    private function faviconType(): string
    {
        $file = (string) ($this->cache['favicon_path'] ?? '');
        return match (true) {
            str_ends_with($file, '.ico') => 'image/x-icon',
            str_ends_with($file, '.png') => 'image/png',
            default => 'image/svg+xml',
        };
    }

    /** Caminho do logotipo PNG para o cabeçalho dos e-mails (ou null). */
    public function logoFileForEmail(): ?string
    {
        $this->all();
        $file = $this->cache['logo_path'] ?? null;
        if ($file === null || !self::isSafeName($file)) {
            return null;
        }
        $path = self::uploadDir() . '/' . $file;
        return is_file($path) ? $path : null;
    }

    /** @return list<string> erros de validação */
    public function saveTexts(string $name, string $subtitle, string $welcome, int $userId): array
    {
        $errors = [];
        if ($name === '') {
            $errors[] = 'Informe o nome da plataforma.';
        }
        foreach (['platform_name' => $name, 'platform_subtitle' => $subtitle, 'login_welcome' => $welcome] as $k => $v) {
            if (mb_strlen($v) > self::LIMITS[$k]) {
                $errors[] = 'Texto muito longo (máximo ' . self::LIMITS[$k] . ' caracteres).';
            }
        }
        if ($errors) {
            return $errors;
        }
        $repo = new SettingsRepository();
        $repo->set('platform_name', $name, $userId);
        $repo->set('platform_subtitle', $subtitle, $userId);
        $repo->set('login_welcome', $welcome, $userId);
        $this->cache = null;
        return [];
    }

    /**
     * Processa e grava um ativo visual, removendo o arquivo antigo.
     * @param 'logo'|'favicon'|'banner' $asset
     * @param array<string,mixed> $file entrada de $_FILES
     */
    public function replaceAsset(string $asset, array $file, int $userId): void
    {
        $allowed = [ImageProcessor::MIME_PNG, ImageProcessor::MIME_JPEG, ImageProcessor::MIME_WEBP];
        if ($asset === 'favicon') {
            $allowed = [ImageProcessor::MIME_PNG, ...ImageProcessor::MIME_ICO];
        }
        $mime = ImageProcessor::validateUpload($file, $allowed, $asset === 'favicon' ? 512 * 1024 : self::MAX_BYTES);
        $tmp = (string) $file['tmp_name'];
        $dir = self::uploadDir();
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new \RuntimeException('Diretório de branding sem permissão de escrita: ' . $dir);
        }

        $random = $asset . '-' . bin2hex(random_bytes(12));
        $luminance = null;

        if ($asset === 'favicon' && in_array($mime, ImageProcessor::MIME_ICO, true)) {
            ImageProcessor::assertIco($tmp);
            $name = $random . '.ico';
            if (!copy($tmp, $dir . '/' . $name)) {
                throw new \RuntimeException('Falha ao gravar o favicon.');
            }
            @chmod($dir . '/' . $name, 0640);
        } else {
            $img = ImageProcessor::load($tmp, $mime);
            switch ($asset) {
                case 'logo':
                    // PNG para manter transparência e funcionar em todos os clientes de e-mail.
                    $name = $random . '.png';
                    ImageProcessor::save(ImageProcessor::fit($img, 640, 240), $dir . '/' . $name, 'png');
                    break;
                case 'favicon':
                    $name = $random . '.png';
                    ImageProcessor::save(ImageProcessor::square($img, 64), $dir . '/' . $name, 'png');
                    break;
                case 'banner':
                    $name = $random . '.jpg';
                    $resized = ImageProcessor::fit($img, 1600, 1600);
                    $luminance = ImageProcessor::averageLuminance($resized);
                    ImageProcessor::save($resized, $dir . '/' . $name, 'jpg', 82);
                    break;
                default:
                    throw new \InvalidArgumentException('Ativo desconhecido.');
            }
        }

        $old = $this->all()[$asset . '_path'] ?? null;
        $repo = new SettingsRepository();
        $repo->set($asset . '_path', $name, $userId);
        if ($asset === 'banner') {
            $repo->set('banner_luminance', (string) $luminance, $userId);
        }
        $this->deleteFile(is_string($old) ? $old : null);
        $this->cache = null;
    }

    /** Volta ao ativo padrão (SVG) e apaga o arquivo customizado. */
    public function resetAsset(string $asset, int $userId): void
    {
        if (!isset(self::FALLBACK[$asset])) {
            return;
        }
        $old = $this->all()[$asset . '_path'] ?? null;
        $repo = new SettingsRepository();
        $repo->set($asset . '_path', null, $userId);
        if ($asset === 'banner') {
            $repo->set('banner_luminance', null, $userId);
        }
        $this->deleteFile(is_string($old) ? $old : null);
        $this->cache = null;
    }

    private function deleteFile(?string $name): void
    {
        // Só apaga nomes gerados por nós, dentro do diretório de branding.
        if ($name !== null && self::isSafeName($name)) {
            $path = self::uploadDir() . '/' . $name;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private static function isSafeName(string $name): bool
    {
        return (bool) preg_match('/^(logo|favicon|banner)-[a-f0-9]{24}\.(png|jpg|ico)$/', $name);
    }
}
