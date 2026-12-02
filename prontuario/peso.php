<?php
require_once __DIR__ . '/functions.php';

$id = (int) ($_GET['id_animal'] ?? $_POST['id_animal'] ?? 0);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $animal = $id > 0 ? get_animal($id) : null;
    $weight = (float) ($_POST['peso_kg'] ?? 0);
    $date = $_POST['data_peso'] ?? date('Y-m-d');

    if ($animal && $weight > 0) {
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
    } else {
        $message = 'Selecione um animal e informe um peso válido.';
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
                        <?= $id === (int) $animalOption['id_animal'] ? 'selected' : '' ?>
                    ><?= h($animalOption['nome']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label" for="peso_kg">Peso (kg)</label>
            <input class="form-control" id="peso_kg" type="number" min="0.01" step="0.01" name="peso_kg" required>
        </div>

        <div class="mb-3">
            <label class="form-label" for="data_peso">Data</label>
            <input class="form-control" id="data_peso" type="date" name="data_peso" value="<?= h(date('Y-m-d')) ?>" required>
        </div>

        <button class="btn btn-success" type="submit">Salvar peso</button>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
