<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Session;
use Prumo\Core\View;
use Prumo\Games\CustomContent;
use Prumo\Games\Modules;
use Prumo\Repositories\ChildRepository;
use Prumo\Repositories\ContentRepository;
use Prumo\Repositories\MediaRepository;
use Prumo\Services\MediaService;
use Prumo\Services\UploadException;

/**
 * Editor de atividades da família: cada responsável cria novas sequências,
 * rotinas, perguntas, pausas e jogos da memória, com fotos e voz próprias.
 * Tudo fica restrito à conta que criou (owner_id).
 */
final class ContentController extends Controller
{
    private ContentRepository $content;

    public function __construct(\Prumo\Core\Request $request)
    {
        parent::__construct($request);
        $this->content = new ContentRepository();
    }

    public function index(): void
    {
        $user = $this->requireUser();
        $byModule = array_fill_keys(array_keys(Modules::ALL), []);
        foreach ($this->content->forOwner((int) $user['id']) as $row) {
            $byModule[$row['module']][] = $row;
        }
        $this->view('content/index', [
            'title'    => 'Criar atividades',
            'byModule' => $byModule,
            'children' => (new ChildRepository())->forParent((int) $user['id']),
        ]);
    }

    public function create(): void
    {
        $this->requireUser();
        $module = (string) $this->request->query('tipo', '');
        if (!Modules::exists($module)) {
            $this->redirect('/conteudos');
        }
        $this->view('content/form', [
            'title'  => 'Criar ' . Modules::get($module)['noun'],
            'module' => $module,
            'row'    => null,
            'media'  => [],
            'items'  => [],
        ]);
    }

    public function store(): void
    {
        $user = $this->requireUser();
        $module = $this->request->string('module', 40);
        if (!Modules::exists($module)) {
            $this->redirect('/conteudos');
        }
        $in = CustomContent::fromInput($module, $_POST);
        if ($in['errors']) {
            $this->fail($in, '/conteudos/novo?tipo=' . rawurlencode($module));
        }
        $id = $this->content->create((int) $user['id'], $module, $in['title'], $in['description'], $in['data']);
        Session::flash('success', 'Atividade criada! Agora, se quiser, coloque fotos e grave a sua voz em cada parte.');
        $this->redirect('/conteudos/' . $id . '/editar#midias');
    }

    public function edit(int $id): void
    {
        $user = $this->requireUser();
        $row = $this->owned($id, (int) $user['id']);
        $media = [];
        foreach ((new MediaRepository())->forFamily((int) $user['id'], 'c' . $id . '.') as $m) {
            $media[$m['target_key']][$m['media_type']] = $m;
        }
        $this->view('content/form', [
            'title'  => 'Editar: ' . $row['title'],
            'module' => $row['module'],
            'row'    => $row,
            'media'  => $media,
            'items'  => CustomContent::mediaItems($row),
        ]);
    }

    public function update(int $id): void
    {
        $user = $this->requireUser();
        $row = $this->owned($id, (int) $user['id']);
        $in = CustomContent::fromInput($row['module'], $_POST);
        if ($in['errors']) {
            $this->fail($in, '/conteudos/' . $id . '/editar');
        }
        $this->content->update($id, (int) $user['id'], $in['title'], $in['description'], $in['data']);

        // Remove fotos e áudios de itens que deixaram de existir.
        $saved = $row;
        $saved['data'] = $in['data'];
        $keep = array_column(CustomContent::mediaItems($saved), 'mediaKey');
        (new MediaService())->removeFamilyContent((int) $user['id'], $id, $keep);

        Session::flash('success', 'Atividade salva.');
        $this->redirect('/conteudos/' . $id . '/editar');
    }

    public function destroy(int $id): void
    {
        $user = $this->requireUser();
        $this->owned($id, (int) $user['id']);
        (new MediaService())->removeFamilyContent((int) $user['id'], $id);
        $this->content->delete($id, (int) $user['id']);
        Session::flash('success', 'Atividade excluída. O histórico de evolução foi mantido.');
        $this->redirect('/conteudos');
    }

    /** Foto ou voz de um item da atividade (mídia da família, sem criança específica). */
    public function storeMedia(int $id): void
    {
        $user = $this->requireUser();
        $row = $this->owned($id, (int) $user['id']);
        $back = '/conteudos/' . $id . '/editar';

        $target = $this->request->string('target_key', 80);
        $type = $this->request->string('media_type', 10);
        $kinds = [];
        foreach (CustomContent::mediaItems($row) as $item) {
            $kinds[$item['mediaKey']] = $item['kinds'];
        }
        $error = null;
        $file = $this->request->file('file');
        if (!in_array($type, $kinds[$target] ?? [], true)) {
            $error = 'Destino de mídia inválido.';
        } elseif ($file === null) {
            $error = 'Escolha um arquivo para enviar.';
        } else {
            try {
                (new MediaService())->store((int) $user['id'], null, $type, $target, '', $file);
            } catch (UploadException $e) {
                $error = $e->getMessage();
            }
        }

        if ($this->request->wantsJson()) {
            $error === null ? $this->json(['ok' => true]) : $this->json(['error' => $error], 422);
        }
        Session::flash($error === null ? 'success' : 'error', $error ?? ($type === 'image' ? 'Foto salva.' : 'Áudio salvo.'));
        $this->redirect($back . '#' . rawurlencode($target));
    }

    /** @return array<string,mixed> */
    private function owned(int $id, int $ownerId): array
    {
        $row = $this->content->findOwned($id, $ownerId);
        if ($row === null) {
            View::error(404, 'Atividade não encontrada.');
            exit;
        }
        return $row;
    }

    /** @param array<string,mixed> $in */
    private function fail(array $in, string $back): never
    {
        foreach (array_unique($in['errors']) as $error) {
            Session::flash('error', $error);
        }
        Session::flashInput(['title' => $in['title'], 'description' => $in['description'], 'data' => $in['data']]);
        $this->redirect($back);
    }
}
