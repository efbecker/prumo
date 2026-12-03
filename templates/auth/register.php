<h1 class="auth-card__title">Criar conta de responsável</h1>
<form method="post" action="/cadastro" class="form" novalidate>
  <?= csrf_field() ?>
  <label class="field">
    <span class="field__label">Seu nome</span>
    <input type="text" name="name" autocomplete="name" required maxlength="120" value="<?= e($old['name'] ?? '') ?>" autofocus>
  </label>
  <label class="field">
    <span class="field__label">E-mail</span>
    <input type="email" name="email" autocomplete="email" required maxlength="254" value="<?= e($old['email'] ?? '') ?>">
  </label>
  <label class="field">
    <span class="field__label">Senha</span>
    <input type="password" name="password" autocomplete="new-password" required minlength="10" maxlength="1024" aria-describedby="senha-ajuda">
    <span class="field__help" id="senha-ajuda">Pelo menos 10 caracteres. Uma frase fácil de lembrar funciona bem.</span>
  </label>
  <label class="field">
    <span class="field__label">Confirme a senha</span>
    <input type="password" name="password_confirm" autocomplete="new-password" required minlength="10" maxlength="1024">
  </label>
  <button type="submit" class="btn btn--primary btn--block">Criar conta</button>
</form>
<p class="auth-card__links"><a href="/login">Já tenho conta</a></p>
