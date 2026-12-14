<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

/**
 * Perfis das crianças. TODA consulta filtra por parent_id: um responsável
 * nunca enxerga (nem por ID adivinhado) dados de outra família.
 */
final class ChildRepository
{
    public const COLORS = ['#A8C5B5', '#B7C9E2', '#E8CFC0', '#D9CDE8', '#EAD9A8', '#C5D9C0'];

    /** @return list<array<string,mixed>> */
    public function forParent(int $parentId): array
    {
        return Database::all(
            'SELECT c.*, (SELECT max(started_at) FROM activity_sessions s WHERE s.child_id = c.id) AS last_session_at
               FROM children c WHERE c.parent_id = :pid ORDER BY c.display_name',
            ['pid' => $parentId]
        );
    }

    /** @return array<string,mixed>|null */
    public function findOwned(int $childId, int $parentId): ?array
    {
        $row = Database::one('SELECT * FROM children WHERE id = :id AND parent_id = :pid', ['id' => $childId, 'pid' => $parentId]);
        if ($row) {
            $row['settings'] = json_decode((string) $row['settings'], true) ?: [];
        }
        return $row;
    }

    /**
     * @param array<string,mixed> $data
     * @return list<string> erros
     */
    public static function validate(array $data): array
    {
        $errors = [];
        if ($data['display_name'] === '' || mb_strlen($data['display_name']) > 60) {
            $errors[] = 'Informe o nome ou apelido da criança (até 60 caracteres).';
        }
        if ($data['birth_year'] !== null && ($data['birth_year'] < 1990 || $data['birth_year'] > (int) date('Y'))) {
            $errors[] = 'Ano de nascimento inválido.';
        }
        if ($data['latency_seconds'] < 3 || $data['latency_seconds'] > 12) {
            $errors[] = 'O tempo de latência deve ficar entre 3 e 12 segundos.';
        }
        if ($data['repetitions'] < 5 || $data['repetitions'] > 8) {
            $errors[] = 'As repetições devem ficar entre 5 e 8.';
        }
        if (!in_array($data['avatar_color'], self::COLORS, true)) {
            $errors[] = 'Cor inválida.';
        }
        if (mb_strlen((string) $data['notes']) > 2000) {
            $errors[] = 'As observações devem ter até 2000 caracteres.';
        }
        return $errors;
    }

    /** @param array<string,mixed> $data */
    public function create(int $parentId, array $data): int
    {
        return (int) Database::one(
            'INSERT INTO children (parent_id, display_name, birth_year, latency_seconds, repetitions, voice_enabled, avatar_color, notes)
             VALUES (:pid, :name, :year, :lat, :rep, :voice, :color, :notes) RETURNING id',
            [
                'pid' => $parentId, 'name' => $data['display_name'], 'year' => $data['birth_year'],
                'lat' => $data['latency_seconds'], 'rep' => $data['repetitions'],
                'voice' => $data['voice_enabled'] ? 't' : 'f', 'color' => $data['avatar_color'], 'notes' => $data['notes'],
            ]
        )['id'];
    }

    /** @param array<string,mixed> $data */
    public function update(int $childId, int $parentId, array $data): void
    {
        Database::run(
            'UPDATE children SET display_name = :name, birth_year = :year, latency_seconds = :lat,
                    repetitions = :rep, voice_enabled = :voice, avatar_color = :color, notes = :notes
              WHERE id = :id AND parent_id = :pid',
            [
                'id' => $childId, 'pid' => $parentId, 'name' => $data['display_name'], 'year' => $data['birth_year'],
                'lat' => $data['latency_seconds'], 'rep' => $data['repetitions'],
                'voice' => $data['voice_enabled'] ? 't' : 'f', 'color' => $data['avatar_color'], 'notes' => $data['notes'],
            ]
        );
    }

    public function delete(int $childId, int $parentId): bool
    {
        return Database::run('DELETE FROM children WHERE id = :id AND parent_id = :pid', ['id' => $childId, 'pid' => $parentId])
            ->rowCount() === 1;
    }

    /**
     * Mescla progresso de um jogo no JSON de configurações da criança
     * (ex.: {"sequences": {"mochila": {"stage": 2, "support": 2}}}).
     * @param array<string,mixed> $progress
     */
    public function saveProgress(int $childId, int $parentId, string $module, string $activity, array $progress): void
    {
        Database::run(
            'UPDATE children
                SET settings = settings || jsonb_build_object(
                        CAST(:m1 AS text),
                        COALESCE(settings -> CAST(:m2 AS text), \'{}\'::jsonb)
                            || jsonb_build_object(CAST(:activity AS text), CAST(:progress AS jsonb)))
              WHERE id = :id AND parent_id = :pid',
            [
                'm1' => $module, 'm2' => $module, 'activity' => $activity,
                'progress' => json_encode($progress, JSON_THROW_ON_ERROR),
                'id' => $childId, 'pid' => $parentId,
            ]
        );
    }

    /**
     * Grava os relógios das atividades (children.settings.timers), por inteiro.
     * @param array<string,mixed> $timers
     */
    public function saveTimers(int $childId, int $parentId, array $timers): void
    {
        Database::run(
            'UPDATE children
                SET settings = settings || jsonb_build_object(\'timers\', CAST(:timers AS jsonb))
              WHERE id = :id AND parent_id = :pid',
            ['timers' => json_encode((object) $timers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'id' => $childId, 'pid' => $parentId]
        );
    }
}
