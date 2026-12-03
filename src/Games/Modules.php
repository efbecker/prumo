<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Registro dos cinco módulos de jogos. Cada módulo tem um identificador
 * interno (gravado em activity_sessions.module e activity_content.module),
 * um trecho de URL, o script do jogo e o catálogo de atividades prontas.
 */
final class Modules
{
    public const ALL = [
        'sequences' => [
            'slug'   => 'sequencias',
            'title'  => 'Mestre das Sequências',
            'area'   => 'Funções executivas',
            'script' => 'SequenceMaster.js',
            'icon'   => '/assets/img/sequences/torre-meio.svg',
            'noun'   => 'sequência',
            'help'   => 'Uma atividade montada em etapas, na ordem certa (ex.: arrumar a mochila).',
        ],
        'routines' => [
            'slug'   => 'rotinas',
            'title'  => 'Simulador de Rotinas',
            'area'   => 'Autonomia (AVDs)',
            'script' => 'RoutineSimulator.js',
            'icon'   => '/assets/img/routines/dentes-escovar.svg',
            'noun'   => 'rotina',
            'help'   => 'Uma tarefa do dia a dia dividida em passos (ex.: escovar os dentes, tomar banho).',
        ],
        'detective' => [
            'slug'   => 'detetive',
            'title'  => 'Detetive de Funções',
            'area'   => 'Repertório verbal',
            'script' => 'FunctionDetective.js',
            'icon'   => '/assets/img/objects/tesoura.svg',
            'noun'   => 'conjunto de perguntas',
            'help'   => 'Perguntas com 2 a 4 cartas (ex.: “Qual destes usamos para cortar papel?”).',
        ],
        'calm' => [
            'slug'   => 'pausa-calma',
            'title'  => 'Pausa Calma',
            'area'   => 'Autorregulação',
            'script' => 'CalmPause.js',
            'icon'   => '/assets/img/games/calma.svg',
            'noun'   => 'pausa',
            'help'   => 'Um tempo de espera com respiração guiada e o aviso do que vem depois.',
        ],
        'turns' => [
            'slug'   => 'turnos',
            'title'  => 'Jogo de Turnos',
            'area'   => 'Habilidades sociais',
            'script' => 'TurnTaking.js',
            'icon'   => '/assets/img/games/amigo.svg',
            'noun'   => 'jogo da memória',
            'help'   => 'Um jogo da memória em dupla com o Amigo, alternando “Sua vez” e “Vez do amigo”.',
        ],
    ];

    public static function exists(string $module): bool
    {
        return isset(self::ALL[$module]);
    }

    /** @return array<string,string> */
    public static function get(string $module): array
    {
        return self::ALL[$module] ?? throw new \InvalidArgumentException('Módulo inválido: ' . $module);
    }

    public static function title(string $module): string
    {
        return self::ALL[$module]['title'] ?? $module;
    }

    /** @return array<string,mixed> atividades prontas, no formato usado pelos jogos */
    public static function builtin(string $module): array
    {
        return match ($module) {
            'sequences' => SequenceCatalog::all(),
            'routines'  => RoutineCatalog::all(),
            'detective' => DetectiveCatalog::all(),
            'calm'      => CalmCatalog::all(),
            'turns'     => TurnsCatalog::all(),
            default     => [],
        };
    }
}
