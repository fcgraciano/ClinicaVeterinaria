-- ============================================================
--  MÓDULO: FINANCEIRO
--  Arquivo: banco/06_financeiro.sql
--  Rode no phpMyAdmin, dentro do banco patas_db, DEPOIS de
--  00_criar_banco.sql e 01_autenticacao.sql.
-- ============================================================

USE patas_db;

ALTER TABLE pagamentos
    ADD COLUMN IF NOT EXISTS forma_pagamento VARCHAR(40) NOT NULL DEFAULT 'Pix' AFTER categoria,
    ADD COLUMN IF NOT EXISTS valor_bruto DECIMAL(10, 2) NULL AFTER forma_pagamento,
    ADD COLUMN IF NOT EXISTS desconto DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER valor_bruto,
    ADD COLUMN IF NOT EXISTS animal_id INT NULL AFTER data_pagamento,
    ADD COLUMN IF NOT EXISTS tutor_id INT UNSIGNED NULL AFTER animal_id,
    ADD COLUMN IF NOT EXISTS usuario_id INT UNSIGNED NULL AFTER tutor_id,
    ADD COLUMN IF NOT EXISTS origem VARCHAR(40) NOT NULL DEFAULT 'manual' AFTER usuario_id,
    ADD COLUMN IF NOT EXISTS referencia_id INT UNSIGNED NULL AFTER origem,
    ADD COLUMN IF NOT EXISTS observacoes VARCHAR(255) NULL AFTER referencia_id;

ALTER TABLE pagamentos
    ADD INDEX IF NOT EXISTS idx_pagamentos_forma (forma_pagamento),
    ADD INDEX IF NOT EXISTS idx_pagamentos_animal (animal_id),
    ADD INDEX IF NOT EXISTS idx_pagamentos_tutor (tutor_id);

-- Tabela de despesas operacionais (usada como complemento no fechamento mensal)
CREATE TABLE IF NOT EXISTS despesas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    descricao VARCHAR(150) NOT NULL,
    categoria VARCHAR(60) NOT NULL DEFAULT 'Operacional',
    valor DECIMAL(10, 2) NOT NULL,
    data_despesa DATE NOT NULL,
    fornecedor_id INT UNSIGNED NULL,
    usuario_id INT UNSIGNED NULL,
    status ENUM('pendente', 'paga', 'anulada') NOT NULL DEFAULT 'paga',
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_despesas_data (data_despesa),
    INDEX idx_despesas_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de fechamentos mensais (snapshot consolidado por competência YYYY-MM)
CREATE TABLE IF NOT EXISTS fechamentos_mensais (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    competencia CHAR(7) NOT NULL,
    total_receitas DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    total_despesas DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    total_anulado DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    saldo_liquido DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    qtd_pagamentos INT UNSIGNED NOT NULL DEFAULT 0,
    observacoes VARCHAR(255) NULL,
    usuario_id INT UNSIGNED NULL,
    fechado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fechamento_competencia (competencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
