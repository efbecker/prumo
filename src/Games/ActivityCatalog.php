<?php

declare(strict_types=1);

namespace Prumo\Games;

use Prumo\Repositories\ContentRepository;

/**
 * Junta as atividades prontas de cada módulo com as criadas pela família.
 */
final class ActivityCatalog
{
    /** @return list<array<string,mixed>> */
    public static function forModule(string $module, int $ownerId): array
    {
        $list = array_values(Modules::builtin($module));
        foreach ((new ContentRepository())->forOwner($ownerId, $module) as $row) {
            $list[] = CustomContent::toActivity($row);
        }
        return $list;
    }

    public static function exists(string $module, string $activityKey, int $ownerId): bool
    {
        if (!Modules::exists($module)) {
            return false;
        }
        if (isset(Modules::builtin($module)[$activityKey])) {
            return true;
        }
        $id = CustomContent::idFromKey($activityKey);
        if ($id === null) {
            return false;
        }
        $row = (new ContentRepository())->findOwned($id, $ownerId);
        return $row !== null && $row['module'] === $module;
    }

    /**
     * Nomes legíveis para relatórios: "módulo:chave" => "Módulo · Atividade".
     * @return array<string,string>
     */
    public static function titleMap(int $ownerId): array
    {
        $map = [];
        foreach (array_keys(Modules::ALL) as $module) {
            foreach (Modules::builtin($module) as $key => $a) {
                $map[$module . ':' . $key] = Modules::title($module) . ' · ' . $a['title'];
            }
        }
        foreach ((new ContentRepository())->forOwner($ownerId) as $row) {
            $map[$row['module'] . ':' . CustomContent::activityKey((int) $row['id'])] = Modules::title($row['module']) . ' · ' . $row['title'];
        }
        return $map;
    }

    /**
     * Grupos de itens das atividades prontas que aceitam foto/voz por criança
     * (página "Fotos e voz").
     * @return list<array{title:string, items:list<array{mediaKey:string,label:string,image:?string,kinds:list<string>}>}>
     */
    public static function mediaGroups(): array
    {
        $groups = [];
        foreach (['sequences', 'routines'] as $module) {
            foreach (Modules::builtin($module) as $a) {
                $groups[] = [
                    'title' => Modules::title($module) . ' · ' . $a['title'],
                    'items' => array_map(static fn ($s) => [
                        'mediaKey' => $s['mediaKey'], 'label' => $s['order'] . '. ' . $s['label'], 'image' => $s['image'], 'kinds' => ['image', 'audio'],
                    ], $a['steps']),
                ];
            }
        }

        $objects = [];
        foreach (array_keys(DetectiveCatalog::OBJECTS) as $obj) {
            $o = DetectiveCatalog::object($obj);
            $objects[] = ['mediaKey' => $o['mediaKey'], 'label' => $o['label'], 'image' => $o['image'], 'kinds' => ['image', 'audio']];
        }
        $groups[] = ['title' => 'Objetos (Detetive de Funções e Jogo de Turnos)', 'items' => $objects];

        foreach (DetectiveCatalog::all() as $set) {
            $groups[] = [
                'title' => Modules::title('detective') . ' · ' . $set['title'] . ' (perguntas faladas)',
                'items' => array_map(static fn ($q) => [
                    'mediaKey' => $q['mediaKey'], 'label' => $q['text'], 'image' => null, 'kinds' => ['audio'],
                ], $set['questions']),
            ];
        }

        $groups[] = [
            'title' => Modules::title('calm') . ' (mensagem falada)',
            'items' => array_values(array_map(static fn ($p) => [
                'mediaKey' => $p['mediaKey'], 'label' => $p['title'] . ': ' . $p['message'], 'image' => null, 'kinds' => ['audio'],
            ], CalmCatalog::all())),
        ];
        return $groups;
    }

    /** @return array<string, list<string>> mediaKey => tipos aceitos */
    public static function mediaTargets(): array
    {
        $targets = [];
        foreach (self::mediaGroups() as $g) {
            foreach ($g['items'] as $i) {
                $targets[$i['mediaKey']] = $i['kinds'];
            }
        }
        return $targets;
    }
}
