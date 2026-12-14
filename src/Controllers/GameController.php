<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Csrf;
use Prumo\Core\View;
use Prumo\Games\ActivityCatalog;
use Prumo\Games\ActivityTimers;
use Prumo\Games\Modules;
use Prumo\Repositories\ActivitySessionRepository;
use Prumo\Repositories\ChildRepository;
use Prumo\Services\MediaService;

final class GameController extends Controller
{
    /** Módulo 1 — Mestre das Sequências. */
    public function sequences(int $childId): void
    {
        $this->play($childId, 'sequences');
    }

    /** Módulo 2 — Simulador de Rotinas e AVDs. */
    public function routines(int $childId): void
    {
        $this->play($childId, 'routines');
    }

    /** Módulo 3 — Detetive de Funções e Classes. */
    public function detective(int $childId): void
    {
        $this->play($childId, 'detective');
    }

    /** Módulo 4 — Pausa Calma e Treino de Espera. */
    public function calm(int $childId): void
    {
        $this->play($childId, 'calm');
    }

    /** Módulo 5 — Jogo de Turnos com Parceiro Virtual. */
    public function turns(int $childId): void
    {
        $this->play($childId, 'turns');
    }

    private function play(int $childId, string $module): void
    {
        $user = $this->requireUser();
        $child = (new ChildRepository())->findOwned($childId, (int) $user['id']);
        if ($child === null) {
            View::error(404, 'Perfil não encontrado.');
            return;
        }
        $info = Modules::get($module);
        $activities = ActivityCatalog::forModule($module, (int) $user['id']);
        // Abrir direto uma atividade (ponte do relógio: "Agora: …").
        $autostart = $this->request->query('atividade', '');
        $autostart = is_string($autostart) ? $autostart : '';
        $autostart = in_array($autostart, array_map(static fn ($a) => (string) $a['key'], $activities), true) ? $autostart : null;

        $config = [
            'module' => $module,
            'child'  => [
                'id'             => (int) $child['id'],
                'name'           => $child['display_name'],
                'latencySeconds' => (int) $child['latency_seconds'],
                'repetitions'    => (int) $child['repetitions'],
                'voice'          => (bool) $child['voice_enabled'],
                'progress'       => $child['settings'][$module] ?? new \stdClass(),
            ],
            'activities' => $activities,
            'autostart'  => $autostart,
            'timers'     => ActivityTimers::forGame($child['settings'], $module, (int) $child['id'], (int) $user['id']) ?: new \stdClass(),
            'media'      => (new MediaService())->mapForChild($childId, (int) $user['id']) ?: new \stdClass(),
            'endpoint'   => '/api/criancas/' . $childId . '/sessoes',
            'exitUrl'    => '/painel',
            'createUrl'  => '/conteudos/novo?tipo=' . $module,
            'csrf'       => Csrf::token(),
        ];

        $this->view('games/play', [
            'title'  => $info['title'],
            'child'  => $child,
            'config' => $config,
            'script' => $info['script'],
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
        $activity = substr((string) ($in['activityKey'] ?? ''), 0, 80);
        if (!ActivityCatalog::exists($module, $activity, (int) $user['id'])) {
            $this->json(['error' => 'Atividade inválida.'], 422);
        }

        $clampInt = static fn (mixed $v, int $min, int $max): int => max($min, min($max, (int) (is_numeric($v) ? $v : 0)));
        $optInt = static fn (mixed $v, int $min, int $max): ?int => is_numeric($v) ? max($min, min($max, (int) $v)) : null;

        $now = time();
        $started = $clampInt($in['startedAt'] ?? 0, $now - 86400, $now);
        $finished = $clampInt($in['finishedAt'] ?? $now, $started, $now);

        $trials = [];
        foreach (array_slice(is_array($in['trials'] ?? null) ? $in['trials'] : [], 0, 300) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $trial = [
                'rep'       => $clampInt($t['rep'] ?? 0, 0, 50),
                'step'      => $clampInt($t['step'] ?? 0, 0, 50),
                'stage'     => $clampInt($t['stage'] ?? 1, 1, 20),
                'attempts'  => $clampInt($t['attempts'] ?? 1, 1, 100),
                // Latência e apoio podem não se aplicar (ex.: Pausa Calma).
                'latencyMs' => $optInt($t['latencyMs'] ?? null, 0, 3_600_000),
                'support'   => $optInt($t['support'] ?? null, 1, 3),
            ];
            foreach (['outOfTurn' => 1000, 'seconds' => 600, 'options' => 10] as $extra => $max) {
                if (isset($t[$extra])) {
                    $trial[$extra] = $clampInt($t[$extra], 0, $max);
                }
            }
            $trials[] = $trial;
        }
        $completed = count($trials);
        $planned = $clampInt($in['plannedTrials'] ?? $completed, $completed, 300);
        $attempts = array_sum(array_column($trials, 'attempts'));
        $firstTry = count(array_filter($trials, static fn ($t) => $t['attempts'] === 1));
        $avg = static function (array $xs): ?float {
            $xs = array_filter($xs, static fn ($x) => $x !== null);
            return $xs ? round(array_sum($xs) / count($xs), 2) : null;
        };

        $finalSupport = $optInt($in['finalSupportLevel'] ?? null, 1, 3);
        $stage = $clampInt($in['finalStage'] ?? 1, 1, 20);

        // Resumo numérico específico do módulo (ex.: pares do jogo, segundos de espera).
        $summary = [];
        foreach (is_array($in['summary'] ?? null) ? $in['summary'] : [] as $k => $v) {
            if (is_string($k) && preg_match('/^[a-zA-Z]{1,24}$/', $k) && is_numeric($v) && count($summary) < 12) {
                $summary[$k] = max(0, min(100000, (int) $v));
            }
        }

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
            'details'             => ['trials' => $trials, 'finalStage' => $stage, 'aborted' => (bool) ($in['aborted'] ?? false), 'summary' => $summary],
        ]);

        // Guarda o ponto de partida da próxima sessão (estágio e nível de apoio).
        $progress = ['stage' => $stage];
        if ($finalSupport !== null) {
            $progress['support'] = $finalSupport;
        }
        $children->saveProgress($childId, (int) $user['id'], $module, $activity, $progress);

        $this->json(['ok' => true, 'id' => $id]);
    }
}
