
<?php
require_once "proteger.php";
?>

<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <title>Patas & Cia</title>
</head>

<body>

    <h1>Clínica Veterinária Patas & Cia</h1>

    <h3>
        Bem-vindo,
        <?= htmlspecialchars($_SESSION['usuario_nome']) ?>!
    </h3>

    <p>
        Tipo de usuário:
        <?= htmlspecialchars($_SESSION['usuario_tipo']) ?>
    </p>

    <?php if (
        in_array($_SESSION['usuario_tipo'], ['admin', 'financeiro'], true)
    ): ?>

        <h2>Módulo Financeiro</h2>

        <a href="financeiro/pagamentos.php">
            Pagamentos
        </a><br>

        <a href="financeiro/contas_pagar.php">
            Contas a pagar
        </a><br>

        <a href="financeiro/contas_receber.php">
            Contas a receber
        </a><br>

        <a href="financeiro/faturamento.php">
            Faturamento mensal
        </a><br>

    <?php endif; ?>

    <?php if ($_SESSION['usuario_tipo'] === 'admin'): ?>

        <h2>Administração</h2>

        <a href="usuarios.php">
            Gerenciar usuários
        </a>

    <?php endif; ?>

    <br><br>

    <a href="logout.php">Sair da conta</a>

</body>
</html>
