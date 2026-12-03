<?php

declare(strict_types=1);

namespace Prumo\Repositories;

use Prumo\Core\Database;

final class ActivitySessionRepository
{
    /** @param array<string,mixed> $s */
    public function create(int $childId, array $s): int
    {
        return (int) Database::one(
            'INSERT INTO activity_sessions (child_id, module, activity_key, started_at, finished_at, planned_trials,
                    completed_trials, total_attempts, first_try_correct, avg_attempts, avg_latency_seconds,
                    avg_support_level, final_support_level, completion_rate, details)
             VALUES (:child, :module, :activity, to_timestamp(:started), to_timestamp(:finished), :planned,
                    :completed, :attempts, :first_try, :avg_attempts, :avg_latency,
                    :avg_support, :final_support, :completion, CAST(:details AS jsonb))
             RETURNING id',
            [
                'child' => $childId,
                'module' => $s['module'],
                'activity' => $s['activity_key'],
                'started' => $s['started_at'],
                'finished' => $s['finished_at'],
                'planned' => $s['planned_trials'],
                'completed' => $s['completed_trials'],
                'attempts' => $s['total_attempts'],
                'first_try' => $s['first_try_correct'],
                'avg_attempts' => $s['avg_attempts'],
                'avg_latency' => $s['avg_latency_seconds'],
                'avg_support' => $s['avg_support_level'],
                'final_support' => $s['final_support_level'],
                'completion' => $s['completion_rate'],
                'details' => json_encode($s['details'], JSON_THROW_ON_ERROR),
            ]
        )['id'];
    }

    /** @return list<array<string,mixed>> */
    public function recentForChild(int $childId, int $limit = 50): array
    {
        return Database::all(
            'SELECT id, module, activity_key, started_at, finished_at, planned_trials, completed_trials,
                    total_attempts, first_try_correct, avg_attempts, avg_latency_seconds, avg_support_level,
                    final_support_level, completion_rate
               FROM activity_sessions WHERE child_id = :child
              ORDER BY started_at DESC LIMIT :limit',
            ['child' => $childId, 'limit' => $limit]
        );
    }

    /** Evolução semanal (últimas N semanas). @return list<array<string,mixed>> */
    public function weeklyForChild(int $childId, int $weeks = 12): array
    {
        return Database::all(
            "SELECT date_trunc('week', started_at)::date AS week_start,
                    count(*)                               AS sessions,
                    round(avg(avg_attempts), 2)            AS avg_attempts,
                    round(avg(avg_latency_seconds), 2)     AS avg_latency,
                    round(avg(avg_support_level), 2)       AS avg_support,
                    round(avg(completion_rate), 1)         AS completion,
                    round(100.0 * sum(first_try_correct) / NULLIF(sum(completed_trials), 0), 1) AS first_try_pct
               FROM activity_sessions
              WHERE child_id = :child AND started_at > now() - make_interval(weeks => :weeks)
              GROUP BY 1 ORDER BY 1",
            ['child' => $childId, 'weeks' => $weeks]
        );
    }
}
