<?php
require_once __DIR__ . '/functions.php';

$submittedAnimalId = (
    $_SERVER['REQUEST_METHOD'] === 'POST'
        ? ($_POST['id_animal'] ?? '')
        : ($_GET['id_animal'] ?? '')
);
$parsedAnimalId = filter_var($submittedAnimalId, FILTER_VALIDATE_INT);
$hasSelectedAnimal = $parsedAnimalId !== false && $parsedAnimalId >= 0;
$id = $hasSelectedAnimal ? $parsedAnimalId : 0;
$animal = $hasSelectedAnimal ? get_animal($id) : null;

if ($hasSelectedAnimal && !$animal) {
    http_response_code(404);
    exit('Animal não encontrado.');
}

$message = '';
$description = trim($_POST['descricao_alergia'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$animal) {
        $message = 'Selecione um animal.';
    } elseif ($description === '') {
        $message = 'Informe a alergia.';
    } else {
        mysqli_begin_transaction($conexao);

        $allergyStatement = mysqli_prepare(
            $conexao,
            'INSERT INTO alergia (descricao_alergia)
             VALUES (?)
             ON DUPLICATE KEY UPDATE id_alergia = LAST_INSERT_ID(id_alergia)'
        );
        mysqli_stmt_bind_param($allergyStatement, 's', $description);

        if (mysqli_stmt_execute($allergyStatement)) {
            $allergyId = mysqli_insert_id($conexao);
            $linkStatement = mysqli_prepare(
                $conexao,
                'INSERT IGNORE INTO animal_alergia (id_animal, id_alergia) VALUES (?, ?)'
            );
            mysqli_stmt_bind_param($linkStatement, 'ii', $id, $allergyId);

            if (mysqli_stmt_execute($linkStatement)) {
                mysqli_commit($conexao);
                header('Location: animal.php?id=' . $id);
                exit;
            }

            $message = 'Não foi possível associar a alergia: ' . mysqli_stmt_error($linkStatement);
        } else {
            $message = 'Não foi possível salvar a alergia: ' . mysqli_stmt_error($allergyStatement);
        }

        mysqli_rollback($conexao);
    }
}

$animals = mysqli_query($conexao, 'SELECT id_animal, nome FROM animal ORDER BY nome');
$pageTitle = 'Registrar alergia';
include __DIR__ . '/header.php';
?>

<?php if ($message !== '') : ?>
    <div class="alert alert-warning"><?= h($message) ?></div>
<?php endif; ?>

<form method="post" class="card">
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label" for="id_animal">Animal</label>
            <select id="id_animal" name="id_animal" class="form-select" required>
                <option value="">Selecione</option>
                <?php while ($animalOption = mysqli_fetch_assoc($animals)) : ?>
                    <option
                        value="<?= (int) $animalOption['id_animal'] ?>"
                        <?= $hasSelectedAnimal && $id === (int) $animalOption['id_animal'] ? 'selected' : '' ?>
                    ><?= h($animalOption['nome']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label" for="descricao_alergia">Alergia</label>
            <input
                class="form-control"
                id="descricao_alergia"
                name="descricao_alergia"
                maxlength="120"
                value="<?= h($description) ?>"
                placeholder="Ex.: alergia a determinado alimento"
                required
            >
            <div class="form-text">Alergias já cadastradas serão reutilizadas.</div>
        </div>

        <button class="btn btn-success" type="submit">Salvar alergia</button>
        <?php if ($hasSelectedAnimal) : ?>
            <a class="btn btn-secondary" href="animal.php?id=<?= $id ?>">Cancelar</a>
        <?php endif; ?>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
