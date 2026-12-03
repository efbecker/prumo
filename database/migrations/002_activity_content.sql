-- =====================================================================
-- 002 — Atividades criadas pelas famílias + mídia da família
-- Idempotente: o install.sh aplica todas as migrações a cada execução.
-- =====================================================================
SET client_min_messages = warning;

-- Conteúdo criado por cada responsável (sequências, rotinas, perguntas,
-- pausas e jogos da memória). Fica disponível para todas as crianças
-- da mesma família, e só para ela.
CREATE TABLE IF NOT EXISTS activity_content (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    owner_id     BIGINT        NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    module       VARCHAR(40)   NOT NULL
                 CHECK (module IN ('sequences', 'routines', 'detective', 'calm', 'turns')),
    title        VARCHAR(80)   NOT NULL,
    description  VARCHAR(160),
    data         JSONB         NOT NULL DEFAULT '{}'::jsonb,
    created_at   TIMESTAMPTZ   NOT NULL DEFAULT now(),
    updated_at   TIMESTAMPTZ   NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS activity_content_owner_idx ON activity_content (owner_id, module);

DROP TRIGGER IF EXISTS activity_content_touch ON activity_content;
CREATE TRIGGER activity_content_touch BEFORE UPDATE ON activity_content
    FOR EACH ROW EXECUTE FUNCTION prumo_touch_updated_at();

-- Fotos e voz das atividades criadas pela família não pertencem a uma
-- criança só: child_id fica NULL e a posse é garantida por owner_id.
ALTER TABLE custom_media ALTER COLUMN child_id DROP NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS custom_media_family_uq
    ON custom_media (owner_id, media_type, target_key) WHERE child_id IS NULL;
