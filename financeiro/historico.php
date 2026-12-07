<?php
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/conexao.php';
$conn = $conexao;
//correção do erro com a conexão php 

$mensagem = '';
$tipoMensagem = 'success';
// Atualizacao de status para anulado
// 1. Anulação de pagamento (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['anular_id'])) {
    $idAnular = (int) $_POST['anular_id'];
    $motivo = trim($_POST['motivo_anulacao'] ?? 'Anulado pelo usuário');

    $stmtAnular = $conn->prepare(
        "UPDATE pagamentos
         SET status = 'anulado', motivo_anulacao = ?, anulado_em = NOW()
         WHERE id = ? AND status = 'pago'"
    );
    $stmtAnular->bind_param('si', $motivo, $idAnular);

    if ($stmtAnular->execute() && $stmtAnular->affected_rows > 0) {
        $stmtSyncVacina = $conn->prepare(
            'UPDATE vacinas_aplicadas SET pago = 0, pagamento_id = NULL WHERE pagamento_id = ?'
        );
        if ($stmtSyncVacina) {
            $stmtSyncVacina->bind_param('i', $idAnular);
            $stmtSyncVacina->execute();
            $stmtSyncVacina->close();
        }
        $mensagem = 'Pagamento anulado com sucesso.';
    } else {
        $mensagem = 'Não foi possível anular este pagamento (ele pode já estar anulado).';
        $tipoMensagem = 'warning';
    }
    $stmtAnular->close();
}
// Filtros por data, categoria e status
// 2. Filtros de consulta (GET)
$dataInicio = $_GET['data_inicio'] ?? '';
$dataFim    = $_GET['data_fim'] ?? '';
$categoria  = $_GET['categoria'] ?? '';
$status     = $_GET['status'] ?? '';

$where  = [];
$params = [];
$types  = '';

if ($dataInicio !== '') {
    $where[]  = 'data_pagamento >= ?';
    $params[] = $dataInicio;
    $types   .= 's';
}
if ($dataFim !== '') {
    $where[]  = 'data_pagamento <= ?';
    $params[] = $dataFim;
    $types   .= 's';
}
if ($categoria !== '') {
    $where[]  = 'categoria = ?';
    $params[] = $categoria;
    $types   .= 's';
}
if ($status !== '') {
    $where[]  = 'status = ?';
    $params[] = $status;
    $types   .= 's';
}

$sql = 'SELECT id, descricao, categoria, valor, data_pagamento, status, motivo_anulacao, anulado_em FROM pagamentos';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY data_pagamento DESC, id DESC';

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$resultado = $stmt->get_result();
$pagamentos = $resultado->fetch_all(MYSQLI_ASSOC);
$stmt->close();


$categoriasRes = $conn->query('SELECT DISTINCT categoria FROM pagamentos ORDER BY categoria ASC');
$categoriasDisponiveis = $categoriasRes ? $categoriasRes->fetch_all(MYSQLI_ASSOC) : [];


$totalPago = 0.0;
$qtdPago = 0;
$totalAnulado = 0.0;
$qtdAnulado = 0;

foreach ($pagamentos as $p) {
    if ($p['status'] === 'pago') {
        $totalPago += (float) $p['valor'];
        $qtdPago++;
    } else {
        $totalAnulado += (float) $p['valor'];
        $qtdAnulado++;
    }
}

?>
<?php include __DIR__ . '/../includes/cabecalho.php'; ?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Histórico e Controle de Pagamentos</h1>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">Voltar ao Financeiro</a>
    </div>

    <?php if ($mensagem !== ''): ?>
        <div class="alert alert-<?= $tipoMensagem ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif; ?>

    <!-- Filtros -->
    <form method="GET" class="card card-body mb-4 shadow-sm">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Data inicial</label>
                <input type="date" name="data_inicio" class="form-control" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Data final</label>
                <input type="date" name="data_fim" class="form-control" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Categoria</label>
                <select name="categoria" class="form-select">
                    <option value="">Todas</option>
                    <?php foreach ($categoriasDisponiveis as $cat): ?>
                        <?php $nomeCat = $cat['categoria']; ?>
                        <option value="<?= htmlspecialchars($nomeCat, ENT_QUOTES, 'UTF-8') ?>" <?= $categoria === $nomeCat ? 'selected' : '' ?>>
                            <?= htmlspecialchars($nomeCat, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">Todos</option>
                    <option value="pago" <?= $status === 'pago' ? 'selected' : '' ?>>Pago</option>
                    <option value="anulado" <?= $status === 'anulado' ? 'selected' : '' ?>>Anulado</option>
                </select>
            </div>
        </div>
        <div class="mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
            <a href="historico.php" class="btn btn-outline-secondary btn-sm">Limpar filtros</a>
        </div>
    </form>

   <!-- Resumo -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card border-success shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Pago (<?= $qtdPago ?> registro<?= $qtdPago === 1 ? '' : 's' ?>)</div>
                    <div class="h4 mb-0 text-success">R$ <?= number_format($totalPago, 2, ',', '.') ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-danger shadow-sm">
                <div class="card-body">
                    <div class="text-muted small">Total Anulado (<?= $qtdAnulado ?> registro<?= $qtdAnulado === 1 ? '' : 's' ?>)</div>
                    <div class="h4 mb-0 text-danger">R$ <?= number_format($totalAnulado, 2, ',', '.') ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabela de histórico -->
    <div class="table-responsive card shadow-sm">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Data</th>
                    <th>Descrição</th>
                    <th>Categoria</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th class="text-end">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pagamentos)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">
                            Nenhum pagamento encontrado para os filtros selecionados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pagamentos as $item): ?>
                        <tr>
                            <td><?= date('d/m/Y', strtotime($item['data_pagamento'])) ?></td>
                            <td>
                                <?= htmlspecialchars($item['descricao'], ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($item['status'] === 'anulado' && !empty($item['motivo_anulacao'])): ?>
                                    <div class="small text-muted">
                                        Motivo: <?= htmlspecialchars($item['motivo_anulacao'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($item['categoria'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td>R$ <?= number_format((float) $item['valor'], 2, ',', '.') ?></td>
                            <td>
                                <?php if ($item['status'] === 'pago'): ?>
                                    <span class="badge bg-success">Pago</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($item['status'] === 'pago'): ?>
                                    <form method="POST" class="d-inline" onsubmit="return confirmarAnulacao(this);">
                                        <input type="hidden" name="anular_id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="motivo_anulacao" value="">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Anular</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function confirmarAnulacao(form) {
    const motivo = prompt('Informe o motivo da anulação (opcional):', 'Lançamento incorreto');
    if (motivo === null) {
        return false; // cancelou
    }
    form.motivo_anulacao.value = motivo.trim() || 'Anulado pelo usuário';
    return true;
}
</script>

<?php include __DIR__ . '/../includes/rodape.php'; ?>