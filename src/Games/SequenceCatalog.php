<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Módulo 1 — Mestre das Sequências (Funções Executivas).
 *
 * Cada atividade é uma cadeia de etapas em ordem. A chave de cada etapa
 * ("seq.<atividade>.<etapa>") é a mesma usada em custom_media.target_key
 * para substituir a ilustração por uma foto real ou um áudio gravado.
 */
final class SequenceCatalog
{
    public const MODULE = 'sequences';

    /** @var array<string, array{title:string, description:string, steps: list<array{key:string,label:string}>}> */
    private const ACTIVITIES = [
        'mochila' => [
            'title'       => 'Arrumar a mochila',
            'description' => 'Organizar o material da escola, do começo ao fim.',
            'steps'       => [
                ['key' => 'abrir',     'label' => 'Abrir a mochila'],
                ['key' => 'caderno',   'label' => 'Guardar o caderno'],
                ['key' => 'estojo',    'label' => 'Guardar o estojo'],
                ['key' => 'lancheira', 'label' => 'Guardar a lancheira'],
                ['key' => 'fechar',    'label' => 'Fechar o zíper'],
            ],
        ],
        'torre' => [
            'title'       => 'Montar a torre de blocos',
            'description' => 'Montar um brinquedo do maior para o menor.',
            'steps'       => [
                ['key' => 'base',     'label' => 'Colocar o bloco grande'],
                ['key' => 'meio',     'label' => 'Colocar o bloco médio'],
                ['key' => 'topo',     'label' => 'Colocar o bloco pequeno'],
                ['key' => 'bandeira', 'label' => 'Colocar a bandeirinha'],
            ],
        ],
        'planta' => [
            'title'       => 'Plantar uma semente',
            'description' => 'Cuidar de uma plantinha passo a passo.',
            'steps'       => [
                ['key' => 'terra',   'label' => 'Colocar terra no vaso'],
                ['key' => 'buraco',  'label' => 'Fazer um buraquinho'],
                ['key' => 'semente', 'label' => 'Colocar a semente'],
                ['key' => 'regar',   'label' => 'Regar com água'],
            ],
        ],
        'sanduiche' => [
            'title'       => 'Fazer um sanduíche',
            'description' => 'Preparar um lanche simples em ordem.',
            'steps'       => [
                ['key' => 'pao',     'label' => 'Pegar o pão'],
                ['key' => 'passar',  'label' => 'Passar o requeijão'],
                ['key' => 'queijo',  'label' => 'Colocar o queijo'],
                ['key' => 'fechar',  'label' => 'Fechar o sanduíche'],
            ],
        ],
    ];

    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::ACTIVITIES as $key => $activity) {
            $steps = [];
            foreach ($activity['steps'] as $i => $step) {
                $steps[] = [
                    'key'       => $step['key'],
                    'order'     => $i + 1,
                    'label'     => $step['label'],
                    'mediaKey'  => "seq.{$key}.{$step['key']}",
                    'image'     => "/assets/img/sequences/{$key}-{$step['key']}.svg",
                ];
            }
            $out[$key] = [
                'key'         => $key,
                'title'       => $activity['title'],
                'description' => $activity['description'],
                'cover'       => "/assets/img/sequences/{$key}-{$activity['steps'][0]['key']}.svg",
                'steps'       => $steps,
            ];
        }
        return $out;
    }

    public static function exists(string $activityKey): bool
    {
        return isset(self::ACTIVITIES[$activityKey]);
    }

    /** @return array<string,string> mediaKey => rótulo legível */
    public static function mediaTargets(): array
    {
        $targets = [];
        foreach (self::all() as $activity) {
            foreach ($activity['steps'] as $step) {
                $targets[$step['mediaKey']] = $activity['title'] . ' — ' . $step['order'] . '. ' . $step['label'];
            }
        }
        return $targets;
    }
}
