<!DOCTYPE html>
<html lang="pt-BR">
<head>
<?php require __DIR__ . '/partials/head.php'; ?>
</head>
<body class="app">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<header class="topbar">
  <a class="topbar__brand" href="/painel">
    <img src="<?= e($brand['logo_url']) ?>" alt="" class="topbar__logo">
    <span class="topbar__name"><?= e($brand['platform_name']) ?></span>
  </a>
  <?php if ($currentUser): ?>
  <nav class="topbar__nav" aria-label="Menu principal">
    <a href="/painel">Painel</a>
    <a href="/conteudos">Criar atividades</a>
    <?php if ($currentUser['role'] === 'admin'): ?>
      <a href="/admin/branding">Identidade visual</a>
      <a href="/admin/email">E-mail</a>
    <?php endif; ?>
    <form method="post" action="/logout" class="inline-form">
      <?= csrf_field() ?>
      <button type="submit" class="link-button">Sair</button>
    </form>
  </nav>
  <?php endif; ?>
</header>
<main id="conteudo" class="page">
  <?php require __DIR__ . '/partials/flash.php'; ?>
  <?= $content ?>
</main>
<script src="/assets/js/app.js" type="module"></script>
</body>
</html>
