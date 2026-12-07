<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$categoriasLista = fin_categorias($conexao);
$formasLista = fin_formas_pagamento();

$dataInicio = trim((string) ($_GET['data_inicio'] ?? date('Y-m-01')));
$dataFim    = trim((string) ($_GET['data_fim'] ?? date('Y-m-d')));
$categoria  = trim((string) ($_GET['categoria'] ?? 'TODAS'));
$forma      = trim((string) ($_GET['forma_pagamento'] ?? 'TODAS'));
$status     = trim((string) ($_GET['status'] ?? 'pago'));
$exportar   = trim((string) ($_GET['export'] ?? ''));

if (!data_valida($dataInicio)) {
    $dataInicio = date('Y-m-01');
}
if (!data_valida($dataFim)) {
    $dataFim = date('Y-m-d');
}
if (!in_array($status, ['pago', 'anulado', 'todos'], true)) {
    $status = 'pago';
}

$consulta = fin_consultar_pagamentos($conexao, [
    'data_inicio'     => $dataInicio,
    'data_fim'        => $dataFim,
    'categoria'       => $categoria,
    'forma_pagamento' => $forma,
    'status'          => $status,
]);

$registros     = $consulta['registros'];
$totalPago     = $consulta['total_pago'];
$qtdPago       = $consulta['qtd_pago'];
$totalAnulado  = $consulta['total_anulado'];
$qtdAnulado    = $consulta['qtd_anulado'];

// Agrupamento por categoria dos confirmados
$resumoCategorias = [];
foreach ($registros as $r) {
    if ($r['status'] !== 'pago') {
        continue;
    }
    $cat = $r['categoria'];
    if (!isset($resumoCategorias[$cat])) {
        $resumoCategorias[$cat] = ['qtd' => 0, 'total' => 0.0];
    }
    $resumoCategorias[$cat]['qtd']++;
    $resumoCategorias[$cat]['total'] += (float) $r['valor'];
}

if ($exportar === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_financeiro_' . date('Ymd_His') . '.xls"');
    echo "\xEF\xBB\xBF";
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>Data</th><th>Descrição</th><th>Categoria</th><th>Forma de Pagamento</th><th>Desconto (R$)</th><th>Valor Líquido (R$)</th><th>Status</th></tr>";
    foreach ($registros as $r) {
        echo "<tr>";
        echo "<td>" . (int) $r['id'] . "</td>";
        echo "<td>" . h(data_br($r['data_pagamento'])) . "</td>";
        echo "<td>" . h($r['descricao']) . "</td>";
        echo "<td>" . h($r['categoria']) . "</td>";
        echo "<td>" . h($r['forma_pagamento']) . "</td>";
        echo "<td>" . number_format((float) $r['desconto'], 2, ',', '.') . "</td>";
        echo "<td>" . number_format((float) $r['valor'], 2, ',', '.') . "</td>";
        echo "<td>" . ($r['status'] === 'pago' ? 'Pago' : 'Anulado') . "</td>";
        echo "</tr>";
    }
    echo "<tr><td colspan='6'><strong>Total Pago</strong></td><td colspan='2'><strong>" . number_format($totalPago, 2, ',', '.') . "</strong></td></tr>";
    echo "</table>";
    exit;
}

if ($exportar === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_financeiro_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', 'Data', 'Descrição', 'Categoria', 'Forma de Pagamento', 'Desconto', 'Valor', 'Status'], ';');
    foreach ($registros as $r) {
        fputcsv($out, [
            (int) $r['id'],
            data_br($r['data_pagamento']),
            $r['descricao'],
            $r['categoria'],
            $r['forma_pagamento'],
            number_format((float) $r['desconto'], 2, ',', '.'),
            number_format((float) $r['valor'], 2, ',', '.'),
            $r['status'] === 'pago' ? 'Pago' : 'Anulado',
        ], ';');
    }
    fputcsv($out, ['', '', 'TOTAL PAGO', '', '', '', number_format($totalPago, 2, ',', '.'), ''], ';');
    fclose($out);
    exit;
}

$qsExport = http_build_query([
    'data_inicio'     => $dataInicio,
    'data_fim'        => $dataFim,
    'categoria'       => $categoria,
    'forma_pagamento' => $forma,
    'status'          => $status,
]);

include __DIR__ . '/../includes/cabecalho.php';
?>
<style>
@media print {
    .no-print { display: none !important; }
}
</style>
<?php
fin_render_topo($conexao, 'relatorios', 'Relatórios e Exportação', 'Filtre por período, categoria e forma de pagamento; exporte em Excel, CSV ou PDF');
?>

<div class="d-flex justify-content-end gap-2 mb-3 flex-wrap no-print">
    <a href="exportacao.php?<?= h($qsExport) ?>&amp;export=excel" class="btn btn-success btn-sm">
        <i class="bi bi-file-earmark-excel"></i> Exportar Excel (.xls)
    </a>
    <a href="exportacao.php?<?= h($qsExport) ?>&amp;export=csv" class="btn btn-outline-success btn-sm">
        <i class="bi bi-filetype-csv"></i> Exportar CSV
    </a>
    <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
        <i class="bi bi-printer"></i> Imprimir / Salvar PDF
    </button>
</div>

<form method="GET" class="card card-body mb-4 shadow-sm no-print">
    <div class="row g-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label" for="data_inicio">Data inicial</label>
            <input type="date" id="data_inicio" name="data_inicio" class="form-control" value="<?= h($dataInicio) ?>" required>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="data_fim">Data final</label>
            <input type="date" id="data_fim" name="data_fim" class="form-control" value="<?= h($dataFim) ?>" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="categoria">Categoria</label>
            <select id="categoria" name="categoria" class="form-select">
                <option value="TODAS" <?= $categoria === 'TODAS' ? 'selected' : '' ?>>Todas</option>
                <?php foreach ($categoriasLista as $cat): ?>
                    <option value="<?= h($cat) ?>" <?= $categoria === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="forma_pagamento">Forma</label>
            <select id="forma_pagamento" name="forma_pagamento" class="form-select" <?= !$esquema['col_forma'] ? 'disabled' : '' ?>>
                <option value="TODAS" <?= $forma === 'TODAS' ? 'selected' : '' ?>>Todas</option>
                <?php foreach ($formasLista as $fp): ?>
                    <option value="<?= h($fp) ?>" <?= $forma === $fp ? 'selected' : '' ?>><?= h($fp) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="status">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="pago" <?= $status === 'pago' ? 'selected' : '' ?>>Pagos</option>
                <option value="anulado" <?= $status === 'anulado' ? 'selected' : '' ?>>Anulados</option>
                <option value="todos" <?= $status === 'todos' ? 'selected' : '' ?>>Todos</option>
            </select>
        </div>
        <div class="col-md-1">
            <button type="submit" class="btn btn-primary w-100">Filtrar</button>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-success shadow-sm">
            <div class="card-body">
                <div class="small text-muted">Total Pago (<?= (int) $qtdPago ?>)</div>
                <div class="h4 mb-0 text-success"><?= h(moeda_br($totalPago)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-danger shadow-sm">
            <div class="card-body">
                <div class="small text-muted">Total Anulado (<?= (int) $qtdAnulado ?>)</div>
                <div class="h4 mb-0 text-danger"><?= h(moeda_br($totalAnulado)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="small text-muted">Período Analisado</div>
                <div class="h6 mb-0 mt-1"><?= h(data_br($dataInicio)) ?> até <?= h(data_br($dataFim)) ?></div>
                <div class="small text-muted"><?= count($registros) ?> registro(s) listado(s)</div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($resumoCategorias)): ?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Totais Confirmados por Categoria</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>Categoria</th>
                    <th class="text-center">Quantidade</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resumoCategorias as $nomeCat => $infoCat): ?>
                    <tr>
                        <td><?= h($nomeCat) ?></td>
                        <td class="text-center"><?= (int) $infoCat['qtd'] ?></td>
                        <td class="text-end fw-semibold"><?= h(moeda_br($infoCat['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-striped table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Data</th>
                    <th>Descrição</th>
                    <th>Categoria</th>
                    <th>Forma</th>
                    <th class="text-end">Valor</th>
                    <th>Status</th>
                    <th class="text-end no-print">Recibo</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($registros)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Nenhum registro encontrado para os filtros informados.</td></tr>
                <?php else: ?>
                    <?php foreach ($registros as $r): ?>
                        <tr>
                            <td>#<?= (int) $r['id'] ?></td>
                            <td><?= h(data_br($r['data_pagamento'])) ?></td>
                            <td>
                                <?= h($r['descricao']) ?>
                                <?php if (!empty($r['animal_nome'])): ?>
                                    <div class="small text-muted">Animal: <?= h($r['animal_nome']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= h($r['categoria']) ?></td>
                            <td><?= h($r['forma_pagamento']) ?></td>
                            <td class="text-end fw-semibold"><?= h(moeda_br($r['valor'])) ?></td>
                            <td>
                                <?php if ($r['status'] === 'pago'): ?>
                                    <span class="badge bg-success">Pago</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end no-print">
                                <a href="recibo.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-printer"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
