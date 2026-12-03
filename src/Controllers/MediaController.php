<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Session;
use Prumo\Core\View;
use Prumo\Games\ActivityCatalog;
use Prumo\Games\CustomContent;
use Prumo\Repositories\ChildRepository;
use Prumo\Repositories\MediaRepository;
use Prumo\Services\MediaService;
use Prumo\Services\UploadException;

/**
 * Generalização com mídia real: fotos e comandos de voz privados por família.
 */
final class MediaController extends Controller
{
    public function index(int $childId): void
    {
        $user = $this->requireUser();
        $child = $this->ownedChild($childId, (int) $user['id']);
        $items = [];
        foreach ((new MediaRepository())->forChild($childId, (int) $user['id']) as $m) {
            $items[$m['target_key']][$m['media_type']] = $m;
        }
        $this->view('children/media', [
            'title'      => 'Fotos e voz de ' . $child['display_name'],
            'child'      => $child,
            'items'      => $items,
            'groups'     => ActivityCatalog::mediaGroups(),
        ]);
    }

    public function store(int $childId): void
    {
        $user = $this->requireUser();
        $this->ownedChild($childId, (int) $user['id']);

        $target = $this->request->string('target_key', 80);
        $type = $this->request->string('media_type', 10);
        $file = $this->request->file('file');

        $back = '/criancas/' . $childId . '/midias';
        $targets = ActivityCatalog::mediaTargets();
        if (!in_array($type, $targets[$target] ?? [], true)) {
            Session::flash('error', 'Destino de mídia inválido.');
            $this->redirect($back);
        }
        if ($file === null) {
            if ($this->request->wantsJson()) {
                $this->json(['error' => 'Nenhum arquivo recebido.'], 422);
            }
            Session::flash('error', 'Escolha um arquivo para enviar.');
            $this->redirect($back);
        }

        try {
            (new MediaService())->store((int) $user['id'], $childId, $type, $target, $this->request->string('label', 120), $file);
        } catch (UploadException $e) {
            if ($this->request->wantsJson()) {
                $this->json(['error' => $e->getMessage()], 422);
            }
            Session::flash('error', $e->getMessage());
            $this->redirect($back . '#' . rawurlencode($target));
        }

        if ($this->request->wantsJson()) {
            $this->json(['ok' => true]);
        }
        Session::flash('success', $type === 'image' ? 'Foto salva.' : 'Áudio salvo.');
        $this->redirect($back . '#' . rawurlencode($target));
    }

    public function destroy(int $id): void
    {
        $user = $this->requireUser();
        $media = (new MediaRepository())->findOwned($id, (int) $user['id']);
        if ($media === null) {
            View::error(404, 'Mídia não encontrada.');
            return;
        }
        (new MediaService())->remove($media);
        if ($media['child_id'] === null) {
            // Mídia de uma atividade criada pela família: volta ao editor.
            Session::flash('success', 'Mídia removida.');
            $this->redirect('/conteudos/' . (int) CustomContent::idFromMediaKey((string) $media['target_key']) . '/editar#midias');
        }
        Session::flash('success', 'Mídia removida. O jogo volta a usar a ilustração padrão.');
        $this->redirect('/criancas/' . (int) $media['child_id'] . '/midias');
    }

    /** Entrega o arquivo somente ao responsável dono da mídia. */
    public function serve(int $id): void
    {
        $user = $this->requireUser();
        $media = (new MediaRepository())->findOwned($id, (int) $user['id']);
        $path = $media ? MediaService::pathFor($media) : null;
        if ($path === null || !is_file($path)) {
            View::error(404, 'Mídia não encontrada.');
            return;
        }
        header('Content-Type: ' . $media['mime_type']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($path);
    }

    /** @return array<string,mixed> */
    private function ownedChild(int $childId, int $userId): array
    {
        $child = (new ChildRepository())->findOwned($childId, $userId);
        if ($child === null) {
            View::error(404, 'Perfil não encontrado.');
            exit;
        }
        return $child;
    }
}
