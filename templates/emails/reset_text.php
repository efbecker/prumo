Olá, <?= $name ?>.

Recebemos um pedido para redefinir a senha da sua conta em <?= $platformName ?>.

Para criar uma nova senha, abra o link abaixo (válido por <?= (int) $ttl ?> minutos e de uso único):

<?= $resetUrl ?>


Se você não fez este pedido, ignore esta mensagem: sua senha atual continua valendo.
