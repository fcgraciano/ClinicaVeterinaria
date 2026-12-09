-- Patas & Cia
-- Compatibilidade entre o cadastro (01_cadastro.sql) e o financeiro/vacinas
-- (04_vacinas.sql, 05_faturamento_vacinas.sql e 06_financeiro.sql).
--
-- Rode este script DEPOIS de:
--   00_criar_banco.sql
--   01_cadastro.sql
--   04_vacinas.sql
--
-- Ele nao substitui 01_cadastro.sql: apenas completa as tabelas que ja
-- existiam com as colunas usadas pelo modulo de cadastro e cria a coluna
-- "id" de compatibilidade para o modulo de animais.

USE patas_db;

-- Tutores -------------------------------------------------------------------

-- Quando tutores veio de 04_vacinas.sql ela tem apenas
-- id, nome, email, telefone e ativo. Completa com os campos do cadastro.
ALTER TABLE tutores
    ADD COLUMN IF NOT EXISTS cpf VARCHAR(14) NULL,
    ADD COLUMN IF NOT EXISTS cep VARCHAR(9) NULL,
    ADD COLUMN IF NOT EXISTS logradouro VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS numero VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS bairro VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS cidade VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS estado CHAR(2) NULL,
    ADD COLUMN IF NOT EXISTS complemento VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS observacoes TEXT NULL,
    ADD COLUMN IF NOT EXISTS data_cadastro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE tutores
    MODIFY COLUMN nome VARCHAR(150) NOT NULL;

-- Mantem a validacao de CPF duplicado usada por cadastro_tutor.php.
ALTER TABLE tutores
    ADD UNIQUE INDEX IF NOT EXISTS uq_tutores_cpf (cpf);

-- Animais -------------------------------------------------------------------

ALTER TABLE animais
    ADD COLUMN IF NOT EXISTS tutor_id INT NULL,
    ADD COLUMN IF NOT EXISTS ativo TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS castrado VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS data_obito DATE NULL,
    ADD COLUMN IF NOT EXISTS data_cadastro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- O cadastro usa "id"; vacinas/prontuario usam "Animalid".
    ADD COLUMN IF NOT EXISTS id INT AS (Animalid) STORED;

-- O formulario de cadastro nao exige altura, data de nascimento, peso,
-- raca nem cor; deixa esses campos opcionais sem afetar o modulo de vacinas.
ALTER TABLE animais
    MODIFY COLUMN Raca VARCHAR(100) NULL,
    MODIFY COLUMN DataNascimento DATE NULL,
    MODIFY COLUMN Peso DECIMAL(6,2) NULL,
    MODIFY COLUMN Altura DECIMAL(5,2) NULL,
    MODIFY COLUMN Cor VARCHAR(100) NULL;
