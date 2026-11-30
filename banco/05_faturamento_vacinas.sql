-- ============================================================
--  RELATÓRIO: FATURAMENTO POR CATEGORIA DE VACINA
--  Arquivo: banco/05_faturamento_vacinas.sql
--
--  Depende das tabelas dos módulos Financeiro/Prontuário:
--      pagamentos(Pagamentoid, Valor, DataPagamento, Animalid)
--      vacinas_aplicacadas(Aplicacaoid, TipoVacina, Valor,
--                          Pago, Pagamentoid, ...)
--
--  Rode depois do script que cria essas tabelas.
--  O nome usado como categoria é vacinas_aplicacadas.TipoVacina.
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
        COALESCE(MAX(va.TipoVacina), 'Sem categoria') AS categoria_vacina
    FROM pagamentos p
    LEFT JOIN vacinas_aplicacadas va
           ON va.Pagamentoid = p.Pagamentoid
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
--     va.TipoVacina              AS categoria_vacina,
--     COUNT(DISTINCT p.Pagamentoid) AS quantidade_pagamentos,
--     SUM(p.Valor)               AS total_faturado
-- FROM pagamentos p
-- JOIN vacinas_aplicacadas va ON va.Pagamentoid = p.Pagamentoid
-- GROUP BY va.TipoVacina
-- ORDER BY total_faturado DESC;

-- Faturamento por categoria em um período:
-- SELECT
--     va.TipoVacina AS categoria_vacina,
--     SUM(p.Valor)  AS total_faturado
-- FROM pagamentos p
-- JOIN vacinas_aplicacadas va ON va.Pagamentoid = p.Pagamentoid
-- WHERE p.DataPagamento BETWEEN '2026-01-01' AND '2026-12-31'
-- GROUP BY va.TipoVacina
-- ORDER BY total_faturado DESC;
