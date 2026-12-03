<p>Olá, <?= e($name) ?>!</p>
<p>Sua conta em <strong><?= e($platformName) ?></strong> foi criada com sucesso.</p>
<p>O próximo passo é cadastrar o perfil da criança, ajustar o tempo de espera de resposta
   e, se quiser, enviar fotos reais dos objetos da casa para os jogos.</p>
<p style="text-align:center;margin:28px 0;">
  <a href="<?= e($loginUrl) ?>" style="background:#5b8c85;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:10px;display:inline-block;">Acessar a plataforma</a>
</p>
<p>Com carinho,<br>Equipe <?= e($platformName) ?></p>
