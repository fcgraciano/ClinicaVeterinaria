-- Guarda o "retrato" de cada mês fechado.
-- Depende da tabela contas_receber (veja contas_receber/banco.sql).
CREATE TABLE IF NOT EXISTS fechamento_mensal (
    competencia    CHAR(7)       NOT NULL PRIMARY KEY,   -- formato AAAA-MM
    total_previsto DECIMAL(12,2) NOT NULL,
    total_recebido DECIMAL(12,2) NOT NULL,
    total_aberto   DECIMAL(12,2) NOT NULL,
    qtd_contas     INT           NOT NULL,
    fechado_em     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4;
