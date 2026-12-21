-- ============================================================
-- Migration: Catálogo Online de Modelos por Produto (WhatsApp)
-- Compatível com PostgreSQL
-- ============================================================

CREATE TABLE IF NOT EXISTS produto_modelos (
    id SERIAL PRIMARY KEY,
    produto_id INTEGER NOT NULL REFERENCES produtos(id) ON DELETE CASCADE,
    titulo VARCHAR(120) DEFAULT NULL,
    imagem VARCHAR(255) NOT NULL,
    disponivel BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_produto_modelos_produto_disp
    ON produto_modelos (produto_id, disponivel);
