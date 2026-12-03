<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Módulo 4 — Pausa Calma e Treino de Espera (Autorregulação).
 * Temporizador visual previsível (30 a 120 s) com respiração guiada.
 */
final class CalmCatalog
{
    public const MODULE = 'calm';
    public const MIN_SECONDS = 30;
    public const MAX_SECONDS = 120;

    private const PAUSES = [
        'curta' => ['title' => 'Pausa curta',  'duration' => 30,  'breath' => 4, 'message' => 'Vamos respirar devagar enquanto esperamos.'],
        'media' => ['title' => 'Pausa média',  'duration' => 60,  'breath' => 5, 'message' => 'Respira fundo, solta devagar. Logo vem a próxima atividade.'],
        'longa' => ['title' => 'Pausa longa',  'duration' => 120, 'breath' => 6, 'message' => 'Agora é hora de descansar o corpo e esperar com calma.'],
    ];

    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::PAUSES as $key => $p) {
            $out[$key] = [
                'key'         => $key,
                'title'       => $p['title'],
                'description' => $p['duration'] . ' segundos de respiração guiada.',
                'cover'       => '/assets/img/games/calma.svg',
                'duration'    => $p['duration'],
                'breath'      => $p['breath'],
                'message'     => $p['message'],
                'mediaKey'    => "calm.{$key}",
                'next'        => null,
            ];
        }
        return $out;
    }
}
