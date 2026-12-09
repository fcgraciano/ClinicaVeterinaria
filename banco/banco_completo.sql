-- Tabelas de todos os projetos (rode este arquivo uma vez no MySQL).
-- A tabela 'pagamentos' (usada em pagamentos/index.php) nao foi criada aqui: ela e so de exemplo.

-- Tabela usada pelo controle de contas a receber
CREATE TABLE IF NOT EXISTS contas_receber (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente     VARCHAR(100)  NOT NULL,
    descricao   VARCHAR(200)  NOT NULL,
    valor       DECIMAL(10,2) NOT NULL,
    vencimento  DATE          NOT NULL,
    recebido_em DATE          NULL,
    criado_em   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4;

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
