<h1 class="auth-card__title">Entrar</h1>
<form method="post" action="/login" class="form" novalidate>
  <?= csrf_field() ?>
  <label class="field">
    <span class="field__label">E-mail</span>
    <input type="email" name="email" autocomplete="username" required maxlength="254" value="<?= e($old['email'] ?? '') ?>" autofocus>
  </label>
  <label class="field">
    <span class="field__label">Senha</span>
    <input type="password" name="password" autocomplete="current-password" required maxlength="1024">
  </label>
  <button type="submit" class="btn btn--primary btn--block">Entrar</button>
</form>
<p class="auth-card__links">
  <a href="/esqueci-senha">Esqueci minha senha</a>
  <span aria-hidden="true">·</span>
  <a href="/cadastro">Criar uma conta</a>
</p>
