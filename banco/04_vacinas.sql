-- ============================================================
--  MÓDULO: VACINAS
--  Arquivo: banco/04_vacinas.sql
--  Rode no phpMyAdmin, dentro do banco patas_db, DEPOIS do
--  00_criar_banco.sql.
--
--  O que este arquivo cria:
--    1. Tabelas de apoio (tutores/animais/vacinas) - somente se
--       ainda não existirem (outros módulos podem criar antes).
--    2. Tabelas do módulo: vacinas_aplicadas e notificacoes.
--    3. View  vw_vacinas_a_vencer  (a "query" pronta).
--    4. Procedure sp_gerar_notificacoes_vacinas (rotina).
--    5. Event  ev_gerar_notificacoes_vacinas (agendamento diário).
--
--  INTEGRAÇÃO COM OS OUTROS MÓDULOS:
--  O banco é compartilhado entre os grupos. Na prática, as
--  tabelas "animais" e "vacinas" já existem com estas chaves:
--      animais(Animalid INT, Nome, Especie, ...)
--      vacinas(Vacinaid INT, TipoVacina, DataValidade, ...)
--  Por isso vacinas_aplicadas usa animal_id INT e vacina_id INT
--  (sem UNSIGNED), apontando para Animalid e Vacinaid.
--
--  O vínculo do animal com o tutor é a coluna animais.tutor_id.
--  Se ela ainda não existir, este script a cria (nullable) e
--  adiciona a chave estrangeira para tutores. Sem tutor_id não
--  é possível descobrir o dono e nenhuma notificação é gerada.
--
--  O Event apenas CRIA as notificações na tabela notificacoes.
--  O envio dos e-mails é feito por vacinas/notificar.php, que
--  deve rodar logo depois (cron / Agendador de Tarefas).
-- ============================================================

USE patas_db;

-- O Event abaixo só pode ser criado com o agendador ligado.
-- No XAMPP/MariaDB ele vem desligado por padrão.
-- Para continuar ligado depois de reiniciar o XAMPP, adicione
--   event_scheduler=ON
-- na seção [mysqld] do arquivo C:\xampp\mysql\bin\my.ini.
-- Se o usuário do banco não tiver permissão para isso, comente
-- esta linha e o bloco do EVENT (seção 5); nesse caso use o
-- script vacinas/notificar.php no Agendador de Tarefas.
SET GLOBAL event_scheduler = ON;

-- ------------------------------------------------------------
-- 1) TABELAS COMPARTILHADAS
--    CREATE TABLE IF NOT EXISTS não altera tabelas que já
--    existem; abaixo também garantimos as colunas que o módulo
--    de vacinas precisa (tutor_id e ativo em animais).
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tutores (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome      VARCHAR(120) NOT NULL,
    email     VARCHAR(150) NULL,
    telefone  VARCHAR(30)  NULL,
    ativo     TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estrutura usada pelo módulo de Cadastro/Prontuário.
-- Inclui tutor_id e ativo, que são o que o módulo de vacinas usa.
ALTER TABLE vacinas
    ADD COLUMN IF NOT EXISTS Valor DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER QuantidadeLote;

-- Pagamentos unificados do módulo Financeiro (vinculados às aplicações pagas).
SET @ajuste_tutores := IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tutores'
               AND COLUMN_NAME = 'id' AND COLUMN_TYPE NOT LIKE '%unsigned%'),
    'ALTER TABLE tutores MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT',
    'DO 0'
);
PREPARE ajuste_tutores FROM @ajuste_tutores;
EXECUTE ajuste_tutores;
DEALLOCATE PREPARE ajuste_tutores;

ALTER TABLE tutores
    MODIFY nome VARCHAR(150) NOT NULL,
    MODIFY telefone VARCHAR(30) NULL,
    ADD COLUMN IF NOT EXISTS ativo TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS cpf VARCHAR(14) NULL UNIQUE,
    ADD COLUMN IF NOT EXISTS cep VARCHAR(9) NULL,
    ADD COLUMN IF NOT EXISTS logradouro VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS numero VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS bairro VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS cidade VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS estado CHAR(2) NULL,
    ADD COLUMN IF NOT EXISTS complemento VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS observacoes TEXT NULL,
    ADD COLUMN IF NOT EXISTS data_cadastro TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE animais
    ADD COLUMN IF NOT EXISTS tutor_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS ativo TINYINT(1) NOT NULL DEFAULT 1;

-- Adiciona a FK de tutor_id apenas se ela ainda não existir
-- (assim o script pode ser executado mais de uma vez).
SET @tem_fk_tutor := (
    SELECT COUNT(*)
    FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'animais'
      AND constraint_name = 'fk_animais_tutor'
);
SET @sql_fk_tutor := IF(
    @tem_fk_tutor = 0,
    'ALTER TABLE animais ADD CONSTRAINT fk_animais_tutor
        FOREIGN KEY (tutor_id) REFERENCES tutores (id)
        ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk_tutor FROM @sql_fk_tutor;
EXECUTE stmt_fk_tutor;
DEALLOCATE PREPARE stmt_fk_tutor;

-- ------------------------------------------------------------
-- 2) TABELAS DO MÓDULO DE VACINAS
-- ------------------------------------------------------------

-- Cada aplicação registrada. data_proxima_dose é a data em que
-- o reforço/revacinação deve acontecer.
CREATE TABLE IF NOT EXISTS vacinas_aplicadas (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    animal_id         INT NOT NULL,
    vacina_id         INT NOT NULL,
    dose              INT NOT NULL DEFAULT 1,
    data_aplicacao    DATE NOT NULL,
    triagem           VARCHAR(120) NULL,
    peso              DECIMAL(5,2) NULL,
    data_proxima_dose DATE NULL,
    lote              VARCHAR(50)  NULL,
    veterinario       VARCHAR(120) NULL,
    observacoes       TEXT         NULL,
    pago              TINYINT(1)   NOT NULL DEFAULT 0,
    valor             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pagamento_id      INT UNSIGNED NULL,
    status            ENUM('ativa','cancelada') NOT NULL DEFAULT 'ativa',
    criado_em         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_va_animal (animal_id),
    KEY idx_va_proxima_dose (data_proxima_dose, status),
    KEY idx_va_pagamento (pagamento_id),
    CONSTRAINT fk_va_animal
        FOREIGN KEY (animal_id) REFERENCES animais (Animalid)
        ON DELETE CASCADE,
    CONSTRAINT fk_va_vacina
        FOREIGN KEY (vacina_id) REFERENCES vacinas (Vacinaid)
        ON DELETE RESTRICT,
    CONSTRAINT fk_va_pagamento
        FOREIGN KEY (pagamento_id) REFERENCES pagamentos (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notificações geradas para os tutores.
-- A chave única evita que a rotina diária crie o mesmo lembrete
-- duas vezes para a mesma dose/canal.
CREATE TABLE IF NOT EXISTS notificacoes (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    animal_id          INT NOT NULL,
    tutor_id           INT UNSIGNED NOT NULL,
    vacina_aplicada_id INT UNSIGNED NOT NULL,
    tipo               VARCHAR(40) NOT NULL DEFAULT 'lembrete_vacina',
    canal              ENUM('email','whatsapp','sms','sistema') NOT NULL DEFAULT 'email',
    mensagem           VARCHAR(500) NOT NULL,
    status             ENUM('pendente','enviada','erro','cancelada') NOT NULL DEFAULT 'pendente',
    data_agendada      DATE NOT NULL,
    enviada_em         DATETIME NULL,
    erro               TEXT NULL,
    criado_em          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notificacao_dose (vacina_aplicada_id, tipo, canal),
    KEY idx_notif_status (status, data_agendada),
    KEY idx_notif_tutor (tutor_id),
    CONSTRAINT fk_notif_animal
        FOREIGN KEY (animal_id) REFERENCES animais (Animalid)
        ON DELETE CASCADE,
    CONSTRAINT fk_notif_tutor
        FOREIGN KEY (tutor_id) REFERENCES tutores (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_notif_aplicada
        FOREIGN KEY (vacina_aplicada_id) REFERENCES vacinas_aplicadas (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3) VIEW: VACINAS A VENCER
--    Consulta pronta. Ex.: WHERE dias_para_vencer <= 30
--    dias_para_vencer < 0  -> já venceu
--    dias_para_vencer = 0  -> vence hoje
-- ------------------------------------------------------------
CREATE OR REPLACE VIEW vw_vacinas_a_vencer AS
SELECT
    va.id                                   AS vacina_aplicada_id,
    a.Animalid                              AS animal_id,
    a.Nome                                  AS animal,
    a.Especie                               AS especie,
    t.id                                    AS tutor_id,
    t.nome                                  AS tutor,
    t.email                                 AS tutor_email,
    t.telefone                              AS tutor_telefone,
    v.Vacinaid                              AS vacina_id,
    v.TipoVacina                            AS vacina,
    va.data_aplicacao                       AS data_aplicacao,
    va.data_proxima_dose                    AS data_proxima_dose,
    DATEDIFF(va.data_proxima_dose, CURDATE()) AS dias_para_vencer,
    CASE
        WHEN va.data_proxima_dose < CURDATE()               THEN 'vencida'
        WHEN DATEDIFF(va.data_proxima_dose, CURDATE()) <= 7  THEN 'vence_em_breve'
        WHEN DATEDIFF(va.data_proxima_dose, CURDATE()) <= 30 THEN 'a_vencer'
        ELSE 'em_dia'
    END                                     AS situacao
FROM vacinas_aplicadas va
JOIN animais  a ON a.Animalid = va.animal_id
LEFT JOIN tutores t ON t.id = a.tutor_id AND t.ativo = 1
JOIN vacinas  v ON v.Vacinaid = va.vacina_id
WHERE va.status = 'ativa'
  AND va.data_proxima_dose IS NOT NULL
  AND a.ativo = 1;

-- ------------------------------------------------------------
-- 4) PROCEDURE: GERA AS NOTIFICAÇÕES
--    p_dias = quantos dias de antecedência (ex.: 30)
--    Pode ser chamada manualmente:
--        CALL sp_gerar_notificacoes_vacinas(30);
-- ------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_gerar_notificacoes_vacinas;

DELIMITER $$

CREATE PROCEDURE sp_gerar_notificacoes_vacinas(IN p_dias INT)
BEGIN
    DECLARE v_dias INT DEFAULT 30;

    IF p_dias IS NOT NULL AND p_dias >= 0 THEN
        SET v_dias = p_dias;
    END IF;

    INSERT IGNORE INTO notificacoes
        (animal_id, tutor_id, vacina_aplicada_id, tipo, canal,
         mensagem, status, data_agendada)
    SELECT
        a.Animalid,
        t.id,
        va.id,
        'lembrete_vacina',
        'email',
        CONCAT(
            'Olá, ', t.nome, '! A vacina ', v.TipoVacina,
            ' do animal ', a.Nome,
            CASE
                WHEN va.data_proxima_dose < CURDATE() THEN
                    CONCAT(' venceu em ',
                           DATE_FORMAT(va.data_proxima_dose, '%d/%m/%Y'),
                           ' (há ', ABS(DATEDIFF(va.data_proxima_dose, CURDATE())),
                           ' dia(s)).')
                WHEN va.data_proxima_dose = CURDATE() THEN
                    ' vence hoje.'
                ELSE
                    CONCAT(' vence em ',
                           DATEDIFF(va.data_proxima_dose, CURDATE()),
                           ' dia(s), em ',
                           DATE_FORMAT(va.data_proxima_dose, '%d/%m/%Y'), '.')
            END,
            ' Por favor, entre em contato para agendar a aplicação.'
        ),
        'pendente',
        CURDATE()
    FROM vacinas_aplicadas va
    JOIN animais a ON a.Animalid = va.animal_id
    JOIN tutores t ON t.id       = a.tutor_id
    JOIN vacinas v ON v.Vacinaid = va.vacina_id
    WHERE va.status = 'ativa'
      AND va.data_proxima_dose IS NOT NULL
      AND va.data_proxima_dose <= DATE_ADD(CURDATE(), INTERVAL v_dias DAY)
      AND a.ativo = 1
      AND t.ativo = 1
      AND t.email IS NOT NULL
      AND t.email <> ''
      AND t.email LIKE '%@%';
END$$

DELIMITER ;

-- ------------------------------------------------------------
-- 5) EVENT: RODA A ROTINA TODO DIA ÀS 08:00
--    Antes de criar, o agendador precisa estar ligado:
--        SET GLOBAL event_scheduler = ON;
--    (em phpMyAdmin rode essa linha sozinha, pois exige
--     privilégio de administrador)
-- ------------------------------------------------------------
DROP EVENT IF EXISTS ev_gerar_notificacoes_vacinas;

CREATE EVENT ev_gerar_notificacoes_vacinas
ON SCHEDULE EVERY 1 DAY
STARTS (CURDATE() + INTERVAL 1 DAY + INTERVAL 8 HOUR)
DO
    CALL sp_gerar_notificacoes_vacinas(30);

-- ------------------------------------------------------------
-- 6) CONSULTAS ÚTEIS
-- ------------------------------------------------------------

-- Vacinas que vencem nos próximos 30 dias (inclui vencidas):
-- SELECT * FROM vw_vacinas_a_vencer
-- WHERE dias_para_vencer <= 30
-- ORDER BY dias_para_vencer;

-- Notificações pendentes de envio:
-- SELECT * FROM notificacoes
-- WHERE status = 'pendente'
-- ORDER BY data_agendada;

-- Ver se o event scheduler está ligado:
-- SHOW VARIABLES LIKE 'event_scheduler';

-- Ver se o animal está ligado a um tutor (sem isso não há aviso):
-- SELECT Animalid, Nome, tutor_id, ativo FROM animais;

-- ------------------------------------------------------------
-- 7) COMPATIBILIDADE COM BANCOS JÁ CRIADOS
--    Adiciona as colunas unificadas (triagem, peso, dose, pago,
--    valor, pagamento_id) e a FK de pagamento de forma idempotente.
-- ------------------------------------------------------------
ALTER TABLE vacinas_aplicadas
    ADD COLUMN IF NOT EXISTS dose         INT NOT NULL DEFAULT 1 AFTER vacina_id,
    ADD COLUMN IF NOT EXISTS triagem      VARCHAR(120) NULL AFTER data_aplicacao,
    ADD COLUMN IF NOT EXISTS peso         DECIMAL(5,2) NULL AFTER triagem,
    ADD COLUMN IF NOT EXISTS pago         TINYINT(1) NOT NULL DEFAULT 0 AFTER observacoes,
    ADD COLUMN IF NOT EXISTS valor        DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER pago,
    ADD COLUMN IF NOT EXISTS pagamento_id INT UNSIGNED NULL AFTER valor;

SET @tem_idx_va_pag := (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'vacinas_aplicadas'
      AND index_name = 'idx_va_pagamento'
);
SET @sql_idx_va_pag := IF(
    @tem_idx_va_pag = 0,
    'ALTER TABLE vacinas_aplicadas ADD KEY idx_va_pagamento (pagamento_id)',
    'SELECT 1'
);
PREPARE stmt_idx_va_pag FROM @sql_idx_va_pag;
EXECUTE stmt_idx_va_pag;
DEALLOCATE PREPARE stmt_idx_va_pag;

SET @tem_fk_va_pag := (
    SELECT COUNT(*)
    FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'vacinas_aplicadas'
      AND constraint_name = 'fk_va_pagamento'
);
SET @sql_fk_va_pag := IF(
    @tem_fk_va_pag = 0,
    'ALTER TABLE vacinas_aplicadas ADD CONSTRAINT fk_va_pagamento
        FOREIGN KEY (pagamento_id) REFERENCES pagamentos (id)
        ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk_va_pag FROM @sql_fk_va_pag;
EXECUTE stmt_fk_va_pag;
DEALLOCATE PREPARE stmt_fk_va_pag;

-- A origem de cada aplicação legada permite repetir a importação.
ALTER TABLE vacinas_aplicadas
    ADD COLUMN IF NOT EXISTS legado_id INT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_va_legado (legado_id);

DELIMITER $$
DROP PROCEDURE IF EXISTS importar_vacinas_legadas$$
CREATE PROCEDURE importar_vacinas_legadas()
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF EXISTS (SELECT 1 FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vacinas_aplicacadas') THEN
        ALTER TABLE vacinas_aplicacadas
            ADD COLUMN IF NOT EXISTS Pago TINYINT(1) NOT NULL DEFAULT 0,
            ADD COLUMN IF NOT EXISTS Valor DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            ADD COLUMN IF NOT EXISTS Pagamentoid INT NULL;
    END IF;

    START TRANSACTION;
    IF EXISTS (SELECT 1 FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pagamentos_legado') THEN
        INSERT INTO pagamentos (id, descricao, categoria, valor, data_pagamento, animal_id)
        SELECT p.Pagamentoid, 'Pagamento de vacina (legado)', 'Vacina', p.Valor, p.DataPagamento, p.Animalid
          FROM pagamentos_legado p
          LEFT JOIN pagamentos atual ON atual.id = p.Pagamentoid
         WHERE atual.id IS NULL;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vacinas_aplicacadas') THEN
        -- O histórico antigo identifica o tipo da vacina. Cria um registro
        -- sem saldo para tipos que já não estão no catálogo.
        INSERT INTO vacinas (TipoVacina, DataValidade, QuantidadeLote, Valor)
        SELECT DISTINCT antiga.TipoVacina, '2000-01-01', 0, 0
          FROM vacinas_aplicacadas antiga
         WHERE NOT EXISTS (SELECT 1 FROM vacinas v WHERE v.TipoVacina = antiga.TipoVacina);

        INSERT INTO vacinas_aplicadas
            (legado_id, animal_id, vacina_id, dose, data_aplicacao, data_proxima_dose, pago, valor, pagamento_id)
        SELECT antiga.Aplicacaoid, antiga.Animalid, catalogo.vacina_id, antiga.dose,
               antiga.DataAplicacao, antiga.Retorno, antiga.Pago, antiga.Valor, p.id
          FROM vacinas_aplicacadas antiga
          JOIN (SELECT TipoVacina, MIN(Vacinaid) AS vacina_id FROM vacinas GROUP BY TipoVacina) catalogo
            ON catalogo.TipoVacina = antiga.TipoVacina
          LEFT JOIN pagamentos p ON p.id = antiga.Pagamentoid
          LEFT JOIN vacinas_aplicadas atual ON atual.legado_id = antiga.Aplicacaoid
         WHERE atual.id IS NULL;
    END IF;
    COMMIT;
END$$
DELIMITER ;

CALL importar_vacinas_legadas();
DROP PROCEDURE importar_vacinas_legadas;
