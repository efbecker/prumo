<p>Olá, <?= e($name) ?>.</p>
<p>Recebemos um pedido para redefinir a senha da sua conta em <strong><?= e($platformName) ?></strong>.</p>
<p style="text-align:center;margin:28px 0;">
  <a href="<?= e($resetUrl) ?>" style="background:#5b8c85;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:10px;display:inline-block;">Criar nova senha</a>
</p>
<p>Este link vale por <strong><?= (int) $ttl ?> minutos</strong> e só pode ser usado uma vez.</p>
<p>Se você não fez este pedido, pode ignorar esta mensagem: sua senha atual continua valendo.</p>
