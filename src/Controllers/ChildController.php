<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Session;
use Prumo\Core\View;
use Prumo\Games\ActivityCatalog;
use Prumo\Games\ActivityTimers;
use Prumo\Repositories\ActivitySessionRepository;
use Prumo\Repositories\ChildRepository;
use Prumo\Repositories\MediaRepository;
use Prumo\Services\MediaService;

final class ChildController extends Controller
{
    private ChildRepository $children;

    public function __construct(\Prumo\Core\Request $request)
    {
        parent::__construct($request);
        $this->children = new ChildRepository();
    }

    public function create(): void
    {
        $this->requireUser();
        $this->view('children/form', ['title' => 'Novo perfil', 'child' => null]);
    }

    public function store(): void
    {
        $user = $this->requireUser();
        $data = $this->input();
        $errors = ChildRepository::validate($data);
        if ($errors) {
            $this->fail($errors, $data, '/criancas/nova');
        }
        $this->children->create((int) $user['id'], $data);
        Session::flash('success', 'Perfil de ' . $data['display_name'] . ' criado.');
        $this->redirect('/painel');
    }

    public function edit(int $id): void
    {
        $child = $this->owned($id);
        $this->view('children/form', ['title' => 'Editar perfil', 'child' => $child]);
    }

    public function update(int $id): void
    {
        $child = $this->owned($id);
        $data = $this->input();
        $errors = ChildRepository::validate($data);
        if ($errors) {
            $this->fail($errors, $data, '/criancas/' . $id . '/editar');
        }
        $this->children->update($id, (int) $child['parent_id'], $data);
        Session::flash('success', 'Perfil atualizado.');
        $this->redirect('/painel');
    }

    public function destroy(int $id): void
    {
        $child = $this->owned($id);
        if ($this->request->string('confirm_name', 60) !== $child['display_name']) {
            Session::flash('error', 'Para excluir, digite o nome exatamente como cadastrado.');
            $this->redirect('/criancas/' . $id . '/editar');
        }
        // Remove também os arquivos de mídia privada vinculados.
        $mediaRepo = new MediaRepository();
        $mediaService = new MediaService();
        foreach ($mediaRepo->forChild($id, (int) $child['parent_id']) as $m) {
            $full = $mediaRepo->findOwned((int) $m['id'], (int) $child['parent_id']);
            if ($full !== null) {
                $mediaService->remove($full);
            }
        }
        $this->children->delete($id, (int) $child['parent_id']);
        Session::flash('success', 'Perfil excluído, com todo o histórico e as mídias.');
        $this->redirect('/painel');
    }

    /** Relógio nas atividades: tempo de cada atividade e o que vem depois. */
    public function timers(int $id): void
    {
        $child = $this->owned($id);
        $this->view('children/timers', [
            'title'   => 'Relógio nas atividades',
            'child'   => $child,
            'catalog' => ActivityTimers::catalog((int) $child['parent_id']),
            'timers'  => is_array($child['settings']['timers'] ?? null) ? $child['settings']['timers'] : [],
            'kinds'   => ActivityTimers::KINDS,
        ]);
    }

    public function saveTimers(int $id): void
    {
        $child = $this->owned($id);
        $catalog = ActivityTimers::catalog((int) $child['parent_id']);
        $timers = ActivityTimers::fromInput($this->request->post('timers'), $catalog);
        $this->children->saveTimers($id, (int) $child['parent_id'], $timers);
        $n = count($timers);
        Session::flash('success', $n === 0 ? 'Nenhuma atividade com relógio.' : ($n === 1 ? '1 atividade com relógio.' : $n . ' atividades com relógio.'));
        $this->redirect('/criancas/' . $id . '/relogio');
    }

    public function report(int $id): void
    {
        $child = $this->owned($id);
        $repo = new ActivitySessionRepository();
        $this->view('children/report', [
            'title'      => 'Evolução de ' . $child['display_name'],
            'child'      => $child,
            'sessions'   => $repo->recentForChild($id, 100),
            'weekly'     => $repo->weeklyForChild($id, 16),
            'titles'     => ActivityCatalog::titleMap((int) $child['parent_id']),
        ]);
    }

    public function exportCsv(int $id): void
    {
        $child = $this->owned($id);
        $rows = (new ActivitySessionRepository())->recentForChild($id, 1000);
        $titles = ActivityCatalog::titleMap((int) $child['parent_id']);
        $filename = 'evolucao-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $child['display_name']) ?: 'crianca')) . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel reconhecer UTF-8
        fputcsv($out, ['Data', 'Atividade', 'Etapas planejadas', 'Etapas concluídas', 'Tentativas totais',
            'Acertos de primeira', 'Tentativas até o acerto (média)', 'Latência média (s)',
            'Nível de apoio médio (1=máximo, 3=independente)', 'Nível de apoio final', 'Conclusão (%)'], ';', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, [
                date('d/m/Y H:i', strtotime((string) $r['started_at'])),
                $titles[$r['module'] . ':' . $r['activity_key']] ?? $r['activity_key'],
                $r['planned_trials'], $r['completed_trials'], $r['total_attempts'], $r['first_try_correct'],
                str_replace('.', ',', (string) $r['avg_attempts']),
                str_replace('.', ',', (string) $r['avg_latency_seconds']),
                str_replace('.', ',', (string) $r['avg_support_level']),
                $r['final_support_level'],
                str_replace('.', ',', (string) $r['completion_rate']),
            ], ';', '"', '');
        }
        fclose($out);
    }

    /** @return array<string,mixed> */
    private function owned(int $id): array
    {
        $user = $this->requireUser();
        $child = $this->children->findOwned($id, (int) $user['id']);
        if ($child === null) {
            // 404 (e não 403) para não confirmar a existência do ID.
            View::error(404, 'Perfil não encontrado.');
            exit;
        }
        return $child;
    }

    /** @return array<string,mixed> */
    private function input(): array
    {
        $year = $this->request->string('birth_year', 4);
        return [
            'display_name'    => $this->request->string('display_name', 80),
            'birth_year'      => $year !== '' && ctype_digit($year) ? (int) $year : null,
            'latency_seconds' => $this->request->int('latency_seconds', 5),
            'repetitions'     => $this->request->int('repetitions', 5),
            'voice_enabled'   => $this->request->post('voice_enabled') === '1',
            'avatar_color'    => $this->request->string('avatar_color', 7),
            'notes'           => $this->request->string('notes', 2100),
        ];
    }

    /** @param list<string> $errors @param array<string,mixed> $data */
    private function fail(array $errors, array $data, string $back): never
    {
        foreach ($errors as $error) {
            Session::flash('error', $error);
        }
        Session::flashInput($data);
        $this->redirect($back);
    }
}
