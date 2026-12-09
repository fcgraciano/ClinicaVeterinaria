-- Rode este arquivo PRIMEIRO no phpMyAdmin.
-- Depois cada grupo cria o seu arquivo aqui na pasta banco:
--   01_cadastro.sql, 02_agendamento.sql, 03_prontuario.sql ...

CREATE DATABASE IF NOT EXISTS patas_db
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;


USE patas_db;

CREATE TABLE IF NOT EXISTS vacinas(
    Vacinaid int AUTO_INCREMENT NOT NULL PRIMARY KEY,
    DataValidade date NOT NULL,
    QuantidadeLote int,
    Valor decimal(10,2) NOT NULL DEFAULT 0.00,
    TipoVacina varchar(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS animais(
    Animalid int AUTO_INCREMENT NOT NULL PRIMARY KEY,
    Nome varchar(100) NOT NULL,
    Especie varchar(100) NOT NULL,
    Raca varchar(100) NOT NULL,
    Sexo varchar(10) NOT NULL,
    DataNascimento date NOT NULL,
    Peso decimal(5,2) NOT NULL,
    Altura decimal(5,2) NOT NULL,
    Cor varchar(50) NOT NULL,
    Observacoes text
);

-- Guarda o formato anterior para importar junto com as aplicações.
SET @ajuste_pagamentos := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pagamentos'
               AND COLUMN_NAME = 'Pagamentoid'),
    'RENAME TABLE pagamentos TO pagamentos_legado',
    'DO 0'
);
PREPARE ajuste_pagamentos FROM @ajuste_pagamentos;
EXECUTE ajuste_pagamentos;
DEALLOCATE PREPARE ajuste_pagamentos;

CREATE TABLE IF NOT EXISTS pagamentos(
    id int unsigned AUTO_INCREMENT NOT NULL PRIMARY KEY,
    descricao varchar(150) NOT NULL DEFAULT '',
    categoria varchar(60) NOT NULL DEFAULT 'Geral',
    valor decimal(10,2) NOT NULL DEFAULT 0.00,
    data_pagamento date NOT NULL,
    animal_id int NULL,
    status enum('pago', 'anulado') NOT NULL DEFAULT 'pago',
    motivo_anulacao varchar(255) NULL,
    anulado_em datetime NULL,
    criado_em timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pagamentos_data (data_pagamento),
    INDEX idx_pagamentos_categoria (categoria),
    INDEX idx_pagamentos_status (status),
    INDEX idx_pagamentos_animal (animal_id),
    FOREIGN KEY (animal_id) REFERENCES animais(Animalid) ON DELETE SET NULL
);

ALTER TABLE pagamentos ADD COLUMN IF NOT EXISTS animal_id INT NULL AFTER data_pagamento;
