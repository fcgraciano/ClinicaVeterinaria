<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/funcoes.php';
require_once __DIR__ . '/rel_funcoes.php';
require_once __DIR__ . '/rel_consultas.php';
exigir_role(array('financeiro'));

// Filtro por data de início e fim (padrão: do dia 1 do mês até hoje)
$inicio = rel_ler_data('inicio', date('Y-m-01'));
$fim = rel_ler_data('fim', date('Y-m-d'));
$erro = '';
if ($inicio > $fim) {
    $erro = 'A data inicial não pode ser posterior à data final.';
    $linhas = array();
} else {
    $linhas = array();
    try {
        $linhas = rel_faturamento_diario($conexao, $inicio, $fim);
    } catch (mysqli_sql_exception $e) {
        $erro = rel_aviso_pagamentos();
    }
}

$total_geral = 0;
$total_pagamentos = 0;
foreach ($linhas as $l) {
    $total_geral += $l['total'];
    $total_pagamentos += $l['qtd'];
}

include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Faturamento diário</h1>
        <p class="text-secondary mb-0">Total recebido por dia. Pagamentos anulados não entram na soma.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
</div>

<?php if ($erro !== ''): ?>
    <div class="alert alert-warning"><?= h($erro) ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-12 col-sm-5">
                <label for="inicio" class="form-label">De</label>
                <input type="date" class="form-control" id="inicio" name="inicio" value="<?= h($inicio) ?>">
            </div>
            <div class="col-12 col-sm-5">
                <label for="fim" class="form-label">Até</label>
                <input type="date" class="form-control" id="fim" name="fim" value="<?= h($fim) ?>">
            </div>
            <div class="col-12 col-sm-2">
                <button type="submit" class="btn btn-sistema w-100"><i class="bi bi-search"></i> Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="card h-100">
            <div class="card-body">
                <p class="text-secondary small mb-1">Faturamento no período</p>
                <p class="h4 mb-0"><?= moeda_br($total_geral) ?></p>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="card h-100">
            <div class="card-body">
                <p class="text-secondary small mb-1">Pagamentos</p>
                <p class="h4 mb-0"><?= (int) $total_pagamentos ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Dia</th><th class="text-end">Pagamentos</th><th class="text-end">Total</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <tr>
                            <td><?= data_br($l['dia']) ?></td>
                            <td class="text-end"><?= (int) $l['qtd'] ?></td>
                            <td class="text-end"><?= moeda_br($l['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($linhas) === 0): ?>
                        <tr><td colspan="3" class="text-center text-secondary py-4">Nenhum pagamento no período.</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if (count($linhas) > 0): ?>
                    <tfoot>
                        <tr>
                            <th>Total do período</th>
                            <th class="text-end"><?= (int) $total_pagamentos ?></th>
                            <th class="text-end"><?= moeda_br($total_geral) ?></th>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
