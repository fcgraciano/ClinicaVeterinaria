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
    id int AUTO_INCREMENT NOT NULL PRIMARY KEY,
    tutor_id int NOT NULL,
    nome varchar(100) NOT NULL,
    especie varchar(50) NOT NULL,
    raca varchar(100),
    sexo varchar(20) NOT NULL,
    data_nascimento date,
    peso decimal(6,2),
    cor varchar(100),
    castrado varchar(20),
    observacoes text,
    ativo tinyint(1) NOT NULL DEFAULT 1,
    data_cadastro timestamp DEFAULT CURRENT_TIMESTAMP,
    data_obito date DEFAULT NULL
);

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
    FOREIGN KEY (animal_id) REFERENCES animais(id) ON DELETE SET NULL
);

-- A tabela unificada vacinas_aplicadas, tutores, notificacoes,
-- views, procedures e events do módulo de vacinas são criados em:
--   banco/04_vacinas.sql
--   banco/05_faturamento_vacinas.sql

-- Se o banco já existia antes desta atualização, rode também:
-- ALTER TABLE vacinas ADD COLUMN Valor decimal(10,2) NOT NULL DEFAULT 0.00 AFTER QuantidadeLote;