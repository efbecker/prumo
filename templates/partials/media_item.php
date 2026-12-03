<?php
/**
 * Cartão de foto + voz de um item (página "Fotos e voz" e editor de atividades).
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
  <div class="media-item__section">
    <p class="media-item__label">Foto</p>
    <div class="media-actions">
      <form method="post" action="<?= e($mi['endpoint']) ?>" enctype="multipart/form-data" class="media-form">
        <?= csrf_field() ?>
        <input type="hidden" name="target_key" value="<?= e($mi['key']) ?>">
        <input type="hidden" name="media_type" value="image">
        <label class="btn btn--small file-btn">
          <?= $mi['img'] ? 'Trocar foto' : 'Enviar foto' ?>
          <input type="file" name="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp" required data-autosubmit>
        </label>
      </form>
      <?php if ($mi['img']): ?>
        <form method="post" action="/midias/<?= (int) $mi['img']['id'] ?>/excluir" class="media-form">
          <?= csrf_field() ?><button class="btn btn--small btn--quiet" type="submit">Remover foto</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($hasAudio): ?>
  <div class="media-item__section">
    <p class="media-item__label">Voz</p>
    <?php if ($mi['aud']): ?>
      <audio controls preload="none" src="/media/<?= (int) $mi['aud']['id'] ?>"></audio>
    <?php else: ?>
      <p class="small muted media-item__empty">Nenhum áudio gravado.</p>
    <?php endif; ?>
    <div class="media-actions recorder" data-recorder data-endpoint="<?= e($mi['endpoint']) ?>" data-target="<?= e($mi['key']) ?>">
      <button type="button" class="btn btn--small" data-rec-start><?= $mi['aud'] ? 'Gravar de novo' : 'Gravar voz' ?></button>
      <button type="button" class="btn btn--small btn--primary" data-rec-stop hidden>Parar e salvar</button>
      <form method="post" action="<?= e($mi['endpoint']) ?>" enctype="multipart/form-data" class="media-form">
        <?= csrf_field() ?>
        <input type="hidden" name="target_key" value="<?= e($mi['key']) ?>">
        <input type="hidden" name="media_type" value="audio">
        <label class="btn btn--small file-btn">
          Enviar arquivo
          <input type="file" name="file" class="visually-hidden" accept="audio/*" required data-autosubmit>
        </label>
      </form>
      <?php if ($mi['aud']): ?>
        <form method="post" action="/midias/<?= (int) $mi['aud']['id'] ?>/excluir" class="media-form">
          <?= csrf_field() ?><button class="btn btn--small btn--quiet" type="submit">Remover áudio</button>
        </form>
      <?php endif; ?>
    </div>
    <span class="small muted" data-rec-status aria-live="polite"></span>
  </div>
  <?php endif; ?>
</article>
