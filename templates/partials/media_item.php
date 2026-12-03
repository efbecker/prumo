<?php
/**
 * Cartão de foto + voz de um item.
 * Espera $mi = [key, label, image (padrão ou null), kinds, img (linha ou null),
 *               aud (linha ou null), endpoint (URL de envio), hint (opcional)].
 */
$hasImage = in_array('image', $mi['kinds'], true);
$hasAudio = in_array('audio', $mi['kinds'], true);
?>
<article class="media-item" id="<?= e($mi['key']) ?>">
  <?php if ($hasImage): ?>
    <?php if ($mi['img'] || $mi['image']): ?>
      <img src="<?= $mi['img'] ? '/media/' . (int) $mi['img']['id'] : e($mi['image']) ?>" alt="<?= e($mi['label']) ?>" class="media-item__img" loading="lazy">
    <?php else: ?>
      <span class="media-item__img media-item__img--empty" aria-hidden="true"><?= e($mi['label']) ?></span>
    <?php endif; ?>
  <?php endif; ?>
  <h3 class="media-item__title"><?= e($mi['label']) ?></h3>
  <?php if (!empty($mi['hint'])): ?><p class="small muted media-item__hint"><?= e($mi['hint']) ?></p><?php endif; ?>

  <?php if ($hasImage): ?>
  <div class="media-item__row">
    <form method="post" action="<?= e($mi['endpoint']) ?>" enctype="multipart/form-data" class="media-form">
      <?= csrf_field() ?>
      <input type="hidden" name="target_key" value="<?= e($mi['key']) ?>">
      <input type="hidden" name="media_type" value="image">
      <label class="file-label">
        <span><?= $mi['img'] ? 'Trocar foto' : 'Enviar foto' ?></span>
        <input type="file" name="file" accept="image/png,image/jpeg,image/webp" required data-autosubmit>
      </label>
    </form>
    <?php if ($mi['img']): ?>
      <form method="post" action="/midias/<?= (int) $mi['img']['id'] ?>/excluir" class="inline-form">
        <?= csrf_field() ?><button class="link-button small" type="submit">Remover foto</button>
      </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($hasAudio): ?>
  <div class="audio-box">
    <?php if ($mi['aud']): ?>
      <audio controls preload="none" src="/media/<?= (int) $mi['aud']['id'] ?>"></audio>
      <form method="post" action="/midias/<?= (int) $mi['aud']['id'] ?>/excluir" class="inline-form">
        <?= csrf_field() ?><button class="link-button small" type="submit">Remover áudio</button>
      </form>
    <?php endif; ?>
    <div class="recorder" data-recorder data-endpoint="<?= e($mi['endpoint']) ?>" data-target="<?= e($mi['key']) ?>">
      <button type="button" class="btn btn--small" data-rec-start><?= $mi['aud'] ? 'Gravar de novo' : 'Gravar voz' ?></button>
      <button type="button" class="btn btn--small" data-rec-stop hidden>Parar e salvar</button>
      <span class="small muted" data-rec-status aria-live="polite"></span>
    </div>
    <form method="post" action="<?= e($mi['endpoint']) ?>" enctype="multipart/form-data" class="media-form">
      <?= csrf_field() ?>
      <input type="hidden" name="target_key" value="<?= e($mi['key']) ?>">
      <input type="hidden" name="media_type" value="audio">
      <label class="file-label file-label--quiet">
        <span>ou enviar arquivo de áudio</span>
        <input type="file" name="file" accept="audio/*" required data-autosubmit>
      </label>
    </form>
  </div>
  <?php endif; ?>
</article>
