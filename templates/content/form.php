<?php
use Prumo\Games\CalmCatalog;
use Prumo\Games\CustomContent;
use Prumo\Games\Modules;

$info = Modules::get($module);
$editing = $row !== null;
$src = $old['data'] ?? null;
$data = is_array($src) ? $src : ($row['data'] ?? []);
$titleValue = (string) ($old['title'] ?? ($row['title'] ?? ''));
$descValue = (string) ($old['description'] ?? ($row['description'] ?? ''));
$action = $editing ? '/conteudos/' . (int) $row['id'] : '/conteudos';
?>
<section class="page-header">
  <div>
    <p class="small muted page-header__eyebrow"><?= e($info['title']) ?> · <?= e($info['area']) ?></p>
    <h1><?= ($editing ? 'Editar ' : 'Criar ') . e($info['noun']) ?></h1>
    <p class="muted"><?= e($info['help']) ?></p>
  </div>
  <a class="btn" href="/conteudos#<?= e($info['slug']) ?>">Voltar</a>
</section>

<form method="post" action="<?= e($action) ?>" class="card form form--wide editor">
  <?= csrf_field() ?>
  <?php if (!$editing): ?><input type="hidden" name="module" value="<?= e($module) ?>"><?php endif; ?>

  <label class="field">
    <span class="field__label">Nome da atividade</span>
    <input type="text" name="title" required maxlength="80" value="<?= e($titleValue) ?>">
    <span class="field__help">Aparece no menu do jogo para a criança escolher.</span>
  </label>
  <?php if ($module !== 'calm'): ?>
  <label class="field">
    <span class="field__label">Descrição curta (opcional)</span>
    <input type="text" name="description" maxlength="160" value="<?= e($descValue) ?>">
  </label>
  <?php endif; ?>

  <?php if (in_array($module, ['sequences', 'routines', 'turns'], true)):
      $listKey = $module === 'turns' ? 'cards' : 'steps';
      $list = array_values($data[$listKey] ?? []);
      [$min, $max] = CustomContent::LIMITS[$module];
      $list = array_pad($list, $max, ['key' => '', 'label' => '']); ?>
    <fieldset class="field">
      <legend class="field__label"><?= $module === 'turns' ? 'Cartas do jogo da memória' : 'Etapas, na ordem certa' ?></legend>
      <span class="field__help">
        <?= $module === 'turns'
            ? "Escreva de {$min} a {$max} cartas diferentes. Cada uma vira um par no jogo."
            : "Escreva de {$min} a {$max} etapas, da primeira à última. Deixe em branco as linhas que não usar." ?>
      </span>
      <ol class="editor-list">
        <?php foreach ($list as $i => $item): ?>
          <li class="editor-list__row">
            <span class="editor-list__num" aria-hidden="true"><?= $i + 1 ?></span>
            <input type="hidden" name="items[<?= $i ?>][key]" value="<?= e((string) ($item['key'] ?? '')) ?>">
            <input type="text" name="items[<?= $i ?>][label]" maxlength="60" value="<?= e((string) ($item['label'] ?? '')) ?>"
                   aria-label="<?= $module === 'turns' ? 'Carta' : 'Etapa' ?> <?= $i + 1 ?>"
                   placeholder="<?= $i < $min ? ($module === 'turns' ? 'Ex.: Meu copo' : 'Ex.: Abrir o chuveiro') : '' ?>">
          </li>
        <?php endforeach; ?>
      </ol>
    </fieldset>

  <?php elseif ($module === 'detective'):
      $questions = array_values($data['questions'] ?? []);
      $total = min(CustomContent::LIMITS['detective'][1], max(3, count($questions) + 2));
      $questions = array_pad($questions, $total, ['key' => '', 'text' => '', 'options' => [], 'answer' => -1]); ?>
    <p class="field__help">Escreva a pergunta e de 2 a 4 cartas. Marque a resposta certa. Perguntas em branco são ignoradas;
      salve para ganhar mais linhas.</p>
    <?php foreach ($questions as $n => $q): ?>
      <fieldset class="editor-question">
        <legend class="field__label">Pergunta <?= $n + 1 ?></legend>
        <input type="hidden" name="q[<?= $n ?>][key]" value="<?= e((string) ($q['key'] ?? '')) ?>">
        <input type="text" name="q[<?= $n ?>][text]" maxlength="140" value="<?= e((string) ($q['text'] ?? '')) ?>"
               aria-label="Texto da pergunta <?= $n + 1 ?>" placeholder="<?= $n === 0 ? 'Ex.: Qual destes usamos para tomar banho?' : '' ?>">
        <div class="editor-options">
          <?php for ($j = 0; $j < CustomContent::MAX_OPTIONS; $j++): $label = (string) ($q['options'][$j] ?? ''); ?>
            <div class="editor-option">
              <input type="text" name="q[<?= $n ?>][o][<?= $j ?>]" maxlength="60" value="<?= e($label) ?>"
                     aria-label="Pergunta <?= $n + 1 ?>, carta <?= $j + 1 ?>" placeholder="Carta <?= $j + 1 ?>">
              <label class="check editor-option__answer">
                <input type="radio" name="q[<?= $n ?>][answer]" value="<?= $j ?>" <?= ($label !== '' && (int) ($q['answer'] ?? -1) === $j) ? 'checked' : '' ?>>
                <span class="small">certa</span>
              </label>
            </div>
          <?php endfor; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>

  <?php elseif ($module === 'calm'):
      $duration = (int) ($data['duration'] ?? 60);
      $breath = (int) ($data['breath'] ?? 5); ?>
    <fieldset class="field">
      <legend class="field__label">Duração da pausa</legend>
      <div class="range-row">
        <input type="range" name="duration" min="<?= CalmCatalog::MIN_SECONDS ?>" max="<?= CalmCatalog::MAX_SECONDS ?>" step="10"
               value="<?= $duration ?>" data-output="dur-out" data-suffix=" s">
        <output id="dur-out"><?= $duration ?> s</output>
      </div>
      <span class="field__help">De 30 a 120 segundos. A barra enche de forma contínua e previsível.</span>
    </fieldset>
    <fieldset class="field">
      <legend class="field__label">Ritmo da respiração</legend>
      <div class="range-row">
        <input type="range" name="breath" min="3" max="8" step="1" value="<?= $breath ?>" data-output="breath-out" data-suffix=" s">
        <output id="breath-out"><?= $breath ?> s</output>
      </div>
      <span class="field__help">Segundos para encher o balão (inspirar) e o mesmo para esvaziar (soltar).</span>
    </fieldset>
    <label class="field">
      <span class="field__label">Mensagem calma (opcional)</span>
      <input type="text" name="message" maxlength="160" value="<?= e((string) ($data['message'] ?? '')) ?>" placeholder="Ex.: Vamos respirar enquanto o lanche fica pronto.">
    </label>
    <label class="field">
      <span class="field__label">O que vem depois da pausa? (opcional)</span>
      <input type="text" name="next" maxlength="60" value="<?= e((string) ($data['next'] ?? '')) ?>" placeholder="Ex.: Lanche">
      <span class="field__help">Fica visível durante toda a espera, para ajudar na transição. Você pode pôr uma foto depois de salvar.</span>
    </label>
  <?php endif; ?>

  <div class="form__actions">
    <button type="submit" class="btn btn--primary"><?= $editing ? 'Salvar alterações' : 'Criar e adicionar fotos' ?></button>
  </div>
</form>

<?php if ($editing): ?>
<section class="card" id="midias">
  <h2>Fotos e voz</h2>
  <p class="muted">Cada parte pode ter uma foto real e a sua voz. Sem foto, o jogo mostra o nome escrito em um cartão liso.
     Os arquivos são privados da sua conta.</p>
  <div class="media-grid">
    <?php foreach ($items as $item):
        $mi = $item + [
            'key'      => $item['mediaKey'],
            'image'    => null,
            'img'      => $media[$item['mediaKey']]['image'] ?? null,
            'aud'      => $media[$item['mediaKey']]['audio'] ?? null,
            'endpoint' => '/conteudos/' . (int) $row['id'] . '/midias',
        ];
        require dirname(__DIR__) . '/partials/media_item.php';
    endforeach; ?>
  </div>
</section>

<section class="card">
  <details class="danger-zone">
    <summary>Excluir esta atividade</summary>
    <p>As fotos e gravações dela também serão apagadas. O histórico de evolução das crianças é mantido.</p>
    <form method="post" action="/conteudos/<?= (int) $row['id'] ?>/excluir">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn--danger">Excluir atividade</button>
    </form>
  </details>
</section>
<meta name="csrf-token" content="<?= e(\Prumo\Core\Csrf::token()) ?>">
<?php endif; ?>
