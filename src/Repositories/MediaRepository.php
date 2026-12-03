<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

final class MediaRepository
{
    /** @return list<array<string,mixed>> */
    public function forChild(int $childId, int $ownerId): array
    {
        return Database::all(
            'SELECT id, media_type, target_key, label, mime_type, size_bytes, created_at
               FROM custom_media WHERE child_id = :child AND owner_id = :owner ORDER BY target_key, media_type',
            ['child' => $childId, 'owner' => $ownerId]
        );
    }

    /**
     * Fotos e voz das atividades criadas pela família (sem criança específica).
     * @return list<array<string,mixed>>
     */
    public function forFamily(int $ownerId, ?string $prefix = null): array
    {
        return Database::all(
            "SELECT * FROM custom_media
              WHERE child_id IS NULL AND owner_id = :owner
                AND (CAST(:prefix AS text) IS NULL OR starts_with(target_key, CAST(:prefix2 AS text)))
              ORDER BY target_key, media_type",
            ['owner' => $ownerId, 'prefix' => $prefix, 'prefix2' => $prefix]
        );
    }

    /** @return array<string,mixed>|null */
    public function findOwned(int $id, int $ownerId): ?array
    {
        return Database::one('SELECT * FROM custom_media WHERE id = :id AND owner_id = :owner', ['id' => $id, 'owner' => $ownerId]);
    }

    /** @return array<string,mixed>|null */
    public function findTarget(?int $childId, int $ownerId, string $type, string $target): ?array
    {
        if ($childId === null) {
            return Database::one(
                'SELECT * FROM custom_media WHERE child_id IS NULL AND owner_id = :owner AND media_type = :type AND target_key = :target',
                ['owner' => $ownerId, 'type' => $type, 'target' => $target]
            );
        }
        return Database::one(
            'SELECT * FROM custom_media WHERE child_id = :child AND media_type = :type AND target_key = :target',
            ['child' => $childId, 'type' => $type, 'target' => $target]
        );
    }

    /** @param array<string,mixed> $m */
    public function insert(array $m): int
    {
        return (int) Database::one(
            'INSERT INTO custom_media (owner_id, child_id, media_type, target_key, label, stored_name, mime_type, size_bytes)
             VALUES (:owner, :child, :type, :target, :label, :stored, :mime, :size) RETURNING id',
            $m
        )['id'];
    }

    public function delete(int $id, int $ownerId): void
    {
        Database::run('DELETE FROM custom_media WHERE id = :id AND owner_id = :owner', ['id' => $id, 'owner' => $ownerId]);
    }
}
