<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Módulo 3 — Detetive de Funções e Classes (LRFFC).
 * Cada conjunto tem perguntas sobre função, característica ou classe, com
 * 3 a 4 cartas. As cartas usam objetos compartilhados ("obj.<nome>"), de
 * modo que a foto do copo de casa vale para todas as perguntas e jogos.
 */
final class DetectiveCatalog
{
    public const MODULE = 'detective';

    /** Objetos ilustrados disponíveis (chave => rótulo). */
    public const OBJECTS = [
        'tesoura'      => 'Tesoura',
        'copo'         => 'Copo',
        'colher'       => 'Colher',
        'lapis'        => 'Lápis',
        'cama'         => 'Cama',
        'guarda-chuva' => 'Guarda-chuva',
        'maca'         => 'Maçã',
        'banana'       => 'Banana',
        'bola'         => 'Bola',
        'sapato'       => 'Sapato',
        'gato'         => 'Gato',
        'camiseta'     => 'Camiseta',
    ];

    private const SETS = [
        'funcoes' => [
            'title'       => 'Para que serve?',
            'description' => 'Função dos objetos do dia a dia.',
            'questions'   => [
                ['key' => 'cortar',   'text' => 'Qual destes usamos para cortar papel?', 'answer' => 'tesoura',      'others' => ['copo', 'colher', 'bola']],
                ['key' => 'beber',    'text' => 'Qual destes usamos para beber água?',   'answer' => 'copo',         'others' => ['lapis', 'sapato', 'tesoura']],
                ['key' => 'escrever', 'text' => 'Qual destes usamos para escrever?',     'answer' => 'lapis',        'others' => ['maca', 'cama', 'copo']],
                ['key' => 'dormir',   'text' => 'Onde nós dormimos?',                    'answer' => 'cama',         'others' => ['colher', 'bola', 'guarda-chuva']],
                ['key' => 'chuva',    'text' => 'Qual destes usamos quando chove?',      'answer' => 'guarda-chuva', 'others' => ['maca', 'lapis', 'copo']],
                ['key' => 'sopa',     'text' => 'Qual destes usamos para tomar sopa?',   'answer' => 'colher',       'others' => ['sapato', 'tesoura', 'gato']],
            ],
        ],
        'classes' => [
            'title'       => 'Qual é o grupo?',
            'description' => 'Classes: frutas, brinquedos, roupas e animais.',
            'questions'   => [
                ['key' => 'fruta',     'text' => 'Qual destes é uma fruta?',        'answer' => 'maca',     'others' => ['bola', 'sapato', 'copo']],
                ['key' => 'brinquedo', 'text' => 'Qual destes é um brinquedo?',     'answer' => 'bola',     'others' => ['colher', 'cama', 'lapis']],
                ['key' => 'pes',       'text' => 'Qual destes calçamos nos pés?',   'answer' => 'sapato',   'others' => ['camiseta', 'banana', 'tesoura']],
                ['key' => 'animal',    'text' => 'Qual destes é um animal?',        'answer' => 'gato',     'others' => ['bola', 'guarda-chuva', 'maca']],
                ['key' => 'roupa',     'text' => 'Qual destes é uma roupa?',        'answer' => 'camiseta', 'others' => ['copo', 'gato', 'lapis']],
                ['key' => 'amarela',   'text' => 'Qual destes é uma fruta amarela?', 'answer' => 'banana',  'others' => ['maca', 'bola', 'sapato']],
            ],
        ],
    ];

    /** @return array{key:string,label:string,image:string,mediaKey:string} */
    public static function object(string $key): array
    {
        return [
            'key'      => $key,
            'label'    => self::OBJECTS[$key],
            'image'    => "/assets/img/objects/{$key}.svg",
            'mediaKey' => "obj.{$key}",
        ];
    }

    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::SETS as $setKey => $set) {
            $questions = [];
            foreach ($set['questions'] as $q) {
                $questions[] = [
                    'key'      => $q['key'],
                    'text'     => $q['text'],
                    'mediaKey' => "det.{$setKey}.{$q['key']}",
                    'answer'   => $q['answer'],
                    'options'  => array_map(self::object(...), [$q['answer'], ...$q['others']]),
                ];
            }
            $out[$setKey] = [
                'key'         => $setKey,
                'title'       => $set['title'],
                'description' => $set['description'],
                'cover'       => $questions[0]['options'][0]['image'],
                'questions'   => $questions,
            ];
        }
        return $out;
    }
}
