<section class="page-header">
  <div>
    <h1>Identidade visual</h1>
    <p class="muted">Personalize nome, textos e imagens da plataforma. Formatos aceitos: PNG, JPG e WebP (favicon: PNG ou ICO).
       As imagens são otimizadas automaticamente.</p>
  </div>
</section>

<form method="post" action="/admin/branding" enctype="multipart/form-data" class="card form form--wide">
  <?= csrf_field() ?>
  <h2>Textos</h2>
  <label class="field">
    <span class="field__label">Nome da plataforma</span>
    <input type="text" name="platform_name" required maxlength="60" value="<?= e($brand['platform_name']) ?>">
  </label>
  <label class="field">
    <span class="field__label">Subtítulo</span>
    <input type="text" name="platform_subtitle" maxlength="140" value="<?= e($brand['platform_subtitle']) ?>">
  </label>
  <label class="field">
    <span class="field__label">Mensagem acolhedora da tela de login</span>
    <textarea name="login_welcome" rows="3" maxlength="400"><?= e($brand['login_welcome']) ?></textarea>
  </label>

  <h2>Imagens</h2>
  <div class="brand-assets">
    <?php foreach ([
        'logo'    => ['Logotipo principal', 'Cabeçalho, tela de login e e-mails. Até 5 MB; reduzido para no máximo 640×240.', 'image/png,image/jpeg,image/webp'],
        'favicon' => ['Favicon', 'Ícone da aba do navegador. PNG (recortado em 64×64) ou ICO, até 512 KB.', 'image/png,image/x-icon,image/vnd.microsoft.icon,.ico'],
        'banner'  => ['Banner da tela de login', 'Imagem lateral. Até 5 MB; o contraste do texto é ajustado automaticamente.', 'image/png,image/jpeg,image/webp'],
    ] as $asset => [$label, $help, $accept]): ?>
      <div class="brand-asset">
        <div class="brand-asset__preview brand-asset__preview--<?= e($asset) ?>">
          <img src="<?= e($brand[$asset . '_url']) ?>" alt="Prévia: <?= e($label) ?>">
        </div>
        <label class="field">
          <span class="field__label"><?= e($label) ?></span>
          <input type="file" name="<?= e($asset) ?>" accept="<?= e($accept) ?>">
          <span class="field__help"><?= e($help) ?><?= $brand['has_' . $asset] ? '' : ' Usando a imagem padrão.' ?></span>
        </label>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="form__actions">
    <button class="btn btn--primary" type="submit">Salvar alterações</button>
  </div>
</form>

<section class="card form--wide">
  <h2>Restaurar padrões</h2>
  <p class="muted">Remove o arquivo enviado e volta a usar a imagem padrão.</p>
  <div class="header-actions">
    <?php foreach (['logo' => 'Logotipo', 'favicon' => 'Favicon', 'banner' => 'Banner'] as $asset => $label): ?>
      <?php if ($brand['has_' . $asset]): ?>
        <form method="post" action="/admin/branding/restaurar" class="inline-form">
          <?= csrf_field() ?>
          <input type="hidden" name="asset" value="<?= e($asset) ?>">
          <button class="btn" type="submit">Restaurar <?= e(mb_strtolower($label)) ?></button>
        </form>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$brand['has_logo'] && !$brand['has_favicon'] && !$brand['has_banner']): ?>
      <p class="small muted">Nenhuma imagem personalizada no momento.</p>
    <?php endif; ?>
  </div>
</section>
