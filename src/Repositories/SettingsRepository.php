<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

final class SettingsRepository
{
    /** @return array<string,?string> */
    public function all(): array
    {
        $out = [];
        foreach (Database::all('SELECT key, value FROM site_settings') as $row) {
            $out[$row['key']] = $row['value'];
        }
        return $out;
    }

    public function set(string $key, ?string $value, ?int $userId): void
    {
        Database::run(
            'INSERT INTO site_settings (key, value, updated_by, updated_at)
             VALUES (:key, :value, :uid, now())
             ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value,
                 updated_by = EXCLUDED.updated_by, updated_at = now()',
            ['key' => $key, 'value' => $value, 'uid' => $userId]
        );
    }
}
