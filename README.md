# Prumo

Plataforma web **open-source, multiusuário e auto-hospedada** de jogos e atividades terapêuticas para crianças no espectro autista, fundamentada na **Análise do Comportamento Aplicada (ABA)** e no protocolo **AFLS** (*Assessment of Functional Living Skills*).

- **Stack:** Debian 13 · Apache2 · PHP 8.3+ orientado a objetos (sem frameworks) · PostgreSQL · Postfix · HTML5/CSS3/JavaScript ES6+ (Canvas e Web Audio, sem dependências).
- **Privacidade:** cada família só enxerga os próprios perfis, fotos, áudios e relatórios. Nenhum serviço externo é usado.

> **Estado atual:** autenticação completa, painel de Branding, motor `TherapeuticEngine.js`, **Módulo 1 – Mestre das Sequências** (jogável), perfis das crianças, mídia personalizada (fotos e voz) e painel de evolução. Os módulos 2 a 5 aparecem como "em breve" no painel e devem herdar o mesmo motor.

---

## Instalação (Debian 13)

Em um servidor Debian 13 recém-criado, basta uma linha:

```bash
curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
  | sudo bash -s -- --domain prumo.exemplo.org --email voce@exemplo.org --dkim --certbot
```

O script baixa o código do GitHub para `/usr/local/src/prumo` e instala a partir dessa cópia. Tudo depois de `--` são as opções do instalador (tabela abaixo). Se `--domain` for omitido, ele é perguntado no terminal. Para fixar uma versão, use `--ref v1.0.0` (branch ou tag).

Prefere ler o script antes de executar?

```bash
curl -fsSLo install.sh https://raw.githubusercontent.com/efbecker/prumo/main/install.sh
less install.sh
sudo bash install.sh --domain prumo.exemplo.org --email voce@exemplo.org
```

Ou a partir de um clone:

```bash
git clone https://github.com/efbecker/prumo.git && cd prumo
sudo ./install.sh --domain prumo.exemplo.org --email voce@exemplo.org --dkim --certbot
```

**Atualizar** é rodar o mesmo comando de novo: ele baixa a versão nova e reaplica a configuração.

O script é **idempotente**: pode ser executado de novo para atualizar o código, sem perder senhas, chaves, uploads ou mídias.

| Opção | Para que serve |
|---|---|
| `--domain` | Domínio público (obrigatório). |
| `--email` | Contato do administrador (Let's Encrypt e DMARC). |
| `--app-dir` | Destino da aplicação (padrão `/var/www/prumo`). |
| `--mail-from` | Remetente dos e-mails (padrão `no-reply@DOMÍNIO`). |
| `--relayhost`, `--relay-user`, `--relay-password` | Relay SMTP autenticado (ex.: `[smtp.provedor.com]:587`), com TLS obrigatório. Use quando a VPS bloqueia a porta 25. |
| `--dkim` | Instala o OpenDKIM, gera a chave (seletor `prumo`) e mostra o registro DNS. |
| `--certbot` | Emite certificado Let's Encrypt (o DNS precisa apontar para o servidor). Sem ele, usa um certificado autoassinado. |
| `--skip-packages` | Não executa `apt-get` (reexecuções rápidas). |
| `--ref` | Branch ou tag baixada no modo curl (padrão `main`). |

O que o `install.sh` faz:

1. Instala `apache2`, `libapache2-mod-php`, `php`, `php-pgsql`, `php-gd`, `php-mbstring`, `postgresql`, `postfix` e utilitários; confere PHP ≥ 8.3, as extensões `pdo_pgsql`, `gd`, `fileinfo`, `mbstring`, `openssl` e o suporte a Argon2id.
2. Publica o código em `/var/www/prumo` (rsync, preservando uploads e mídia privada).
3. Gera o `.env` **fora da raiz pública** com `APP_KEY` e senha do banco aleatórias (`openssl rand`), permissão `640 root:www-data`.
4. Provisiona o PostgreSQL com **menor privilégio**: `prumo_owner` (NOLOGIN, dono do schema) e `prumo_app` (login usado pelo PHP, **somente** `SELECT/INSERT/UPDATE/DELETE`, sem `CREATE`/`DROP`). Aplica `database/schema.sql`.
5. Ajusta o `php.ini` do Apache (uploads, sessões, `expose_php=Off`).
6. Permissões: código pertence ao root e é só leitura para o Apache; apenas `storage/private_media`, `storage/logs` e `public/uploads/branding` são graváveis por `www-data`.
7. Habilita `mod_rewrite`, `mod_headers`, `mod_ssl`, cria o VirtualHost (HTTP→HTTPS, TLS 1.2+, cabeçalhos de segurança) e **bloqueia execução de scripts** em `public/uploads/`.
8. Configura o Postfix para envio local seguro (`inet_interfaces = loopback-only`, sem relay aberto, `disable_vrfy_command`, TLS oportunista ou obrigatório com relay), relay SASL opcional e DKIM opcional.
9. Cria `/etc/cron.d/prumo` para a limpeza diária de tentativas de login e tokens expirados.

### Primeiro acesso

A **primeira conta cadastrada** em `/cadastro` vira administradora automaticamente (com trava no banco para evitar corrida entre dois cadastros simultâneos). Também é possível criar o administrador pela linha de comando:

```bash
sudo -u www-data php /var/www/prumo/bin/prumo create-admin "Seu Nome" voce@exemplo.org
sudo -u www-data php /var/www/prumo/bin/prumo promote outra.pessoa@exemplo.org
sudo -u www-data php /var/www/prumo/bin/prumo test-mail voce@exemplo.org
```

### E-mail: Postfix local ou SMTP externo

Por padrão os e-mails saem pelo **Postfix local** configurado pelo instalador. Para usar um provedor externo (Gmail/Google Workspace, Microsoft 365, Zoho, SendGrid, Mailgun, Amazon SES, Brevo…), entre como administrador em **E-mail** (`/admin/email`) e informe host, porta, segurança (STARTTLS, SSL/TLS ou nenhuma), timeout, usuário, senha, remetente e se o certificado TLS deve ser validado. O botão **Enviar e-mail de teste** usa os valores do formulário mesmo sem salvar e, se falhar, mostra a conversa SMTP completa (sem a senha). A senha fica cifrada no banco (AES-256-GCM com chave derivada do `APP_KEY` do `.env`). Deixe o host vazio para voltar ao Postfix.

### Atualizar o servidor

```bash
cd /
curl -fsSL "https://raw.githubusercontent.com/efbecker/prumo/main/install.sh?v=$(date +%s)" \
  | sudo bash -s -- --domain prumo.exemplo.org --email voce@exemplo.org --dkim --skip-packages
```

O `?v=` evita que um cache devolva o script antigo. Senhas, chaves, uploads, mídias e configurações salvas no banco são preservados.

### DNS para boa entrega de e-mail

Ao final, o instalador imprime os registros a criar:

- **SPF** (TXT no domínio do remetente): `v=spf1 a mx ip4:SEU.IP ~all` (inclua o `include:` do relay, se usar um).
- **DKIM** (TXT em `prumo._domainkey.SEU.DOMÍNIO`): gerado com `--dkim`.
- **DMARC** (TXT em `_dmarc.SEU.DOMÍNIO`): comece com `v=DMARC1; p=none; rua=mailto:voce@exemplo.org`.
- **PTR** (DNS reverso): peça ao provedor da VPS que o IP aponte para o mesmo nome do `myhostname` do Postfix.

---

## Arquitetura de diretórios

```
prumo/
├── install.sh                  # provisionamento idempotente (Debian 13)
├── .env.example                # modelo; o .env real é gerado fora do Git
├── bin/prumo                   # CLI: create-admin, promote, demote, maintenance, test-mail
├── config/apache/prumo.conf.template
├── database/schema.sql         # estrutura completa do PostgreSQL
├── public/                     # ÚNICA pasta exposta pelo Apache (DocumentRoot)
│   ├── index.php               # front controller
│   ├── assets/
│   │   ├── css/app.css, game.css
│   │   ├── img/                # SVGs padrão (logo, favicon, banner, cartões)
│   │   └── js/
│   │       ├── app.js          # formulários, gravação de voz
│   │       ├── engine/TherapeuticEngine.js
│   │       └── games/SequenceMaster.js
│   └── uploads/branding/       # logotipo, favicon e banner (sem execução de scripts)
├── src/                        # código PHP (namespace Prumo\)
│   ├── bootstrap.php, helpers.php, routes.php
│   ├── Core/                   # Env, Database (PDO), Router, Request, Session, Csrf, View, SecurityHeaders
│   ├── Auth/                   # Auth (Argon2id), RateLimiter (PostgreSQL), PasswordReset
│   ├── Mail/                   # Mailer (MIME), SmtpClient (STARTTLS/SSL/AUTH), Postfix via sendmail
│   ├── Controllers/            # Auth, Password, Dashboard, Child, Media, Game, AdminBranding, AdminEmail
│   ├── Repositories/           # acesso a dados (sempre filtrando pelo dono)
│   ├── Services/               # BrandingService, ImageProcessor (GD), MediaService
│   └── Games/SequenceCatalog.php
├── templates/                  # views PHP e e-mails (fora da raiz pública)
└── storage/
    ├── private_media/          # fotos/áudios das famílias (fora da raiz pública)
    └── logs/
```

## Segurança

| Tema | Implementação |
|---|---|
| Senhas | `password_hash()` com `PASSWORD_ARGON2ID` (64 MiB, t=4), rehash automático, verificação com hash fictício para não revelar e-mails cadastrados. |
| SQL | Somente PDO com *prepared statements* reais (`ATTR_EMULATE_PREPARES = false`). |
| Sessão | Cookie `HttpOnly`, `Secure` (prefixo `__Host-`), `SameSite=Strict`, `use_strict_mode`, `session_regenerate_id(true)` no login e na troca de senha, expiração por inatividade (2 h) e absoluta (12 h). |
| CSRF | Token por sessão validado com `hash_equals()` em **todo** POST (formulários e API via cabeçalho `X-CSRF-Token`). |
| Força bruta | Tabela `login_attempts`: 5 falhas por e-mail ou 30 por IP em 15 min no login; limites também para cadastro, "esqueci a senha" e redefinição. E-mails guardados como HMAC-SHA256, nunca em claro. |
| Recuperação de senha | `random_bytes(32)`; no banco só o SHA-256; expira em 30 min; uso único (transação com `FOR UPDATE`); resposta sempre genérica; `Referrer-Policy: no-referrer` na tela do link. |
| Isolamento entre famílias | Toda consulta de criança, mídia ou relatório filtra pelo dono; IDs de outras famílias respondem 404. Mídias privadas são servidas só por PHP após checar a posse. |
| Uploads | `finfo_file()` (MIME real), lista de permissão PNG/JPG/WebP/ICO, limite de tamanho e de pixels, **re-codificação com GD** (remove EXIF/GPS e conteúdo embutido), nomes aleatórios, remoção do arquivo antigo; Apache nega tudo em `uploads/` exceto nomes de imagem gerados pela aplicação e desliga o PHP ali. |
| Cabeçalhos | CSP sem `unsafe-inline` (nenhum script ou estilo inline), `X-Frame-Options`, `nosniff`, HSTS, `Permissions-Policy`. |

## Diretrizes terapêuticas (`TherapeuticEngine.js`)

Todo jogo instancia o motor, que centraliza as regras clínicas:

- **Interface neutra e previsível:** tons pastéis, nada pisca ou gira, barra fixa com "Faltam N etapas", botão de tela cheia e saída protegida ("segure para sair", evitando toques acidentais).
- **Latência respeitada (3–12 s, padrão 5 s, por criança):** nenhuma dica antes do tempo expirar; a demora nunca é penalizada.
- **Repetição estruturada sem punição (5–8 rodadas):** erro = o cartão volta devagar e "descansa" esmaecido por 1,3 s. Sem vermelho, sem som estridente, sem "Game Over". Sons de acerto são senoides suaves geradas pela Web Audio API.
- **Esvanecimento de dicas:** Nível 1 = brilho + seta direcional desenhados em Canvas; Nível 2 = contorno suave; Nível 3 = sem dica. Após 3 acertos de primeira o apoio diminui um nível; após 2 tentativas seguidas com erro, aumenta um nível. Dentro de uma tentativa, a ajuda só cresce a cada novo período de latência.
- **Generalização:** fotos reais e comandos gravados pelos pais substituem ilustrações e a voz sintetizada (pt-BR).
- **Métricas silenciosas:** tentativas até o acerto, latência, nível de apoio exibido e taxa de conclusão, enviadas ao fim (ou ao sair, via `sendBeacon`).

### Módulo 1 — Mestre das Sequências

Atividades: arrumar a mochila, montar a torre de blocos, plantar uma semente e fazer um sanduíche. A criança toca ou arrasta o cartão certo para o próximo espaço da linha do tempo.

- **Estágio 1:** só o cartão correto aparece (aprendizagem sem erro).
- **Estágios seguintes:** 2, 3… cartões simultâneos fora de ordem, até todas as etapas restantes embaralhadas.
- O estágio sobe após uma sequência sem erros e desce após 3 erros ou mais. Estágio e nível de apoio ficam salvos no perfil para a próxima sessão.
- Ao completar cada sequência, a narração recapitula: "primeiro…, depois…, por último…".

## Desenvolvimento local

```bash
cp .env.example .env   # ajuste: APP_ENV=development, SESSION_SECURE=false, MAIL_TRANSPORT=log
php -S 127.0.0.1:8080 -t public public/index.php
```

Com `MAIL_TRANSPORT=log` os e-mails vão para `storage/logs/mail.log`.

## Licença

Defina a licença open-source desejada (por exemplo, AGPL-3.0 ou MIT) adicionando um arquivo `LICENSE`.
