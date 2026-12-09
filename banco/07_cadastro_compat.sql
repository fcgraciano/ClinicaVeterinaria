-- ============================================================
-- Patas & Cia - Compatibilidade entre Vacinas e Cadastro
-- ------------------------------------------------------------
-- O registro oficial de animais agora e o do modulo de Cadastro
-- (01_cadastro.sql): tabela `animais` com as colunas id, nome,
-- especie, raca, sexo, data_nascimento, peso, cor, castrado,
-- observacoes, ativo, data_cadastro e data_obito.
--
-- Bancos antigos criados pelo modulo de Vacinas usavam a tabela
-- `animais` com Animalid, Nome, Especie, ... Este script renomeia
-- essas colunas para o padrao do Cadastro, preservando os dados.
-- Pode ser executado mais de uma vez.
-- ============================================================

USE patas_db;

DROP PROCEDURE IF EXISTS sp_unifica_animais_cadastro;

DELIMITER $$

CREATE PROCEDURE sp_unifica_animais_cadastro()
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Animalid') THEN
        ALTER TABLE animais CHANGE COLUMN Animalid id INT NOT NULL AUTO_INCREMENT;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Nome') THEN
        ALTER TABLE animais CHANGE COLUMN Nome nome VARCHAR(100) NOT NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Especie') THEN
        ALTER TABLE animais CHANGE COLUMN Especie especie VARCHAR(100) NOT NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Raca') THEN
        ALTER TABLE animais CHANGE COLUMN Raca raca VARCHAR(100) NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Sexo') THEN
        ALTER TABLE animais CHANGE COLUMN Sexo sexo VARCHAR(20) NOT NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'DataNascimento') THEN
        ALTER TABLE animais CHANGE COLUMN DataNascimento data_nascimento DATE NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Peso') THEN
        ALTER TABLE animais CHANGE COLUMN Peso peso DECIMAL(6,2) NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Cor') THEN
        ALTER TABLE animais CHANGE COLUMN Cor cor VARCHAR(100) NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Observacoes') THEN
        ALTER TABLE animais CHANGE COLUMN Observacoes observacoes TEXT NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'animais'
                 AND column_name = 'Altura') THEN
        -- Preserva a altura dos registros antigos e permite novos cadastros sem esse campo.
        ALTER TABLE animais MODIFY COLUMN Altura DECIMAL(5,2) NULL;
    END IF;
END$$

DELIMITER ;

CALL sp_unifica_animais_cadastro();
DROP PROCEDURE sp_unifica_animais_cadastro;

-- Garante as colunas que o Cadastro usa, mesmo em bancos antigos.
ALTER TABLE animais
    ADD COLUMN IF NOT EXISTS castrado VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS data_obito DATE NULL,
    ADD COLUMN IF NOT EXISTS data_cadastro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- O formulario de cadastro nao exige raca, nascimento, peso nem cor.
ALTER TABLE animais
    MODIFY COLUMN raca VARCHAR(100) NULL,
    MODIFY COLUMN data_nascimento DATE NULL,
    MODIFY COLUMN peso DECIMAL(6,2) NULL,
    MODIFY COLUMN cor VARCHAR(100) NULL;

-- A view usada durante a compatibilizacao intermediaria nao e mais necessaria.
DROP VIEW IF EXISTS animais_cadastro;
