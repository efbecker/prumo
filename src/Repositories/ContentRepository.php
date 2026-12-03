<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

/**
 * Atividades criadas por cada família (sequências, rotinas, perguntas,
 * pausas e jogos da memória). TODA consulta filtra por owner_id.
 */
final class ContentRepository
{
    /** @return list<array<string,mixed>> */
    public function forOwner(int $ownerId, ?string $module = null): array
    {
        $rows = Database::all(
            'SELECT * FROM activity_content
              WHERE owner_id = :owner AND (CAST(:module AS text) IS NULL OR module = CAST(:module2 AS text))
              ORDER BY module, lower(title), id',
            ['owner' => $ownerId, 'module' => $module, 'module2' => $module]
        );
        return array_map(self::decode(...), $rows);
    }

    /** @return array<string,mixed>|null */
    public function findOwned(int $id, int $ownerId): ?array
    {
        $row = Database::one('SELECT * FROM activity_content WHERE id = :id AND owner_id = :owner', ['id' => $id, 'owner' => $ownerId]);
        return $row ? self::decode($row) : null;
    }

    /** @param array<string,mixed> $data */
    public function create(int $ownerId, string $module, string $title, ?string $description, array $data): int
    {
        return (int) Database::one(
            'INSERT INTO activity_content (owner_id, module, title, description, data)
             VALUES (:owner, :module, :title, :description, CAST(:data AS jsonb)) RETURNING id',
            [
                'owner' => $ownerId, 'module' => $module, 'title' => $title, 'description' => $description,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]
        )['id'];
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, int $ownerId, string $title, ?string $description, array $data): void
    {
        Database::run(
            'UPDATE activity_content SET title = :title, description = :description, data = CAST(:data AS jsonb)
              WHERE id = :id AND owner_id = :owner',
            [
                'id' => $id, 'owner' => $ownerId, 'title' => $title, 'description' => $description,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]
        );
    }

    public function delete(int $id, int $ownerId): void
    {
        Database::run('DELETE FROM activity_content WHERE id = :id AND owner_id = :owner', ['id' => $id, 'owner' => $ownerId]);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function decode(array $row): array
    {
        $row['data'] = json_decode((string) $row['data'], true) ?: [];
        return $row;
    }
}
