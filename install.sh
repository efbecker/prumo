#!/usr/bin/env bash
# =============================================================================
# Prumo — instalador idempotente para Debian 13 (Trixie)
#
# Instala e configura: Apache2 (mod_rewrite, mod_headers, mod_ssl, mod_remoteip)
# + PHP 8.3+, PostgreSQL (papéis com menor privilégio), .env com segredos
# gerados, permissões de diretórios, VirtualHost e tarefa de manutenção diária.
# O envio de e-mail é feito pelo SMTP cadastrado no painel (Admin > E-mail).
#
# Pode ser executado várias vezes: não recria o que já existe e preserva
# senhas, chaves, uploads e mídias privadas.
#
# Uso (uma linha, sem clonar nada):
#   curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
#     | sudo bash -s -- --domain prumo.exemplo.org --email voce@exemplo.org
#
# Atrás de Cloudflare / NAT (HTTPS termina na Cloudflare, origem só em HTTP:80):
#   curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
#     | sudo bash -s -- --domain prumo.exemplo.org --cloudflare
#
# Uso a partir de um clone do repositório:
#   sudo ./install.sh --domain prumo.exemplo.org --email voce@exemplo.org
#
# Quando executado via curl, o script baixa o código (tarball do GitHub) para
# /usr/local/src/prumo e continua a instalação a partir dessa cópia.
#
# Opções:
#   --domain NOME            domínio público (obrigatório)
#   --email ENDEREÇO         contato do administrador (Let's Encrypt)
#   --app-dir CAMINHO        destino da aplicação (padrão: /var/www/prumo)
#   --cloudflare             servidor atrás de Cloudflare/NAT: VirtualHost só em
#                            HTTP:80, sem redirecionar para HTTPS, IP real do
#                            visitante via CF-Connecting-IP (alias: --behind-proxy)
#   --certbot                emite certificado Let's Encrypt (requer DNS apontado;
#                            ignorado com --cloudflare)
#   --skip-packages          não executa apt-get (útil em reexecuções rápidas)
#   --ref NOME               branch ou tag a baixar no modo curl (padrão: main)
#
# Variáveis opcionais: PRUMO_REPO (padrão efbecker/prumo), PRUMO_REF,
# PRUMO_SRC_DIR (padrão /usr/local/src/prumo) e PRUMO_<OPÇÃO> para cada opção.
# =============================================================================

# Todo o script fica dentro de main(): o bash só começa a executar depois de
# ler o arquivo inteiro, então um download interrompido no "curl | bash" não
# roda pela metade.
main() {
set -Eeuo pipefail
umask 027

# ------------------------------------------------------------------ utilidades
log()  { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[aviso]\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31m[erro]\033[0m %s\n' "$*" >&2; exit 1; }
trap 'die "falha na linha $LINENO: $BASH_COMMAND"' ERR

ORIG_ARGS=("$@")
SRC_DIR=""
SELF="${BASH_SOURCE[0]:-}"
if [[ -n "$SELF" && -f "$SELF" ]]; then
  SRC_DIR="$(cd "$(dirname "$SELF")" && pwd)"
fi
REPO="${PRUMO_REPO:-efbecker/prumo}"
REF="${PRUMO_REF:-main}"
BOOTSTRAP_DIR="${PRUMO_SRC_DIR:-/usr/local/src/prumo}"
# Só é um checkout válido se tiver a estrutura do Prumo; caso contrário
# (ex.: "curl | bash" executado dentro de /home/usuario) baixa o código.
if [[ -n "$SRC_DIR" && ! ( -f "$SRC_DIR/database/schema.sql" && -f "$SRC_DIR/src/bootstrap.php" ) ]]; then
  SRC_DIR=""
fi
# Diretório neutro: evita avisos do psql/runuser ao rodar a partir de um $HOME.
cd /

DOMAIN="${PRUMO_DOMAIN:-}"
ADMIN_EMAIL="${PRUMO_EMAIL:-}"
APP_DIR="${PRUMO_APP_DIR:-/var/www/prumo}"
BEHIND_PROXY="${PRUMO_CLOUDFLARE:-0}"
WITH_CERTBOT=0
SKIP_PACKAGES=0

DB_NAME="prumo"
DB_OWNER="prumo_owner"   # dono do schema (NOLOGIN)
DB_APP="prumo_app"       # usado pela aplicação: apenas DML
WEB_USER="www-data"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain)          DOMAIN="${2:?}"; shift 2 ;;
    --email)           ADMIN_EMAIL="${2:?}"; shift 2 ;;
    --app-dir)         APP_DIR="${2:?}"; shift 2 ;;
    --cloudflare|--behind-proxy) BEHIND_PROXY=1; shift ;;
    # Opções antigas do Postfix: aceitas e ignoradas (e-mail agora é só via SMTP do painel).
    --mail-from|--relayhost|--relay-user|--relay-password)
                       warn "$1 foi removida: configure o SMTP em Admin > E-mail"; shift 2 ;;
    --dkim)            warn "--dkim foi removida: o DKIM fica a cargo do provedor SMTP"; shift ;;
    --certbot)         WITH_CERTBOT=1; shift ;;
    --skip-packages)   SKIP_PACKAGES=1; shift ;;
    --ref)             REF="${2:?}"; shift 2 ;;
    -h|--help)         usage; exit 0 ;;
    *)                 die "opção desconhecida: $1 (use --help)" ;;
  esac
done

[[ $EUID -eq 0 ]] || die "execute como root (sudo ./install.sh ... ou ... | sudo bash -s -- ...)"

# No "curl | bash" a entrada padrão é o próprio script: pergunta pelo terminal.
if [[ -z "$DOMAIN" ]] && { : </dev/tty; } 2>/dev/null; then
  read -r -p "Domínio público da plataforma (ex.: prumo.exemplo.org): " DOMAIN </dev/tty || true
  [[ -n "$ADMIN_EMAIL" ]] || read -r -p "E-mail do administrador (opcional): " ADMIN_EMAIL </dev/tty || true
fi
[[ -n "$DOMAIN" ]] || die "informe --domain"
[[ "$DOMAIN" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]] || die "domínio inválido: $DOMAIN"
[[ "$APP_DIR" =~ ^/[A-Za-z0-9._/-]+$ ]] || die "--app-dir inválido"
if (( BEHIND_PROXY && WITH_CERTBOT )); then
  warn "--certbot ignorado com --cloudflare: o HTTPS é feito pela Cloudflare"
  WITH_CERTBOT=0
fi
if (( WITH_CERTBOT )) && [[ -z "$ADMIN_EMAIL" ]]; then
  die "--certbot exige --email"
fi

if [[ -r /etc/os-release ]]; then
  # shellcheck disable=SC1091
  . /etc/os-release
  [[ "${ID:-}" == "debian" && "${VERSION_CODENAME:-}" == "trixie" ]] \
    || warn "este script foi feito para Debian 13 (trixie); detectado: ${PRETTY_NAME:-desconhecido}"
fi

export DEBIAN_FRONTEND=noninteractive

# ------------------------------------------------ relógio (NTP) antes do apt
# Relógio atrasado faz o apt recusar assinaturas ("Not live until ...") e o
# tar reclamar de arquivos "no futuro". Ativa NTP e, se preciso, acerta pela
# hora HTTP de um servidor confiável.
clock_offset() {
  # Diferença (s) entre a hora local e o cabeçalho Date de deb.debian.org.
  command -v curl >/dev/null 2>&1 || return 1
  local hdr="" remote url
  for url in https://deb.debian.org/ https://www.cloudflare.com/ https://raw.githubusercontent.com/; do
    hdr="$(curl -sSI --max-time 8 "$url" 2>/dev/null | tr -d '\r' | sed -n 's/^[Dd]ate: //p' | head -n1)"
    [[ -n "$hdr" ]] && break
  done
  [[ -n "$hdr" ]] || return 1
  remote="$(date -d "$hdr" +%s 2>/dev/null)" || return 1
  echo $(( remote - $(date +%s) ))
}
sync_clock() {
  [[ -n "${PRUMO_BOOTSTRAPPED:-}" ]] && return 0   # já feito na primeira etapa
  if command -v timedatectl >/dev/null 2>&1 && [[ -d /run/systemd/system ]]; then
    if ! systemctl list-unit-files systemd-timesyncd.service >/dev/null 2>&1 \
       || ! systemctl cat systemd-timesyncd.service >/dev/null 2>&1; then
      # O índice principal costuma estar válido mesmo com o relógio atrasado.
      apt-get install -y -qq --no-install-recommends systemd-timesyncd >/dev/null 2>&1 \
        || { apt-get update -qq >/dev/null 2>&1 || true
             apt-get install -y -qq --no-install-recommends systemd-timesyncd >/dev/null 2>&1 || true; }
    fi
    systemctl enable --now systemd-timesyncd >/dev/null 2>&1 || true
    timedatectl set-ntp true >/dev/null 2>&1 || true
    local i
    for i in $(seq 1 15); do
      [[ "$(timedatectl show -p NTPSynchronized --value 2>/dev/null)" == "yes" ]] && break
      sleep 1
    done
  fi
  local off
  off="$(clock_offset)" || { warn "não foi possível conferir o relógio; se o apt reclamar de assinatura \"Not live until\", acerte a hora do servidor"; return 0; }
  if (( off > 60 || off < -60 )); then
    warn "relógio do servidor está ${off}s fora da hora certa; ajustando pela hora HTTPS de referência"
    if date -s "@$(( $(date +%s) + off ))" >/dev/null 2>&1; then
      hwclock --systohc >/dev/null 2>&1 || true
      log "Relógio ajustado: $(date '+%d/%m/%Y %H:%M:%S %Z')"
    else
      warn "sem permissão para ajustar o relógio (container?). Corrija a hora no host/hypervisor e rode de novo."
    fi
  fi
}
sync_clock

# ------------------------------------------- 0. modo curl: baixa o código
if [[ -z "$SRC_DIR" ]]; then
  [[ -z "${PRUMO_BOOTSTRAPPED:-}" ]] || die "código-fonte incompleto em $SRC_DIR"
  [[ "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] || die "PRUMO_REPO inválido: $REPO"
  [[ "$REF" =~ ^[A-Za-z0-9._/-]+$ ]] || die "--ref inválido: $REF"
  [[ "$BOOTSTRAP_DIR" =~ ^/[A-Za-z0-9._/-]+$ && "$BOOTSTRAP_DIR" != "/" ]] || die "PRUMO_SRC_DIR inválido"
  if ! command -v curl >/dev/null || ! command -v tar >/dev/null; then
    apt-get update -qq && apt-get install -y -qq --no-install-recommends curl ca-certificates tar
  fi
  log "Baixando $REPO@$REF para $BOOTSTRAP_DIR"
  STAGE="$(mktemp -d)"
  curl -fsSL --proto '=https' --tlsv1.2 --retry 3 \
    "https://codeload.github.com/$REPO/tar.gz/$REF" | tar -xz --no-same-owner -m -C "$STAGE" --strip-components=1
  [[ -f "$STAGE/install.sh" && -f "$STAGE/database/schema.sql" ]] \
    || die "o pacote baixado não parece ser o Prumo"
  [[ "$(realpath -m "$BOOTSTRAP_DIR")" != "$(realpath -m "$APP_DIR")" ]] \
    || die "PRUMO_SRC_DIR não pode ser o mesmo diretório da aplicação"
  if [[ -e "$BOOTSTRAP_DIR" ]]; then
    # Só substitui uma cópia anterior do Prumo, nunca um diretório qualquer.
    [[ -f "$BOOTSTRAP_DIR/install.sh" && -f "$BOOTSTRAP_DIR/database/schema.sql" ]] \
      || die "$BOOTSTRAP_DIR já existe e não é uma cópia do Prumo; defina outro PRUMO_SRC_DIR"
    rm -rf "$BOOTSTRAP_DIR"
  fi
  mkdir -p "$(dirname "$BOOTSTRAP_DIR")"
  mv "$STAGE" "$BOOTSTRAP_DIR"
  chmod 0750 "$BOOTSTRAP_DIR"
  # Continua com o instalador da versão baixada (mesmas opções).
  exec env PRUMO_BOOTSTRAPPED=1 PRUMO_DOMAIN="$DOMAIN" PRUMO_EMAIL="$ADMIN_EMAIL" \
    bash "$BOOTSTRAP_DIR/install.sh" "${ORIG_ARGS[@]}"
fi

# --------------------------------------------------------------- 1. pacotes
install_packages() {
  log "Instalando pacotes"
  local pkgs=(
    apache2 libapache2-mod-php
    php php-cli php-common php-pgsql php-gd php-mbstring
    postgresql postgresql-client
    ssl-cert ca-certificates openssl rsync cron curl
  )
  (( WITH_CERTBOT )) && pkgs+=(certbot python3-certbot-apache)

  apt-get update -qq
  apt-get install -y -qq --no-install-recommends "${pkgs[@]}"
}
if (( SKIP_PACKAGES )); then
  # --skip-packages só vale se tudo já estiver instalado; senão instala mesmo assim.
  missing=()
  for bin in php psql apache2ctl rsync openssl; do
    command -v "$bin" >/dev/null 2>&1 || missing+=("$bin")
  done
  (( WITH_CERTBOT )) && ! command -v certbot >/dev/null 2>&1 && missing+=(certbot)
  if (( ${#missing[@]} )); then
    warn "--skip-packages ignorado: faltam ${missing[*]}; instalando pacotes"
    install_packages
  fi
else
  install_packages
fi

PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' \
  || die "PHP 8.3+ é necessário (encontrado $PHP_VERSION)"
# Garante cada extensão: instala o pacote da versão exata do PHP, recria o
# .ini se ele tiver sido apagado (--force-confmiss) e habilita no CLI e no Apache.
php_has_ext() { php -m 2>/dev/null | grep -qix "$1"; }
ensure_php_ext() {
  local ext="$1" mod="$2" pkg="$3"
  php_has_ext "$ext" && return 0
  warn "extensão PHP $ext ausente; instalando/reativando $pkg"
  if [[ -n "$pkg" ]]; then
    apt-get update -qq || true
    apt-get install -y -qq --no-install-recommends "$pkg" || true
    php_has_ext "$ext" && { phpenmod -v "$PHP_VERSION" "$mod" 2>/dev/null || true; return 0; }
    apt-get install -y -qq --reinstall -o Dpkg::Options::=--force-confmiss "$pkg" || true
  fi
  # .ini apagado ou módulo marcado como "desativado pelo admin": restaura e reativa.
  local ini="/etc/php/$PHP_VERSION/mods-available/$mod.ini" src
  if [[ ! -f "$ini" ]]; then
    src="$(ls /usr/share/php"$PHP_VERSION"-*/"$mod"/"$mod".ini /usr/share/php"$PHP_VERSION"-common/common/"$mod".ini 2>/dev/null | head -n1 || true)"
    [[ -n "$src" ]] && install -m 644 "$src" "$ini"
  fi
  rm -f /var/lib/php/modules/"$PHP_VERSION"/*/disabled_by_admin/"$mod"
  phpenmod -v "$PHP_VERSION" -s ALL "$mod" 2>/dev/null || true
  php_has_ext "$ext" || die "extensão PHP ausente: $ext (tente: apt install --reinstall $pkg)"
}
ensure_php_ext pdo_pgsql pdo_pgsql "php$PHP_VERSION-pgsql"
ensure_php_ext gd        gd        "php$PHP_VERSION-gd"
ensure_php_ext mbstring  mbstring  "php$PHP_VERSION-mbstring"
ensure_php_ext fileinfo  fileinfo  "php$PHP_VERSION-common"
ensure_php_ext openssl   openssl   "php$PHP_VERSION-common"
php -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);' || die "PHP sem suporte a Argon2id"
log "PHP $PHP_VERSION com pdo_pgsql, gd, fileinfo, mbstring, openssl e Argon2id"

# --------------------------------------------------- 2. código da aplicação
log "Publicando a aplicação em $APP_DIR"
mkdir -p "$APP_DIR"
[[ -f "$SRC_DIR/src/bootstrap.php" && -f "$SRC_DIR/public/index.php" ]] \
  || die "origem $SRC_DIR não contém o código do Prumo"
if [[ "$(realpath "$SRC_DIR")" != "$(realpath "$APP_DIR")" ]]; then
  rsync -a --delete \
    --exclude '.git/' --exclude '.env' \
    --exclude 'storage/private_media/*' --exclude 'storage/logs/*' \
    --exclude 'public/uploads/branding/*' \
    "$SRC_DIR"/ "$APP_DIR"/
  # O .htaccess de defesa do diretório de uploads deve sempre existir.
  install -m 0644 "$SRC_DIR/public/uploads/branding/.htaccess" "$APP_DIR/public/uploads/branding/.htaccess"
fi
mkdir -p "$APP_DIR/storage/private_media" "$APP_DIR/storage/logs" "$APP_DIR/public/uploads/branding"

# --------------------------------------------------------------- 3. .env
ENV_FILE="$APP_DIR/.env"

env_get() { grep -E "^$1=" "$ENV_FILE" 2>/dev/null | tail -n1 | cut -d= -f2- || true; }
env_default() {  # adiciona a chave só se ainda não existir (preserva valores)
  grep -qE "^$1=" "$ENV_FILE" 2>/dev/null || printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"
}

if [[ ! -f "$ENV_FILE" ]]; then
  log "Gerando $ENV_FILE com segredos aleatórios"
  printf '# Gerado por install.sh em %s — NÃO versionar.\n' "$(date -Iseconds)" > "$ENV_FILE"
else
  log "Mantendo segredos existentes em $ENV_FILE"
fi
env_default APP_ENV production
env_default APP_URL "https://$DOMAIN"
env_default APP_KEY "$(openssl rand -hex 32)"
env_default APP_TIMEZONE America/Sao_Paulo
env_default DB_HOST 127.0.0.1
env_default DB_PORT 5432
env_default DB_NAME "$DB_NAME"
env_default DB_USER "$DB_APP"
env_default DB_PASSWORD "$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 40)"
env_default MAIL_TRANSPORT smtp
env_default MAIL_FROM "no-reply@$DOMAIN"
env_default MAIL_FROM_NAME Prumo
# Instalações antigas usavam o Postfix local: passa a usar o SMTP do painel.
sed -i -E 's/^MAIL_TRANSPORT=sendmail$/MAIL_TRANSPORT=smtp/; /^SENDMAIL_PATH=/d' "$ENV_FILE"
env_default SESSION_SECURE true
DB_PASSWORD="$(env_get DB_PASSWORD)"
[[ -n "$DB_PASSWORD" ]] || die "DB_PASSWORD vazio em $ENV_FILE"

# --------------------------------------------------------- 4. PostgreSQL
log "Provisionando PostgreSQL (papéis $DB_OWNER/$DB_APP e banco $DB_NAME)"
systemctl enable --now postgresql >/dev/null 2>&1 || true
for _ in $(seq 1 30); do
  runuser -u postgres -- psql -Atqc 'SELECT 1' >/dev/null 2>&1 && break
  sleep 1
done

psql_admin() { runuser -u postgres -- psql -X -v ON_ERROR_STOP=1 -q "$@"; }

psql_admin -v app_pw="$DB_PASSWORD" <<SQL
SELECT format('CREATE ROLE %I NOLOGIN', '$DB_OWNER')
 WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '$DB_OWNER') \gexec
SELECT format('CREATE ROLE %I LOGIN', '$DB_APP')
 WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '$DB_APP') \gexec
ALTER ROLE $DB_OWNER NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE;
ALTER ROLE $DB_APP LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS
  CONNECTION LIMIT 60 PASSWORD :'app_pw';
SELECT format('CREATE DATABASE %I OWNER %I ENCODING %L TEMPLATE template0', '$DB_NAME', '$DB_OWNER', 'UTF8')
 WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = '$DB_NAME') \gexec
REVOKE ALL ON DATABASE $DB_NAME FROM PUBLIC;
GRANT CONNECT ON DATABASE $DB_NAME TO $DB_APP;
SQL

psql_admin -d "$DB_NAME" <<SQL
ALTER SCHEMA public OWNER TO $DB_OWNER;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO $DB_APP;
SQL

log "Aplicando database/schema.sql"
{ echo "SET ROLE $DB_OWNER;"; cat "$APP_DIR/database/schema.sql"; } | psql_admin -d "$DB_NAME"
for migration in "$APP_DIR"/database/migrations/*.sql; do
  [[ -f "$migration" ]] || continue
  log "Aplicando migração $(basename "$migration")"
  { echo "SET ROLE $DB_OWNER;"; cat "$migration"; } | psql_admin -d "$DB_NAME"
done

psql_admin -d "$DB_NAME" <<SQL
-- A aplicação só lê e escreve dados: não cria, altera nem apaga tabelas.
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO $DB_APP;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO $DB_APP;
ALTER DEFAULT PRIVILEGES FOR ROLE $DB_OWNER IN SCHEMA public
  GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO $DB_APP;
ALTER DEFAULT PRIVILEGES FOR ROLE $DB_OWNER IN SCHEMA public
  GRANT USAGE, SELECT ON SEQUENCES TO $DB_APP;
SQL

PGPASSWORD="$DB_PASSWORD" psql -X -h 127.0.0.1 -U "$DB_APP" -d "$DB_NAME" -Atqc 'SELECT count(*) FROM site_settings' >/dev/null \
  || die "a aplicação não conseguiu conectar ao PostgreSQL com o usuário $DB_APP (verifique pg_hba.conf)"

# ----------------------------------------------------------------- 5. PHP
log "Ajustando php.ini (Apache)"
PHP_INI_DIR="/etc/php/$PHP_VERSION/apache2/conf.d"
mkdir -p "$PHP_INI_DIR"
cat > "$PHP_INI_DIR/99-prumo.ini" <<'INI'
; Prumo — gerado por install.sh
expose_php = Off
display_errors = Off
log_errors = On
upload_max_filesize = 8M
post_max_size = 10M
max_file_uploads = 5
memory_limit = 256M
session.use_strict_mode = 1
session.use_only_cookies = 1
session.cookie_httponly = 1
session.cookie_secure = 1
session.cookie_samesite = Strict
INI

# ----------------------------------------------------------- 6. permissões
log "Ajustando dono e permissões"
# Código: root é dono, o Apache só lê (www-data via grupo).
chown -R root:"$WEB_USER" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 0750 {} +
find "$APP_DIR" -type f -exec chmod 0640 {} +
chmod 0750 "$APP_DIR/bin/prumo" "$APP_DIR/install.sh"
# .env: legível apenas pelo root e pelo grupo do Apache.
chown root:"$WEB_USER" "$ENV_FILE"
chmod 0640 "$ENV_FILE"
# Únicos diretórios graváveis pelo Apache.
for d in storage/private_media storage/logs public/uploads/branding; do
  chown -R "$WEB_USER":"$WEB_USER" "$APP_DIR/$d"
  chmod 0750 "$APP_DIR/$d"
done
chown root:"$WEB_USER" "$APP_DIR/public/uploads/branding/.htaccess"
chmod 0640 "$APP_DIR/public/uploads/branding/.htaccess"

# --------------------------------------------------------------- 7. Apache
log "Configurando Apache2"
a2enmod -q rewrite headers ssl remoteip >/dev/null
a2enmod -q "php$PHP_VERSION" >/dev/null 2>&1 || true
a2dismod -q -f autoindex status >/dev/null 2>&1 || true

if (( BEHIND_PROXY )); then
  log "Modo Cloudflare/NAT: origem em HTTP:80, HTTPS na Cloudflare"
  # Faixas de IP da Cloudflare (atualizadas na hora; lista embutida como reserva).
  CF_V4="$(curl -fsS --max-time 10 https://www.cloudflare.com/ips-v4 2>/dev/null || true)"
  CF_V6="$(curl -fsS --max-time 10 https://www.cloudflare.com/ips-v6 2>/dev/null || true)"
  if ! grep -qE '^[0-9.]+/[0-9]+$' <<<"$CF_V4"; then
    CF_V4="173.245.48.0/20 103.21.244.0/22 103.22.200.0/22 103.31.4.0/22 141.101.64.0/18 108.162.192.0/18 190.93.240.0/20 188.114.96.0/20 197.234.240.0/22 198.41.128.0/17 162.158.0.0/15 104.16.0.0/13 104.24.0.0/14 172.64.0.0/13 131.0.72.0/22"
  fi
  if ! grep -qE '^[0-9a-f:]+/[0-9]+$' <<<"$CF_V6"; then
    CF_V6="2400:cb00::/32 2606:4700::/32 2803:f800::/32 2405:b500::/32 2405:8100::/32 2a06:98c0::/29 2c0f:f248::/32"
  fi
  CF_RANGES="$(echo $CF_V4 $CF_V6 | tr -s ' \n' ' ')"
  # Só aceita os cabeçalhos de protocolo quando a conexão vem da Cloudflare.
  CF_EXPR=""
  for r in $CF_RANGES; do
    [[ "$r" =~ ^[0-9A-Fa-f:.]+/[0-9]+$ ]] || continue
    CF_EXPR+="${CF_EXPR:+ || }%{CONN_REMOTE_ADDR} -ipmatch '$r'"
  done
  sed -e "s#{{DOMAIN}}#$DOMAIN#g" \
      -e "s#{{APP_DIR}}#$APP_DIR#g" \
      -e "s#{{CF_RANGES}}#$CF_RANGES#g" \
      -e "s#{{CF_EXPR}}#$CF_EXPR#g" \
      "$APP_DIR/config/apache/prumo-cloudflare.conf.template" > /etc/apache2/sites-available/prumo.conf
else
  SSL_CERT="/etc/ssl/certs/ssl-cert-snakeoil.pem"
  SSL_KEY="/etc/ssl/private/ssl-cert-snakeoil.key"
  if [[ -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    SSL_CERT="/etc/letsencrypt/live/$DOMAIN/fullchain.pem"
    SSL_KEY="/etc/letsencrypt/live/$DOMAIN/privkey.pem"
  fi
  [[ -f "$SSL_CERT" ]] || make-ssl-cert generate-default-snakeoil --force-overwrite

  sed -e "s#{{DOMAIN}}#$DOMAIN#g" \
      -e "s#{{APP_DIR}}#$APP_DIR#g" \
      -e "s#{{SSL_CERT}}#$SSL_CERT#g" \
      -e "s#{{SSL_KEY}}#$SSL_KEY#g" \
      "$APP_DIR/config/apache/prumo.conf.template" > /etc/apache2/sites-available/prumo.conf
fi

cat > /etc/apache2/conf-available/prumo-hardening.conf <<'CONF'
# Prumo — gerado por install.sh
ServerTokens Prod
ServerSignature Off
TraceEnable Off
CONF
a2enconf -q prumo-hardening >/dev/null
a2dissite -q 000-default >/dev/null 2>&1 || true
a2ensite -q prumo >/dev/null
apache2ctl configtest
systemctl enable apache2 >/dev/null 2>&1 || true
systemctl reload apache2 2>/dev/null || systemctl restart apache2

# ---------------------------------------------------------- 8. certificado
if (( WITH_CERTBOT )); then
  log "Emitindo certificado Let's Encrypt para $DOMAIN"
  if (umask 022; certbot certonly --webroot -w "$APP_DIR/public" -d "$DOMAIN" \
       --non-interactive --agree-tos -m "$ADMIN_EMAIL" --keep-until-expiring); then
    sed -i -e "s#SSLCertificateFile .*#SSLCertificateFile    /etc/letsencrypt/live/$DOMAIN/fullchain.pem#" \
           -e "s#SSLCertificateKeyFile .*#SSLCertificateKeyFile /etc/letsencrypt/live/$DOMAIN/privkey.pem#" \
           /etc/apache2/sites-available/prumo.conf
    apache2ctl configtest && systemctl reload apache2
    mkdir -p /etc/letsencrypt/renewal-hooks/deploy
    printf '#!/bin/sh\nsystemctl reload apache2\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-apache.sh
    chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/reload-apache.sh
  else
    warn "certbot falhou (o DNS já aponta para este servidor?). Mantido o certificado autoassinado."
  fi
fi

# ------------------------------------------------------ 9. manutenção (cron)
cat > /etc/cron.d/prumo <<CRON
# Prumo — limpeza diária de tentativas de login e tokens expirados
SHELL=/bin/sh
17 3 * * * $WEB_USER /usr/bin/php $APP_DIR/bin/prumo maintenance >/dev/null 2>&1
CRON
chmod 0644 /etc/cron.d/prumo

# ------------------------------------------------------------------ resumo
cat <<INFO

============================================================================
 Prumo instalado com sucesso.
============================================================================
 Endereço:        https://$DOMAIN
 Aplicação:       $APP_DIR   (segredos em $ENV_FILE, fora da raiz pública)
 Banco:           $DB_NAME   (dono: $DB_OWNER NOLOGIN · aplicação: $DB_APP só DML)

 PRIMEIRO ACESSO
   A primeira conta cadastrada em /cadastro vira administradora.
   Ou crie o administrador pela linha de comando:
     sudo -u $WEB_USER php $APP_DIR/bin/prumo create-admin "Seu Nome" voce@exemplo.org

 E-MAIL
   Entre como administrador e configure o SMTP em Admin > E-mail
   (https://$DOMAIN/admin/email). Sem isso, boas-vindas e recuperação de
   senha não são enviadas. Depois, teste também pela linha de comando:
     sudo -u $WEB_USER php $APP_DIR/bin/prumo test-mail voce@exemplo.org
INFO
if (( BEHIND_PROXY )); then
cat <<INFO

 CLOUDFLARE / NAT
   - Esta máquina atende só HTTP na porta 80. Encaminhe a porta pública
     (ex.: 8013) do roteador para $(hostname -I 2>/dev/null | awk '{print $1}'):80.
   - Registro DNS de $DOMAIN: proxied (nuvem laranja).
   - SSL/TLS da Cloudflare: "Flexible" (a origem não tem HTTPS) e ative
     "Always Use HTTPS" para redirecionar http -> https na borda.
   - O IP real do visitante vem do cabeçalho CF-Connecting-IP (mod_remoteip),
     só aceito quando a conexão chega pelas faixas de IP da Cloudflare.
INFO
fi
echo "============================================================================"
}

usage() {
  cat <<'USAGE'
Prumo — instalador para Debian 13

  curl -fsSL https://raw.githubusercontent.com/efbecker/prumo/main/install.sh \
    | sudo bash -s -- --domain prumo.exemplo.org [opções]

Opções:
  --domain NOME            domínio público (obrigatório; perguntado se faltar)
  --email ENDEREÇO         contato do administrador (Let's Encrypt)
  --app-dir CAMINHO        destino da aplicação (padrão: /var/www/prumo)
  --cloudflare             atrás de Cloudflare/NAT: só HTTP:80, sem redirecionar,
                           IP real via CF-Connecting-IP (alias: --behind-proxy)
  --certbot                emite certificado Let's Encrypt (sem --cloudflare)
  --skip-packages          não executa apt-get (instala se faltar algo)
  --ref NOME               branch ou tag a baixar no modo curl (padrão: main)

E-mail: configure o SMTP em Admin > E-mail depois de instalar.
USAGE
}

main "$@"
