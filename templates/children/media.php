<section class="page-header">
  <div>
    <h1>Fotos e voz de <?= e($child['display_name']) ?></h1>
    <p class="muted">Troque as ilustrações por fotos reais do dia a dia (a mochila, o estojo, os blocos de vocês) e grave comandos curtos com a sua voz.
       Tudo fica privado: só a sua conta consegue ver e ouvir.</p>
  </div>
  <a class="btn" href="/painel">Voltar ao painel</a>
</section>

<?php foreach ($activities as $activity): ?>
<section class="card">
  <h2><?= e($activity['title']) ?></h2>
  <div class="media-grid">
    <?php foreach ($activity['steps'] as $step):
        $key = $step['mediaKey'];
        $img = $items[$key]['image'] ?? null;
        $aud = $items[$key]['audio'] ?? null; ?>
      <article class="media-item" id="<?= e($key) ?>">
        <img src="<?= $img ? '/media/' . (int) $img['id'] : e($step['image']) ?>" alt="<?= e($step['label']) ?>" class="media-item__img" loading="lazy">
        <h3 class="media-item__title"><?= (int) $step['order'] ?>. <?= e($step['label']) ?></h3>

        <div class="media-item__section">
          <p class="media-item__label">Foto</p>
          <div class="media-actions">
            <form method="post" action="/criancas/<?= (int) $child['id'] ?>/midias" enctype="multipart/form-data" class="media-form">
              <?= csrf_field() ?>
              <input type="hidden" name="target_key" value="<?= e($key) ?>">
              <input type="hidden" name="media_type" value="image">
              <label class="btn btn--small file-btn">
                <?= $img ? 'Trocar foto' : 'Enviar foto' ?>
                <input type="file" name="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp" required data-autosubmit>
              </label>
            </form>
            <?php if ($img): ?>
              <form method="post" action="/midias/<?= (int) $img['id'] ?>/excluir" class="media-form">
                <?= csrf_field() ?><button class="btn btn--small btn--quiet" type="submit">Remover foto</button>
              </form>
            <?php endif; ?>
          </div>
        </div>

        <div class="media-item__section">
          <p class="media-item__label">Voz</p>
          <?php if ($aud): ?>
            <audio controls preload="none" src="/media/<?= (int) $aud['id'] ?>"></audio>
          <?php else: ?>
            <p class="small muted media-item__empty">Nenhum áudio gravado.</p>
          <?php endif; ?>
          <div class="media-actions recorder" data-recorder data-endpoint="/criancas/<?= (int) $child['id'] ?>/midias" data-target="<?= e($key) ?>">
            <button type="button" class="btn btn--small" data-rec-start>Gravar voz</button>
            <button type="button" class="btn btn--small btn--primary" data-rec-stop hidden>Parar e salvar</button>
            <form method="post" action="/criancas/<?= (int) $child['id'] ?>/midias" enctype="multipart/form-data" class="media-form">
              <?= csrf_field() ?>
              <input type="hidden" name="target_key" value="<?= e($key) ?>">
              <input type="hidden" name="media_type" value="audio">
              <label class="btn btn--small file-btn">
                Enviar arquivo
                <input type="file" name="file" class="visually-hidden" accept="audio/*" required data-autosubmit>
              </label>
            </form>
            <?php if ($aud): ?>
              <form method="post" action="/midias/<?= (int) $aud['id'] ?>/excluir" class="media-form">
                <?= csrf_field() ?><button class="btn btn--small btn--quiet" type="submit">Remover áudio</button>
              </form>
            <?php endif; ?>
          </div>
          <span class="small muted" data-rec-status aria-live="polite"></span>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<meta name="csrf-token" content="<?= e(\Prumo\Core\Csrf::token()) ?>">
