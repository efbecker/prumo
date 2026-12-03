<?php
$v = static fn (string $k, mixed $d = '') => $old[$k] ?? ($child[$k] ?? $d);
$editing = $child !== null;
$color = (string) $v('avatar_color', \Prumo\Repositories\ChildRepository::COLORS[0]);
$voice = $old ? !empty($old['voice_enabled']) : ($child === null || (bool) $child['voice_enabled']);
?>
<section class="page-header">
  <h1><?= $editing ? 'Ajustes de ' . e($child['display_name']) : 'Novo perfil de criança' ?></h1>
</section>

<form method="post" action="<?= $editing ? '/criancas/' . (int) $child['id'] : '/criancas' ?>" class="card form form--wide">
  <?= csrf_field() ?>
  <label class="field">
    <span class="field__label">Nome ou apelido</span>
    <input type="text" name="display_name" required maxlength="60" value="<?= e((string) $v('display_name')) ?>">
    <span class="field__help">Aparece nas telas dos jogos. Não precisa ser o nome completo.</span>
  </label>
  <label class="field field--short">
    <span class="field__label">Ano de nascimento (opcional)</span>
    <input type="number" name="birth_year" min="1990" max="<?= (int) date('Y') ?>" value="<?= e((string) $v('birth_year')) ?>">
  </label>

  <fieldset class="field">
    <legend class="field__label">Tempo de espera pela resposta (latência)</legend>
    <div class="range-row">
      <input type="range" name="latency_seconds" min="3" max="12" step="1" value="<?= (int) $v('latency_seconds', 5) ?>" data-output="lat-out" aria-describedby="lat-help">
      <output id="lat-out"><?= (int) $v('latency_seconds', 5) ?> s</output>
    </div>
    <span class="field__help" id="lat-help">Nenhuma dica aparece antes deste tempo. A demora nunca é penalizada. Padrão: 5 segundos.</span>
  </fieldset>

  <fieldset class="field">
    <legend class="field__label">Repetições por atividade</legend>
    <div class="range-row">
      <input type="range" name="repetitions" min="5" max="8" step="1" value="<?= (int) $v('repetitions', 5) ?>" data-output="rep-out">
      <output id="rep-out"><?= (int) $v('repetitions', 5) ?></output>
    </div>
    <span class="field__help">Ciclos estruturados de 5 a 8 repetições para consolidar a aprendizagem.</span>
  </fieldset>

  <label class="check">
    <input type="checkbox" name="voice_enabled" value="1" <?= $voice ? 'checked' : '' ?>>
    <span>Ler as instruções em voz alta</span>
  </label>

  <fieldset class="field">
    <legend class="field__label">Cor do perfil</legend>
    <div class="swatches">
      <?php foreach (\Prumo\Repositories\ChildRepository::COLORS as $i => $c): ?>
        <label class="swatch">
          <input type="radio" name="avatar_color" value="<?= e($c) ?>" <?= $c === $color ? 'checked' : '' ?>>
          <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="14" fill="<?= e($c) ?>"/></svg>
          <span class="visually-hidden">Cor <?= $i + 1 ?></span>
        </label>
      <?php endforeach; ?>
    </div>
  </fieldset>

  <label class="field">
    <span class="field__label">Observações para a equipe (opcional)</span>
    <textarea name="notes" rows="3" maxlength="2000"><?= e((string) $v('notes')) ?></textarea>
  </label>

  <div class="form__actions">
    <a class="btn" href="/painel">Cancelar</a>
    <button class="btn btn--primary" type="submit">Salvar</button>
  </div>
</form>

<?php if ($editing): ?>
<details class="card form--wide danger-zone">
  <summary>Excluir este perfil</summary>
  <p>Isso apaga o perfil, todo o histórico de evolução e as fotos e áudios enviados. Não é possível desfazer.</p>
  <form method="post" action="/criancas/<?= (int) $child['id'] ?>/excluir" class="form">
    <?= csrf_field() ?>
    <label class="field">
      <span class="field__label">Digite <strong><?= e($child['display_name']) ?></strong> para confirmar</span>
      <input type="text" name="confirm_name" required maxlength="60" autocomplete="off">
    </label>
    <button class="btn btn--danger" type="submit">Excluir definitivamente</button>
  </form>
</details>
<?php endif; ?>
