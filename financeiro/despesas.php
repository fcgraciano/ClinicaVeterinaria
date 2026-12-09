<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$temFornecedores = fin_tabela_existe($conexao, 'fornecedores');
$mensagem = '';
$tipoMsg = 'success';

$categoriasDespesa = [
    'Compra de Estoque',
    'Vacinas e Medicamentos',
    'Aluguel e Estrutura',
    'Energia / Água / Internet',
    'Salários / Pró-labore',
    'Manutenção / Serviços',
    'Outros',
];

// Cadastro ou anulação de despesa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $esquema['despesas']) {
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'cadastrar') {
        $descricao    = trim((string) ($_POST['descricao'] ?? ''));
        $categoria    = trim((string) ($_POST['categoria'] ?? 'Compra de Estoque'));
        $valor        = numero_br($_POST['valor'] ?? '');
        $dataDespesa  = trim((string) ($_POST['data_despesa'] ?? date('Y-m-d')));
        $fornecedorId = (int) ($_POST['fornecedor_id'] ?? 0);
        $observacoes  = trim((string) ($_POST['observacoes'] ?? ''));
        $usuarioId    = (int) ($_SESSION['usuario_id'] ?? 0);

        if ($descricao === '' || $valor === null || $valor <= 0 || !data_valida($dataDespesa)) {
            $mensagem = 'Preencha descrição, data válida e um valor maior que zero.';
            $tipoMsg = 'danger';
        } else {
            $stmtIns = mysqli_prepare(
                $conexao,
                "INSERT INTO despesas (descricao, categoria, valor, data_despesa, status, fornecedor_id, usuario_id, observacoes)
                 VALUES (?, ?, ?, ?, 'paga', NULLIF(?, 0), NULLIF(?, 0), ?)"
            );
            mysqli_stmt_bind_param(
                $stmtIns,
                'ssdsiis',
                $descricao,
                $categoria,
                $valor,
                $dataDespesa,
                $fornecedorId,
                $usuarioId,
                $observacoes
            );
            if (mysqli_stmt_execute($stmtIns)) {
                mysqli_stmt_close($stmtIns);
                header('Location: despesas.php?mes=' . urlencode(substr($dataDespesa, 0, 7)) . '&ok=1');
                exit;
            }
            $mensagem = 'Erro ao registrar despesa: ' . mysqli_error($conexao);
            $tipoMsg = 'danger';
            mysqli_stmt_close($stmtIns);
        }
    } elseif ($acao === 'anular') {
        $idAnular = (int) ($_POST['despesa_id'] ?? 0);
        if ($idAnular > 0) {
            $stmtAn = mysqli_prepare($conexao, "UPDATE despesas SET status = 'anulada' WHERE id = ? AND status = 'paga'");
            mysqli_stmt_bind_param($stmtAn, 'i', $idAnular);
            mysqli_stmt_execute($stmtAn);
            mysqli_stmt_close($stmtAn);
            $mensagem = 'Despesa anulada com sucesso (mantida no histórico).';
        }
    }
}

if (($_GET['ok'] ?? '') === '1') {
    $mensagem = 'Despesa registrada com sucesso! O valor já entra no resultado líquido do Fechamento Mensal.';
}

// Fornecedores vindos do módulo de Estoque
$fornecedores = [];
if ($temFornecedores) {
    $resForn = mysqli_query($conexao, 'SELECT id, nome, cnpj FROM fornecedores ORDER BY nome ASC');
    if ($resForn) {
        $fornecedores = mysqli_fetch_all($resForn, MYSQLI_ASSOC);
    }
}

// Filtros da listagem
$mes = trim((string) ($_GET['mes'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
    $mes = date('Y-m');
}
$filtroCat  = trim((string) ($_GET['categoria'] ?? ''));
$filtroForn = (int) ($_GET['fornecedor_id'] ?? 0);
$filtroSt   = trim((string) ($_GET['status'] ?? ''));

$despesas = [];
$totalPagoMes = 0.0;
$totalFornecedoresMes = 0.0;

if ($esquema['despesas']) {
    $inicio = $mes . '-01';
    $fim = date('Y-m-t', strtotime($inicio));

    $where = ['d.data_despesa BETWEEN ? AND ?'];
    $types = 'ss';
    $params = [$inicio, $fim];

    if ($filtroCat !== '') {
        $where[] = 'd.categoria = ?';
        $types .= 's';
        $params[] = $filtroCat;
    }
    if ($filtroForn > 0) {
        $where[] = 'd.fornecedor_id = ?';
        $types .= 'i';
        $params[] = $filtroForn;
    }
    if ($filtroSt !== '') {
        $where[] = 'd.status = ?';
        $types .= 's';
        $params[] = $filtroSt;
    }

    $joinForn = $temFornecedores ? 'LEFT JOIN fornecedores f ON f.id = d.fornecedor_id' : '';
    $colForn  = $temFornecedores ? 'f.nome AS fornecedor_nome' : 'NULL AS fornecedor_nome';

    $sql = "SELECT d.*, $colForn
              FROM despesas d
              $joinForn
             WHERE " . implode(' AND ', $where) . '
             ORDER BY d.data_despesa DESC, d.id DESC';

    $stmt = mysqli_prepare($conexao, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($res) {
        $despesas = mysqli_fetch_all($res, MYSQLI_ASSOC);
    }
    mysqli_stmt_close($stmt);

    foreach ($despesas as $d) {
        if ($d['status'] === 'paga') {
            $totalPagoMes += (float) $d['valor'];
            if (!empty($d['fornecedor_id'])) {
                $totalFornecedoresMes += (float) $d['valor'];
            }
        }
    }
}

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'despesas', 'Despesas e Compras do Estoque', 'Registro de saídas financeiras vinculadas aos fornecedores do módulo de Estoque');
?>

<?php if ($mensagem !== ''): ?>
    <div class="alert alert-<?= h($tipoMsg) ?>"><?= h($mensagem) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-danger shadow-sm">
            <div class="card-body">
                <div class="small text-muted">Total de Despesas Pagas (<?= h($mes) ?>)</div>
                <div class="h4 mb-0 text-danger"><?= h(moeda_br($totalPagoMes)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-primary shadow-sm">
            <div class="card-body">
                <div class="small text-muted">Compras com Fornecedores do Estoque (<?= h($mes) ?>)</div>
                <div class="h4 mb-0 text-primary"><?= h(moeda_br($totalFornecedoresMes)) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Formulário de nova despesa -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Nova Despesa</div>
    <div class="card-body">
        <form method="POST" class="row g-3">
            <input type="hidden" name="acao" value="cadastrar">
            <div class="col-md-4">
                <label class="form-label">Descrição *</label>
                <input type="text" name="descricao" class="form-control" maxlength="150"
                       placeholder="Ex: Compra lote vacina V10" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Categoria</label>
                <select name="categoria" class="form-select">
                    <?php foreach ($categoriasDespesa as $cat): ?>
                        <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fornecedor (Estoque)</label>
                <select name="fornecedor_id" class="form-select">
                    <option value="0">— Sem fornecedor / Outros —</option>
                    <?php foreach ($fornecedores as $forn): ?>
                        <option value="<?= (int) $forn['id'] ?>">
                            <?= h($forn['nome']) ?><?= !empty($forn['cnpj']) ? ' (' . h($forn['cnpj']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Valor (R$) *</label>
                <input type="text" name="valor" class="form-control" placeholder="0,00" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Data da despesa *</label>
                <input type="date" name="data_despesa" class="form-control" value="<?= h(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-7">
                <label class="form-label">Observações</label>
                <input type="text" name="observacoes" class="form-control" maxlength="255" placeholder="Número da nota fiscal, lote, etc.">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-success w-100">
                    <i class="bi bi-plus-circle"></i> Salvar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Filtros -->
<form method="GET" class="card card-body mb-4 shadow-sm">
    <div class="row g-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label">Mês</label>
            <input type="month" name="mes" class="form-control" value="<?= h($mes) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Categoria</label>
            <select name="categoria" class="form-select">
                <option value="">Todas</option>
                <?php foreach ($categoriasDespesa as $cat): ?>
                    <option value="<?= h($cat) ?>" <?= $filtroCat === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">Fornecedor</label>
            <select name="fornecedor_id" class="form-select">
                <option value="0">Todos</option>
                <?php foreach ($fornecedores as $forn): ?>
                    <option value="<?= (int) $forn['id'] ?>" <?= $filtroForn === (int) $forn['id'] ? 'selected' : '' ?>>
                        <?= h($forn['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
                <option value="">Todos</option>
                <option value="paga" <?= $filtroSt === 'paga' ? 'selected' : '' ?>>Paga</option>
                <option value="anulada" <?= $filtroSt === 'anulada' ? 'selected' : '' ?>>Anulada</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm w-100">Filtrar</button>
            <a href="despesas.php" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </div>
</form>

<!-- Tabela -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Data</th>
                    <th>Descrição</th>
                    <th>Categoria</th>
                    <th>Fornecedor</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th class="text-end">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($despesas)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Nenhuma despesa encontrada neste filtro.</td></tr>
                <?php else: ?>
                    <?php foreach ($despesas as $d): ?>
                        <tr>
                            <td><?= h(data_br($d['data_despesa'])) ?></td>
                            <td>
                                <?= h($d['descricao']) ?>
                                <?php if (!empty($d['observacoes'])): ?>
                                    <div class="small text-muted"><?= h($d['observacoes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= h($d['categoria']) ?></td>
                            <td><?= h($d['fornecedor_nome'] ?? '—') ?></td>
                            <td class="fw-semibold"><?= h(moeda_br($d['valor'])) ?></td>
                            <td>
                                <?php if ($d['status'] === 'paga'): ?>
                                    <span class="badge bg-success">Paga</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Anulada</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($d['status'] === 'paga'): ?>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Anular esta despesa?');">
                                        <input type="hidden" name="acao" value="anular">
                                        <input type="hidden" name="despesa_id" value="<?= (int) $d['id'] ?>">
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

<?php include __DIR__ . '/../includes/rodape.php'; ?>
