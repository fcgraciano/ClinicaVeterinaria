<?php
if (!isset($pageTitle)) {
    $pageTitle = 'Prontuário';
}

include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="index.php">Buscar pacientes</a>
    <a class="btn btn-outline-secondary btn-sm" href="peso.php">Pesos</a>
    <a class="btn btn-outline-secondary btn-sm" href="vacina.php">Vacinas</a>
    <a class="btn btn-outline-secondary btn-sm" href="alergia.php">Alergias</a>
</div>

<h1 class="mb-4"><?= h($pageTitle) ?></h1>
