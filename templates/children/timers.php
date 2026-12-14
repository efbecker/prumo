<?php
/** @var array<string,mixed> $child */
/** @var array<string, array{title:string, activities:list<array<string,mixed>>}> $catalog */
/** @var array<string, array<string,mixed>> $timers */
/** @var array<string,string> $kinds */
$cid = (int) $child['id'];
?>
<section class="page-header">
  <div>
    <h1>Relógio nas atividades de <?= e($child['display_name']) ?></h1>
    <p class="muted">Defina quanto tempo cada atividade dura. O relógio aparece no alto da tela da criança e, quando o tempo acaba, mostra o que vem depois.</p>
  </div>
  <div class="header-actions">
    <a class="btn" href="/temporizador">Relógio avulso</a>
  </div>
</section>

<form method="post" action="/criancas/<?= $cid ?>/relogio" class="timers-form">
  <?= csrf_field() ?>
  <p class="field__help">Deixe o tempo em branco para a atividade não ter relógio. A aparência (cores, amiguinho) é a mesma escolhida no Relógio de espera deste aparelho. Para esperas de 1 a 5 minutos, a ampulheta costuma funcionar melhor.</p>

  <?php foreach ($catalog as $module => $group): ?>
    <?php if (!$group['activities']) { continue; } ?>
    <section class="card timers-group">
      <h2><?= e($group['title']) ?></h2>
      <div class="timer-row timer-row--head" aria-hidden="true">
        <span>Atividade</span><span>Minutos</span><span>Tipo</span><span>Depois vem…</span><span>ou escreva</span>
      </div>
      <?php foreach ($group['activities'] as $a):
          $id = $module . ':' . $a['key'];
          $t = is_array($timers[$id] ?? null) ? $timers[$id] : [];
          $field = 'timers[' . $id . ']';
      ?>
        <div class="timer-row">
          <strong class="timer-row__title"><?= e((string) $a['title']) ?></strong>
          <label class="timer-row__cell"><span class="timer-row__label">Minutos</span>
            <input type="number" name="<?= e($field) ?>[minutes]" min="1" max="60" step="1" inputmode="numeric" placeholder="—" value="<?= isset($t['minutes']) ? (int) $t['minutes'] : '' ?>" aria-label="Minutos de <?= e((string) $a['title']) ?>">
          </label>
          <label class="timer-row__cell"><span class="timer-row__label">Tipo</span>
            <select name="<?= e($field) ?>[kind]" aria-label="Tipo de relógio de <?= e((string) $a['title']) ?>">
              <?php foreach ($kinds as $k => $label): ?>
                <option value="<?= e($k) ?>"<?= ($t['kind'] ?? 'relogio') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="timer-row__cell"><span class="timer-row__label">Depois vem…</span>
            <select name="<?= e($field) ?>[next]" aria-label="O que vem depois de <?= e((string) $a['title']) ?>">
              <option value="">(nenhuma atividade)</option>
              <?php foreach ($catalog as $m2 => $g2): if (!$g2['activities']) { continue; } ?>
                <optgroup label="<?= e($g2['title']) ?>">
                  <?php foreach ($g2['activities'] as $a2): $id2 = $m2 . ':' . $a2['key']; if ($id2 === $id) { continue; } ?>
                    <option value="<?= e($id2) ?>"<?= ($t['next'] ?? '') === $id2 ? ' selected' : '' ?>><?= e((string) $a2['title']) ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="timer-row__cell"><span class="timer-row__label">ou escreva</span>
            <input type="text" name="<?= e($field) ?>[label]" maxlength="40" placeholder="Ex.: Lanche" value="<?= e((string) ($t['label'] ?? '')) ?>" aria-label="Texto do que vem depois de <?= e((string) $a['title']) ?>">
          </label>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>

  <div class="form-actions timers-actions">
    <a class="btn" href="/painel">Voltar</a>
    <button type="submit" class="btn btn--primary">Salvar relógios</button>
  </div>
</form>
