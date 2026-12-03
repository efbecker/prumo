<?php

declare(strict_types=1);

namespace Prumo\Services;

use Prumo\Core\Env;
use Prumo\Repositories\MediaRepository;

/**
 * Fotos reais e comandos de voz enviados pelos responsáveis (generalização).
 * Gravados em storage/private_media/<id do responsável>/, fora da raiz web,
 * e servidos apenas por MediaController após checar a posse.
 */
final class MediaService
{
    public const AUDIO_MIMES = [
        'audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg',
        'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/mp4' => 'm4a',
        'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/vnd.wave' => 'wav',
    ];

    private const IMAGE_MAX = 8 * 1024 * 1024;
    private const AUDIO_MAX = 3 * 1024 * 1024;

    public static function root(): string
    {
        return rtrim(Env::get('PRIVATE_MEDIA_PATH', PRUMO_ROOT . '/storage/private_media'), '/');
    }

    public function __construct(private MediaRepository $repo = new MediaRepository())
    {
    }

    /** @param array<string,mixed> $file */
    public function store(int $ownerId, ?int $childId, string $type, string $targetKey, string $label, array $file): void
    {
        $dir = self::root() . '/' . $ownerId;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar o diretório de mídia privada.');
        }
        $base = bin2hex(random_bytes(16));

        if ($type === 'image') {
            $mime = ImageProcessor::validateUpload(
                $file,
                [ImageProcessor::MIME_PNG, ImageProcessor::MIME_JPEG, ImageProcessor::MIME_WEBP],
                self::IMAGE_MAX
            );
            $img = ImageProcessor::fit(ImageProcessor::load((string) $file['tmp_name'], $mime), 900, 900);
            $stored = $base . '.jpg';
            ImageProcessor::save($img, $dir . '/' . $stored, 'jpg', 84); // re-codifica e remove EXIF/GPS
            $storedMime = 'image/jpeg';
        } else {
            $mime = ImageProcessor::validateUpload($file, array_keys(self::AUDIO_MIMES), self::AUDIO_MAX);
            $stored = $base . '.' . self::AUDIO_MIMES[$mime];
            if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $stored)
                && !(PHP_SAPI === 'cli' && rename((string) $file['tmp_name'], $dir . '/' . $stored))) {
                throw new \RuntimeException('Falha ao gravar o áudio.');
            }
            @chmod($dir . '/' . $stored, 0640);
            $storedMime = str_starts_with($mime, 'video/') ? str_replace('video/', 'audio/', $mime) : $mime;
            if ($storedMime === 'application/ogg') {
                $storedMime = 'audio/ogg';
            }
        }

        // Substitui a mídia anterior do mesmo alvo.
        $previous = $this->repo->findTarget($childId, $ownerId, $type, $targetKey);
        if ($previous && (int) $previous['owner_id'] === $ownerId) {
            $this->remove($previous);
        }

        $this->repo->insert([
            'owner' => $ownerId, 'child' => $childId, 'type' => $type, 'target' => $targetKey,
            'label' => $label !== '' ? $label : null, 'stored' => $stored, 'mime' => $storedMime,
            'size' => (int) filesize($dir . '/' . $stored),
        ]);
    }

    /** @param array<string,mixed> $media */
    public function remove(array $media): void
    {
        $path = self::pathFor($media);
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
        $this->repo->delete((int) $media['id'], (int) $media['owner_id']);
    }

    /**
     * Apaga a mídia da família de uma atividade criada, exceto as chaves mantidas.
     * @param list<string> $keep
     */
    public function removeFamilyContent(int $ownerId, int $contentId, array $keep = []): void
    {
        foreach ($this->repo->forFamily($ownerId, 'c' . $contentId . '.') as $m) {
            if (!in_array($m['target_key'], $keep, true)) {
                $this->remove($m);
            }
        }
    }

    /** @param array<string,mixed> $media */
    public static function pathFor(array $media): ?string
    {
        $name = (string) $media['stored_name'];
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|webm|ogg|mp3|m4a|wav)$/', $name)) {
            return null;
        }
        return self::root() . '/' . (int) $media['owner_id'] . '/' . $name;
    }

    /**
     * Mapa mediaKey => {image?, audio?} com URLs autenticadas, para os jogos.
     * @return array<string, array<string,string>>
     */
    public function mapForChild(int $childId, int $ownerId): array
    {
        $map = [];
        // Mídia da família (atividades criadas) primeiro; a da criança prevalece.
        foreach ([...$this->repo->forFamily($ownerId), ...$this->repo->forChild($childId, $ownerId)] as $m) {
            $map[$m['target_key']][$m['media_type']] = '/media/' . $m['id'];
        }
        return $map;
    }
}
