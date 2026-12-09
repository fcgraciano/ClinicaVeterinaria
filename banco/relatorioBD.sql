-- ============================================================
--  GRUPO RELATÓRIOS: banco/relatorioBD.sql   (USO LOCAL, PARA TESTES)
--  Rode no phpMyAdmin, no banco patas_db, depois dos scripts
--  dos outros grupos. Não faça commit deste arquivo.
--
--  Este arquivo NÃO cria, altera nem apaga nenhuma tabela e NÃO mexe
--  em nenhum arquivo dos outros grupos. Ele faz duas coisas:
--    1) CONFERE se tudo que os relatórios leem já existe.
--    2) Insere alguns dados de teste no SEU banco local, todos
--       marcados com "relatorioBD" no nome, para os relatórios
--       mostrarem algo. Pode rodar mais de uma vez sem duplicar.
--       No fim do arquivo há o bloco que remove esses dados.
--
--  Scripts dos outros grupos usados pelos relatórios:
--    00_criar_banco.sql, 01_autenticacao.sql, 04_vacinas.sql,
--    06_financeiro.sql, estoque.sql, estoque_transacoes.sql
--
--  Sobre a tabela pagamentos: o 00_criar_banco.sql e o
--  06_financeiro.sql criam uma tabela com esse nome, em formatos
--  diferentes. Isso é dos grupos Financeiro e Vacinas e será
--  resolvido na junção do projeto. Enquanto isso, se estiver no
--  formato antigo, este arquivo só não insere os pagamentos de
--  teste, e as telas de faturamento avisam que aguardam o Financeiro.
-- ============================================================

USE patas_db;
SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- 1) CONFERÊNCIA: o que os relatórios precisam
-- ------------------------------------------------------------
SELECT 'pagamentos' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'pagamentos') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '06_financeiro.sql' AS script
UNION ALL
SELECT 'categorias' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'categorias') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       'estoque.sql' AS script
UNION ALL
SELECT 'produtos' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'produtos') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       'estoque.sql' AS script
UNION ALL
SELECT 'lotes' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'lotes') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       'estoque.sql' AS script
UNION ALL
SELECT 'movimentacoes' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'movimentacoes') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       'estoque.sql' AS script
UNION ALL
SELECT 'tutores' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'tutores') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '04_vacinas.sql' AS script
UNION ALL
SELECT 'animais' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'animais') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '04_vacinas.sql' AS script
UNION ALL
SELECT 'vacinas' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'vacinas') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '04_vacinas.sql' AS script
UNION ALL
SELECT 'vacinas_aplicadas' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'vacinas_aplicadas') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '04_vacinas.sql' AS script
UNION ALL
SELECT 'vw_vacinas_a_vencer' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'vw_vacinas_a_vencer') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '04_vacinas.sql' AS script
UNION ALL
SELECT 'usuarios' AS necessario,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'usuarios') > 0,
          'ok', 'FALTA - rode o script indicado') AS situacao,
       '01_autenticacao.sql' AS script;

SELECT IF(COUNT(*) > 0,
          'ok: pagamentos tem o formato do Financeiro',
          'AVISO: pagamentos esta no formato antigo (00_criar_banco.sql), diferente do Financeiro (06_financeiro.sql). Sera resolvido na juncao; os pagamentos de teste nao foram inseridos') AS conferencia_pagamentos
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'pagamentos' AND COLUMN_NAME = 'categoria';

-- Guarda se pagamentos está no formato do Financeiro (1 = sim, 0 = não).
-- Fica fora da procedure porque alguns MySQL/MariaDB não deixam uma
-- procedure consultar o information_schema (erro #1044).
SET @rel_pagamentos_ok := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = 'patas_db' AND TABLE_NAME = 'pagamentos' AND COLUMN_NAME = 'categoria'
);

-- ------------------------------------------------------------
-- 2) DADOS DE TESTE (datas relativas a hoje, para os filtros
--    padrão sempre mostrarem algo)
-- ------------------------------------------------------------
-- O phpMyAdmin troca o banco atual para information_schema depois das consultas
-- de conferência acima; por isso voltamos para o patas_db e qualificamos o nome.
USE patas_db;
DROP PROCEDURE IF EXISTS patas_db.sp_relatoriobd_dados_teste;

DELIMITER $$

CREATE PROCEDURE patas_db.sp_relatoriobd_dados_teste()
BEGIN
    DECLARE v_forn   INT UNSIGNED;
    DECLARE v_tutor  INT UNSIGNED;
    DECLARE v_animal INT;
    DECLARE v_vacina INT;

    -- Se algo falhar, desfaz tudo e mostra um aviso
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SELECT 'Nao foi possivel inserir os dados de teste. Veja a tabela de conferencia acima: algum script anterior nao foi rodado.' AS aviso;
    END;

    START TRANSACTION;

    -- Financeiro: faturamento diário e mensal (só se a tabela estiver no formato do Financeiro)
    IF @rel_pagamentos_ok > 0 THEN
        IF NOT EXISTS (SELECT 1 FROM pagamentos WHERE descricao LIKE '%relatorioBD%') THEN
            INSERT INTO pagamentos (descricao, categoria, valor, data_pagamento, status) VALUES
            ('Consulta - Rex (relatorioBD)',  'Consulta', 150.00, CURDATE(), 'pago'),
            ('Vacina - Mel (relatorioBD)',    'Vacina',   120.00, CURDATE(), 'pago'),
            ('Exame - Bob (relatorioBD)',     'Exame',    180.50, DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'pago'),
            ('Consulta - Nina (relatorioBD)', 'Consulta', 150.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'pago'),
            ('Vacina - Thor (relatorioBD)',   'Vacina',   120.00, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'pago'),
            ('Duplicado (relatorioBD)',       'Consulta', 150.00, CURDATE(), 'anulado');
        END IF;
    END IF;

    -- Estoque: lote vencido, lote perto de vencer e produto abaixo do mínimo
    IF NOT EXISTS (SELECT 1 FROM produtos WHERE codigo_barras = 'RBD-001') THEN
        INSERT IGNORE INTO categorias (nome) VALUES ('Medicamento'), ('Ração');

        INSERT INTO fornecedores (nome) VALUES ('Fornecedor Teste (relatorioBD)');
        SET v_forn = LAST_INSERT_ID();

        INSERT INTO produtos (nome, categoria_id, codigo_barras, estoque_minimo) VALUES
        ('Antipulgas (relatorioBD)',    (SELECT id FROM categorias WHERE nome = 'Medicamento'), 'RBD-001', 10),
        ('Ração Popular (relatorioBD)', (SELECT id FROM categorias WHERE nome = 'Ração'),       'RBD-002', 5),
        ('Vermífugo (relatorioBD)',     (SELECT id FROM categorias WHERE nome = 'Medicamento'), 'RBD-003', 3);

        INSERT INTO produto_fornecedor (produto_id, fornecedor_id)
        SELECT id, v_forn FROM produtos WHERE codigo_barras LIKE 'RBD-%';

        INSERT INTO lotes (produto_id, fornecedor_id, numero_lote, data_validade) VALUES
        ((SELECT id FROM produtos WHERE codigo_barras = 'RBD-001'), v_forn, 'RBD-L1', DATE_ADD(CURDATE(), INTERVAL 10 DAY)),
        ((SELECT id FROM produtos WHERE codigo_barras = 'RBD-002'), v_forn, 'RBD-L2', DATE_ADD(CURDATE(), INTERVAL 200 DAY)),
        ((SELECT id FROM produtos WHERE codigo_barras = 'RBD-003'), v_forn, 'RBD-L3', DATE_SUB(CURDATE(), INTERVAL 5 DAY));

        INSERT INTO movimentacoes (lote_id, tipo, quantidade)
        SELECT id, 'entrada', 12 FROM lotes WHERE numero_lote = 'RBD-L1';
        INSERT INTO movimentacoes (lote_id, tipo, quantidade)
        SELECT id, 'saida', 4 FROM lotes WHERE numero_lote = 'RBD-L1';
        INSERT INTO movimentacoes (lote_id, tipo, quantidade)
        SELECT id, 'entrada', 20 FROM lotes WHERE numero_lote = 'RBD-L2';
        INSERT INTO movimentacoes (lote_id, tipo, quantidade)
        SELECT id, 'saida', 2 FROM lotes WHERE numero_lote = 'RBD-L2';
        INSERT INTO movimentacoes (lote_id, tipo, quantidade)
        SELECT id, 'entrada', 6 FROM lotes WHERE numero_lote = 'RBD-L3';
    END IF;

    -- Vacinas pendentes: uma dose atrasada e outra para os próximos dias
    IF NOT EXISTS (SELECT 1 FROM animais WHERE Nome = 'Rex (relatorioBD)') THEN
        INSERT INTO tutores (nome, email, telefone)
        VALUES ('Maria (relatorioBD)', 'maria@teste.com', '(14) 99999-0000');
        SET v_tutor = LAST_INSERT_ID();

        INSERT INTO animais (Nome, Especie, Raca, Sexo, DataNascimento, Peso, Altura, Cor, tutor_id)
        VALUES ('Rex (relatorioBD)', 'Cachorro', 'SRD', 'M', '2020-01-01', 10.00, 40.00, 'Marrom', v_tutor);
        SET v_animal = LAST_INSERT_ID();

        INSERT INTO vacinas (DataValidade, QuantidadeLote, Valor, TipoVacina)
        VALUES (DATE_ADD(CURDATE(), INTERVAL 300 DAY), 10, 120.00, 'V10 (relatorioBD)');
        SET v_vacina = LAST_INSERT_ID();

        INSERT INTO vacinas_aplicadas (animal_id, vacina_id, data_aplicacao, data_proxima_dose) VALUES
        (v_animal, v_vacina, DATE_SUB(CURDATE(), INTERVAL 360 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY)),
        (v_animal, v_vacina, DATE_SUB(CURDATE(), INTERVAL 340 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY));
    END IF;

    COMMIT;
END$$

DELIMITER ;

CALL patas_db.sp_relatoriobd_dados_teste();
DROP PROCEDURE IF EXISTS patas_db.sp_relatoriobd_dados_teste;

-- ------------------------------------------------------------
-- Para REMOVER os dados de teste (apague os "-- " do começo e rode):
-- ------------------------------------------------------------
-- DELETE FROM movimentacoes WHERE lote_id IN (SELECT id FROM lotes WHERE numero_lote LIKE 'RBD-%');
-- DELETE FROM lotes WHERE numero_lote LIKE 'RBD-%';
-- DELETE FROM produto_fornecedor WHERE produto_id IN (SELECT id FROM produtos WHERE codigo_barras LIKE 'RBD-%');
-- DELETE FROM produtos WHERE codigo_barras LIKE 'RBD-%';
-- DELETE FROM fornecedores WHERE nome LIKE '%relatorioBD%';
-- DELETE FROM pagamentos WHERE descricao LIKE '%relatorioBD%';
-- DELETE FROM animais WHERE Nome LIKE '%relatorioBD%';   -- apaga junto as vacinas aplicadas dele
-- DELETE FROM vacinas WHERE TipoVacina LIKE '%relatorioBD%';
-- DELETE FROM tutores WHERE nome LIKE '%relatorioBD%';
