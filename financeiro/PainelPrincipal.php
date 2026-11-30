<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('financeiro'));
include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
      <h1>Financeiro — Painel Principal</h1>
      <p class="text-muted mb-0">Resumo diário e movimentações da clínica</p>
    </div>
    <a href="relatorios.php" class="btn btn-primary">Relatórios (Período / Categoria / PDF / Excel)</a>
  </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
