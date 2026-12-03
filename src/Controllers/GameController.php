<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Csrf;
use Prumo\Core\View;
use Prumo\Games\SequenceCatalog;
use Prumo\Repositories\ActivitySessionRepository;
use Prumo\Repositories\ChildRepository;
use Prumo\Services\MediaService;

final class GameController extends Controller
{
    /** Módulo 1 — Mestre das Sequências. */
    public function sequences(int $childId): void
    {
        $user = $this->requireUser();
        $child = (new ChildRepository())->findOwned($childId, (int) $user['id']);
        if ($child === null) {
            View::error(404, 'Perfil não encontrado.');
            return;
        }

        $config = [
            'child' => [
                'id'             => (int) $child['id'],
                'name'           => $child['display_name'],
                'latencySeconds' => (int) $child['latency_seconds'],
                'repetitions'    => (int) $child['repetitions'],
                'voice'          => (bool) $child['voice_enabled'],
                'progress'       => $child['settings'][SequenceCatalog::MODULE] ?? new \stdClass(),
            ],
            'activities' => array_values(SequenceCatalog::all()),
            'media'      => (new MediaService())->mapForChild($childId, (int) $user['id']) ?: new \stdClass(),
            'endpoint'   => '/api/criancas/' . $childId . '/sessoes',
            'exitUrl'    => '/painel',
            'csrf'       => Csrf::token(),
        ];

        $this->view('games/sequences', [
            'title'  => 'Mestre das Sequências',
            'child'  => $child,
            'config' => $config,
        ], 'games/layout');
    }

    /** Recebe as métricas silenciosas de uma sessão (JSON). */
    public function storeSession(int $childId): void
    {
        $user = $this->requireUser();
        $children = new ChildRepository();
        $child = $children->findOwned($childId, (int) $user['id']);
        if ($child === null) {
            $this->json(['error' => 'Perfil não encontrado.'], 404);
        }

        $in = $this->request->json();
        $module = (string) ($in['module'] ?? '');
        $activity = (string) ($in['activityKey'] ?? '');
        if ($module !== SequenceCatalog::MODULE || !SequenceCatalog::exists($activity)) {
            $this->json(['error' => 'Atividade inválida.'], 422);
        }

        $clampInt = static fn (mixed $v, int $min, int $max): int => max($min, min($max, (int) (is_numeric($v) ? $v : 0)));
        $clampF = static fn (mixed $v, float $min, float $max): float => max($min, min($max, (float) (is_numeric($v) ? $v : 0)));

        $now = time();
        $started = $clampInt($in['startedAt'] ?? 0, $now - 86400, $now);
        $finished = $clampInt($in['finishedAt'] ?? $now, $started, $now);

        $trials = [];
        foreach (array_slice(is_array($in['trials'] ?? null) ? $in['trials'] : [], 0, 300) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $trials[] = [
                'rep'       => $clampInt($t['rep'] ?? 0, 0, 20),
                'step'      => $clampInt($t['step'] ?? 0, 0, 20),
                'stage'     => $clampInt($t['stage'] ?? 1, 1, 20),
                'attempts'  => $clampInt($t['attempts'] ?? 1, 1, 100),
                'latencyMs' => $clampInt($t['latencyMs'] ?? 0, 0, 3_600_000),
                'support'   => $clampInt($t['support'] ?? 3, 1, 3),
            ];
        }
        $completed = count($trials);
        $planned = $clampInt($in['plannedTrials'] ?? $completed, $completed, 300);
        $attempts = array_sum(array_column($trials, 'attempts'));
        $firstTry = count(array_filter($trials, static fn ($t) => $t['attempts'] === 1));
        $avg = static fn (array $xs): ?float => $xs ? round(array_sum($xs) / count($xs), 2) : null;

        $finalSupport = $clampInt($in['finalSupportLevel'] ?? 1, 1, 3);
        $stage = $clampInt($in['finalStage'] ?? 1, 1, 20);

        $id = (new ActivitySessionRepository())->create($childId, [
            'module'              => $module,
            'activity_key'        => $activity,
            'started_at'          => $started,
            'finished_at'         => $finished,
            'planned_trials'      => $planned,
            'completed_trials'    => $completed,
            'total_attempts'      => $attempts,
            'first_try_correct'   => $firstTry,
            'avg_attempts'        => $avg(array_column($trials, 'attempts')),
            'avg_latency_seconds' => ($l = $avg(array_column($trials, 'latencyMs'))) !== null ? round($l / 1000, 2) : null,
            'avg_support_level'   => $avg(array_column($trials, 'support')),
            'final_support_level' => $finalSupport,
            'completion_rate'     => $planned > 0 ? round(100 * $completed / $planned, 2) : 0,
            'details'             => ['trials' => $trials, 'finalStage' => $stage, 'aborted' => (bool) ($in['aborted'] ?? false)],
        ]);

        // Guarda o ponto de partida da próxima sessão (estágio e nível de apoio).
        $children->saveProgress($childId, (int) $user['id'], $module, $activity, [
            'stage'   => $stage,
            'support' => $finalSupport,
        ]);

        $this->json(['ok' => true, 'id' => $id]);
    }
}
