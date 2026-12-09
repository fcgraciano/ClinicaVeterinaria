<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('veterinario'));
require_once __DIR__ . '/../includes/conexao.php';

$chavesAntigas = mysqli_query($conexao, "
    SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'consulta'
       AND REFERENCED_TABLE_NAME IN ('animal', 'veterinario')
     LIMIT 1
");
if (mysqli_num_rows($chavesAntigas)) {
    http_response_code(503);
    exit('Associe o prontuário antigo aos cadastros atuais antes de abrir as fichas.');
}

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

const PRONTUARIO_ANIMAIS = 'SELECT a.Animalid AS id_animal, a.Nome AS nome,
    a.Especie AS especie, a.Raca AS raca, a.DataNascimento AS data_nascimento,
    t.nome AS nome_tutor, t.telefone AS telefone_tutor
    FROM animais a LEFT JOIN tutores t ON t.id = a.tutor_id';

function get_animal($id)
{
    global $conexao;

    $statement = mysqli_prepare(
        $conexao,
        PRONTUARIO_ANIMAIS . ' WHERE a.Animalid = ?'
    );
    mysqli_stmt_bind_param($statement, 'i', $id);
    mysqli_stmt_execute($statement);

    $result = mysqli_stmt_get_result($statement);
    return mysqli_fetch_assoc($result);
}
