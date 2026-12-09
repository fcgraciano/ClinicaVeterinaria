<?php
// Barra de navegação do módulo. Antes do include, defina $pagina = painel | contas | pagamentos | fechamento.
$pagina = $pagina ?? '';
$abas = [
    'painel'     => ['index.php',             'bi-grid-1x2',       'Painel'],
    'contas'     => ['contas_receber.php',    'bi-cash-stack',     'Contas a receber'],
    'pagamentos' => ['pagamentos.php',        'bi-receipt',        'Pagamentos'],
    'fechamento' => ['fechamento_mensal.php', 'bi-calendar2-check', 'Fechamento mensal'],
];
?>
<style>.fin-nav .nav-link{color:#0f766e}.fin-nav .nav-link.active{background:#0f766e;color:#fff}</style>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <ul class="nav nav-pills fin-nav">
        <?php foreach ($abas as $k => [$href, $icone, $rotulo]): ?>
            <li class="nav-item">
                <a class="nav-link <?= $k === $pagina ? 'active' : '' ?>" href="<?= $href ?>" <?= $k === $pagina ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= $icone ?>"></i> <?= $rotulo ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="small text-secondary">
        <i class="bi bi-person-circle"></i> <?= h($_SESSION['usuario_nome'] ?? '') ?> (<?= h($_SESSION['usuario_tipo'] ?? '') ?>)
        · <a href="logout.php">Sair</a>
    </div>
</div>
