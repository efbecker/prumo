<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Módulo 5 — Jogo de Turnos com Parceiro Virtual (Habilidades Sociais).
 * Jogo da memória em dupla com um amigo virtual calmo e previsível.
 */
final class TurnsCatalog
{
    public const MODULE = 'turns';
    public const MIN_PAIRS = 2;
    public const MAX_PAIRS = 6;

    private const BOARDS = [
        'pequeno' => ['title' => 'Memória pequena', 'cards' => ['maca', 'bola', 'gato']],
        'medio'   => ['title' => 'Memória média',   'cards' => ['copo', 'sapato', 'banana', 'guarda-chuva']],
        'grande'  => ['title' => 'Memória grande',  'cards' => ['tesoura', 'lapis', 'cama', 'colher', 'camiseta', 'maca']],
    ];

    /** @return array<string, array<string,mixed>> */
    public static function all(): array
    {
        $out = [];
        foreach (self::BOARDS as $key => $b) {
            $cards = array_map(DetectiveCatalog::object(...), $b['cards']);
            $out[$key] = [
                'key'         => $key,
                'title'       => $b['title'],
                'description' => count($cards) . ' pares para encontrar juntos.',
                'cover'       => $cards[0]['image'],
                'cards'       => $cards,
            ];
        }
        return $out;
    }
}
