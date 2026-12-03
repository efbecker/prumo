<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= e($platformName) ?></title></head>
<body style="margin:0;padding:0;background:#f4f2ec;font-family:Arial,Helvetica,sans-serif;color:#33403f;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2ec;padding:32px 12px;">
  <tr><td align="center">
    <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;">
      <tr><td style="padding:28px 32px 8px 32px;text-align:center;border-bottom:1px solid #ebe7de;">
        <?php if ($hasLogo): ?>
          <img src="cid:logo@prumo" alt="<?= e($platformName) ?>" style="max-width:220px;max-height:80px;border:0;">
        <?php else: ?>
          <div style="font-size:24px;font-weight:bold;color:#4f7d76;"><?= e($platformName) ?></div>
        <?php endif; ?>
      </td></tr>
      <tr><td style="padding:28px 32px;font-size:16px;line-height:1.6;"><?= $body ?></td></tr>
      <tr><td style="padding:16px 32px 28px 32px;font-size:12px;color:#7b8584;text-align:center;">
        Mensagem automática de <?= e($platformName) ?>. Não responda este e-mail.
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
