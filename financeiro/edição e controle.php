
<?php
session_start();

// CONEXÃO COM O BANCO
$conexao = mysqli_connect(
    "localhost",
    "root",
    "",
    "clinica_patas_cia"
);

if (!$conexao) {
    die("Erro na conexão com o banco de dados.");
}

// CONTROLE DE ACESSO
// Quando existir login, liberar somente administrador
// e funcionários do setor financeiro.
//
// Exemplo:
// if (!isset($_SESSION['perfil']) ||
//     !in_array($_SESSION['perfil'], ['Administrador', 'Financeiro'])) {
//     http_response_code(403);
//     die("Acesso não autorizado.");
// }

// CRIAR TOKEN DE SEGURANÇA
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

$mensagem = "";
$erro = "";

// VALIDAR TOKEN
function validarToken() {
    return isset($_POST['token'], $_SESSION['token'])
        && hash_equals($_SESSION['token'], $_POST['token']);
}

// EXCLUIR REGISTRO
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['excluir'])) {

    if (!validarToken()) {
        die("Solicitação inválida.");
    }

    $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);

    if (!$id || $id <= 0) {
        die("ID inválido.");
    }

    $sql = "DELETE FROM despesas WHERE id = ?";
    $stmt = mysqli_prepare($conexao, $sql);

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    if (mysqli_stmt_affected_rows($stmt) > 0) {
        header("Location: editar_excluir.php?mensagem=excluido");
        exit;
    } else {
        $erro = "Despesa não encontrada.";
    }

    mysqli_stmt_close($stmt);
}

// EDITAR REGISTRO
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['editar'])) {

    if (!validarToken()) {
        die("Solicitação inválida.");
    }

    $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
    $descricao = trim($_POST['descricao']);
    $valor = $_POST['valor'];
    $data = $_POST['data_despesa'];
    $status = $_POST['status'];

    // VALIDAR DADOS
    $dataValida = DateTime::createFromFormat('Y-m-d', $data);

    if (!$id || $id <= 0) {
        $erro = "ID inválido.";
    } elseif ($descricao === "" || strlen($descricao) > 150) {
        $erro = "Descrição inválida.";
    } elseif (!is_numeric($valor) ||
              !is_finite((float)$valor) ||
              (float)$valor <= 0) {
        $erro = "Informe um valor válido.";
    } elseif (!$dataValida ||
              $dataValida->format('Y-m-d') !== $data) {
        $erro = "Data inválida.";
    } elseif (!in_array($status, ['Pendente', 'Paga'])) {
        $erro = "Status inválido.";
    }

    if ($erro === "") {

        $sql = "UPDATE despesas
                SET descricao = ?,
                    valor = ?,
                    data_despesa = ?,
                    status = ?
                WHERE id = ?";

        $stmt = mysqli_prepare($conexao, $sql);

        mysqli_stmt_bind_param(
            $stmt,
            "sdssi",
            $descricao,
            $valor,
            $data,
            $status,
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            if (mysqli_stmt_affected_rows($stmt) >= 0) {
                header("Location: editar_excluir.php?mensagem=editado");
                exit;
            }
        } else {
            $erro = "Erro ao atualizar a despesa.";
        }

        mysqli_stmt_close($stmt);
    }
}

// MENSAGENS
if (isset($_GET['mensagem'])) {
    if ($_GET['mensagem'] === 'editado') {
        $mensagem = "Despesa atualizada com sucesso!";
    }

    if ($_GET['mensagem'] === 'excluido') {
        $mensagem = "Despesa excluída com sucesso!";
    }
}

// BUSCAR DESPESA PARA EDIÇÃO
$despesaEditar = null;

if (isset($_GET['editar'])) {

    $id = filter_var($_GET['editar'], FILTER_VALIDATE_INT);

    if ($id && $id > 0) {

        $sql = "SELECT * FROM despesas WHERE id = ?";
        $stmt = mysqli_prepare($conexao, $sql);

        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);

        $resultado = mysqli_stmt_get_result($stmt);
        $despesaEditar = mysqli_fetch_assoc($resultado);

        mysqli_stmt_close($stmt);
    }
}

// LISTAR DESPESAS
$sql = "SELECT * FROM despesas ORDER BY data_despesa DESC";
$resultado = mysqli_query($conexao, $sql);

?>

<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <title>Editar e Excluir Despesas</title>
</head>

<body>

<h1>Clínica Veterinária Patas & Cia</h1>

<h2>Controle de Despesas</h2>

<?php if ($mensagem !== "") { ?>
    <p style="color: green;">
        <?php echo htmlspecialchars($mensagem); ?>
    </p>
<?php } ?>

<?php if ($erro !== "") { ?>
    <p style="color: red;">
        <?php echo htmlspecialchars($erro); ?>
    </p>
<?php } ?>

<?php if ($despesaEditar) { ?>

    <h2>Editar Despesa</h2>

    <form method="POST">

        <input type="hidden" name="token"
               value="<?php echo $_SESSION['token']; ?>">

        <input type="hidden" name="id"
               value="<?php echo $despesaEditar['id']; ?>">

        <label>Descrição:</label><br>

        <input type="text" name="descricao"
               maxlength="150" required
               value="<?php echo htmlspecialchars(
                   $despesaEditar['descricao']
               ); ?>">

        <br><br>

        <label>Valor:</label><br>

        <input type="number" name="valor"
               step="0.01" min="0.01" required
               value="<?php echo htmlspecialchars(
                   $despesaEditar['valor']
               ); ?>">

        <br><br>

        <label>Data:</label><br>

        <input type="date" name="data_despesa"
               required
               value="<?php echo $despesaEditar['data_despesa']; ?>">

        <br><br>

        <label>Status:</label><br>

        <select name="status" required>

            <option value="Pendente"
                <?php if ($despesaEditar['status'] == 'Pendente')
                    echo 'selected'; ?>>
                Pendente
            </option>

            <option value="Paga"
                <?php if ($despesaEditar['status'] == 'Paga')
                    echo 'selected'; ?>>
                Paga
            </option>

        </select>

        <br><br>

        <button type="submit" name="editar">
            Salvar Alterações
        </button>

        <a href="editar_excluir.php">Cancelar</a>

    </form>

    <hr>

<?php } ?>

<h2>Despesas Cadastradas</h2>

<table border="1" cellpadding="10">

    <tr>
        <th>ID</th>
        <th>Descrição</th>
        <th>Valor</th>
        <th>Data</th>
        <th>Status</th>
        <th>Ações</th>
    </tr>

    <?php while ($despesa = mysqli_fetch_assoc($resultado)) { ?>

        <tr>

            <td><?php echo $despesa['id']; ?></td>

            <td>
                <?php echo htmlspecialchars($despesa['descricao']); ?>
            </td>

            <td>
                R$ <?php echo number_format(
                    $despesa['valor'], 2, ',', '.'
                ); ?>
            </td>

            <td>
                <?php echo date(
                    'd/m/Y',
                    strtotime($despesa['data_despesa'])
                ); ?>
            </td>

            <td><?php echo $despesa['status']; ?></td>

            <td>

                <a href="editar_excluir.php?editar=<?php
                    echo $despesa['id']; ?>">
                    Editar
                </a>

                |

                <form method="POST"
                      style="display:inline;"
                      onsubmit="return confirm(
                          'Deseja realmente excluir esta despesa?'
                      );">

                    <input type="hidden" name="token"
                           value="<?php echo $_SESSION['token']; ?>">

                    <input type="hidden" name="id"
                           value="<?php echo $despesa['id']; ?>">

                    <button type="submit" name="excluir">
                        Excluir
                    </button>

                </form>

            </td>

        </tr>

    <?php } ?>

</table>

</body>
</html>

<?php
mysqli_close($conexao);
?>