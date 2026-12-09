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
