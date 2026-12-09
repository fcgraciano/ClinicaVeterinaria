<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('veterinario'));
require_once __DIR__ . '/../includes/conexao.php';

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function get_animal($id)
{
    global $conexao;

    $statement = mysqli_prepare(
        $conexao,
        'SELECT * FROM animal WHERE id_animal = ?'
    );
    mysqli_stmt_bind_param($statement, 'i', $id);
    mysqli_stmt_execute($statement);

    $result = mysqli_stmt_get_result($statement);
    return mysqli_fetch_assoc($result);
}
