<?php
require_once __DIR__ . '/functions.php';

$id = (int) ($_GET['id_animal'] ?? $_POST['id_animal'] ?? 0);
$animal = get_animal($id);

if (!$animal) {
    http_response_code(404);
    exit('Animal não encontrado.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $veterinarianId = (int) ($_SESSION['veterinario_id'] ?? $_SESSION['usuario_id'] ?? 0);
    $date = $_POST['data_consulta'] ?? '';
    $diagnosis = trim($_POST['diagnostico'] ?? '');
    $procedure = trim($_POST['procedimento'] ?? '');
    $location = trim($_POST['local_atendimento'] ?? 'Clínica');

    if ($veterinarianId <= 0) {
        $error = 'Não foi possível identificar o veterinário logado.';
    } elseif ($date === '') {
        $error = 'Informe a data e o horário.';
    } else {
        $statement = mysqli_prepare(
            $conexao,
            'INSERT INTO consulta
                (id_animal, id_veterinario, data_consulta, diagnostico, procedimento, local_atendimento)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        mysqli_stmt_bind_param(
            $statement,
            'iissss',
            $id,
            $veterinarianId,
            $date,
            $diagnosis,
            $procedure,
            $location
        );

        if (mysqli_stmt_execute($statement)) {
            header('Location: animal.php?id=' . $id);
            exit;
        }

        $error = 'Erro ao salvar consulta: ' . mysqli_stmt_error($statement);
    }
}

$pageTitle = 'Nova consulta — ' . $animal['nome'];
include __DIR__ . '/header.php';
?>

<?php if ($error !== '') : ?>
    <div class="alert alert-danger"><?= h($error) ?></div>
<?php endif; ?>

<form method="post" class="card">
    <div class="card-body">
        <input type="hidden" name="id_animal" value="<?= $id ?>">

        <div class="mb-3">
            <label class="form-label" for="data_consulta">Data e hora *</label>
            <input
                class="form-control"
                id="data_consulta"
                type="datetime-local"
                name="data_consulta"
                required
                value="<?= h($_POST['data_consulta'] ?? date('Y-m-d\TH:i')) ?>"
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="local_atendimento">Local do atendimento</label>
            <input
                class="form-control"
                id="local_atendimento"
                name="local_atendimento"
                value="<?= h($_POST['local_atendimento'] ?? 'Clínica') ?>"
                required
                placeholder="Clínica, domicílio..."
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="diagnostico">Diagnóstico</label>
            <textarea class="form-control" id="diagnostico" name="diagnostico" rows="4"><?= h($_POST['diagnostico'] ?? '') ?></textarea>
        </div>

        <div class="mb-3">
            <label class="form-label" for="procedimento">Procedimento realizado</label>
            <textarea class="form-control" id="procedimento" name="procedimento" rows="3"><?= h($_POST['procedimento'] ?? '') ?></textarea>
        </div>

        <button class="btn btn-success" type="submit">Salvar consulta</button>
        <a class="btn btn-secondary" href="animal.php?id=<?= $id ?>">Cancelar</a>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
