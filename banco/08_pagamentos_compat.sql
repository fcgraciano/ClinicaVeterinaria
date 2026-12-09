-- ============================================================
-- Patas & Cia - Compatibilidade da tabela pagamentos
-- ------------------------------------------------------------
-- Bancos antigos tinham pagamentos com as colunas
-- Pagamentoid, Valor, DataPagamento e Animalid.
-- O modulo Financeiro (e o registro de vacinas pagas) usa
-- id, descricao, categoria, valor, data_pagamento, animal_id,
-- status, motivo_anulacao, anulado_em e criado_em.
-- Este script converte o formato antigo preservando os dados.
-- Pode ser executado mais de uma vez.
-- ============================================================

USE patas_db;

DROP PROCEDURE IF EXISTS sp_unifica_pagamentos;

DELIMITER $$

CREATE PROCEDURE sp_unifica_pagamentos()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                 AND column_name = 'Pagamentoid') THEN
        ALTER TABLE pagamentos CHANGE COLUMN Pagamentoid id INT UNSIGNED NOT NULL AUTO_INCREMENT;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                 AND column_name = 'Valor') THEN
        ALTER TABLE pagamentos CHANGE COLUMN Valor valor DECIMAL(10,2) NOT NULL DEFAULT 0.00;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                 AND column_name = 'DataPagamento') THEN
        ALTER TABLE pagamentos CHANGE COLUMN DataPagamento data_pagamento DATE NOT NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                 AND column_name = 'Animalid') THEN
        ALTER TABLE pagamentos CHANGE COLUMN Animalid animal_id INT NULL;
    END IF;
END$$

DELIMITER ;

CALL sp_unifica_pagamentos();
DROP PROCEDURE sp_unifica_pagamentos;

-- Garante as colunas usadas pelo Financeiro.
ALTER TABLE pagamentos
    ADD COLUMN IF NOT EXISTS descricao VARCHAR(150) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS categoria VARCHAR(60) NOT NULL DEFAULT 'Geral',
    ADD COLUMN IF NOT EXISTS status ENUM('pago', 'anulado') NOT NULL DEFAULT 'pago',
    ADD COLUMN IF NOT EXISTS motivo_anulacao VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS anulado_em DATETIME NULL,
    ADD COLUMN IF NOT EXISTS criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Indices usados nas consultas do Financeiro.
SET @tem_idx := (SELECT COUNT(*) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                   AND index_name = 'idx_pagamentos_data');
SET @sql_idx := IF(@tem_idx = 0,
    'ALTER TABLE pagamentos ADD INDEX idx_pagamentos_data (data_pagamento)', 'SELECT 1');
PREPARE s FROM @sql_idx; EXECUTE s; DEALLOCATE PREPARE s;

SET @tem_idx := (SELECT COUNT(*) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                   AND index_name = 'idx_pagamentos_categoria');
SET @sql_idx := IF(@tem_idx = 0,
    'ALTER TABLE pagamentos ADD INDEX idx_pagamentos_categoria (categoria)', 'SELECT 1');
PREPARE s FROM @sql_idx; EXECUTE s; DEALLOCATE PREPARE s;

SET @tem_idx := (SELECT COUNT(*) FROM information_schema.statistics
                 WHERE table_schema = DATABASE() AND table_name = 'pagamentos'
                   AND index_name = 'idx_pagamentos_status');
SET @sql_idx := IF(@tem_idx = 0,
    'ALTER TABLE pagamentos ADD INDEX idx_pagamentos_status (status)', 'SELECT 1');
PREPARE s FROM @sql_idx; EXECUTE s; DEALLOCATE PREPARE s;
