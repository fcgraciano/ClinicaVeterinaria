<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$dataSelecionada = trim((string) ($_GET['data'] ?? date('Y-m-d')));
if (!data_valida($dataSelecionada)) {
    $dataSelecionada = date('Y-m-d');
}

$faturamentoDia = 0.0;
$qtdPagosDia = 0;
$totalAnuladoDia = 0.0;
$totalGeralPago = 0.0;
$porCategoria = [];
$porForma = [];
$movimentacoes = [];

if ($esquema['pagamentos']) {
    // Totais do dia
    $stmtDia = mysqli_prepare(
        $conexao,
        "SELECT
            COALESCE(SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END), 0) AS total_pago,
            COALESCE(SUM(CASE WHEN status = 'pago' THEN 1 ELSE 0 END), 0) AS qtd_pago,
            COALESCE(SUM(CASE WHEN status = 'anulado' THEN valor ELSE 0 END), 0) AS total_anulado
           FROM pagamentos
          WHERE data_pagamento = ?"
    );
    mysqli_stmt_bind_param($stmtDia, 's', $dataSelecionada);
    mysqli_stmt_execute($stmtDia);
    $resDia = mysqli_stmt_get_result($stmtDia);
    if ($rowDia = mysqli_fetch_assoc($resDia)) {
        $faturamentoDia = (float) $rowDia['total_pago'];
        $qtdPagosDia = (int) $rowDia['qtd_pago'];
        $totalAnuladoDia = (float) $rowDia['total_anulado'];
    }
    mysqli_stmt_close($stmtDia);

    // Total geral acumulado
    $resGeral = mysqli_query($conexao, "SELECT COALESCE(SUM(valor), 0) AS total FROM pagamentos WHERE status = 'pago'");
    if ($resGeral && ($rowGeral = mysqli_fetch_assoc($resGeral))) {
        $totalGeralPago = (float) $rowGeral['total'];
    }

    // Por categoria no dia
    $stmtCat = mysqli_prepare(
        $conexao,
        "SELECT categoria, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS subtotal
           FROM pagamentos
          WHERE status = 'pago' AND data_pagamento = ?
          GROUP BY categoria
          ORDER BY subtotal DESC"
    );
    mysqli_stmt_bind_param($stmtCat, 's', $dataSelecionada);
    mysqli_stmt_execute($stmtCat);
    $resCat = mysqli_stmt_get_result($stmtCat);
    if ($resCat) {
        $porCategoria = mysqli_fetch_all($resCat, MYSQLI_ASSOC);
    }
    mysqli_stmt_close($stmtCat);

    // Por forma de pagamento no dia
    if ($esquema['col_forma']) {
        $stmtForma = mysqli_prepare(
            $conexao,
            "SELECT forma_pagamento, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS subtotal
               FROM pagamentos
              WHERE status = 'pago' AND data_pagamento = ?
              GROUP BY forma_pagamento
              ORDER BY subtotal DESC"
        );
        mysqli_stmt_bind_param($stmtForma, 's', $dataSelecionada);
        mysqli_stmt_execute($stmtForma);
        $resForma = mysqli_stmt_get_result($stmtForma);
        if ($resForma) {
            $porForma = mysqli_fetch_all($resForma, MYSQLI_ASSOC);
        }
        mysqli_stmt_close($stmtForma);
    }

    $dadosDia = fin_consultar_pagamentos($conexao, [
        'data_inicio' => $dataSelecionada,
        'data_fim'    => $dataSelecionada,
        'status'      => 'todos',
    ]);
    $movimentacoes = $dadosDia['registros'];
}

$ticketMedio = $qtdPagosDia > 0 ? ($faturamentoDia / $qtdPagosDia) : 0.0;

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'diario', 'Faturamento Diário', 'Resumo do caixa por data, categoria e forma de pagamento');
?>

<form method="GET" class="card card-body mb-4 shadow-sm no-print">
    <div class="row g-3 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="data">Selecionar data</label>
            <input type="date" id="data" name="data" class="form-control" value="<?= h($dataSelecionada) ?>" required>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary">Consultar data</button>
            <a href="faturamentoDiario.php" class="btn btn-outline-secondary">Hoje</a>
        </div>
        <div class="col-md-4 text-md-end">
            <button type="button" class="btn btn-outline-dark" onclick="window.print()">
                <i class="bi bi-printer"></i> Imprimir resumo
            </button>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Faturamento em <?= h(data_br($dataSelecionada)) ?></div>
                <div class="h4 mb-0 text-success"><?= h(moeda_br($faturamentoDia)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Pagamentos Confirmados</div>
                <div class="h4 mb-0"><?= (int) $qtdPagosDia ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Ticket Médio</div>
                <div class="h4 mb-0"><?= h(moeda_br($ticketMedio)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-primary shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Total Geral Acumulado</div>
                <div class="h4 mb-0 text-primary"><?= h(moeda_br($totalGeralPago)) ?></div>
                <?php if ($totalAnuladoDia > 0): ?>
                    <div class="small text-danger mt-1">Anulado no dia: <?= h(moeda_br($totalAnuladoDia)) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Por Categoria</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Categoria</th>
                            <th class="text-center">Qtd</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($porCategoria)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Sem pagamentos confirmados nesta data.</td></tr>
                        <?php else: ?>
                            <?php foreach ($porCategoria as $cat): ?>
                                <tr>
                                    <td><?= h($cat['categoria']) ?></td>
                                    <td class="text-center"><?= (int) $cat['qtd'] ?></td>
                                    <td class="text-end fw-semibold"><?= h(moeda_br($cat['subtotal'])) ?></td>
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
            <div class="card-header bg-white fw-semibold">Por Forma de Pagamento</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Forma de Pagamento</th>
                            <th class="text-center">Qtd</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($porForma)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">Sem movimentações para exibir.</td></tr>
                        <?php else: ?>
                            <?php foreach ($porForma as $fp): ?>
                                <tr>
                                    <td><?= h($fp['forma_pagamento']) ?></td>
                                    <td class="text-center"><?= (int) $fp['qtd'] ?></td>
                                    <td class="text-end fw-semibold"><?= h(moeda_br($fp['subtotal'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Movimentações do Dia (<?= h(data_br($dataSelecionada)) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Descrição</th>
                    <th>Categoria</th>
                    <th>Forma</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th class="text-end no-print">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($movimentacoes)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Nenhum lançamento nesta data.</td></tr>
                <?php else: ?>
                    <?php foreach ($movimentacoes as $m): ?>
                        <tr>
                            <td>#<?= (int) $m['id'] ?></td>
                            <td><?= h($m['descricao']) ?></td>
                            <td><?= h($m['categoria']) ?></td>
                            <td><?= h($m['forma_pagamento']) ?></td>
                            <td><?= h(moeda_br($m['valor'])) ?></td>
                            <td>
                                <?php if ($m['status'] === 'pago'): ?>
                                    <span class="badge bg-success">Pago</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Anulado</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end no-print">
                                <a href="recibo.php?id=<?= (int) $m['id'] ?>" class="btn btn-outline-secondary btn-sm">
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

<?php include __DIR__ . '/../includes/rodape.php'; ?>
