<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Módulo 2 — Simulador de Rotinas e AVDs (Autonomia).
 * Análise de tarefas: cada rotina é uma lista de passos em ordem.
 * Chave de mídia de cada passo: "rot.<rotina>.<passo>".
 */
final class RoutineCatalog
{
    public const MODULE = 'routines';

    private const ROUTINES = [
        'dentes' => [
            'title'       => 'Escovar os dentes',
            'description' => 'Higiene bucal, passo a passo.',
            'steps'       => [
                ['key' => 'pegar',    'label' => 'Pegar a escova'],
                ['key' => 'pasta',    'label' => 'Colocar a pasta'],
                ['key' => 'escovar',  'label' => 'Escovar os dentes'],
                ['key' => 'enxaguar', 'label' => 'Enxaguar a boca'],
                ['key' => 'guardar',  'label' => 'Guardar a escova'],
            ],
        ],
        'maos' => [
            'title'       => 'Lavar as mãos',
            'description' => 'Mãos limpas antes de comer e depois do banheiro.',
            'steps'       => [
                ['key' => 'torneira', 'label' => 'Abrir a torneira'],
                ['key' => 'molhar',   'label' => 'Molhar as mãos'],
                ['key' => 'sabonete', 'label' => 'Passar sabonete'],
                ['key' => 'esfregar', 'label' => 'Esfregar as mãos'],
                ['key' => 'secar',    'label' => 'Secar com a toalha'],
            ],
        ],
    ];

    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::ROUTINES as $key => $r) {
            $steps = [];
            foreach ($r['steps'] as $i => $s) {
                $steps[] = [
                    'key'      => $s['key'],
                    'order'    => $i + 1,
                    'label'    => $s['label'],
                    'mediaKey' => "rot.{$key}.{$s['key']}",
                    'image'    => "/assets/img/routines/{$key}-{$s['key']}.svg",
                ];
            }
            $out[$key] = [
                'key'         => $key,
                'title'       => $r['title'],
                'description' => $r['description'],
                'cover'       => $steps[2]['image'] ?? $steps[0]['image'],
                'steps'       => $steps,
            ];
        }
        return $out;
    }
}
