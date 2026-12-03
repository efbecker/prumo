<?php
$fmt = static fn ($n, int $d = 1) => $n === null ? '—' : number_format((float) $n, $d, ',', '.');
$supportLabel = static fn ($n) => $n === null ? '—' : ((float) $n < 1.67 ? 'Alto' : ((float) $n < 2.34 ? 'Moderado' : 'Independente'));
/** Pequeno gráfico de barras em SVG (sem estilos inline, compatível com a CSP). */
$bars = static function (array $weekly, string $field, float $max, string $suffix) use ($fmt): string {
    if (!$weekly) {
        return '';
    }
    $w = 64;
    $h = 140;
    $svg = '<svg class="chart" viewBox="0 0 ' . (count($weekly) * $w) . ' ' . ($h + 34) . '" role="img">';
    foreach ($weekly as $i => $row) {
        $val = $row[$field] === null ? 0.0 : (float) $row[$field];
        $bh = $max > 0 ? max(2, round($h * min($val, $max) / $max)) : 2;
        $x = $i * $w + 12;
        $svg .= '<rect x="' . $x . '" y="' . ($h - $bh + 14) . '" width="40" height="' . $bh . '" rx="6" fill="#9cc3b8"/>';
        $svg .= '<text x="' . ($x + 20) . '" y="' . ($h - $bh + 8) . '" text-anchor="middle" font-size="12" fill="#33403f">' . e($fmt($row[$field])) . e($suffix) . '</text>';
        $svg .= '<text x="' . ($x + 20) . '" y="' . ($h + 30) . '" text-anchor="middle" font-size="11" fill="#6b7775">' . e(date('d/m', strtotime((string) $row['week_start']))) . '</text>';
    }
    return $svg . '</svg>';
};
?>
<section class="page-header">
  <div>
    <h1>Evolução de <?= e($child['display_name']) ?></h1>
    <p class="muted">Registro silencioso das atividades. Relatório gerado em <?= e(date('d/m/Y H:i')) ?>.</p>
  </div>
  <div class="no-print header-actions">
    <a class="btn" href="/criancas/<?= (int) $child['id'] ?>/evolucao.csv">Exportar planilha (CSV)</a>
    <button class="btn btn--primary" type="button" data-action="print">Imprimir / salvar PDF</button>
  </div>
</section>

<section class="card print-block">
  <h2>Configuração atual</h2>
  <p>Tempo de latência: <strong><?= (int) $child['latency_seconds'] ?> s</strong> ·
     Repetições por atividade: <strong><?= (int) $child['repetitions'] ?></strong>
     <?php if ($child['birth_year']): ?> · Ano de nascimento: <strong><?= (int) $child['birth_year'] ?></strong><?php endif; ?></p>
  <?php if ($child['notes']): ?><p class="muted"><?= nl2br(e($child['notes'])) ?></p><?php endif; ?>
</section>

<?php if (!$sessions): ?>
  <section class="card card--center"><p>Ainda não há atividades registradas. Os dados aparecem aqui assim que a primeira sessão terminar.</p></section>
<?php else: ?>
<section class="card print-block">
  <h2>Evolução semanal</h2>
  <div class="chart-grid">
    <figure>
      <figcaption>Acertos de primeira (%)</figcaption>
      <?= $bars($weekly, 'first_try_pct', 100, '%') ?>
    </figure>
    <figure>
      <figcaption>Latência média de resposta (s)</figcaption>
      <?= $bars($weekly, 'avg_latency', max(1, ...array_map(static fn ($r) => (float) $r['avg_latency'], $weekly)), 's') ?>
    </figure>
  </div>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Semana de</th><th>Sessões</th><th>Tentativas até o acerto</th><th>Latência média</th><th>Apoio visual</th><th>Conclusão</th></tr></thead>
    <tbody>
    <?php foreach ($weekly as $w): ?>
      <tr>
        <td><?= e(date('d/m/Y', strtotime((string) $w['week_start']))) ?></td>
        <td><?= (int) $w['sessions'] ?></td>
        <td><?= $fmt($w['avg_attempts'], 2) ?></td>
        <td><?= $fmt($w['avg_latency']) ?> s</td>
        <td><?= $supportLabel($w['avg_support']) ?> (<?= $fmt($w['avg_support'], 2) ?>)</td>
        <td><?= $fmt($w['completion']) ?>%</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="card print-block">
  <h2>Sessões recentes</h2>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Data</th><th>Atividade</th><th>Etapas</th><th>Tentativas até o acerto</th><th>Latência</th><th>Apoio necessário</th><th>Conclusão</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s): ?>
      <tr>
        <td><?= e(date('d/m/Y H:i', strtotime((string) $s['started_at']))) ?></td>
        <td><?= e($titles[$s['module'] . ':' . $s['activity_key']] ?? $s['activity_key']) ?></td>
        <td><?= (int) $s['completed_trials'] ?>/<?= (int) $s['planned_trials'] ?></td>
        <td><?= $fmt($s['avg_attempts'], 2) ?></td>
        <td><?= $s['avg_latency_seconds'] === null ? '—' : $fmt($s['avg_latency_seconds']) . ' s' ?></td>
        <td><?= $supportLabel($s['avg_support_level']) ?></td>
        <td><?= $fmt($s['completion_rate'], 0) ?>%</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="small muted">Apoio visual: Alto = destaque luminoso com seta (nível 1); Moderado = contorno suave (nível 2); Independente = sem dica (nível 3).</p>
</section>
<?php endif; ?>
