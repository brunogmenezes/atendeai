-- ============================================================================
-- Migration: Módulo de Mensalidades / Assinatura com Integração Efí Bank (Pix)
-- Banco: PostgreSQL
-- Seguro para executar mais de uma vez (IF NOT EXISTS / ON CONFLICT)
-- ============================================================================

CREATE TABLE IF NOT EXISTS public.assinatura_config (
    id SERIAL PRIMARY KEY,
    plano_nome VARCHAR(100) NOT NULL DEFAULT 'Plano Mensal AtendeAí',
    valor_mensal NUMERIC(10, 2) NOT NULL DEFAULT 99.90,
    dia_vencimento INT NOT NULL DEFAULT 10,
    proximo_vencimento DATE NOT NULL DEFAULT (CURRENT_DATE + INTERVAL '30 days'),
    dias_tolerancia INT NOT NULL DEFAULT 5,
    status VARCHAR(20) NOT NULL DEFAULT 'ATIVA',
    observacoes TEXT,
    atualizado_em TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON TABLE public.assinatura_config IS 'Configuração e status da assinatura mensal do cliente AtendeAí';
COMMENT ON COLUMN public.assinatura_config.status IS 'ATIVA, VENCIDA, SUSPENSA ou ISENTA';

CREATE TABLE IF NOT EXISTS public.mensalidades_pagamentos (
    id SERIAL PRIMARY KEY,
    txid VARCHAR(64) NOT NULL UNIQUE,
    loc_id VARCHAR(64),
    e2eid VARCHAR(64),
    referencia VARCHAR(40) NOT NULL,
    valor NUMERIC(10, 2) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'PENDENTE',
    ambiente VARCHAR(20) NOT NULL DEFAULT 'homologacao',
    pix_copia_cola TEXT,
    qrcode_base64 TEXT,
    link_visualizacao TEXT,
    expira_em TIMESTAMP WITHOUT TIME ZONE,
    pago_em TIMESTAMP WITHOUT TIME ZONE,
    criado_em TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    usuario_id INT,
    payload_retorno JSONB
);

CREATE INDEX IF NOT EXISTS idx_mensalidades_status ON public.mensalidades_pagamentos (status);
CREATE INDEX IF NOT EXISTS idx_mensalidades_criado_em ON public.mensalidades_pagamentos (criado_em DESC);

COMMENT ON TABLE public.mensalidades_pagamentos IS 'Histórico de cobranças Pix e pagamentos de mensalidade via Efí Bank';

-- Inserir configuração inicial da assinatura caso ainda não exista
INSERT INTO public.assinatura_config (plano_nome, valor_mensal, dia_vencimento, proximo_vencimento, dias_tolerancia, status)
SELECT
    'Plano Mensal AtendeAí',
    99.90,
    EXTRACT(DAY FROM CURRENT_DATE)::INT,
    (CURRENT_DATE + INTERVAL '30 days')::DATE,
    5,
    'ATIVA'
WHERE NOT EXISTS (SELECT 1 FROM public.assinatura_config);

-- Inserir permissão para acessar e pagar mensalidades
INSERT INTO public.permissoes (nome, descricao)
VALUES ('gerenciar_mensalidade', 'Visualizar assinatura, histórico e pagar mensalidades via Pix')
ON CONFLICT (nome) DO NOTHING;
