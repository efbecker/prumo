<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Relógio dentro das atividades: o adulto define, por criança, quanto tempo
 * cada atividade dura e o que vem depois. Fica em children.settings.timers:
 *
 *   {"sequences:mochila": {"minutes": 5, "kind": "relogio", "next": "routines:dentes", "label": ""}}
 *
 * "next" aponta para outra atividade do Prumo (a ponte mostra a figura dela e
 * um botão para começar); "label" é um texto livre (ex.: "Lanche") usado
 * quando a próxima coisa não é uma atividade do Prumo.
 */
final class ActivityTimers
{
    public const KINDS = ['relogio' => 'Relógio', 'ampulheta' => 'Ampulheta'];
    public const MAX_MINUTES = 60;

    /**
     * Todas as atividades da família, agrupadas por módulo.
     * @return array<string, array{title:string, activities:list<array<string,mixed>>}>
     */
    public static function catalog(int $ownerId): array
    {
        $out = [];
        foreach (Modules::ALL as $module => $info) {
            $out[$module] = ['title' => $info['title'], 'activities' => ActivityCatalog::forModule($module, $ownerId)];
        }
        return $out;
    }

    /**
     * Valida o formulário: timers[<módulo:chave>][minutes|kind|next|label].
     * @param array<string, array{title:string, activities:list<array<string,mixed>>}> $catalog
     * @return array<string, array{minutes:int, kind:string, next:string, label:string}>
     */
    public static function fromInput(mixed $input, array $catalog): array
    {
        $valid = [];
        foreach ($catalog as $module => $group) {
            foreach ($group['activities'] as $a) {
                $valid[$module . ':' . $a['key']] = true;
            }
        }
        $out = [];
        foreach (is_array($input) ? $input : [] as $id => $row) {
            if (!is_string($id) || !isset($valid[$id]) || !is_array($row)) {
                continue;
            }
            $minutes = is_numeric($row['minutes'] ?? null) ? (int) $row['minutes'] : 0;
            if ($minutes < 1) {
                continue; // sem relógio nesta atividade
            }
            $next = is_string($row['next'] ?? null) && isset($valid[$row['next']]) && $row['next'] !== $id ? $row['next'] : '';
            $label = is_string($row['label'] ?? null) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $row['label']) ?? ''), 0, 40) : '';
            $kind = is_string($row['kind'] ?? null) && isset(self::KINDS[$row['kind']]) ? $row['kind'] : 'relogio';
            $out[$id] = ['minutes' => min(self::MAX_MINUTES, $minutes), 'kind' => $kind, 'next' => $next, 'label' => $label];
        }
        return $out;
    }

    /**
     * Relógios das atividades de um módulo, prontos para o jogo.
     * @param array<string,mixed> $settings children.settings
     * @return array<string, array<string,mixed>> chave da atividade => relógio
     */
    public static function forGame(array $settings, string $module, int $childId, int $ownerId): array
    {
        $timers = is_array($settings['timers'] ?? null) ? $settings['timers'] : [];
        $mine = array_filter($timers, static fn ($t, $id) => is_array($t) && str_starts_with((string) $id, $module . ':'), ARRAY_FILTER_USE_BOTH);
        if (!$mine) {
            return [];
        }
        $catalog = self::catalog($ownerId);
        $find = static function (string $id) use ($catalog): ?array {
            [$m, $k] = array_pad(explode(':', $id, 2), 2, '');
            foreach ($catalog[$m]['activities'] ?? [] as $a) {
                if ((string) $a['key'] === $k) {
                    return [$m, $a];
                }
            }
            return null;
        };

        $out = [];
        foreach ($mine as $id => $t) {
            if ($find((string) $id) === null) {
                continue; // atividade apagada
            }
            $next = null;
            if (($t['next'] ?? '') !== '' && ($hit = $find((string) $t['next'])) !== null) {
                [$m, $a] = $hit;
                $next = [
                    'label'    => $a['title'],
                    'image'    => $a['cover'] ?? null,
                    'mediaKey' => $a['coverKey'] ?? null,
                    'url'      => '/criancas/' . $childId . '/jogar/' . Modules::get($m)['slug'] . '?atividade=' . rawurlencode((string) $a['key']),
                ];
            } elseif (($t['label'] ?? '') !== '') {
                $next = ['label' => (string) $t['label'], 'image' => null, 'mediaKey' => null, 'url' => null];
            }
            $key = explode(':', (string) $id, 2)[1];
            $out[$key] = [
                'minutes' => max(1, min(self::MAX_MINUTES, (int) ($t['minutes'] ?? 0))),
                'kind'    => isset(self::KINDS[$t['kind'] ?? '']) ? $t['kind'] : 'relogio',
                'next'    => $next,
            ];
        }
        return $out;
    }
}
