<?php
$base = '../../';
include __DIR__ . '/../../includes/conexao.php';
include __DIR__ . '/../../includes/funcoes.php';

$erro = '';
$voltarParam = $_GET['voltar'] ?? $_POST['voltar'] ?? '';
$voltar = is_string($voltarParam) && $voltarParam === 'vacinas' ? 'vacinas' : '';
$urlVoltar = $voltar === 'vacinas' ? '../../vacinas/index.php' : '../index.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nome     = trim($_POST['nome'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');

    if ($nome === '') {
        $erro = 'Informe o nome do tutor.';
    } elseif (mb_strlen($nome) > 120) {
        $erro = 'O nome deve ter no máximo 120 caracteres.';
    } elseif ($email !== '' && mb_strlen($email) > 150) {
        $erro = 'O e-mail deve ter no máximo 150 caracteres.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } elseif ($telefone !== '' && mb_strlen($telefone) > 30) {
        $erro = 'O telefone deve ter no máximo 30 caracteres.';
    } else {
        $emailParam    = $email === '' ? null : $email;
        $telefoneParam = $telefone === '' ? null : $telefone;

        $sql  = 'INSERT INTO tutores (nome, email, telefone) VALUES (?, ?, ?)';
        $stmt = mysqli_prepare($conexao, $sql);
        mysqli_stmt_bind_param($stmt, 'sss', $nome, $emailParam, $telefoneParam);

        if (mysqli_stmt_execute($stmt)) {
            $destino = $voltar === 'vacinas' ? 'index.php?ok=1&voltar=vacinas' : 'index.php?ok=1';
            header('Location: ' . $destino);
            exit;
        }

        $erro = 'Erro ao salvar o tutor: ' . mysqli_error($conexao);
    }
}

$tutores = mysqli_fetch_all(
    mysqli_query(
        $conexao,
        'SELECT id, nome, email, telefone
           FROM tutores
          WHERE ativo = 1
          ORDER BY nome'
    ),
    MYSQLI_ASSOC
);

include __DIR__ . '/../../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Tutores</h1>
        <p class="text-secondary mb-0">Cadastro dos tutores e contatos para avisos</p>
    </div>
    <a href="<?= h($urlVoltar) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Voltar
    </a>
</div>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<?php if (isset($_GET['ok'])): ?>
    <div class="alert alert-success">Tutor cadastrado com sucesso!</div>
<?php endif; ?>

<div class="row g-4">

    <div class="col-12 col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6 mb-3">
                    <i class="bi bi-plus-circle me-1"></i> Novo tutor
                </h2>

                <form method="post" action="index.php" class="row g-3">
                    <input type="hidden" name="voltar" value="<?= h($voltar) ?>">

                    <div class="col-12">
                        <label for="nome" class="form-label">Nome</label>
                        <input type="text" class="form-control" id="nome" name="nome"
                               maxlength="120" required placeholder="Ex.: Maria Silva"
                               value="<?= h($_POST['nome'] ?? '') ?>">
                    </div>

                    <div class="col-12">
                        <label for="email" class="form-label">E-mail (opcional)</label>
                        <input type="email" class="form-control" id="email" name="email"
                               maxlength="150" placeholder="Ex.: maria@email.com"
                               value="<?= h($_POST['email'] ?? '') ?>">
                        <div class="form-text">Usado nos lembretes de vacinas a vencer.</div>
                    </div>

                    <div class="col-12">
                        <label for="telefone" class="form-label">Telefone (opcional)</label>
                        <input type="text" class="form-control" id="telefone" name="telefone"
                               maxlength="30" placeholder="Ex.: (11) 99999-9999"
                               value="<?= h($_POST['telefone'] ?? '') ?>">
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-sistema">
                            <i class="bi bi-check-lg"></i> Salvar tutor
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6 mb-3">
                    <i class="bi bi-list-ul me-1"></i> Tutores cadastrados
                    <span class="badge text-bg-secondary"><?= count($tutores) ?></span>
                </h2>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nome</th>
                                <th>E-mail</th>
                                <th>Telefone</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($tutores) === 0): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-secondary py-3">
                                        Nenhum tutor cadastrado.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($tutores as $tutor): ?>
                                    <tr>
                                        <td class="text-secondary">#<?= (int) $tutor['id'] ?></td>
                                        <td><strong><?= h($tutor['nome']) ?></strong></td>
                                        <td><?= !empty($tutor['email']) ? h($tutor['email']) : '—' ?></td>
                                        <td><?= !empty($tutor['telefone']) ? h($tutor['telefone']) : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

<?php include __DIR__ . '/../../includes/rodape.php'; ?>
