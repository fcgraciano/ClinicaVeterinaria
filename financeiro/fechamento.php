<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);

$mes = trim((string) ($_GET['mes'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
    $mes = date('Y-m');
}

$inicio = $mes . '-01';
$fim = date('Y-m-t', strtotime($inicio));
$mesAnterior = date('Y-m', strtotime($inicio . ' -1 month'));
$mesProximo  = date('Y-m', strtotime($inicio . ' +1 month'));

$mesesNomes = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
];
$tituloMes = $mesesNomes[(int) substr($mes, 5, 2)] . ' / ' . substr($mes, 0, 4);

$totalReceitas = 0.0;
$qtdPagos = 0;
$totalAnulado = 0.0;
$totalDespesas = 0.0;
$porCategoria = [];
$porForma = [];
$porDia = [];
$fechamentoAtual = null;

if ($esquema['pagamentos']) {
    $stmtTot = mysqli_prepare(
        $conexao,
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END), 0) AS receitas,
            COALESCE(SUM(CASE WHEN status = 'pago' THEN 1 ELSE 0 END), 0) AS qtd_pagos,
            COALESCE(SUM(CASE WHEN status = 'anulado' THEN valor ELSE 0 END), 0) AS anulado
           FROM pagamentos
          WHERE data_pagamento BETWEEN ? AND ?"
    );
    mysqli_stmt_bind_param($stmtTot, 'ss', $inicio, $fim);
    mysqli_stmt_execute($stmtTot);
    $resTot = mysqli_stmt_get_result($stmtTot);
    if ($rowTot = mysqli_fetch_assoc($resTot)) {
        $totalReceitas = (float) $rowTot['receitas'];
        $qtdPagos = (int) $rowTot['qtd_pagos'];
        $totalAnulado = (float) $rowTot['anulado'];
    }
    mysqli_stmt_close($stmtTot);

    $stmtCat = mysqli_prepare(
        $conexao,
        "SELECT categoria, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
          GROUP BY categoria
          ORDER BY total DESC"
    );
    mysqli_stmt_bind_param($stmtCat, 'ss', $inicio, $fim);
    mysqli_stmt_execute($stmtCat);
    $resCat = mysqli_stmt_get_result($stmtCat);
    if ($resCat) {
        $porCategoria = mysqli_fetch_all($resCat, MYSQLI_ASSOC);
    }
    mysqli_stmt_close($stmtCat);

    if ($esquema['col_forma']) {
        $stmtForma = mysqli_prepare(
            $conexao,
            "SELECT forma_pagamento, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
               FROM pagamentos
              WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
              GROUP BY forma_pagamento
              ORDER BY total DESC"
        );
        mysqli_stmt_bind_param($stmtForma, 'ss', $inicio, $fim);
        mysqli_stmt_execute($stmtForma);
        $resForma = mysqli_stmt_get_result($stmtForma);
        if ($resForma) {
            $porForma = mysqli_fetch_all($resForma, MYSQLI_ASSOC);
        }
        mysqli_stmt_close($stmtForma);
    }

    $stmtDia = mysqli_prepare(
        $conexao,
        "SELECT data_pagamento, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
          GROUP BY data_pagamento
          ORDER BY data_pagamento ASC"
    );
    mysqli_stmt_bind_param($stmtDia, 'ss', $inicio, $fim);
    mysqli_stmt_execute($stmtDia);
    $resDia = mysqli_stmt_get_result($stmtDia);
    if ($resDia) {
        $porDia = mysqli_fetch_all($resDia, MYSQLI_ASSOC);
    }
    mysqli_stmt_close($stmtDia);
}

if ($esquema['despesas']) {
    $stmtDesp = mysqli_prepare(
        $conexao,
        "SELECT COALESCE(SUM(valor), 0) AS total
           FROM despesas
          WHERE status = 'paga' AND data_despesa BETWEEN ? AND ?"
    );
    mysqli_stmt_bind_param($stmtDesp, 'ss', $inicio, $fim);
    mysqli_stmt_execute($stmtDesp);
    $resDesp = mysqli_stmt_get_result($stmtDesp);
    if ($rowDesp = mysqli_fetch_assoc($resDesp)) {
        $totalDespesas = (float) $rowDesp['total'];
    }
    mysqli_stmt_close($stmtDesp);
}

$saldoLiquido = round($totalReceitas - $totalDespesas, 2);

// Fechar / Reabrir competência
$mensagem = '';
$tipoMsg = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $esquema['fechamentos_mensais']) {
    $acao = $_POST['acao'] ?? '';
    $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
    $obs = trim((string) ($_POST['observacoes'] ?? ''));

    if ($acao === 'fechar') {
        $stmtFechar = mysqli_prepare(
            $conexao,
            'INSERT INTO fechamentos_mensais
                (competencia, total_receitas, total_despesas, total_anulado, saldo_liquido, qtd_pagamentos, observacoes, usuario_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, 0))
             ON DUPLICATE KEY UPDATE
                total_receitas = VALUES(total_receitas),
                total_despesas = VALUES(total_despesas),
                total_anulado = VALUES(total_anulado),
                saldo_liquido = VALUES(saldo_liquido),
                qtd_pagamentos = VALUES(qtd_pagamentos),
                observacoes = VALUES(observacoes),
                usuario_id = VALUES(usuario_id),
                fechado_em = NOW()'
        );
        mysqli_stmt_bind_param(
            $stmtFechar,
            'sddddisi',
            $mes,
            $totalReceitas,
            $totalDespesas,
            $totalAnulado,
            $saldoLiquido,
            $qtdPagos,
            $obs,
            $usuarioId
        );
        if (mysqli_stmt_execute($stmtFechar)) {
            mysqli_stmt_close($stmtFechar);
            header('Location: fechamento.php?mes=' . urlencode($mes) . '&ok=fechado');
            exit;
        }
        $mensagem = 'Erro ao fechar mês: ' . mysqli_error($conexao);
        $tipoMsg = 'danger';
        mysqli_stmt_close($stmtFechar);
    } elseif ($acao === 'reabrir') {
        $stmtReabrir = mysqli_prepare($conexao, 'DELETE FROM fechamentos_mensais WHERE competencia = ?');
        mysqli_stmt_bind_param($stmtReabrir, 's', $mes);
        mysqli_stmt_execute($stmtReabrir);
        mysqli_stmt_close($stmtReabrir);
        header('Location: fechamento.php?mes=' . urlencode($mes) . '&ok=reaberto');
        exit;
    }
}

if ($esquema['fechamentos_mensais']) {
    $joinUser = $esquema['usuarios'] ? 'LEFT JOIN usuarios u ON u.id = f.usuario_id' : '';
    $colUser  = $esquema['usuarios'] ? 'u.nome AS usuario_nome' : 'NULL AS usuario_nome';
    $stmtF = mysqli_prepare($conexao, "SELECT f.*, $colUser FROM fechamentos_mensais f $joinUser WHERE f.competencia = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtF, 's', $mes);
    mysqli_stmt_execute($stmtF);
    $resF = mysqli_stmt_get_result($stmtF);
    $fechamentoAtual = $resF ? mysqli_fetch_assoc($resF) : null;
    mysqli_stmt_close($stmtF);
}

// Exportação CSV do fechamento mensal
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fechamento_' . $mes . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Competência', $tituloMes], ';');
    fputcsv($out, ['Total Receitas', number_format($totalReceitas, 2, ',', '.')], ';');
    fputcsv($out, ['Total Despesas', number_format($totalDespesas, 2, ',', '.')], ';');
    fputcsv($out, ['Saldo Líquido', number_format($saldoLiquido, 2, ',', '.')], ';');
    fputcsv($out, ['Total Anulado', number_format($totalAnulado, 2, ',', '.')], ';');
    fputcsv($out, ['Pagamentos Confirmados', $qtdPagos], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['Data', 'Quantidade', 'Total do Dia'], ';');
    foreach ($porDia as $d) {
        fputcsv($out, [data_br($d['data_pagamento']), (int) $d['qtd'], number_format((float) $d['total'], 2, ',', '.')], ';');
    }
    fclose($out);
    exit;
}

$okStatus = $_GET['ok'] ?? '';
if ($okStatus === 'fechado') {
    $mensagem = "Competência $tituloMes fechada e consolidada com sucesso.";
} elseif ($okStatus === 'reaberto') {
    $mensagem = "Competência $tituloMes reaberta para novos ajustes.";
    $tipoMsg = 'info';
}

include __DIR__ . '/../includes/cabecalho.php';
?>
<style>
@media print {
    .no-print { display: none !important; }
}
</style>
<?php
fin_render_topo($conexao, 'fechamento', 'Fluxo de Caixa e Fechamento Mensal', 'Consolidação por competência com receitas, despesas e resultado líquido');
?>

<?php if ($mensagem !== ''): ?>
    <div class="alert alert-<?= h($tipoMsg) ?> no-print"><?= h($mensagem) ?></div>
<?php endif; ?>

<div class="card card-body mb-4 shadow-sm no-print">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex align-items-center gap-2">
            <a href="?mes=<?= h($mesAnterior) ?>" class="btn btn-outline-secondary btn-sm">&laquo; Anterior</a>
            <form method="GET" class="d-flex align-items-center gap-2">
                <input type="month" name="mes" class="form-control form-control-sm" value="<?= h($mes) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Ir</button>
            </form>
            <a href="?mes=<?= h($mesProximo) ?>" class="btn btn-outline-secondary btn-sm">Próximo &raquo;</a>
        </div>

        <div class="d-flex align-items-center gap-2">
            <?php if ($fechamentoAtual): ?>
                <span class="badge bg-success py-2 px-3">
                    <i class="bi bi-lock-fill"></i> Mês Fechado
                </span>
            <?php else: ?>
                <span class="badge bg-warning text-dark py-2 px-3">
                    <i class="bi bi-unlock"></i> Em Aberto
                </span>
            <?php endif; ?>
            <a href="?mes=<?= h($mes) ?>&amp;export=csv" class="btn btn-outline-success btn-sm">
                <i class="bi bi-filetype-csv"></i> CSV
            </a>
            <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
                <i class="bi bi-printer"></i> Imprimir PDF
            </button>
        </div>
    </div>
</div>

<h2 class="h5 mb-3">Competência: <?= h($tituloMes) ?></h2>

<?php if ($fechamentoAtual): ?>
    <div class="alert alert-light border mb-4">
        Fechamento registrado em <strong><?= h(date('d/m/Y H:i', strtotime($fechamentoAtual['fechado_em']))) ?></strong>
        <?php if (!empty($fechamentoAtual['usuario_nome'])): ?>
            por <strong><?= h($fechamentoAtual['usuario_nome']) ?></strong>
        <?php endif; ?>.
        <?php if (!empty($fechamentoAtual['observacoes'])): ?>
            <div class="small text-muted mt-1">Obs.: <?= h($fechamentoAtual['observacoes']) ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Receitas Pagas (<?= (int) $qtdPagos ?>)</div>
                <div class="h4 mb-0 text-success"><?= h(moeda_br($totalReceitas)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-secondary shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Despesas Pagas</div>
                <div class="h4 mb-0"><?= h(moeda_br($totalDespesas)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-primary shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Resultado Líquido</div>
                <div class="h4 mb-0 <?= $saldoLiquido >= 0 ? 'text-primary' : 'text-danger' ?>">
                    <?= h(moeda_br($saldoLiquido)) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-danger shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Total Anulado no Mês</div>
                <div class="h4 mb-0 text-danger"><?= h(moeda_br($totalAnulado)) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Evolução Diária — <?= h($tituloMes) ?></div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 260px;">
                <?php if (empty($porDia)): ?>
                    <span class="text-muted small">Sem movimentações pagas neste mês.</span>
                <?php else: ?>
                    <canvas id="graficoFechamentoDia"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Por Categoria</div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 260px;">
                <?php if (empty($porCategoria)): ?>
                    <span class="text-muted small">Sem dados neste mês.</span>
                <?php else: ?>
                    <canvas id="graficoFechamentoCategoria"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Por Forma de Pagamento</div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 260px;">
                <?php if (empty($porForma)): ?>
                    <span class="text-muted small">Sem dados neste mês.</span>
                <?php else: ?>
                    <canvas id="graficoFechamentoForma"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Receitas por Categoria</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Categoria</th>
                            <th class="text-center">Qtd</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($porCategoria)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Sem receitas nesta competência.</td></tr>
                        <?php else: ?>
                            <?php foreach ($porCategoria as $c): ?>
                                <tr>
                                    <td><?= h($c['categoria']) ?></td>
                                    <td class="text-center"><?= (int) $c['qtd'] ?></td>
                                    <td class="text-end fw-semibold"><?= h(moeda_br($c['total'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Receitas por Forma de Pagamento</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Forma</th>
                            <th class="text-center">Qtd</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($porForma)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Sem dados de forma de pagamento.</td></tr>
                        <?php else: ?>
                            <?php foreach ($porForma as $fp): ?>
                                <tr>
                                    <td><?= h($fp['forma_pagamento']) ?></td>
                                    <td class="text-center"><?= (int) $fp['qtd'] ?></td>
                                    <td class="text-end fw-semibold"><?= h(moeda_br($fp['total'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Evolução Diária no Mês</div>
    <div class="table-responsive">
        <table class="table table-striped table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th>Data</th>
                    <th class="text-center">Pagamentos</th>
                    <th class="text-end">Total Recebido</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($porDia)): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">Nenhuma movimentação paga neste mês.</td></tr>
                <?php else: ?>
                    <?php foreach ($porDia as $d): ?>
                        <tr>
                            <td>
                                <a href="faturamentoDiario.php?data=<?= h($d['data_pagamento']) ?>" class="text-decoration-none">
                                    <?= h(data_br($d['data_pagamento'])) ?>
                                </a>
                            </td>
                            <td class="text-center"><?= (int) $d['qtd'] ?></td>
                            <td class="text-end fw-semibold"><?= h(moeda_br($d['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($esquema['fechamentos_mensais']): ?>
<div class="card shadow-sm no-print">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
        <?php if ($fechamentoAtual): ?>
            <div>
                <strong>Mês fechado.</strong> Caso precise corrigir algum lançamento, você pode reabrir a competência.
            </div>
            <form method="POST" onsubmit="return confirm('Deseja reabrir a competência <?= h($tituloMes) ?>?');">
                <input type="hidden" name="acao" value="reabrir">
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-unlock"></i> Reabrir Mês
                </button>
            </form>
        <?php else: ?>
            <form method="POST" class="w-100 row g-2 align-items-end">
                <input type="hidden" name="acao" value="fechar">
                <div class="col-md-9">
                    <label class="form-label small text-muted" for="obs_fechamento">Observações do fechamento (opcional)</label>
                    <input type="text" id="obs_fechamento" name="observacoes" class="form-control form-control-sm"
                           maxlength="255" placeholder="Ex: Caixa conferido com maquininha e extrato bancário">
                </div>
                <div class="col-md-3 text-md-end">
                    <button type="submit" class="btn btn-success btn-sm w-100">
                        <i class="bi bi-lock"></i> Fechar Competência
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
$chartDiaLabels = array_map(fn($d) => data_br($d['data_pagamento']), $porDia);
$chartDiaValores = array_map(fn($d) => (float) $d['total'], $porDia);
$chartCatLabels = array_map(fn($c) => $c['categoria'], $porCategoria);
$chartCatValores = array_map(fn($c) => (float) $c['total'], $porCategoria);
$chartFormaLabels = array_map(fn($f) => $f['forma_pagamento'], $porForma);
$chartFormaValores = array_map(fn($f) => (float) $f['total'], $porForma);
fin_render_chart_assets();
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    <?php if (!empty($porDia)): ?>
    finRenderBarChart(
        'graficoFechamentoDia',
        <?= json_encode($chartDiaLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($chartDiaValores) ?>,
        'Recebido no dia'
    );
    <?php endif; ?>
    <?php if (!empty($porCategoria)): ?>
    finRenderDoughnutChart(
        'graficoFechamentoCategoria',
        <?= json_encode($chartCatLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($chartCatValores) ?>
    );
    <?php endif; ?>
    <?php if (!empty($porForma)): ?>
    finRenderDoughnutChart(
        'graficoFechamentoForma',
        <?= json_encode($chartFormaLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($chartFormaValores) ?>
    );
    <?php endif; ?>
});
</script>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
