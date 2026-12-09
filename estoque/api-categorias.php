<?php
require_once __DIR__ . '/../includes/autenticacao.php';
if (!usuario_tem_role('estoque')) {
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code(usuario_logado() ? 403 : 401);
    echo json_encode(['erro' => 'Acesso restrito ao estoque.']);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function responderCadastroCategoria(int $status, array $dados): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderCadastroCategoria(405, ['erro' => 'Método não permitido.']);
}


$token = $_SESSION['cadastro_categoria_token'] ?? '';
session_write_close();
$tokenEnviado = $_POST['token'] ?? '';
if ($token === '' || !is_string($tokenEnviado) || !hash_equals($token, $tokenEnviado)) {
    responderCadastroCategoria(403, ['erro' => 'Sessão do formulário inválida. Recarregue a página.']);
}

$nomeEnviado = $_POST['nome'] ?? '';
$nome = is_string($nomeEnviado) ? trim($nomeEnviado) : '';
if (!preg_match('/\A(?=.*\S)[^\p{C}]{1,100}\z/u', $nome)) {
    responderCadastroCategoria(422, ['erro_nome' => 'Informe um nome válido com até 100 caracteres.']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    require __DIR__ . '/../includes/conexao.php';
    $consulta = mysqli_prepare($conexao, 'INSERT INTO categorias (nome) VALUES (?)');
    try {
        mysqli_stmt_bind_param($consulta, 's', $nome);
        mysqli_stmt_execute($consulta);
        $id = mysqli_insert_id($conexao);
    } finally {
        mysqli_stmt_close($consulta);
    }

    responderCadastroCategoria(201, ['id' => $id, 'nome' => $nome, 'mensagem' => 'Categoria cadastrada com sucesso.']);
} catch (mysqli_sql_exception $excecao) {
    if ($excecao->getCode() === 1062) {
        responderCadastroCategoria(409, ['erro_nome' => 'Já existe uma categoria com esse nome.']);
    }
    error_log($excecao->getMessage());
    responderCadastroCategoria(500, ['erro' => 'Não foi possível cadastrar a categoria. Tente novamente.']);
}
