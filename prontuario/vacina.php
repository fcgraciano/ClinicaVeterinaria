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
$message = '';
$vaccineName = trim($_POST['nome_vacina'] ?? '');
$date = $_POST['data_vacina'] ?? date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $animal = $hasSelectedAnimal ? get_animal($id) : null;

    if (!$animal) {
        $message = 'O animal selecionado não foi encontrado. Selecione-o novamente.';
    } elseif ($vaccineName === '') {
        $message = 'Informe o nome da vacina.';
    } elseif (strlen($vaccineName) > 80) {
        $message = 'O nome da vacina deve ter até 80 caracteres.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $message = 'Informe uma data válida para a aplicação.';
    } else {
        $statement = mysqli_prepare(
            $conexao,
            'INSERT INTO vacinacao (id_animal, nome_vacina, data_vacina) VALUES (?, ?, ?)'
        );
        mysqli_stmt_bind_param($statement, 'iss', $id, $vaccineName, $date);

        if (mysqli_stmt_execute($statement)) {
            header('Location: animal.php?id=' . $id);
            exit;
        }

        $message = 'Falha ao salvar a vacina: ' . mysqli_stmt_error($statement);
    }
}

$pageTitle = 'Registro de vacinação';
include __DIR__ . '/header.php';
$animals = mysqli_query($conexao, 'SELECT id_animal, nome FROM animal ORDER BY nome');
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
            <label class="form-label" for="nome_vacina">Vacina</label>
            <input
                class="form-control"
                id="nome_vacina"
                name="nome_vacina"
                maxlength="80"
                value="<?= h($vaccineName) ?>"
                required
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="data_vacina">Data de aplicação</label>
            <input class="form-control" id="data_vacina" type="date" name="data_vacina" value="<?= h($date) ?>" required>
        </div>

        <button class="btn btn-success" type="submit">Salvar vacinação</button>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
