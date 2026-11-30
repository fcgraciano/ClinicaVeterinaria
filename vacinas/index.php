<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('veterinario'));
require_once __DIR__ . '/../includes/conexao.php';

$totalAplicadas = 0;
$proximas30Dias = 0;
$atrasadas = 0;
$erroTabela = false;

$resStats = mysqli_query(
    $conexao,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN data_proxima_dose IS NOT NULL AND data_proxima_dose BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS proximas,
        SUM(CASE WHEN data_proxima_dose IS NOT NULL AND data_proxima_dose < CURDATE() THEN 1 ELSE 0 END) AS atrasadas
     FROM vacinas_aplicadas"
);

if ($resStats) {
    $stats = mysqli_fetch_assoc($resStats);
    if ($stats) {
        $totalAplicadas = (int) $stats['total'];
        $proximas30Dias = (int) $stats['proximas'];
        $atrasadas      = (int) $stats['atrasadas'];
    }
    mysqli_free_result($resStats);
} else {
    $erroTabela = true;
}

include '../includes/cabecalho.php';
?>

<style>
    .vacinas-container {
        padding-top: 25px;
        padding-bottom: 40px;
    }

    .vacinas-banner {
        background: linear-gradient(135deg, #11796f, #159589);
        color: white;
        padding: 40px;
        border-radius: 16px;
        margin-bottom: 30px;
        box-shadow: 0 4px 12px rgba(17, 121, 111, 0.12);
    }

    .vacinas-banner h1 {
        font-size: 32px;
        font-weight: 600;
        margin-bottom: 12px;
    }

    .vacinas-banner p {
        font-size: 17px;
        margin-bottom: 0;
    }

    .vacinas-stat {
        background: #ffffff;
        border: 1px solid #dedede;
        border-radius: 12px;
        padding: 20px;
        height: 100%;
    }

    .vacinas-stat-valor {
        font-size: 28px;
        font-weight: 700;
        color: #11796f;
        line-height: 1.2;
    }
</style>

<div class="container vacinas-container">

    <!-- Banner -->
    <div class="vacinas-banner">
        <h1>Controle de Vacinação</h1>
        <p>
            Gerencie as vacinas aplicadas nos animais da clínica e acompanhe os próximos reforços.
        </p>
    </div>

    <?php if ($erroTabela): ?>
        <div class="alert alert-warning mb-4">
            A tabela <code>vacinas_aplicadas</code> ainda não foi criada.
            Execute o arquivo <code>banco/04_vacinas.sql</code> no phpMyAdmin.
        </div>
    <?php endif; ?>

    <!-- Resumo rápido -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="vacinas-stat">
                <div class="text-muted small mb-1">Vacinas registradas</div>
                <div class="vacinas-stat-valor"><?php echo $totalAplicadas; ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="vacinas-stat">
                <div class="text-muted small mb-1">Reforços nos próximos 30 dias</div>
                <div class="vacinas-stat-valor text-warning"><?php echo $proximas30Dias; ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="vacinas-stat">
                <div class="text-muted small mb-1">Reforços atrasados</div>
                <div class="vacinas-stat-valor text-danger"><?php echo $atrasadas; ?></div>
            </div>
        </div>
    </div>

</div>

<?php include '../includes/rodape.php'; ?>
