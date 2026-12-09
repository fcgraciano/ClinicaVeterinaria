<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_login();
include __DIR__ . '/../includes/cabecalho.php';
?>

<h1 class="mb-3">Cadastro</h1>
<div class="row g-3">
    <?php foreach ([
        ['cadastro_tutor.php', 'person-plus', 'Cadastrar tutor'],
        ['tutores.php', 'people', 'Consultar tutores'],
        ['animais/index.php', 'heart-pulse', 'Cadastrar e consultar animais'],
    ] as [$url, $icone, $rotulo]): ?>
        <div class="col-md-4">
            <a class="card card-modulo h-100 text-decoration-none" href="<?= $url ?>">
                <div class="card-body">
                    <i class="bi bi-<?= $icone ?>" aria-hidden="true"></i>
                    <h2 class="h6 mt-2 text-dark"><?= $rotulo ?></h2>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
