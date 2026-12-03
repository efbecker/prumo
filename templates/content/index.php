<?php use Prumo\Games\CustomContent; use Prumo\Games\Modules; ?>
<section class="page-header">
  <div>
    <h1>Criar atividades</h1>
    <p class="muted">Monte atividades com a cara da sua casa: os passos da rotina de vocês, perguntas sobre os objetos da família,
       pausas com o que vem depois e jogos da memória com fotos reais. Tudo o que você cria aparece para todas as crianças da sua conta, e só para ela.</p>
  </div>
  <a class="btn" href="/painel">Voltar ao painel</a>
</section>

<div class="content-modules">
<?php foreach (Modules::ALL as $module => $info): $rows = $byModule[$module] ?? []; ?>
  <section class="card content-module" id="<?= e($info['slug']) ?>">
    <header class="content-module__header">
      <img src="<?= e($info['icon']) ?>" alt="" class="content-module__icon">
      <div class="content-module__text">
        <h2 class="content-module__title"><?= e($info['title']) ?></h2>
        <p class="small muted content-module__help"><?= e($info['area']) ?> · <?= e($info['help']) ?></p>
      </div>
      <a class="btn btn--primary btn--small content-module__new" href="/conteudos/novo?tipo=<?= e($module) ?>">Criar <?= e($info['noun']) ?></a>
    </header>
    <?php if ($rows): ?>
      <ul class="content-list">
        <?php foreach ($rows as $row): $a = CustomContent::toActivity($row); ?>
          <li class="content-list__item">
            <span class="content-list__name"><?= e($row['title']) ?></span>
            <span class="small muted content-list__meta"><?= e($a['description']) ?></span>
            <a class="content-list__edit" href="/conteudos/<?= (int) $row['id'] ?>/editar">Editar, fotos e voz</a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="small muted content-module__empty">Nenhuma criada ainda. As atividades prontas continuam disponíveis no jogo.</p>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>
