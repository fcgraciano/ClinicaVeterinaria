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
$weightInput = str_replace(',', '.', trim($_POST['peso_kg'] ?? ''));
$date = $_POST['data_peso'] ?? date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $animal = $hasSelectedAnimal ? get_animal($id) : null;
    $weight = is_numeric($weightInput) ? (float) $weightInput : 0;

    if (!$animal) {
        $message = 'O animal selecionado não foi encontrado. Selecione-o novamente.';
    } elseif ($weight <= 0 || $weight > 9999.99) {
        $message = 'Informe um peso numérico maior que zero (até 9.999,99 kg).';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $message = 'Informe uma data válida para o registro.';
    } else {
        $statement = mysqli_prepare(
            $conexao,
            'INSERT INTO peso (id_animal, peso_kg, data_peso) VALUES (?, ?, ?)'
        );
        mysqli_stmt_bind_param($statement, 'ids', $id, $weight, $date);

        if (mysqli_stmt_execute($statement)) {
            header('Location: animal.php?id=' . $id);
            exit;
        }

        $message = 'Falha ao salvar o peso: ' . mysqli_stmt_error($statement);
    }
}

$pageTitle = 'Registro de peso';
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
            <label class="form-label" for="peso_kg">Peso (kg)</label>
            <input
                class="form-control"
                id="peso_kg"
                type="number"
                min="0.01"
                max="9999.99"
                step="0.01"
                name="peso_kg"
                value="<?= h($weightInput) ?>"
                required
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="data_peso">Data</label>
            <input class="form-control" id="data_peso" type="date" name="data_peso" value="<?= h($date) ?>" required>
        </div>

        <button class="btn btn-success" type="submit">Salvar peso</button>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
