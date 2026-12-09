<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('financeiro', 'estoque', 'recepcao', 'veterinario'));
include '../includes/cabecalho.php';
?>

<h1>Relatórios</h1>

<p class="text-secondary">Relatórios gerenciais da clínica.</p>

<div class="row g-3">

    <?php if (usuario_tem_role(array('financeiro'))): ?>
    <div class="col-6 col-lg-3">
        <a href="faturamento_diario.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-calendar-day"></i>
                <h2 class="h6 mt-2 text-dark">Faturamento diário</h2>
                <p class="small text-secondary mb-0">Total recebido por dia, com filtro de datas</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="faturamento_mensal.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-calendar-month"></i>
                <h2 class="h6 mt-2 text-dark">Faturamento mensal</h2>
                <p class="small text-secondary mb-0">Por categoria, com exportação em CSV</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="relatorio_faturamento_vacinas/index.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-cash-coin"></i>
                <h2 class="h6 mt-2 text-dark">Faturamento de Vacinas</h2>
                <p class="small text-secondary mb-0">Receitas, valores recebidos e pagamentos em aberto</p>
            </div>
        </a>
    </div>
    <?php endif; ?>

    <?php if (usuario_tem_role(array('estoque', 'financeiro'))): ?>
    <div class="col-6 col-lg-3">
        <a href="estoque.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-box-seam"></i>
                <h2 class="h6 mt-2 text-dark">Estoque</h2>
                <p class="small text-secondary mb-0">Validade, estoque mínimo e produtos mais usados</p>
            </div>
        </a>
    </div>
    <?php endif; ?>

    <?php if (usuario_tem_role(array('recepcao', 'veterinario'))): ?>
    <div class="col-6 col-lg-3">
        <a href="vacinas_pendentes.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-shield-exclamation"></i>
                <h2 class="h6 mt-2 text-dark">Vacinas pendentes</h2>
                <p class="small text-secondary mb-0">Doses vencidas ou perto de vencer</p>
            </div>
        </a>
    </div>
    <?php endif; ?>

</div>

<?php include '../includes/rodape.php'; ?>
