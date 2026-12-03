<?php

declare(strict_types=1);

namespace Prumo\Services;

use GdImage;

/**
 * Validação e re-codificação de imagens com a extensão GD.
 *
 * Re-codificar (em vez de apenas mover o arquivo enviado) descarta qualquer
 * conteúdo embutido — metadados EXIF/GPS, polyglots PHP/HTML, scripts — e
 * normaliza o tamanho.
 */
final class ImageProcessor
{
    public const MAX_PIXELS = 40_000_000; // proteção contra "bombas de descompressão"

    public const MIME_PNG = 'image/png';
    public const MIME_JPEG = 'image/jpeg';
    public const MIME_WEBP = 'image/webp';
    public const MIME_ICO = ['image/vnd.microsoft.icon', 'image/x-icon', 'image/ico'];

    /**
     * Valida um arquivo de $_FILES e devolve o MIME real (via finfo_file()).
     * @param array<string,mixed> $file
     * @param list<string> $allowedMimes
     */
    public static function validateUpload(array $file, array $allowedMimes, int $maxBytes): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new UploadException('O arquivo é maior que o permitido.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException('Não foi possível receber o arquivo. Tente novamente.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if (!is_uploaded_file($tmp) && PHP_SAPI !== 'cli') {
            throw new UploadException('Upload inválido.');
        }
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $maxBytes) {
            throw new UploadException('O arquivo deve ter no máximo ' . round($maxBytes / 1048576, 1) . ' MB.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, $allowedMimes, true)) {
            throw new UploadException('Formato não aceito. Envie um arquivo ' . self::describe($allowedMimes) . '.');
        }
        return $mime;
    }

    /** @param list<string> $mimes */
    private static function describe(array $mimes): string
    {
        $names = [];
        foreach ($mimes as $m) {
            $names[] = match (true) {
                $m === self::MIME_PNG => 'PNG',
                $m === self::MIME_JPEG => 'JPG',
                $m === self::MIME_WEBP => 'WebP',
                in_array($m, self::MIME_ICO, true) => 'ICO',
                str_starts_with($m, 'audio/') || $m === 'video/webm' => 'de áudio (WebM, OGG, MP3, M4A ou WAV)',
                default => $m,
            };
        }
        return implode(', ', array_unique($names));
    }

    public static function load(string $path, string $mime): GdImage
    {
        $info = @getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new UploadException('A imagem parece estar corrompida.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UploadException('A imagem tem resolução grande demais.');
        }
        $img = match ($mime) {
            self::MIME_PNG => @imagecreatefrompng($path),
            self::MIME_JPEG => @imagecreatefromjpeg($path),
            self::MIME_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$img instanceof GdImage) {
            throw new UploadException('Não foi possível ler a imagem.');
        }
        if ($mime === self::MIME_JPEG) {
            $img = self::fixOrientation($img, $path);
        }
        return $img;
    }

    /** Corrige a rotação de fotos de celular (EXIF Orientation). */
    private static function fixOrientation(GdImage $img, string $path): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($path);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $img;
        }
        $rotated = imagerotate($img, $angle, 0);
        return $rotated instanceof GdImage ? $rotated : $img;
    }

    /** Redimensiona mantendo proporção, sem ampliar. */
    public static function fit(GdImage $src, int $maxW, int $maxH): GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1.0, $maxW / $w, $maxH / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $dst;
    }

    /** Recorta no centro e redimensiona para um quadrado (favicons). */
    public static function square(GdImage $src, int $size): GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $size, $size, $side, $side);
        return $dst;
    }

    public static function save(GdImage $img, string $dest, string $format, int $quality = 85): void
    {
        $ok = match ($format) {
            'png' => imagepng($img, $dest, 7),
            'jpg' => self::saveJpeg($img, $dest, $quality),
            'webp' => imagewebp($img, $dest, $quality),
            default => false,
        };
        if (!$ok) {
            throw new \RuntimeException('Falha ao gravar a imagem processada.');
        }
        @chmod($dest, 0640);
    }

    private static function saveJpeg(GdImage $img, string $dest, int $quality): bool
    {
        // JPEG não tem transparência: compõe sobre fundo claro.
        $bg = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($bg, 0, 0, imagecolorallocate($bg, 250, 249, 246));
        imagealphablending($bg, true);
        imagecopy($bg, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        imageinterlace($bg, true);
        return imagejpeg($bg, $dest, $quality);
    }

    /** Luminância relativa média (0 = preto, 1 = branco) para controle de contraste. */
    public static function averageLuminance(GdImage $img): float
    {
        $sample = imagecreatetruecolor(24, 24);
        imagecopyresampled($sample, $img, 0, 0, 0, 0, 24, 24, imagesx($img), imagesy($img));
        $total = 0.0;
        for ($x = 0; $x < 24; $x++) {
            for ($y = 0; $y < 24; $y++) {
                $rgb = imagecolorat($sample, $x, $y);
                $lin = static function (int $c): float {
                    $c /= 255;
                    return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
                };
                $total += 0.2126 * $lin(($rgb >> 16) & 0xFF) + 0.7152 * $lin(($rgb >> 8) & 0xFF) + 0.0722 * $lin($rgb & 0xFF);
            }
        }
        return round($total / 576, 4);
    }

    /** Verificação estrutural de um .ico (GD não lê ICO). */
    public static function assertIco(string $path): void
    {
        $fh = fopen($path, 'rb');
        $header = $fh ? (string) fread($fh, 6) : '';
        if ($fh) {
            fclose($fh);
        }
        if (strlen($header) !== 6 || substr($header, 0, 4) !== "\x00\x00\x01\x00") {
            throw new UploadException('O arquivo .ico não é válido.');
        }
        $count = unpack('v', substr($header, 4, 2))[1];
        if ($count < 1 || $count > 16) {
            throw new UploadException('O arquivo .ico não é válido.');
        }
    }
}
