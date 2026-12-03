<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require dirname(__DIR__) . '/partials/head.php'; ?>
</head>
<body class="auth">
<div class="auth-split">
  <aside class="auth-split__banner auth-split__banner--<?= e($brand['banner_tone']) ?>">
    <img class="auth-split__banner-img" src="<?= e($brand['banner_url']) ?>" alt="">
    <div class="auth-split__banner-text">
      <p class="auth-split__platform"><?= e($brand['platform_name']) ?></p>
      <p class="auth-split__subtitle"><?= e($brand['platform_subtitle']) ?></p>
    </div>
  </aside>
  <main class="auth-split__panel" id="conteudo">
    <div class="auth-card">
      <img class="auth-card__logo" src="<?= e($brand['logo_url']) ?>" alt="<?= e($brand['platform_name']) ?>">
      <p class="auth-card__welcome"><?= nl2br(e($brand['login_welcome'])) ?></p>
      <?php require dirname(__DIR__) . '/partials/flash.php'; ?>
      <?= $content ?>
    </div>
  </main>
</div>
<script src="<?= e(asset('js/app.js')) ?>" type="module"></script>
</body>
</html>
