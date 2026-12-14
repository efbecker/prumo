# Prumo

Plataforma web **open-source, multiusuário e auto-hospedada** de jogos e atividades terapêuticas para crianças no espectro autista, fundamentada na **Análise do Comportamento Aplicada (ABA)** e no protocolo **AFLS** (*Assessment of Functional Living Skills*).

- **Stack:** Debian 13 · Apache2 · PHP 8.3+ orientado a objetos (sem frameworks) · PostgreSQL · HTML5/CSS3/JavaScript ES6+ (Canvas e Web Audio, sem dependências).
- **Privacidade:** cada família só enxerga os próprios perfis, fotos, áudios e relatórios. O único serviço externo é o servidor SMTP que você cadastrar para os e-mails.

> **Estado atual:** autenticação completa, painel de Branding, motor `TherapeuticEngine.js`, **Módulo 1 – Mestre das Sequências** (jogável), perfis das crianças, mídia personalizada (fotos e voz) e painel de evolução. Os módulos 2 a 5 aparecem como "em breve" no painel e devem herdar o mesmo motor.

---

## Instalação (Debian 13)

Em um servidor Debian 13 recém-criado, basta uma linha:

```bash
curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
  | sudo bash -s -- --domain prumo.exemplo.org --email voce@exemplo.org --certbot
```

Atrás de **Cloudflare** e/ou **NAT** (sem IP público direto no servidor), use `--cloudflare` (veja a seção [Cloudflare e NAT](#cloudflare-e-nat)):

```bash
curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
  | sudo bash -s -- --domain prumo.exemplo.org --cloudflare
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
sudo ./install.sh --domain prumo.exemplo.org --email voce@exemplo.org --certbot
```

**Atualizar** é rodar o mesmo comando de novo: ele baixa a versão nova e reaplica a configuração.

O script é **idempotente**: pode ser executado de novo para atualizar o código, sem perder senhas, chaves, uploads ou mídias.

| Opção | Para que serve |
|---|---|
| `--domain` | Domínio público (obrigatório). |
| `--email` | Contato do administrador (exigido por `--certbot`). |
| `--app-dir` | Destino da aplicação (padrão `/var/www/prumo`). |
| `--cloudflare` | Servidor atrás da Cloudflare/NAT: Apache só em HTTP:80, sem redirecionar para HTTPS (a Cloudflare faz o HTTPS), IP real do visitante via `CF-Connecting-IP`. |
| `--certbot` | Emite certificado Let's Encrypt (o DNS precisa apontar direto para o servidor). Sem ele, usa um certificado autoassinado. Ignorado com `--cloudflare`. |
| `--skip-packages` | Não executa `apt-get` (reexecuções rápidas). |
| `--ref` | Branch ou tag baixada no modo curl (padrão `main`). |

O que o `install.sh` faz:

1. Instala `apache2`, `libapache2-mod-php`, `php`, `php-pgsql`, `php-gd`, `php-mbstring`, `postgresql` e utilitários (sem servidor de e-mail local); confere PHP ≥ 8.3, as extensões `pdo_pgsql`, `gd`, `fileinfo`, `mbstring`, `openssl` e o suporte a Argon2id.
2. Publica o código em `/var/www/prumo` (rsync, preservando uploads e mídia privada).
3. Gera o `.env` **fora da raiz pública** com `APP_KEY` e senha do banco aleatórias (`openssl rand`), permissão `640 root:www-data`.
4. Provisiona o PostgreSQL com **menor privilégio**: `prumo_owner` (NOLOGIN, dono do schema) e `prumo_app` (login usado pelo PHP, **somente** `SELECT/INSERT/UPDATE/DELETE`, sem `CREATE`/`DROP`). Aplica `database/schema.sql`.
5. Ajusta o `php.ini` do Apache (uploads, sessões, `expose_php=Off`).
6. Permissões: código pertence ao root e é só leitura para o Apache; apenas `storage/private_media`, `storage/logs` e `public/uploads/branding` são graváveis por `www-data`.
7. Habilita `mod_rewrite`, `mod_headers`, `mod_ssl`, `mod_remoteip`, cria o VirtualHost (HTTP→HTTPS com TLS 1.2+, ou só HTTP:80 no modo `--cloudflare`), cabeçalhos de segurança, e **bloqueia execução de scripts** em `public/uploads/`.
8. Cria `/etc/cron.d/prumo` para a limpeza diária de tentativas de login e tokens expirados.

### Primeiro acesso

A **primeira conta cadastrada** em `/cadastro` vira administradora automaticamente (com trava no banco para evitar corrida entre dois cadastros simultâneos). Também é possível criar o administrador pela linha de comando:

```bash
sudo -u www-data php /var/www/prumo/bin/prumo create-admin "Seu Nome" voce@exemplo.org
sudo -u www-data php /var/www/prumo/bin/prumo promote outra.pessoa@exemplo.org
sudo -u www-data php /var/www/prumo/bin/prumo test-mail voce@exemplo.org
```

### E-mail (SMTP)

O Prumo não instala servidor de e-mail. Entre como administrador em **E-mail** (`/admin/email`) e cadastre o SMTP do seu provedor (Gmail/Google Workspace, Microsoft 365, Zoho, SendGrid, Mailgun, Amazon SES, Brevo, sua hospedagem…): host, porta, segurança (STARTTLS, SSL/TLS ou nenhuma), timeout, usuário, senha, remetente e se o certificado TLS deve ser validado. O botão **Enviar e-mail de teste** usa os valores do formulário mesmo sem salvar e, se falhar, mostra a conversa SMTP completa (sem a senha). A senha fica cifrada no banco (AES-256-GCM com chave derivada do `APP_KEY` do `.env`). Enquanto nenhum SMTP estiver cadastrado, nenhum e-mail é enviado (cadastro e login funcionam normalmente; só a recuperação de senha por e-mail fica indisponível).

SPF/DKIM/DMARC são configurados no painel do provedor SMTP, para o domínio do remetente.

### Cloudflare e NAT

Para um servidor em rede interna (ex.: `192.168.1.235`) publicado pela Cloudflare:

1. **Roteador/NAT:** encaminhe a porta pública escolhida (ex.: `8013`) para `IP_DO_SERVIDOR:80`.
2. **Cloudflare DNS:** registro `A` do domínio apontando para o IP público, **com proxy ativado (nuvem laranja)**.
3. **Cloudflare Rules > Origin Rules** (se a porta pública não for 80): reescreva a porta de destino para a porta encaminhada (ex.: `8013`).
4. **Cloudflare SSL/TLS:** modo **Flexible** (a Cloudflare fala HTTPS com o visitante e HTTP com o servidor) e ative **Always Use HTTPS** em *Edge Certificates*.
5. Instale com `--cloudflare`. O Apache atende só HTTP:80 e **não** redireciona para HTTPS (evita loop). Os cabeçalhos `CF-Connecting-IP`, `X-Forwarded-Proto` e `CF-Visitor` só são aceitos quando a conexão vem das faixas de IP oficiais da Cloudflare, então o limite de tentativas de login enxerga o IP real do visitante.

### Atualizar o servidor

```bash
cd /
curl -fsSL "https://raw.githubusercontent.com/efbecker/prumo/main/install.sh?v=$(date +%s)" \
  | sudo bash -s -- --domain prumo.exemplo.org --cloudflare --skip-packages
```

O `?v=` evita que um cache devolva o script antigo. Senhas, chaves, uploads, mídias e configurações salvas no banco são preservados.

---

## Arquitetura de diretórios

```
prumo/
├── install.sh                  # provisionamento idempotente (Debian 13)
├── .env.example                # modelo; o .env real é gerado fora do Git
├── bin/prumo                   # CLI: create-admin, promote, demote, maintenance, test-mail
├── config/apache/             # VirtualHost: prumo.conf.template (HTTPS) e prumo-cloudflare.conf.template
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
│   ├── Mail/                   # Mailer (MIME), SmtpClient (STARTTLS/SSL/AUTH)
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

## Relógio de espera (`/temporizador`)

Temporizador visual para transições e esperas do dia a dia, acessível pelo painel e pelo menu.

- **Cara de relógio de verdade** (`ClockFace.js`): moldura colorida (lilás, laranja, azul, rosa ou branco; redonda ou quadrada), mostrador com números e marcações de minuto, botão central grande que pode ser um amiguinho (pato, gato ou panda). A escala do mostrador se ajusta ao tempo (5, 10, 20, 30, 60 ou 120 min).
- **Disco regressivo** (estilo Time Timer): o setor encolhe no sentido anti-horário até sumir. Arco-íris ou semáforo suave (verde, amarelo nos últimos 25%, vermelho no fim).
- **Animações suaves:** o disco “ganha corda” no início, o amiguinho pisca devagar e comemora com estrelinhas no fim. Tudo desligado com `prefers-reduced-motion`.
- **Sem contagem digital para a criança** por padrão; o adulto espia o tempo restante no botão "Ver tempo" (ou liga "Mostrar os minutos").
- **Alerta final configurável:** som suave (três notas baixas) ou só visual, com vibração opcional. Sem tique-taque e sem piscar.
- **O que vem depois** (opcional): "Depois: Passear" durante a espera, "Agora: Passear" no fim.
- Pausar, +1 minuto, tela cheia, tela sempre acesa (Wake Lock) e "Segure para encerrar". Preferências ficam no aparelho (localStorage).
- **Ampulheta animada** (`Hourglass.js`) como alternativa ao disco, ótima para esperas de 1 a 5 minutos: vira devagar no início e a areia desce em fio contínuo.

### Relógio nas atividades (`/criancas/{id}/relogio`)

- Por criança, o adulto define quantos minutos cada atividade dura (relógio ou ampulheta) e o que vem depois: outra atividade do Prumo ou um texto livre ("Lanche"). Fica em `children.settings.timers`.
- O relógio aparece pequeno na barra do alto assim que a atividade começa (`ActivityTimer.js`, ligado em `games/common.js`). Se a atividade termina antes, ele some.
- Quando o tempo acaba, uma tela calma mostra "Acabou o tempo!" e a figura do que vem depois, com o botão "Ir para: …", que abre a próxima atividade direto (`?atividade=<chave>`).

## Desenvolvimento local

```bash
cp .env.example .env   # ajuste: APP_ENV=development, SESSION_SECURE=false, MAIL_TRANSPORT=log
php -S 127.0.0.1:8080 -t public public/index.php
```

Com `MAIL_TRANSPORT=log` os e-mails vão para `storage/logs/mail.log`.

## Licença

Defina a licença open-source desejada (por exemplo, AGPL-3.0 ou MIT) adicionando um arquivo `LICENSE`.
