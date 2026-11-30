<?php
session_start();
$_SESSION['cadastro_categoria_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['cadastro_categoria_token'];
session_write_close();
include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="col-lg-6 mx-auto">
<h1 class="mb-3">Cadastrar categoria</h1>

<noscript><p>Ative o JavaScript para cadastrar a categoria pelo formul?rio.</p></noscript>
<div id="situacao-categoria" role="status" hidden></div>

<form id="form-categoria" method="post" action="api-categorias.php" class="card card-body">
    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
    <div class="mb-3">
        <label class="form-label" for="nome">Nome da categoria</label>
        <input class="form-control" type="text" id="nome" name="nome" maxlength="100" required>
        <div class="invalid-feedback" id="nome-erro"></div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary" type="submit">Cadastrar</button>
        <a class="btn btn-outline-secondary" href="index.php">Cancelar</a>
    </div>
</form>

<script src="cadastrar-categoria.js" defer></script>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
