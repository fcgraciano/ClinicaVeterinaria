<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$recebidoId = (int) ($_SESSION['pagamento_vacina_recebido'] ?? 0);
unset($_SESSION['pagamento_vacina_recebido']);
$mensagem = $recebidoId > 0 ? 'Pagamento da vacina #' . $recebidoId . ' recebido com sucesso.' : '';
$tipoMensagem = 'success';

// 1. Anulação de pagamento (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['anular_id']) && $esquema['pagamentos']) {
    $idAnular = (int) $_POST['anular_id'];
    $motivo = trim((string) ($_POST['motivo_anulacao'] ?? ''));
    if ($motivo === '') {
        $motivo = 'Anulado pelo usuário';
    }

    mysqli_begin_transaction($conexao);
    try {
        $stmtAnular = mysqli_prepare(
            $conexao,
            "UPDATE pagamentos
                SET status = 'anulado', motivo_anulacao = ?, anulado_em = NOW()
              WHERE id = ? AND status = 'pago'"
        );
        mysqli_stmt_bind_param($stmtAnular, 'si', $motivo, $idAnular);
        mysqli_stmt_execute($stmtAnular);
        $afetadas = mysqli_stmt_affected_rows($stmtAnular);
        mysqli_stmt_close($stmtAnular);

        if ($afetadas > 0) {
            $vacinaInfo = fin_detectar_vacinas($conexao);
            if ($vacinaInfo !== null && $vacinaInfo['esquema'] === 'padrao') {
                $stmtVac = mysqli_prepare(
                    $conexao,
                    'UPDATE vacinas_aplicadas SET pago = 0, pagamento_id = NULL WHERE pagamento_id = ?'
                );
                if ($stmtVac) {
                    mysqli_stmt_bind_param($stmtVac, 'i', $idAnular);
                    mysqli_stmt_execute($stmtVac);
                    mysqli_stmt_close($stmtVac);
                }
            }
            mysqli_commit($conexao);
            $mensagem = 'Pagamento #' . $idAnular . ' anulado com sucesso.';
        } else {
            mysqli_rollback($conexao);
            $mensagem = 'Não foi possível anular este pagamento (ele pode já estar anulado).';
            $tipoMensagem = 'warning';
        }
    } catch (Throwable $e) {
        mysqli_rollback($conexao);
        $mensagem = 'Erro ao anular pagamento: ' . $e->getMessage();
        $tipoMensagem = 'danger';
    }
}

// 2. Filtros de consulta (GET)
$dataInicio = trim((string) ($_GET['data_inicio'] ?? ''));
$dataFim    = trim((string) ($_GET['data_fim'] ?? ''));
$categoria  = trim((string) ($_GET['categoria'] ?? ''));
$forma      = trim((string) ($_GET['forma_pagamento'] ?? ''));
$status     = trim((string) ($_GET['status'] ?? ''));
$busca      = trim((string) ($_GET['busca'] ?? ''));
$tutorId    = (int) ($_GET['tutor_id'] ?? 0);
$animalId   = (int) ($_GET['animal_id'] ?? 0);

$consulta = fin_consultar_pagamentos($conexao, [
    'data_inicio'     => $dataInicio,
    'data_fim'        => $dataFim,
    'categoria'       => $categoria,
    'forma_pagamento' => $forma,
    'status'          => $status,
    'busca'           => $busca,
    'tutor_id'        => $tutorId,
    'animal_id'       => $animalId,
]);

$pagamentos   = $consulta['registros'];
$totalPago    = $consulta['total_pago'];
$qtdPago      = $consulta['qtd_pago'];
$totalAnulado = $consulta['total_anulado'];
$qtdAnulado   = $consulta['qtd_anulado'];

$categoriasDisponiveis = fin_categorias($conexao);
$formasDisponiveis = fin_formas_pagamento();

$tutoresDisponiveis = [];
if ($esquema['tutores']) {
    $resTut = mysqli_query($conexao, 'SELECT id, nome FROM tutores ORDER BY nome ASC');
    if ($resTut) {
        $tutoresDisponiveis = mysqli_fetch_all($resTut, MYSQLI_ASSOC);
    }
}

$animaisDisponiveis = [];
if ($esquema['animais']) {
    $resAni = mysqli_query($conexao, "SELECT {$esquema['animais_chave']} AS id, nome AS nome FROM animais ORDER BY nome ASC");
    if ($resAni) {
        $animaisDisponiveis = mysqli_fetch_all($resAni, MYSQLI_ASSOC);
    }
}

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'historico', 'Histórico, Recibos e Anulações', 'Consulte pagamentos, emita comprovantes ou realize estornos');
?>

<?php if ($mensagem !== ''): ?>
    <div class="alert alert-<?= h($tipoMensagem) ?> alert-dismissible fade show" role="alert">
        <?= h($mensagem) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<form method="GET" class="card card-body mb-4 shadow-sm">
    <div class="row g-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label">Data inicial</label>
            <input type="date" name="data_inicio" class="form-control" value="<?= h($dataInicio) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">Data final</label>
            <input type="date" name="data_fim" class="form-control" value="<?= h($dataFim) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label">Categoria</label>
            <select name="categoria" class="form-select">
                <option value="">Todas</option>
                <?php foreach ($categoriasDisponiveis as $cat): ?>
                    <option value="<?= h($cat) ?>" <?= $categoria === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Forma</label>
            <select name="forma_pagamento" class="form-select" <?= !$esquema['col_forma'] ? 'disabled' : '' ?>>
                <option value="">Todas</option>
                <?php foreach ($formasDisponiveis as $fp): ?>
                    <option value="<?= h($fp) ?>" <?= $forma === $fp ? 'selected' : '' ?>><?= h($fp) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">Todos</option>
                <option value="pago" <?= $status === 'pago' ? 'selected' : '' ?>>Pago</option>
                <option value="anulado" <?= $status === 'anulado' ? 'selected' : '' ?>>Anulado</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Buscar descrição</label>
            <input type="text" name="busca" class="form-control" placeholder="Ex: Thor, V10" value="<?= h($busca) ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Tutor</label>
            <select name="tutor_id" class="form-select" <?= !$esquema['col_tutor_id'] ? 'disabled' : '' ?>>
                <option value="0">Todos os tutores</option>
                <?php foreach ($tutoresDisponiveis as $tut): ?>
                    <option value="<?= (int) $tut['id'] ?>" <?= $tutorId === (int) $tut['id'] ? 'selected' : '' ?>>
                        <?= h($tut['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Animal</label>
            <select name="animal_id" class="form-select" <?= !$esquema['col_animal_id'] ? 'disabled' : '' ?>>
                <option value="0">Todos os animais</option>
                <?php foreach ($animaisDisponiveis as $ani): ?>
                    <option value="<?= (int) $ani['id'] ?>" <?= $animalId === (int) $ani['id'] ? 'selected' : '' ?>>
                        <?= h($ani['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="mt-3 d-flex justify-content-between flex-wrap gap-2">
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
            <a href="historico.php" class="btn btn-outline-secondary btn-sm">Limpar filtros</a>
        </div>
        <a href="registrar_pagamento.php" class="btn btn-success btn-sm">
            <i class="bi bi-plus-circle"></i> Novo Pagamento
        </a>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-success shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Total Pago (<?= (int) $qtdPago ?> registro<?= $qtdPago === 1 ? '' : 's' ?>)</div>
                <div class="h4 mb-0 text-success"><?= h(moeda_br($totalPago)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-danger shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Total Anulado (<?= (int) $qtdAnulado ?> registro<?= $qtdAnulado === 1 ? '' : 's' ?>)</div>
                <div class="h4 mb-0 text-danger"><?= h(moeda_br($totalAnulado)) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="table-responsive card shadow-sm">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th>ID</th>
                <th>Data</th>
                <th>Descrição</th>
                <th>Categoria</th>
                <th>Forma</th>
                <th>Valor</th>
                <th>Status</th>
                <th class="text-end">Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($pagamentos)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        Nenhum pagamento encontrado para os filtros selecionados.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($pagamentos as $item): ?>
                    <tr id="pagamento-<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $recebidoId ? 'class="table-success"' : '' ?>>
                        <td>#<?= (int) $item['id'] ?></td>
                        <td><?= h(data_br($item['data_pagamento'])) ?></td>
                        <td>
                            <?= h($item['descricao']) ?>
                            <?php if (!empty($item['animal_nome']) || !empty($item['tutor_nome'])): ?>
                                <div class="small text-muted">
                                    <?php if (!empty($item['animal_nome'])): ?>
                                        Animal: <?= h($item['animal_nome']) ?>
                                    <?php endif; ?>
                                    <?php if (!empty($item['tutor_nome'])): ?>
                                        <?= !empty($item['animal_nome']) ? '·' : '' ?> Tutor: <?= h($item['tutor_nome']) ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if ((float) $item['desconto'] > 0): ?>
                                <div class="small text-muted">Desconto aplicado: <?= h(moeda_br($item['desconto'])) ?></div>
                            <?php endif; ?>
                            <?php if ($item['status'] === 'anulado' && !empty($item['motivo_anulacao'])): ?>
                                <div class="small text-danger">Motivo: <?= h($item['motivo_anulacao']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= h($item['categoria']) ?></td>
                        <td><?= h($item['forma_pagamento']) ?></td>
                        <td class="fw-semibold"><?= h(moeda_br($item['valor'])) ?></td>
                        <td>
                            <?php if ($item['status'] === 'pago'): ?>
                                <span class="badge bg-success">Pago</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Anulado</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="recibo.php?id=<?= (int) $item['id'] ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-printer"></i> Recibo
                            </a>
                            <?php if ($item['status'] === 'pago'): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirmarAnulacao(this);">
                                    <input type="hidden" name="anular_id" value="<?= (int) $item['id'] ?>">
                                    <input type="hidden" name="motivo_anulacao" value="">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Anular</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
function confirmarAnulacao(form) {
    const motivo = prompt('Informe o motivo da anulação:', 'Lançamento incorreto');
    if (motivo === null) {
        return false;
    }
    form.motivo_anulacao.value = motivo.trim() || 'Anulado pelo usuário';
    return true;
}
</script>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
