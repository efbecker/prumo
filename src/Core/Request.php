<?php

declare(strict_types=1);

namespace Prumo\Core;

final class Request
{
    /** @var array<string,mixed>|null */
    private ?array $jsonCache = null;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $path = '/' . trim($path, '/');
        return $path;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    /** Texto do formulário já aparado; nunca retorna array. */
    public function string(string $key, int $maxLength = 1000): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }
        $value = trim($value);
        return mb_substr($value, 0, $maxLength);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $_POST[$key] ?? null;
        return is_scalar($value) && preg_match('/^-?\d{1,9}$/', (string) $value) ? (int) $value : $default;
    }

    /** @return array<string,mixed>|null */
    public function file(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
            return null;
        }
        return $file['error'] === UPLOAD_ERR_NO_FILE ? null : $file;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $value = $_SERVER[$key] ?? null;
        return is_string($value) ? $value : null;
    }

    /** @return array<string,mixed> */
    public function json(): array
    {
        if ($this->jsonCache === null) {
            $this->jsonCache = [];
            $type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($type, 'json') || str_contains($type, 'text/plain')) {
                $raw = file_get_contents('php://input', false, null, 0, 512 * 1024);
                $data = json_decode((string) $raw, true);
                $this->jsonCache = is_array($data) ? $data : [];
            }
        }
        return $this->jsonCache;
    }

    public function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public function wantsJson(): bool
    {
        return str_starts_with($this->path(), '/api/')
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
    }
}
