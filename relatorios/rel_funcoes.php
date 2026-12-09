<?php
// Funções auxiliares do módulo de Relatórios (PHP procedural + mysqli).
// As funções h(), data_br() e moeda_br() já existem em includes/funcoes.php.

// Executa um SELECT com prepared statement e devolve todas as linhas.
// $tipos: tipo de cada parâmetro ('s' texto, 'i' inteiro). Ex.: 'ss'
function rel_consultar($conexao, $sql, $tipos = '', $parametros = array())
{
    $stmt = mysqli_prepare($conexao, $sql);
    if ($tipos !== '') {
        mysqli_stmt_bind_param($stmt, $tipos, ...$parametros);
    }
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
    $linhas = mysqli_fetch_all($resultado, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $linhas;
}

// Lê uma data (AAAA-MM-DD) da URL; se não existir ou for inválida, usa o padrão
function rel_ler_data($campo, $padrao)
{
    $valor = isset($_GET[$campo]) ? trim($_GET[$campo]) : '';
    return data_valida($valor) ? $valor : $padrao;
}

// Lê um número inteiro (0 ou mais) da URL; se for inválido, usa o padrão
function rel_ler_int($campo, $padrao)
{
    if (!isset($_GET[$campo])) {
        return $padrao;
    }
    $valor = filter_var($_GET[$campo], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
    return $valor === false ? $padrao : $valor;
}

// Lê o mês (AAAA-MM) da URL e devolve array(mes, primeiro_dia, primeiro_dia_do_mes_seguinte)
function rel_intervalo_mes()
{
    $mes = isset($_GET['mes']) ? $_GET['mes'] : date('Y-m');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
        $mes = date('Y-m');
    }
    $inicio = $mes . '-01';
    $fim = date('Y-m-d', strtotime($inicio . ' +1 month'));
    return array($mes, $inicio, $fim);
}

// Mostra quantidades do estoque sem zeros sobrando (10,000 -> 10 | 2,500 -> 2,5)
function rel_quantidade($valor)
{
    $texto = number_format((float) $valor, 3, ',', '.');
    return rtrim(rtrim($texto, '0'), ',');
}

// Mensagem mostrada quando a tabela pagamentos ainda não está no formato do Financeiro
// (o 00_criar_banco.sql e o 06_financeiro.sql criam tabelas com esse nome em formatos diferentes).
function rel_aviso_pagamentos()
{
    return 'O faturamento depende da tabela pagamentos do módulo Financeiro (banco/06_financeiro.sql), '
         . 'que não está no formato esperado neste banco. Isso será resolvido na junção dos módulos.';
}
