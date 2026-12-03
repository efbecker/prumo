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

        <form method="post" action="/criancas/<?= (int) $child['id'] ?>/midias" enctype="multipart/form-data" class="media-form">
          <?= csrf_field() ?>
          <input type="hidden" name="target_key" value="<?= e($key) ?>">
          <input type="hidden" name="media_type" value="image">
          <label class="file-label">
            <span><?= $img ? 'Trocar foto' : 'Enviar foto' ?></span>
            <input type="file" name="file" accept="image/png,image/jpeg,image/webp" required data-autosubmit>
          </label>
        </form>
        <?php if ($img): ?>
          <form method="post" action="/midias/<?= (int) $img['id'] ?>/excluir" class="inline-form">
            <?= csrf_field() ?><button class="link-button small" type="submit">Remover foto</button>
          </form>
        <?php endif; ?>

        <div class="audio-box">
          <?php if ($aud): ?>
            <audio controls preload="none" src="/media/<?= (int) $aud['id'] ?>"></audio>
            <form method="post" action="/midias/<?= (int) $aud['id'] ?>/excluir" class="inline-form">
              <?= csrf_field() ?><button class="link-button small" type="submit">Remover áudio</button>
            </form>
          <?php endif; ?>
          <div class="recorder" data-recorder data-endpoint="/criancas/<?= (int) $child['id'] ?>/midias" data-target="<?= e($key) ?>">
            <button type="button" class="btn btn--small" data-rec-start>Gravar voz</button>
            <button type="button" class="btn btn--small" data-rec-stop hidden>Parar e salvar</button>
            <span class="small muted" data-rec-status aria-live="polite"></span>
          </div>
          <form method="post" action="/criancas/<?= (int) $child['id'] ?>/midias" enctype="multipart/form-data" class="media-form">
            <?= csrf_field() ?>
            <input type="hidden" name="target_key" value="<?= e($key) ?>">
            <input type="hidden" name="media_type" value="audio">
            <label class="file-label file-label--quiet">
              <span>ou enviar arquivo de áudio</span>
              <input type="file" name="file" accept="audio/*" required data-autosubmit>
            </label>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<meta name="csrf-token" content="<?= e(\Prumo\Core\Csrf::token()) ?>">
