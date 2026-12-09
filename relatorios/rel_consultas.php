<?php
// Todas as consultas SQL do módulo de Relatórios ficam neste arquivo.
// Cada função recebe a $conexao criada em includes/conexao.php.

// Faturamento por dia (só pagamentos com status 'pago'; anulados ficam de fora)
function rel_faturamento_diario($conexao, $inicio, $fim)
{
    $sql = "SELECT data_pagamento AS dia, COUNT(*) AS qtd, SUM(valor) AS total
            FROM pagamentos
            WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
            GROUP BY data_pagamento
            ORDER BY data_pagamento";
    return rel_consultar($conexao, $sql, 'ss', array($inicio, $fim));
}

// Faturamento por categoria (consulta, vacina, exame...) em [inicio, fim)
function rel_faturamento_categoria($conexao, $inicio, $fim_exclusivo)
{
    $sql = "SELECT categoria, COUNT(*) AS qtd, SUM(valor) AS total
            FROM pagamentos
            WHERE status = 'pago' AND data_pagamento >= ? AND data_pagamento < ?
            GROUP BY categoria
            ORDER BY total DESC";
    return rel_consultar($conexao, $sql, 'ss', array($inicio, $fim_exclusivo));
}

// Produtos cujo saldo (entradas - saídas de todos os lotes) está no mínimo ou abaixo dele
function rel_estoque_baixo($conexao)
{
    $sql = "SELECT p.nome AS produto, c.nome AS categoria, p.estoque_minimo,
                   COALESCE(SUM(CASE WHEN m.tipo = 'entrada' THEN m.quantidade
                                     WHEN m.tipo = 'saida' THEN -m.quantidade
                                     ELSE 0 END), 0) AS saldo
            FROM produtos p
            JOIN categorias c ON c.id = p.categoria_id
            LEFT JOIN lotes l ON l.produto_id = p.id
            LEFT JOIN movimentacoes m ON m.lote_id = l.id
            GROUP BY p.id, p.nome, c.nome, p.estoque_minimo
            HAVING saldo <= p.estoque_minimo
            ORDER BY saldo, p.nome";
    return rel_consultar($conexao, $sql);
}

// Lotes vencidos ou que vencem até a data limite e ainda têm saldo
function rel_lotes_vencendo($conexao, $limite)
{
    $sql = "SELECT p.nome AS produto, l.numero_lote, l.data_validade, l.status,
                   COALESCE(SUM(CASE WHEN m.tipo = 'entrada' THEN m.quantidade
                                     WHEN m.tipo = 'saida' THEN -m.quantidade
                                     ELSE 0 END), 0) AS saldo
            FROM lotes l
            JOIN produtos p ON p.id = l.produto_id
            LEFT JOIN movimentacoes m ON m.lote_id = l.id
            WHERE l.data_validade IS NOT NULL AND l.data_validade <= ?
            GROUP BY l.id, p.nome, l.numero_lote, l.data_validade, l.status
            HAVING saldo > 0
            ORDER BY l.data_validade, p.nome";
    return rel_consultar($conexao, $sql, 's', array($limite));
}

// Produtos com mais saídas nos últimos 30 dias
function rel_produtos_mais_saidas($conexao)
{
    $sql = "SELECT p.nome AS produto, COUNT(*) AS movimentacoes, SUM(m.quantidade) AS total_saida
            FROM movimentacoes m
            JOIN lotes l ON l.id = m.lote_id
            JOIN produtos p ON p.id = l.produto_id
            WHERE m.tipo = 'saida' AND m.data_movimentacao >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY p.id, p.nome
            ORDER BY total_saida DESC, p.nome
            LIMIT 10";
    return rel_consultar($conexao, $sql);
}

// Vacinas com a próxima dose vencida ou perto de vencer (usa a view criada em banco/04_vacinas.sql)
function rel_vacinas_pendentes($conexao, $dias)
{
    $sql = "SELECT animal, especie, tutor, tutor_telefone, vacina,
                   data_proxima_dose, dias_para_vencer, situacao
            FROM vw_vacinas_a_vencer
            WHERE dias_para_vencer <= ?
            ORDER BY dias_para_vencer, animal";
    return rel_consultar($conexao, $sql, 'i', array($dias));
}
