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

    .vacinas-card {
        background: #ffffff;
        border: 1px solid #dedede;
        border-radius: 13px;
        padding: 30px;
        height: 100%;
        transition: all 0.3s ease;
    }

    .vacinas-card:hover {
        transform: translateY(-5px);
        border-color: #11796f;
        box-shadow: 0 8px 22px rgba(0, 0, 0, 0.08);
    }

    .vacinas-icone {
        width: 65px;
        height: 65px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #e5f4f1;
        color: #11796f;
        border-radius: 12px;
        font-size: 30px;
        margin-bottom: 22px;
    }

    .vacinas-card h3 {
        font-size: 21px;
        font-weight: 600;
        color: #11796f;
        margin-bottom: 12px;
    }

    .vacinas-card p {
        color: #6c757d;
        font-size: 15px;
        line-height: 1.6;
        min-height: 48px;
    }

    .vacinas-botao {
        display: inline-block;
        background-color: #11796f;
        color: white !important;
        text-decoration: none !important;
        padding: 12px 22px;
        border-radius: 7px;
        font-weight: 500;
        transition: 0.3s;
        margin-top: 12px;
    }

    .vacinas-botao:hover {
        background-color: #0d625a;
        color: white;
    }

    .vacinas-info {
        background-color: #eaf5f3;
        border-left: 4px solid #11796f;
        padding: 16px 20px;
        border-radius: 7px;
        margin-top: 25px;
        color: #35645e;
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

    <!-- Ações principais -->
    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="vacinas-card">
                <div class="vacinas-icone">
                    <i class="bi bi-shield-plus"></i>
                </div>
                <h3>Registrar Vacinação</h3>
                <p>
                    Lance uma nova dose aplicada em um animal, informando vacina,
                    lote, fabricante, data da aplicação e previsão de reforço.
                </p>
                <a href="registrar.php" class="vacinas-botao">
                    Nova Vacinação <span class="ms-1">→</span>
                </a>
            </div>
        </div>

        <div class="col-md-6 mb-4">
            <div class="vacinas-card">
                <div class="vacinas-icone">
                    <i class="bi bi-card-checklist"></i>
                </div>
                <h3>Carteira e Histórico</h3>
                <p>
                    Consulte todas as vacinas aplicadas, filtre por animal ou status
                    de reforço, edite registros ou remova lançamentos.
                </p>
                <a href="historico.php" class="vacinas-botao">
                    Ver Histórico <span class="ms-1">→</span>
                </a>
            </div>
        </div>
    </div>

    <div class="vacinas-info">
        <strong>Dica:</strong> Para registrar uma vacinação, o animal já deve estar cadastrado no módulo de
        <a href="../cadastro/animais.php" class="fw-semibold" style="color: #11796f;">Cadastro de Animais</a>.
    </div>

</div>

<?php include '../includes/rodape.php'; ?>
