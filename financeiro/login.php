<?php

require_once "conexaoBD.php";
require_once "sessao.php";

if (isset($_SESSION['usuario_id'])) {
    header("Location: index.php");
    exit;
}

$erro = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    $sql = "SELECT * FROM usuarios
            WHERE email = :email AND ativo = 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['email' => $email]);

    $usuario = $stmt->fetch();

    if ($usuario && password_verify($senha, $usuario['senha'])) {

        session_regenerate_id(true);

        $_SESSION['usuario_id'] = $usuario['id'];
        $_SESSION['usuario_nome'] = $usuario['nome'];
        $_SESSION['usuario_tipo'] = $usuario['tipo'];
        $_SESSION['ultimo_acesso'] = time();

        header("Location: index.php");
        exit;

    } else {

        $erro = "E-mail ou senha incorretos.";

    }
}

?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Patas & Cia</title>

    <!-- Bootstrap e ícones (os mesmos do includes/cabecalho.php) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../css/estilo.css">
</head>
<body class="d-flex align-items-center" style="min-height:100vh">

<main class="container" style="max-width:420px">

    <div class="boas-vindas text-center mb-3">
        <i class="bi bi-heart-pulse-fill fs-1" style="color:#f59e0b"></i>
        <h1 class="h3 mt-2 mb-1">Patas & Cia</h1>
        <p class="mb-0">Clínica Veterinária · Financeiro</p>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h2 class="h5 mb-3">Entrar no sistema</h2>

            <?php if (isset($_GET['erro']) && $_GET['erro'] === 'expirada'): ?>
                <div class="alert alert-warning" role="alert">Sua sessão expirou por inatividade. Entre novamente.</div>
            <?php endif; ?>

            <?php if ($erro !== ""): ?>
                <div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label" for="email">E-mail</label>
                    <input class="form-control" type="email" id="email" name="email" autocomplete="username" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="senha">Senha</label>
                    <input class="form-control" type="password" id="senha" name="senha" autocomplete="current-password" required>
                </div>
                <button class="btn btn-success w-100" type="submit">
                    <i class="bi bi-box-arrow-in-right"></i> Entrar
                </button>
            </form>
        </div>
    </div>

</main>

</body>
</html>
