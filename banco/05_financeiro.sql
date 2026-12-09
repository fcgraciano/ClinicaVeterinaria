-- Módulo Financeiro. Rode no MESMO banco que financeiro/conexaoBD.php usa.
-- (A tabela 'usuarios' do login é criada pelo grupo de Segurança/Login.)

CREATE TABLE IF NOT EXISTS contas_receber (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente     VARCHAR(100)  NOT NULL,
    descricao   VARCHAR(200)  NOT NULL,
    valor       DECIMAL(10,2) NOT NULL,
    vencimento  DATE          NOT NULL,
    recebido_em DATE          NULL,
    criado_em   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4;

-- Retrato de cada mês fechado (competência no formato AAAA-MM).
CREATE TABLE IF NOT EXISTS fechamento_mensal (
    competencia    CHAR(7)       NOT NULL PRIMARY KEY,
    total_previsto DECIMAL(12,2) NOT NULL,
    total_recebido DECIMAL(12,2) NOT NULL,
    total_aberto   DECIMAL(12,2) NOT NULL,
    qtd_contas     INT           NOT NULL,
    fechado_em     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4;
