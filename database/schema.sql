-- =====================================================================
-- Prumo — Plataforma terapêutica ABA/AFLS
-- Estrutura relacional completa (PostgreSQL 15+ / Debian 13 = PG 17)
--
-- Este arquivo é idempotente: pode ser executado várias vezes.
-- O install.sh o executa como o papel proprietário (prumo_owner, NOLOGIN)
-- e depois concede ao papel da aplicação (prumo_app) apenas DML.
-- =====================================================================

SET client_min_messages = warning;

-- ---------------------------------------------------------------------
-- Usuários (pais/responsáveis e administradores)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name            VARCHAR(120)  NOT NULL,
    email           VARCHAR(254)  NOT NULL,
    password_hash   TEXT          NOT NULL,
    role            VARCHAR(10)   NOT NULL DEFAULT 'parent'
                    CHECK (role IN ('admin', 'parent')),
    is_active       BOOLEAN       NOT NULL DEFAULT TRUE,
    last_login_at   TIMESTAMPTZ,
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ   NOT NULL DEFAULT now(),
    CONSTRAINT users_email_lowercase CHECK (email = lower(email))
);
CREATE UNIQUE INDEX IF NOT EXISTS users_email_uq ON users (email);

-- ---------------------------------------------------------------------
-- Configurações globais da plataforma (branding) — chave/valor
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS site_settings (
    key         VARCHAR(64)  PRIMARY KEY,
    value       TEXT,
    updated_by  BIGINT       REFERENCES users (id) ON DELETE SET NULL,
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

INSERT INTO site_settings (key, value) VALUES
    ('platform_name',     'Prumo'),
    ('platform_subtitle', 'Atividades terapêuticas com calma e previsibilidade'),
    ('login_welcome',     'Que bom ter você aqui. Cada pequeno passo conta.'),
    ('logo_path',         NULL),
    ('favicon_path',      NULL),
    ('banner_path',       NULL),
    ('banner_luminance',  NULL)
ON CONFLICT (key) DO NOTHING;

-- ---------------------------------------------------------------------
-- Recuperação de senha: guarda apenas o hash SHA-256 do token
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_resets (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id       BIGINT       NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    token_hash    CHAR(64)     NOT NULL,
    expires_at    TIMESTAMPTZ  NOT NULL,
    used_at       TIMESTAMPTZ,
    requested_ip  INET,
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS password_resets_token_uq ON password_resets (token_hash);
CREATE INDEX IF NOT EXISTS password_resets_user_idx ON password_resets (user_id);

-- ---------------------------------------------------------------------
-- Tentativas (rate limiting contra força bruta)
-- identifier = HMAC-SHA256 do e-mail normalizado (nunca o e-mail em claro)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    action        VARCHAR(20)  NOT NULL DEFAULT 'login'
                  CHECK (action IN ('login', 'register', 'forgot', 'reset')),
    identifier    CHAR(64),
    ip_address    INET         NOT NULL,
    success       BOOLEAN      NOT NULL DEFAULT FALSE,
    attempted_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS login_attempts_ident_idx ON login_attempts (action, identifier, attempted_at);
CREATE INDEX IF NOT EXISTS login_attempts_ip_idx    ON login_attempts (action, ip_address, attempted_at);

-- ---------------------------------------------------------------------
-- Perfis das crianças (isolados por responsável)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS children (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    parent_id        BIGINT       NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    display_name     VARCHAR(60)  NOT NULL,
    birth_year       SMALLINT     CHECK (birth_year BETWEEN 1990 AND 2100),
    latency_seconds  SMALLINT     NOT NULL DEFAULT 5  CHECK (latency_seconds BETWEEN 3 AND 12),
    repetitions      SMALLINT     NOT NULL DEFAULT 5  CHECK (repetitions BETWEEN 5 AND 8),
    voice_enabled    BOOLEAN      NOT NULL DEFAULT TRUE,
    avatar_color     VARCHAR(7)   NOT NULL DEFAULT '#A8C5B5'
                     CHECK (avatar_color ~ '^#[0-9A-Fa-f]{6}$'),
    settings         JSONB        NOT NULL DEFAULT '{}'::jsonb,
    notes            TEXT,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS children_parent_idx ON children (parent_id);

-- ---------------------------------------------------------------------
-- Mídia personalizada (fotos reais e comandos de voz) — privada
-- Os arquivos ficam em storage/private_media/, fora da raiz pública.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS custom_media (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    owner_id      BIGINT        NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    child_id      BIGINT        NOT NULL REFERENCES children (id) ON DELETE CASCADE,
    media_type    VARCHAR(10)   NOT NULL CHECK (media_type IN ('image', 'audio')),
    target_key    VARCHAR(80)   NOT NULL,
    label         VARCHAR(120),
    stored_name   VARCHAR(100)  NOT NULL,
    mime_type     VARCHAR(60)   NOT NULL,
    size_bytes    INTEGER       NOT NULL CHECK (size_bytes > 0),
    created_at    TIMESTAMPTZ   NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS custom_media_target_uq ON custom_media (child_id, media_type, target_key);
CREATE INDEX IF NOT EXISTS custom_media_owner_idx ON custom_media (owner_id);

-- ---------------------------------------------------------------------
-- Sessões de atividade: métricas silenciosas por sessão
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS activity_sessions (
    id                   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    child_id             BIGINT        NOT NULL REFERENCES children (id) ON DELETE CASCADE,
    module               VARCHAR(40)   NOT NULL,
    activity_key         VARCHAR(80)   NOT NULL,
    started_at           TIMESTAMPTZ   NOT NULL,
    finished_at          TIMESTAMPTZ,
    planned_trials       SMALLINT      NOT NULL CHECK (planned_trials >= 0),
    completed_trials     SMALLINT      NOT NULL CHECK (completed_trials >= 0),
    total_attempts       INTEGER       NOT NULL DEFAULT 0,
    first_try_correct    SMALLINT      NOT NULL DEFAULT 0,
    avg_attempts         NUMERIC(6,2),
    avg_latency_seconds  NUMERIC(6,2),
    avg_support_level    NUMERIC(4,2),
    final_support_level  SMALLINT      CHECK (final_support_level BETWEEN 1 AND 3),
    completion_rate      NUMERIC(5,2)  NOT NULL DEFAULT 0
                         CHECK (completion_rate BETWEEN 0 AND 100),
    details              JSONB         NOT NULL DEFAULT '{}'::jsonb,
    created_at           TIMESTAMPTZ   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS activity_sessions_child_idx ON activity_sessions (child_id, started_at DESC);

-- ---------------------------------------------------------------------
-- Gatilho genérico de updated_at
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION prumo_touch_updated_at() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS users_touch ON users;
CREATE TRIGGER users_touch BEFORE UPDATE ON users
    FOR EACH ROW EXECUTE FUNCTION prumo_touch_updated_at();

DROP TRIGGER IF EXISTS children_touch ON children;
CREATE TRIGGER children_touch BEFORE UPDATE ON children
    FOR EACH ROW EXECUTE FUNCTION prumo_touch_updated_at();
