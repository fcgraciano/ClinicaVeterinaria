<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_login();
include '../includes/cabecalho.php';
?>

<div class="boas-vindas">
    <h1>Vacinas</h1>
    <p class="lead mb-0">Controle de vacinação</p>
</div>

<h2 class="h5 mb-3">Opções do módulo</h2>

<div class="row g-3">

    <div class="col-6 col-lg-4">
        <a href="lote/index.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-upc-scan"></i>
                <h3 class="h6 mt-2 text-dark">Lote Vacinas</h3>
                <p class="small text-secondary mb-0">Cadastro dos lotes recebidos</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-4">
        <a href="aplicacao.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <svg class="icone-seringa" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m3 21 4-4m-1-1 8-8 2 2-8 8m7-9 4-4m-2-2 4 4" />
                    <path d="m9 13 2 2m0-4 2 2m0-4 2 2" />
                </svg>
                <h3 class="h6 mt-2 text-dark">Aplicação Vacinas</h3>
                <p class="small text-secondary mb-0">Registro de doses, triagem, peso e pagamento</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-4">
        <a href="vencer.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-calendar-event"></i>
                <h3 class="h6 mt-2 text-dark">Vacinas a vencer</h3>
                <p class="small text-secondary mb-0">Doses vencidas, alertas e faturamento</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-4">
        <a href="notificar.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-bell"></i>
                <h3 class="h6 mt-2 text-dark">Notificações</h3>
                <p class="small text-secondary mb-0">Processar envios de lembretes aos tutores</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-4">
        <a href="../cadastro/cadastro_tutor.php?voltar=vacinas" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-people"></i>
                <h3 class="h6 mt-2 text-dark">Cadastro de Tutores</h3>
                <p class="small text-secondary mb-0">Cadastro de tutores e contatos para avisos</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-4">
        <a href="../cadastro/animais/index.php?voltar=vacinas" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-heart-pulse"></i>
                <h3 class="h6 mt-2 text-dark">Cadastro de Animais</h3>
                <p class="small text-secondary mb-0">Cadastro dos animais e vínculo com tutor</p>
            </div>
        </a>
    </div>

</div>

<?php include '../includes/rodape.php'; ?>
