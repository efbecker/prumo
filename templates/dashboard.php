<section class="page-header">
  <div>
    <h1>Olá, <?= e($currentUser['name']) ?></h1>
    <p class="muted">Escolha uma criança para começar uma atividade ou ver a evolução.</p>
  </div>
  <a class="btn btn--primary" href="/criancas/nova">Adicionar criança</a>
</section>

<?php if (!$children): ?>
  <section class="card card--center empty">
    <img src="/assets/img/sequences/planta-semente.svg" alt="" class="empty__img">
    <h2>Vamos começar?</h2>
    <p>Cadastre o perfil da criança para ajustar o tempo de resposta e o número de repetições de cada atividade.</p>
    <a class="btn btn--primary" href="/criancas/nova">Cadastrar o primeiro perfil</a>
  </section>
<?php else: ?>
  <section class="child-grid">
    <?php foreach ($children as $c): ?>
      <article class="card child-card">
        <header class="child-card__header">
          <svg class="avatar" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="24" fill="<?= e($c['avatar_color']) ?>"/><text x="24" y="31" text-anchor="middle" font-size="20" fill="#33403f"><?= e(mb_strtoupper(mb_substr($c['display_name'], 0, 1))) ?></text></svg>
          <div>
            <h2 class="child-card__name"><?= e($c['display_name']) ?></h2>
            <p class="muted small">
              Espera de <?= (int) $c['latency_seconds'] ?> s · <?= (int) $c['repetitions'] ?> repetições
              <?php if ($c['last_session_at']): ?> · última atividade em <?= e(date('d/m', strtotime((string) $c['last_session_at']))) ?><?php endif; ?>
            </p>
          </div>
        </header>

        <h3 class="small-title">Atividades</h3>
        <ul class="module-list">
          <li>
            <a class="module module--ready" href="/criancas/<?= (int) $c['id'] ?>/jogar/sequencias">
              <img src="/assets/img/sequences/torre-meio.svg" alt="">
              <span><strong>Mestre das Sequências</strong><br><span class="small muted">Funções executivas</span></span>
            </a>
          </li>
          <?php foreach ([['Simulador de Rotinas', 'Autonomia (AVDs)'], ['Detetive de Funções', 'Repertório verbal'], ['Pausa Calma', 'Autorregulação'], ['Jogo de Turnos', 'Habilidades sociais']] as [$name, $area]): ?>
            <li>
              <span class="module module--soon" aria-disabled="true">
                <span><strong><?= e($name) ?></strong><br><span class="small muted"><?= e($area) ?> · em breve</span></span>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>

        <footer class="child-card__actions">
          <a href="/criancas/<?= (int) $c['id'] ?>/evolucao">Evolução</a>
          <a href="/criancas/<?= (int) $c['id'] ?>/midias">Fotos e voz</a>
          <a href="/criancas/<?= (int) $c['id'] ?>/editar">Ajustes</a>
        </footer>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>
