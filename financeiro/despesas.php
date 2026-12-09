<?php
require_once __DIR__ . '/_helpers.php';

$statusDisponiveis = ['pendente' => 'Pendente', 'paga' => 'Paga', 'anulada' => 'Anulada'];
$campos = ['descricao' => '', 'categoria' => 'Operacional', 'valor' => '', 'data_despesa' => date('Y-m-d'), 'status' => 'pendente'];
$esquema = fin_esquema($conexao);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$erro = '';
$_SESSION['despesas_token'] ??= bin2hex(random_bytes(32));

if ($esquema['despesas'] && $id) {
    $stmt = mysqli_prepare($conexao, 'SELECT descricao, categoria, valor, data_despesa, status FROM despesas WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $campos = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$campos) {
        http_response_code(404);
        exit('Despesa não encontrada.');
    }
}

if ($esquema['despesas'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['despesas_token'], $token)) {
        http_response_code(403);
        exit('Formulário expirado. Recarregue a página.');
    }

    foreach ($campos as $campo => $valorAtual) {
        $campos[$campo] = is_string($_POST[$campo] ?? null) ? trim($_POST[$campo]) : '';
    }
    $descricao = $campos['descricao'];
    $categoria = $campos['categoria'];
    $valor = str_replace(',', '.', $campos['valor']);
    $data = $campos['data_despesa'];
    $status = $campos['status'];

    if ($descricao === '' || mb_strlen($descricao) > 150 || $categoria === '' || mb_strlen($categoria) > 60
        || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $valor) || (float) $valor <= 0
        || !data_valida($data) || !isset($statusDisponiveis[$status])) {
        $erro = 'Confira a descrição, categoria, valor, data e situação da despesa.';
    } else {
        if ($id) {
            $stmt = mysqli_prepare($conexao, 'UPDATE despesas SET descricao = ?, categoria = ?, valor = ?, data_despesa = ?, status = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'sssssi', $descricao, $categoria, $valor, $data, $status, $id);
        } else {
            $usuarioId = (int) $_SESSION['usuario_id'];
            $stmt = mysqli_prepare($conexao, 'INSERT INTO despesas (descricao, categoria, valor, data_despesa, status, usuario_id) VALUES (?, ?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'sssssi', $descricao, $categoria, $valor, $data, $status, $usuarioId);
        }
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        header('Location: despesas.php?salvo=1', true, 303);
        exit;
    }
}

$despesas = $esquema['despesas']
    ? mysqli_query($conexao, 'SELECT id, descricao, categoria, valor, data_despesa, status FROM despesas ORDER BY data_despesa DESC, id DESC')
    : null;

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'despesas', 'Despesas');
?>

<?php if (!$despesas): ?>
    <p class="alert alert-warning">Execute o script banco/06_financeiro.sql para habilitar despesas.</p>
<?php else: ?>
    <?php if ($erro !== ''): ?>
        <p class="alert alert-danger"><?= h($erro) ?></p>
    <?php elseif (isset($_GET['salvo'])): ?>
        <p class="alert alert-success">Despesa salva.</p>
    <?php endif; ?>
    <form class="card card-body mb-4" method="post">
        <h2 class="h5"><?= $id ? 'Editar despesa' : 'Nova despesa' ?></h2>
        <input type="hidden" name="token" value="<?= h($_SESSION['despesas_token']) ?>">
        <div class="row g-3">
            <?php foreach ([
                'descricao' => ['Descrição', 'text', 'maxlength="150"'],
                'categoria' => ['Categoria', 'text', 'maxlength="60"'],
                'valor' => ['Valor (R$)', 'text', 'inputmode="decimal"'],
                'data_despesa' => ['Data', 'date', ''],
            ] as $nome => [$rotulo, $tipo, $atributos]): ?>
                <div class="col-md">
                    <label class="form-label" for="<?= $nome ?>"><?= $rotulo ?></label>
                    <input class="form-control" id="<?= $nome ?>" name="<?= $nome ?>" type="<?= $tipo ?>"
                           value="<?= h($campos[$nome]) ?>" <?= $atributos ?> required>
                </div>
            <?php endforeach; ?>
            <div class="col-md">
                <label class="form-label" for="status">Situação</label>
                <select class="form-select" id="status" name="status">
                    <?php foreach ($statusDisponiveis as $status => $rotulo): ?>
                        <option value="<?= $status ?>" <?= $campos['status'] === $status ? 'selected' : '' ?>><?= $rotulo ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mt-3">
            <button class="btn btn-success" type="submit">Salvar despesa</button>
            <?php if ($id): ?><a class="btn btn-outline-secondary" href="despesas.php">Cancelar</a><?php endif; ?>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Data</th><th>Descrição</th><th>Categoria</th><th>Valor</th><th>Situação</th><th>Ações</th></tr></thead>
            <tbody>
                <?php if (!mysqli_num_rows($despesas)): ?>
                    <tr><td colspan="6">Nenhuma despesa cadastrada.</td></tr>
                <?php endif; ?>
                <?php while ($despesa = mysqli_fetch_assoc($despesas)): ?>
                    <tr>
                        <td><?= h(data_br($despesa['data_despesa'])) ?></td>
                        <td><?= h($despesa['descricao']) ?></td>
                        <td><?= h($despesa['categoria']) ?></td>
                        <td><?= h(moeda_br($despesa['valor'])) ?></td>
                        <td><?= h($statusDisponiveis[$despesa['status']] ?? $despesa['status']) ?></td>
                        <td><a href="despesas.php?id=<?= (int) $despesa['id'] ?>">Editar</a></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
