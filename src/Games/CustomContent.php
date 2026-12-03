<?php

declare(strict_types=1);

namespace Prumo\Games;

/**
 * Conteúdo criado pelas famílias: validação do formulário do editor e
 * conversão para o mesmo formato das atividades prontas.
 *
 * Chave da atividade nos jogos e nas métricas: "c<id>".
 * Chaves de mídia (fotos e voz da família): "c<id>.<item>", "c<id>.<pergunta>.o<n>",
 * "c<id>.msg" e "c<id>.next".
 */
final class CustomContent
{
    /** Limites de itens por módulo: [mínimo, máximo]. */
    public const LIMITS = [
        'sequences' => [2, 8],
        'routines'  => [2, 10],
        'detective' => [1, 12],
        'turns'     => [TurnsCatalog::MIN_PAIRS, TurnsCatalog::MAX_PAIRS],
    ];
    public const MAX_OPTIONS = 4;

    public static function activityKey(int $id): string
    {
        return 'c' . $id;
    }

    /** @return int|null id do conteúdo a partir de "c<id>" */
    public static function idFromKey(string $key): ?int
    {
        return preg_match('/^c([1-9]\d{0,17})$/', $key, $m) ? (int) $m[1] : null;
    }

    /** @return int|null id do conteúdo a partir de uma chave de mídia "c<id>.…" */
    public static function idFromMediaKey(string $mediaKey): ?int
    {
        return preg_match('/^c([1-9]\d{0,17})\./', $mediaKey, $m) ? (int) $m[1] : null;
    }

    /**
     * Valida e normaliza o formulário do editor.
     * @param array<string,mixed> $post
     * @return array{title:string, description:?string, data:array<string,mixed>, errors:list<string>}
     */
    public static function fromInput(string $module, array $post): array
    {
        $text = static function (mixed $v, int $max): string {
            if (!is_string($v)) {
                return '';
            }
            $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
            return mb_substr($v, 0, $max);
        };
        $errors = [];
        $title = $text($post['title'] ?? '', 80);
        $description = $text($post['description'] ?? '', 160);
        if ($title === '') {
            $errors[] = 'Dê um nome para a atividade.';
        }

        $used = [];
        $keyFor = static function (mixed $candidate) use (&$used): string {
            $k = is_string($candidate) && preg_match('/^[a-z0-9]{6}$/', $candidate) && !isset($used[$candidate])
                ? $candidate : bin2hex(random_bytes(3));
            $used[$k] = true;
            return $k;
        };
        $rows = static fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, 'is_array')) : [];

        $data = [];
        switch ($module) {
            case 'sequences':
            case 'routines':
            case 'turns':
                $items = [];
                foreach (array_slice($rows($post['items'] ?? []), 0, 20) as $row) {
                    $label = $text($row['label'] ?? '', 60);
                    if ($label !== '') {
                        $items[] = ['key' => $keyFor($row['key'] ?? null), 'label' => $label];
                    }
                }
                [$min, $max] = self::LIMITS[$module];
                $noun = $module === 'turns' ? 'cartas' : 'etapas';
                if (count($items) < $min || count($items) > $max) {
                    $errors[] = "Preencha de {$min} a {$max} {$noun}.";
                }
                if ($module === 'turns' && count(array_unique(array_map(static fn ($i) => mb_strtolower($i['label']), $items))) !== count($items)) {
                    $errors[] = 'Cada carta do jogo da memória precisa de um nome diferente.';
                }
                $data[$module === 'turns' ? 'cards' : 'steps'] = array_slice($items, 0, $max);
                break;

            case 'detective':
                $questions = [];
                foreach (array_slice($rows($post['q'] ?? []), 0, 30) as $n => $row) {
                    $q = $text($row['text'] ?? '', 140);
                    $rawOptions = is_array($row['o'] ?? null) ? array_values($row['o']) : [];
                    $options = [];
                    $answer = is_scalar($row['answer'] ?? null) && ctype_digit((string) $row['answer']) ? (int) $row['answer'] : -1;
                    $answerIndex = null;
                    foreach (array_slice($rawOptions, 0, self::MAX_OPTIONS) as $j => $opt) {
                        $label = $text($opt, 60);
                        $options[$j] = $label;
                        if ($j === $answer && $label !== '') {
                            $answerIndex = $j;
                        }
                    }
                    $filled = array_filter($options, static fn ($o) => $o !== '');
                    if ($q === '' && !$filled) {
                        continue; // linha em branco
                    }
                    $num = count($questions) + 1;
                    if ($q === '') {
                        $errors[] = "Pergunta {$num}: escreva o texto da pergunta.";
                    }
                    if (count($filled) < 2) {
                        $errors[] = "Pergunta {$num}: preencha pelo menos 2 cartas.";
                    }
                    if ($answerIndex === null) {
                        $errors[] = "Pergunta {$num}: marque qual carta é a resposta certa.";
                    }
                    $questions[] = [
                        'key'     => $keyFor($row['key'] ?? null),
                        'text'    => $q,
                        'options' => array_pad($options, self::MAX_OPTIONS, ''),
                        'answer'  => $answerIndex ?? 0,
                    ];
                }
                [$min, $max] = self::LIMITS['detective'];
                if (count($questions) < $min || count($questions) > $max) {
                    $errors[] = "Crie de {$min} a {$max} perguntas.";
                }
                $data['questions'] = array_slice($questions, 0, $max);
                break;

            case 'calm':
                $duration = is_scalar($post['duration'] ?? null) ? (int) $post['duration'] : 60;
                $breath = is_scalar($post['breath'] ?? null) ? (int) $post['breath'] : 5;
                if ($duration < CalmCatalog::MIN_SECONDS || $duration > CalmCatalog::MAX_SECONDS) {
                    $errors[] = 'A pausa deve durar de 30 a 120 segundos.';
                }
                $data = [
                    'duration' => max(CalmCatalog::MIN_SECONDS, min(CalmCatalog::MAX_SECONDS, $duration)),
                    'breath'   => max(3, min(8, $breath)),
                    'message'  => $text($post['message'] ?? '', 160),
                    'next'     => $text($post['next'] ?? '', 60),
                ];
                break;

            default:
                $errors[] = 'Tipo de atividade inválido.';
        }

        return ['title' => $title, 'description' => $description !== '' ? $description : null, 'data' => $data, 'errors' => $errors];
    }

    /**
     * Converte uma linha de activity_content para o formato dos jogos.
     * Itens sem foto têm image = null: o jogo mostra o nome em um cartão liso.
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function toActivity(array $row): array
    {
        $id = (int) $row['id'];
        $key = self::activityKey($id);
        $d = $row['data'];
        $base = [
            'key'         => $key,
            'title'       => (string) $row['title'],
            'description' => (string) ($row['description'] ?? ''),
            'cover'       => null,
            'custom'      => true,
            'contentId'   => $id,
        ];

        switch ($row['module']) {
            case 'sequences':
            case 'routines':
                $base['steps'] = [];
                foreach ($d['steps'] ?? [] as $i => $s) {
                    $base['steps'][] = ['key' => $s['key'], 'order' => $i + 1, 'label' => $s['label'], 'mediaKey' => "{$key}.{$s['key']}", 'image' => null];
                }
                $base['coverKey'] = $base['steps'][0]['mediaKey'] ?? null;
                break;

            case 'detective':
                $base['questions'] = [];
                foreach ($d['questions'] ?? [] as $q) {
                    $options = [];
                    foreach ($q['options'] as $j => $label) {
                        if ($label !== '') {
                            $options[] = ['key' => 'o' . $j, 'label' => $label, 'image' => null, 'mediaKey' => "{$key}.{$q['key']}.o{$j}"];
                        }
                    }
                    $base['questions'][] = [
                        'key' => $q['key'], 'text' => $q['text'], 'mediaKey' => "{$key}.{$q['key']}",
                        'answer' => 'o' . (int) $q['answer'], 'options' => $options,
                    ];
                }
                $first = $base['questions'][0] ?? null;
                $base['coverKey'] = $first ? "{$key}.{$first['key']}.o" . (int) ($d['questions'][0]['answer'] ?? 0) : null;
                break;

            case 'calm':
                $base['cover'] = '/assets/img/games/calma.svg';
                $base['duration'] = (int) ($d['duration'] ?? 60);
                $base['breath'] = (int) ($d['breath'] ?? 5);
                $base['message'] = (string) ($d['message'] ?? '');
                $base['mediaKey'] = "{$key}.msg";
                $base['next'] = ($d['next'] ?? '') !== '' ? ['label' => $d['next'], 'image' => null, 'mediaKey' => "{$key}.next"] : null;
                $base['coverKey'] = $base['next'] ? "{$key}.next" : null;
                if ($base['description'] === '') {
                    $base['description'] = $base['duration'] . ' segundos de respiração guiada.';
                }
                break;

            case 'turns':
                $base['cards'] = [];
                foreach ($d['cards'] ?? [] as $c) {
                    $base['cards'][] = ['key' => $c['key'], 'label' => $c['label'], 'image' => null, 'mediaKey' => "{$key}.{$c['key']}"];
                }
                $base['coverKey'] = $base['cards'][0]['mediaKey'] ?? null;
                break;
        }
        return $base;
    }

    /**
     * Itens que aceitam foto e/ou voz no editor.
     * @param array<string,mixed> $row
     * @return list<array{mediaKey:string, label:string, kinds:list<string>, hint:string}>
     */
    public static function mediaItems(array $row): array
    {
        $a = self::toActivity($row);
        $items = [];
        switch ($row['module']) {
            case 'sequences':
            case 'routines':
                foreach ($a['steps'] as $s) {
                    $items[] = ['mediaKey' => $s['mediaKey'], 'label' => $s['order'] . '. ' . $s['label'], 'kinds' => ['image', 'audio'], 'hint' => 'Foto da etapa e a sua voz dizendo o que fazer.'];
                }
                break;
            case 'detective':
                foreach ($a['questions'] as $n => $q) {
                    $items[] = ['mediaKey' => $q['mediaKey'], 'label' => 'Pergunta ' . ($n + 1) . ': ' . $q['text'], 'kinds' => ['audio'], 'hint' => 'Grave a pergunta com a sua voz.', 'group' => true];
                    foreach ($q['options'] as $o) {
                        $items[] = ['mediaKey' => $o['mediaKey'], 'label' => $o['label'] . ($o['key'] === $q['answer'] ? ' (resposta certa)' : ''), 'kinds' => ['image', 'audio'], 'hint' => 'Foto da carta e o nome dela falado.'];
                    }
                }
                break;
            case 'calm':
                $items[] = ['mediaKey' => $a['mediaKey'], 'label' => 'Mensagem da pausa', 'kinds' => ['audio'], 'hint' => 'Uma frase calma gravada por você.'];
                if ($a['next']) {
                    $items[] = ['mediaKey' => $a['next']['mediaKey'], 'label' => 'Depois da pausa: ' . $a['next']['label'], 'kinds' => ['image', 'audio'], 'hint' => 'Foto do que vem depois (ex.: o lanche).'];
                }
                break;
            case 'turns':
                foreach ($a['cards'] as $c) {
                    $items[] = ['mediaKey' => $c['mediaKey'], 'label' => $c['label'], 'kinds' => ['image', 'audio'], 'hint' => 'Foto da carta.'];
                }
                break;
        }
        return $items;
    }
}
