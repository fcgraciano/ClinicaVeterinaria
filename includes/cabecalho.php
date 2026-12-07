<!doctype html>
<?php
// Caminho relativo até a raiz do sistema.
// Páginas dentro de subpastas devem definir $base antes de incluir este arquivo.
// Ex.: $base = '../../';
$base = $base ?? '../';
?>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patas & Cia</title>

    <!-- Bootstrap e ícones -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Nosso CSS -->
    <link rel="stylesheet" href="<?= $base ?>css/estilo.css">
    <link rel="stylesheet" href="<?= $base ?>css/vacinas.css">
</head>
<body>

<!-- ============ MENU ============ -->
<!-- Os links de cada módulo ficam no arquivo menu.php da pasta do grupo -->
<nav class="navbar navbar-expand-lg navbar-dark barra-topo">
    <div class="container">
        <a class="navbar-brand" href="<?= $base ?>inicio/index.php">
            <i class="bi bi-heart-pulse-fill"></i> Patas & Cia
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav ms-auto">

                <li class="nav-item">
                    <a class="nav-link" href="<?= $base ?>inicio/index.php">Início</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= $base ?>vacinas/index.php">Vacinas</a>
                </li>

                <?php if (isset($_SESSION['usuario_nome'])): ?>
                <li class="nav-item"><span class="nav-link">Olá, <?php echo htmlspecialchars($_SESSION['usuario_nome'], ENT_QUOTES, 'UTF-8'); ?></span></li>
                <li class="nav-item"><a class="nav-link" href="<?= $base ?>Usuarios/Sair.php">Sair</a></li>
                <?php endif; ?>

              

            </ul>
        </div>
    </div>
</nav>

<!-- ============ CONTEÚDO DA PÁGINA ============ -->
<main class="container py-4">
