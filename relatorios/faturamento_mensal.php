<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/funcoes.php';
require_once __DIR__ . '/rel_funcoes.php';
require_once __DIR__ . '/rel_consultas.php';
exigir_role(array('financeiro'));

// Faturamento do mês separado por categoria (a coluna de pagamentos mostra os serviços mais procurados)
list($mes, $inicio, $fim) = rel_intervalo_mes();
$erro = '';
$linhas = array();
try {
    $linhas = rel_faturamento_categoria($conexao, $inicio, $fim);
} catch (mysqli_sql_exception $e) {
    $erro = rel_aviso_pagamentos();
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
        <h1 class="h4 mb-1">Faturamento mensal por categoria</h1>
        <p class="text-secondary mb-0">Consulta, vacina, exame e demais categorias. Pagamentos anulados não entram.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
</div>

<?php if ($erro !== ''): ?>
    <div class="alert alert-warning"><?= h($erro) ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-12 col-sm-4">
                <label for="mes" class="form-label">Mês</label>
                <input type="month" class="form-control" id="mes" name="mes" value="<?= h($mes) ?>">
            </div>
            <div class="col-6 col-sm-4">
                <button type="submit" class="btn btn-sistema w-100"><i class="bi bi-search"></i> Gerar</button>
            </div>
            <div class="col-6 col-sm-4">
                <a class="btn btn-outline-secondary w-100" href="exportar_faturamento_csv.php?mes=<?= h($mes) ?>">
                    <i class="bi bi-download"></i> Exportar CSV
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Categoria</th>
                        <th class="text-end">Pagamentos</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">% do mês</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <tr>
                            <td><?= h($l['categoria']) ?></td>
                            <td class="text-end"><?= (int) $l['qtd'] ?></td>
                            <td class="text-end"><?= moeda_br($l['total']) ?></td>
                            <td class="text-end"><?= $total_geral > 0 ? number_format($l['total'] / $total_geral * 100, 1, ',', '.') . '%' : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($linhas) === 0): ?>
                        <tr><td colspan="4" class="text-center text-secondary py-4">Nenhum pagamento neste mês.</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if (count($linhas) > 0): ?>
                    <tfoot>
                        <tr>
                            <th>Total do mês</th>
                            <th class="text-end"><?= (int) $total_pagamentos ?></th>
                            <th class="text-end"><?= moeda_br($total_geral) ?></th>
                            <th></th>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
