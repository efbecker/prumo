<section class="card card--center">
  <h1><?= $status === 404 ? 'Não encontramos esta página' : ($status === 403 ? 'Acesso restrito' : 'Um momento') ?></h1>
  <p><?= e($message) ?></p>
  <p><a class="btn" href="/">Voltar ao início</a></p>
</section>
