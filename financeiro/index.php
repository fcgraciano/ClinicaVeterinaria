<?php require_once __DIR__ . '/../includes/autenticacao.php'; exigir_role(array('financeiro')); include '../includes/cabecalho.php'; ?>

<div class="container py-4">
    <h1 class="h3 mb-3">Financeiro</h1>
    <p class="text-muted">Consulte pagamentos, filtre registros e realize anulações.</p>
    <a href="historico.php" class="btn btn-primary">
        Histórico de Pagamentos
    </a>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>