<?php include '../includes/cabecalho.php'; ?>

<div class="boas-vindas">
    <h1>Cadastro</h1>
    <p class="lead mb-0">Tutores e animais</p>
</div>

<h2 class="h5 mb-3">Opções do módulo</h2>

<div class="row g-3">

    <div class="col-6 col-lg-3">
        <a href="animais/index.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-heart-pulse"></i>
                <h3 class="h6 mt-2 text-dark">Animais</h3>
                <p class="small text-secondary mb-0">Cadastro dos animais</p>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="tutores/index.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-people"></i>
                <h3 class="h6 mt-2 text-dark">Tutores</h3>
                <p class="small text-secondary mb-0">Cadastro dos tutores</p>
            </div>
        </a>
    </div>

</div>

<?php include '../includes/rodape.php'; ?>
