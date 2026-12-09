<?php
require_once __DIR__ . '/functions.php';

if (!in_array('veterinario', $_SESSION['roles'] ?? array(), true)) {
    http_response_code(403);
    exit('Apenas usuários com perfil de veterinário podem registrar consultas.');
}

$id = (int) ($_GET['id_animal'] ?? $_POST['id_animal'] ?? 0);
$animal = get_animal($id);

if (!$animal) {
    http_response_code(404);
    exit('Animal não encontrado.');
}

$veterinarians = array();
$veterinarianResult = mysqli_query(
    $conexao,
    "SELECT u.id AS id_veterinario, u.nome
       FROM usuarios u
       JOIN usuario_grupos ug ON ug.usuario_id = u.id
       JOIN grupos_usuario g ON g.id = ug.grupo_id
      WHERE g.role = 'veterinario' AND u.ativo = 1
      ORDER BY u.nome"
);

if ($veterinarianResult) {
    while ($veterinarian = mysqli_fetch_assoc($veterinarianResult)) {
        $veterinarians[(int) $veterinarian['id_veterinario']] = $veterinarian['nome'];
    }
}

$error = '';
$selectedVeterinarianId = (int) ($_POST['id_veterinario'] ?? 0);
$date = $_POST['data_consulta'] ?? date('Y-m-d\TH:i');
$location = trim($_POST['local_atendimento'] ?? 'Clínica');
$diagnosis = trim($_POST['diagnostico'] ?? '');
$procedure = trim($_POST['procedimento'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($veterinarians[$selectedVeterinarianId])) {
        $error = 'Selecione um veterinário cadastrado.';
    } elseif ($date === '') {
        $error = 'Informe a data e o horário.';
    } elseif ($location === '') {
        $error = 'Informe o local do atendimento.';
    } else {
        $consultationDate = DateTime::createFromFormat('Y-m-d\TH:i', $date);

        if (!$consultationDate || $consultationDate->format('Y-m-d\TH:i') !== $date) {
            $error = 'Informe uma data e horário válidos.';
        }
    }

    if ($error === '') {
        $dateForDatabase = $consultationDate->format('Y-m-d H:i:s');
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
            $selectedVeterinarianId,
            $dateForDatabase,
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

<?php if (count($veterinarians) === 0) : ?>
    <div class="alert alert-warning">
        Não há veterinários cadastrados. Cadastre um veterinário antes de registrar a consulta.
    </div>
<?php endif; ?>

<form method="post" class="card">
    <div class="card-body">
        <input type="hidden" name="id_animal" value="<?= $id ?>">

        <div class="mb-3">
            <label class="form-label" for="id_veterinario">Veterinário que realizou a consulta *</label>
            <select
                class="form-select"
                id="id_veterinario"
                name="id_veterinario"
                required
                <?= count($veterinarians) === 0 ? 'disabled' : '' ?>
            >
                <option value="">Selecione o veterinário</option>
                <?php foreach ($veterinarians as $veterinarianId => $veterinarianName) : ?>
                    <option
                        value="<?= $veterinarianId ?>"
                        <?= $selectedVeterinarianId === $veterinarianId ? 'selected' : '' ?>
                    ><?= h($veterinarianName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label" for="data_consulta">Data e hora *</label>
            <input
                class="form-control"
                id="data_consulta"
                type="datetime-local"
                name="data_consulta"
                required
                value="<?= h($date) ?>"
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="local_atendimento">Local do atendimento *</label>
            <input
                class="form-control"
                id="local_atendimento"
                name="local_atendimento"
                value="<?= h($location) ?>"
                required
                placeholder="Clínica, domicílio..."
            >
        </div>

        <div class="mb-3">
            <label class="form-label" for="diagnostico">Diagnóstico</label>
            <textarea class="form-control" id="diagnostico" name="diagnostico" rows="4"><?= h($diagnosis) ?></textarea>
        </div>

        <div class="mb-3">
            <label class="form-label" for="procedimento">Procedimento realizado</label>
            <textarea class="form-control" id="procedimento" name="procedimento" rows="3"><?= h($procedure) ?></textarea>
        </div>

        <button class="btn btn-success" type="submit" <?= count($veterinarians) === 0 ? 'disabled' : '' ?>>
            Salvar consulta
        </button>
        <a class="btn btn-secondary" href="animal.php?id=<?= $id ?>">Cancelar</a>
    </div>
</form>

<?php include __DIR__ . '/footer.php'; ?>
