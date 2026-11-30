-- ============================================================
--  RELATÓRIO: FATURAMENTO POR CATEGORIA DE VACINA
--  Arquivo: banco/05_faturamento_vacinas.sql
--
--  Depende das tabelas dos módulos Financeiro/Vacinas:
--      pagamentos(Pagamentoid, Valor, DataPagamento, Animalid)
--      vacinas_aplicadas(id, vacina_id, dose, pago, valor, pagamento_id, ...)
--      vacinas(Vacinaid, TipoVacina, Valor, ...)
--
--  Rode depois do script banco/04_vacinas.sql.
--  O nome usado como categoria é vacinas.TipoVacina.
--
--  A view soma o valor efetivamente registrado em pagamentos
--  (e não o valor previsto na aplicação), para que o relatório
--  reflita o que foi recebido.
-- ============================================================

USE patas_db;

CREATE OR REPLACE VIEW vw_faturamento_por_categoria_vacina AS
SELECT
    t.categoria_vacina,
    COUNT(*)               AS quantidade_pagamentos,
    SUM(t.valor)           AS total_faturado,
    ROUND(AVG(t.valor), 2) AS ticket_medio,
    MIN(t.data_pagamento)  AS primeiro_pagamento,
    MAX(t.data_pagamento)  AS ultimo_pagamento
FROM (
    -- Uma linha por pagamento. O GROUP BY por Pagamentoid evita
    -- somar o mesmo pagamento duas vezes caso ele esteja ligado
    -- a mais de uma aplicação.
    SELECT
        p.Pagamentoid,
        p.Valor         AS valor,
        p.DataPagamento AS data_pagamento,
        COALESCE(MAX(v.TipoVacina), 'Sem categoria') AS categoria_vacina
    FROM pagamentos p
    LEFT JOIN vacinas_aplicadas va
           ON va.pagamento_id = p.Pagamentoid
    LEFT JOIN vacinas v
           ON v.Vacinaid = va.vacina_id
    GROUP BY p.Pagamentoid, p.Valor, p.DataPagamento
) t
GROUP BY t.categoria_vacina
ORDER BY total_faturado DESC;

-- ------------------------------------------------------------
-- CONSULTAS ÚTEIS
-- ------------------------------------------------------------

-- Total faturado por categoria (a view já traz isso):
-- SELECT * FROM vw_faturamento_por_categoria_vacina;

-- Versão simples, sem a view (uma linha por pagamento):
-- SELECT
--     v.TipoVacina                  AS categoria_vacina,
--     COUNT(DISTINCT p.Pagamentoid) AS quantidade_pagamentos,
--     SUM(p.Valor)                  AS total_faturado
-- FROM pagamentos p
-- JOIN vacinas_aplicadas va ON va.pagamento_id = p.Pagamentoid
-- JOIN vacinas v ON v.Vacinaid = va.vacina_id
-- GROUP BY v.TipoVacina
-- ORDER BY total_faturado DESC;

-- Faturamento por categoria em um período:
-- SELECT
--     v.TipoVacina AS categoria_vacina,
--     SUM(p.Valor) AS total_faturado
-- FROM pagamentos p
-- JOIN vacinas_aplicadas va ON va.pagamento_id = p.Pagamentoid
-- JOIN vacinas v ON v.Vacinaid = va.vacina_id
-- WHERE p.DataPagamento BETWEEN '2026-01-01' AND '2026-12-31'
-- GROUP BY v.TipoVacina
-- ORDER BY total_faturado DESC;
