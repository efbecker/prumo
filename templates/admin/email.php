<?php
$v = static fn (string $k, mixed $d = '') => $old[$k] ?? ($smtp[$k] ?? $d);
$port = (int) $v('port', 587);
$security = (string) $v('security', 'starttls');
$verify = $old ? !empty($old['verify_tls']) : (bool) $smtp['verify_tls'];
?>
<section class="page-header">
  <div>
    <h1>E-mail (SMTP)</h1>
    <p class="muted">Servidor usado para boas-vindas e recuperação de senha. Use um provedor externo (Gmail, Microsoft 365,
       Zoho, SendGrid, Mailgun, Amazon SES…) ou o servidor da sua própria hospedagem. Sem host SMTP, nenhum e-mail é enviado.</p>
  </div>
</section>

<section class="card">
  <p class="small muted smtp-status">
    <?php if ($smtp['host'] !== ''): ?>
      Envio atual: <strong>SMTP externo</strong> (<?= e($smtp['host']) ?>:<?= (int) $smtp['port'] ?>) · remetente <?= e($sender[1]) ?> &lt;<?= e($sender[0]) ?>&gt;
    <?php else: ?>
      Envio atual: <strong>desativado</strong> · preencha o servidor SMTP abaixo para enviar boas-vindas e recuperação de senha.
    <?php endif; ?>
  </p>

  <form method="post" action="/admin/email" class="form smtp-form" id="smtp-form" autocomplete="off">
    <?= csrf_field() ?>
    <div class="form-grid">
      <label class="field">
        <span class="field__label">Host SMTP</span>
        <input type="text" name="host" maxlength="253" placeholder="smtp.exemplo.com" value="<?= e((string) $v('host')) ?>">
      </label>
      <label class="field">
        <span class="field__label">Porta</span>
        <select name="port" id="smtp-port">
          <?php foreach (array_unique([...\Prumo\Services\MailSettings::PORTS, $port]) as $p): ?>
            <option value="<?= (int) $p ?>" <?= $p === $port ? 'selected' : '' ?>><?= (int) $p ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span class="field__label">Segurança</span>
        <select name="security" id="smtp-security">
          <option value="starttls" <?= $security === 'starttls' ? 'selected' : '' ?>>STARTTLS (587)</option>
          <option value="ssl" <?= $security === 'ssl' ? 'selected' : '' ?>>SSL/TLS (465)</option>
          <option value="none" <?= $security === 'none' ? 'selected' : '' ?>>Nenhuma (25)</option>
        </select>
      </label>
      <label class="field">
        <span class="field__label">Timeout (s)</span>
        <input type="number" name="timeout" min="3" max="120" value="<?= (int) $v('timeout', 15) ?>">
      </label>
      <label class="field">
        <span class="field__label">Usuário</span>
        <input type="text" name="username" maxlength="254" autocomplete="off" value="<?= e((string) $v('username')) ?>">
      </label>
      <label class="field">
        <span class="field__label">Senha</span>
        <input type="password" name="password" maxlength="1024" autocomplete="new-password"
               placeholder="<?= $smtp['has_password'] ? '•••••••• (salva; deixe vazio para manter)' : '' ?>">
      </label>
      <label class="field">
        <span class="field__label">E-mail do remetente (From)</span>
        <input type="email" name="from_email" maxlength="254" placeholder="no-reply@seudominio.com.br" value="<?= e((string) $v('from_email')) ?>">
      </label>
      <label class="field">
        <span class="field__label">Nome do remetente</span>
        <input type="text" name="from_name" maxlength="80" placeholder="<?= e($brand['platform_name']) ?>" value="<?= e((string) $v('from_name')) ?>">
      </label>
    </div>

    <label class="check">
      <input type="checkbox" name="verify_tls" value="1" <?= $verify ? 'checked' : '' ?>>
      <span>Validar certificado TLS</span>
    </label>
    <?php if ($smtp['has_password']): ?>
      <label class="check">
        <input type="checkbox" name="clear_password" value="1">
        <span>Apagar a senha salva</span>
      </label>
    <?php endif; ?>

    <div>
      <button type="submit" class="btn btn--primary">Salvar</button>
    </div>

    <hr class="divider">

    <h2 class="small-title">Enviar e-mail de teste</h2>
    <div class="test-row">
      <input type="email" name="test_to" id="smtp-test-to" placeholder="voce@exemplo.org" value="<?= e($currentUser['email']) ?>" aria-label="E-mail de destino do teste">
      <button type="button" class="btn" id="smtp-test-btn" data-endpoint="/admin/email/teste">Enviar e-mail de teste</button>
    </div>
    <p class="field__help">O teste usa os valores do formulário (mesmo sem salvar). Em caso de falha, a conversa SMTP completa é exibida (a senha nunca aparece).</p>
    <p class="flash" id="smtp-test-result" hidden role="status" aria-live="polite"></p>
    <pre class="transcript" id="smtp-transcript" hidden></pre>
  </form>
</section>

<section class="card">
  <h2>Dicas de provedores</h2>
  <ul class="small">
    <li><strong>Gmail / Google Workspace:</strong> smtp.gmail.com · 587 STARTTLS · use uma <em>senha de app</em>.</li>
    <li><strong>Microsoft 365 / Outlook:</strong> smtp.office365.com · 587 STARTTLS.</li>
    <li><strong>Zoho:</strong> smtp.zoho.com · 465 SSL/TLS ou 587 STARTTLS.</li>
    <li><strong>SendGrid:</strong> smtp.sendgrid.net · 587 · usuário <code>apikey</code> e a chave como senha.</li>
    <li><strong>Mailgun / Amazon SES / Brevo:</strong> use o host e as credenciais SMTP do painel do provedor.</li>
  </ul>
  <p class="small muted">O e-mail do remetente precisa ser de um domínio autorizado no provedor (SPF/DKIM configurados lá).</p>
</section>
