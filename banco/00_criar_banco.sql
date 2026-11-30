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

CREATE TABLE IF NOT EXISTS pagamentos(
    Pagamentoid int AUTO_INCREMENT NOT NULL PRIMARY KEY,
    Valor decimal(10,2) NOT NULL DEFAULT 0.00,
    DataPagamento date NOT NULL,
    Animalid int NOT NULL,
    FOREIGN KEY (Animalid) REFERENCES animais(Animalid)
);

-- A tabela unificada vacinas_aplicadas, tutores, notificacoes,
-- views, procedures e events do módulo de vacinas são criados em:
--   banco/04_vacinas.sql
--   banco/05_faturamento_vacinas.sql

-- Se o banco já existia antes desta atualização, rode também:
-- ALTER TABLE vacinas ADD COLUMN Valor decimal(10,2) NOT NULL DEFAULT 0.00 AFTER QuantidadeLote;