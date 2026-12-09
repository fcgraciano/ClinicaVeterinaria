<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$hoje = date('Y-m-d');
$mesAtual = date('Y-m');

$totalHoje = 0.0;
$qtdHoje = 0;
$totalMes = 0.0;
$totalAnuladoMes = 0.0;
$ultimos = [];
$graficoDiasLabels = [];
$graficoDiasValores = [];
$graficoCatLabels = [];
$graficoCatValores = [];
$graficoFormaLabels = [];
$graficoFormaValores = [];

if ($esquema['pagamentos']) {
    $stmtHoje = mysqli_prepare(
        $conexao,
        "SELECT COALESCE(SUM(valor), 0) AS total, COUNT(*) AS qtd
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento = ?"
    );
    mysqli_stmt_bind_param($stmtHoje, 's', $hoje);
    mysqli_stmt_execute($stmtHoje);
    $resHoje = mysqli_stmt_get_result($stmtHoje);
    if ($rowHoje = mysqli_fetch_assoc($resHoje)) {
        $totalHoje = (float) $rowHoje['total'];
        $qtdHoje = (int) $rowHoje['qtd'];
    }
    mysqli_stmt_close($stmtHoje);

    $inicioMes = $mesAtual . '-01';
    $fimMes = date('Y-m-t', strtotime($inicioMes));
    $stmtMes = mysqli_prepare(
        $conexao,
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END), 0) AS pago_mes,
            COALESCE(SUM(CASE WHEN status = 'anulado' THEN valor ELSE 0 END), 0) AS anulado_mes
           FROM pagamentos
          WHERE data_pagamento BETWEEN ? AND ?"
    );
    mysqli_stmt_bind_param($stmtMes, 'ss', $inicioMes, $fimMes);
    mysqli_stmt_execute($stmtMes);
    $resMes = mysqli_stmt_get_result($stmtMes);
    if ($rowMes = mysqli_fetch_assoc($resMes)) {
        $totalMes = (float) $rowMes['pago_mes'];
        $totalAnuladoMes = (float) $rowMes['anulado_mes'];
    }
    mysqli_stmt_close($stmtMes);

    $colForma = $esquema['col_forma'] ? 'forma_pagamento' : "'—' AS forma_pagamento";
    $resUltimos = mysqli_query(
        $conexao,
        "SELECT id, descricao, categoria, $colForma, valor, data_pagamento, status
           FROM pagamentos
          ORDER BY data_pagamento DESC, id DESC
          LIMIT 6"
    );
    if ($resUltimos) {
        $ultimos = mysqli_fetch_all($resUltimos, MYSQLI_ASSOC);
    }

    // Dados para o gráfico dos últimos 7 dias
    $data7Ini = date('Y-m-d', strtotime($hoje . ' -6 days'));
    $mapaDias = [];
    for ($i = 6; $i >= 0; $i--) {
        $dIso = date('Y-m-d', strtotime($hoje . " -$i days"));
        $mapaDias[$dIso] = 0.0;
    }
    $stmt7 = mysqli_prepare(
        $conexao,
        "SELECT data_pagamento, COALESCE(SUM(valor), 0) AS total
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
          GROUP BY data_pagamento"
    );
    mysqli_stmt_bind_param($stmt7, 'ss', $data7Ini, $hoje);
    mysqli_stmt_execute($stmt7);
    $res7 = mysqli_stmt_get_result($stmt7);
    if ($res7) {
        while ($r7 = mysqli_fetch_assoc($res7)) {
            if (isset($mapaDias[$r7['data_pagamento']])) {
                $mapaDias[$r7['data_pagamento']] = (float) $r7['total'];
            }
        }
    }
    mysqli_stmt_close($stmt7);
    foreach ($mapaDias as $dIso => $valDia) {
        $graficoDiasLabels[] = date('d/m', strtotime($dIso));
        $graficoDiasValores[] = $valDia;
    }

    // Receitas do mês por categoria
    $stmtCatMes = mysqli_prepare(
        $conexao,
        "SELECT categoria, COALESCE(SUM(valor), 0) AS total
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
          GROUP BY categoria
          ORDER BY total DESC"
    );
    mysqli_stmt_bind_param($stmtCatMes, 'ss', $inicioMes, $fimMes);
    mysqli_stmt_execute($stmtCatMes);
    $resCatMes = mysqli_stmt_get_result($stmtCatMes);
    if ($resCatMes) {
        while ($rc = mysqli_fetch_assoc($resCatMes)) {
            $graficoCatLabels[] = $rc['categoria'];
            $graficoCatValores[] = (float) $rc['total'];
        }
    }
    mysqli_stmt_close($stmtCatMes);

    // Receitas do mês por forma de pagamento
    if ($esquema['col_forma']) {
        $stmtFormaMes = mysqli_prepare(
            $conexao,
            "SELECT forma_pagamento, COALESCE(SUM(valor), 0) AS total
               FROM pagamentos
              WHERE status = 'pago' AND data_pagamento BETWEEN ? AND ?
              GROUP BY forma_pagamento
              ORDER BY total DESC"
        );
        mysqli_stmt_bind_param($stmtFormaMes, 'ss', $inicioMes, $fimMes);
        mysqli_stmt_execute($stmtFormaMes);
        $resFormaMes = mysqli_stmt_get_result($stmtFormaMes);
        if ($resFormaMes) {
            while ($rf = mysqli_fetch_assoc($resFormaMes)) {
                $graficoFormaLabels[] = $rf['forma_pagamento'];
                $graficoFormaValores[] = (float) $rf['total'];
            }
        }
        mysqli_stmt_close($stmtFormaMes);
    }
}

$qtdPendenciasVacinas = fin_contar_pendencias_vacinas($conexao);

include __DIR__ . '/../includes/cabecalho.php';
?>

<style>
    .fin-banner {
        background: linear-gradient(135deg, #0f766e, #159589);
        color: #ffffff;
        padding: 32px;
        border-radius: 16px;
        margin-bottom: 24px;
        box-shadow: 0 4px 14px rgba(15, 118, 110, 0.16);
    }
    .fin-card-acao {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .fin-card-acao:hover {
        transform: translateY(-3px);
        border-color: #0f766e;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.07);
    }
    .fin-icone {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        background-color: #e6f4f1;
        color: #0f766e;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.45rem;
    }
</style>

<div class="fin-banner d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h1 class="h2 mb-1">Módulo Financeiro</h1>
        <p class="mb-0 opacity-75">Caixa, recebimentos, pendências de vacinas, relatórios e fechamento mensal.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="registrar_pagamento.php" class="btn btn-light fw-semibold text-success">
            <i class="bi bi-plus-circle"></i> Novo Pagamento
        </a>
        <a href="pendencias.php" class="btn btn-outline-light">
            <i class="bi bi-hourglass-split"></i> Pendências (<?= $qtdPendenciasVacinas ?>)
        </a>
    </div>
</div>

<?php if (!$esquema['pagamentos'] || !$esquema['col_forma'] || !$esquema['fechamentos_mensais']): ?>
    <div class="alert alert-warning">
        <strong>Banco de dados desatualizado:</strong> execute o arquivo
        <code>banco/06_financeiro.sql</code> no phpMyAdmin para habilitar todas as colunas e o fechamento mensal.
    </div>
<?php endif; ?>

<!-- KPIs principais -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Faturamento Hoje (<?= $qtdHoje ?>)</div>
                <div class="h4 mb-0 text-success"><?= h(moeda_br($totalHoje)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-primary shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Recebido no Mês (<?= date('m/Y') ?>)</div>
                <div class="h4 mb-0 text-primary"><?= h(moeda_br($totalMes)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-warning shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Vacinas a Receber</div>
                <div class="h4 mb-0 text-warning"><?= (int) $qtdPendenciasVacinas ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-danger shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Anulado no Mês</div>
                <div class="h4 mb-0 text-danger"><?= h(moeda_br($totalAnuladoMes)) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Gráficos de desempenho -->
<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Faturamento dos Últimos 7 Dias</div>
            <div class="card-body" style="height: 260px;">
                <canvas id="graficoUltimos7Dias"></canvas>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Mês por Categoria</div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 260px;">
                <?php if (empty($graficoCatLabels)): ?>
                    <span class="text-muted small">Sem receitas neste mês.</span>
                <?php else: ?>
                    <canvas id="graficoMesCategoria"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Mês por Forma</div>
            <div class="card-body d-flex align-items-center justify-content-center" style="height: 260px;">
                <?php if (empty($graficoFormaLabels)): ?>
                    <span class="text-muted small">Sem receitas neste mês.</span>
                <?php else: ?>
                    <canvas id="graficoMesForma"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Atalhos do módulo -->
<h2 class="h5 mb-3">Funcionalidades do Financeiro</h2>
<div class="row g-3 mb-4">
    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-plus-circle"></i></div>
                <h3 class="h6 fw-bold">Registrar Pagamento</h3>
                <p class="small text-muted flex-grow-1">Lance recebimentos de consultas, vacinas, exames ou produtos com forma de pagamento e desconto.</p>
                <a href="registrar_pagamento.php" class="btn btn-success btn-sm align-self-start">Abrir caixa</a>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-hourglass-split"></i></div>
                <h3 class="h6 fw-bold">Pendências de Vacinas</h3>
                <p class="small text-muted flex-grow-1">Veja aplicações registradas no módulo de vacinas ainda não pagas e dê baixa com 1 clique.</p>
                <a href="pendencias.php" class="btn btn-outline-success btn-sm align-self-start">
                    Ver pendências (<?= (int) $qtdPendenciasVacinas ?>)
                </a>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-receipt"></i></div>
                <h3 class="h6 fw-bold">Histórico, Anulação e Recibos</h3>
                <p class="small text-muted flex-grow-1">Filtre pagamentos por período, categoria e status, emita recibos imprimíveis ou anule lançamentos.</p>
                <a href="historico.php" class="btn btn-outline-success btn-sm align-self-start">Acessar histórico</a>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-calendar-day"></i></div>
                <h3 class="h6 fw-bold">Faturamento Diário</h3>
                <p class="small text-muted flex-grow-1">Acompanhe o caixa do dia separado por categoria de serviço e por forma de pagamento.</p>
                <a href="faturamentoDiario.php" class="btn btn-outline-success btn-sm align-self-start">Ver caixa do dia</a>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-file-earmark-spreadsheet"></i></div>
                <h3 class="h6 fw-bold">Relatórios e Exportação</h3>
                <p class="small text-muted flex-grow-1">Gere relatórios personalizados por período e exporte para Excel (.xls), CSV ou PDF (impressão).</p>
                <a href="exportacao.php" class="btn btn-outline-success btn-sm align-self-start">Gerar relatórios</a>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card fin-card-acao h-100">
            <div class="card-body d-flex flex-column">
                <div class="fin-icone mb-3"><i class="bi bi-lock"></i></div>
                <h3 class="h6 fw-bold">Fechamento Mensal</h3>
                <p class="small text-muted flex-grow-1">Consolide receitas, despesas e resultado líquido da competência com trava de fechamento.</p>
                <a href="fechamento.php" class="btn btn-outline-success btn-sm align-self-start">Fechar mês</a>
            </div>
        </div>
    </div>
</div>

<!-- Últimas movimentações -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Últimos lançamentos</span>
        <a href="historico.php" class="btn btn-sm btn-link text-decoration-none">Ver todos</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Data</th>
                    <th>Descrição</th>
                    <th>Categoria</th>
                    <th>Forma</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th class="text-end">Recibo</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ultimos)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Nenhum lançamento encontrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($ultimos as $p): ?>
                        <tr>
                            <td><?= h(data_br($p['data_pagamento'])) ?></td>
                            <td><?= h($p['descricao']) ?></td>
                            <td><?= h($p['categoria']) ?></td>
                            <td><?= h($p['forma_pagamento']) ?></td>
                            <td><?= h(moeda_br($p['valor'])) ?></td>
                            <td>
                                <?php if ($p['status'] === 'pago'): ?>
                                    <span class="badge bg-success">Pago</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="recibo.php?id=<?= (int) $p['id'] ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-printer"></i> Recibo
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php fin_render_chart_assets(); ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    finRenderLineChart(
        'graficoUltimos7Dias',
        <?= json_encode($graficoDiasLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($graficoDiasValores) ?>,
        'Faturamento'
    );
    <?php if (!empty($graficoCatLabels)): ?>
    finRenderDoughnutChart(
        'graficoMesCategoria',
        <?= json_encode($graficoCatLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($graficoCatValores) ?>
    );
    <?php endif; ?>
    <?php if (!empty($graficoFormaLabels)): ?>
    finRenderDoughnutChart(
        'graficoMesForma',
        <?= json_encode($graficoFormaLabels, JSON_UNESCAPED_UNICODE) ?>,
        <?= json_encode($graficoFormaValores) ?>
    );
    <?php endif; ?>
});
</script>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
