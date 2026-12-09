<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/funcoes.php';
require_once __DIR__ . '/rel_funcoes.php';
require_once __DIR__ . '/rel_consultas.php';
exigir_role(array('financeiro'));

// Exporta o faturamento mensal em CSV para o contador.
// Separador ';' e BOM no início para o Excel abrir os acentos corretamente.
list($mes, $inicio, $fim) = rel_intervalo_mes();
try {
    $linhas = rel_faturamento_categoria($conexao, $inicio, $fim);
} catch (mysqli_sql_exception $e) {
    exit(rel_aviso_pagamentos());
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="faturamento_' . $mes . '.csv"');

$saida = fopen('php://output', 'w');
fwrite($saida, "\xEF\xBB\xBF");
fputcsv($saida, array('Categoria', 'Pagamentos', 'Total (R$)'), ';');

$total = 0;
foreach ($linhas as $l) {
    fputcsv($saida, array($l['categoria'], $l['qtd'], number_format($l['total'], 2, ',', '')), ';');
    $total += $l['total'];
}
fputcsv($saida, array('Total do mês', '', number_format($total, 2, ',', '')), ';');
fclose($saida);
