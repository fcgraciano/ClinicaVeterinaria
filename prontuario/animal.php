<?php
require_once __DIR__ . '/functions.php';

$id = (int) ($_GET['id'] ?? 0);
$animal = get_animal($id);

if (!$animal) {
    http_response_code(404);
    exit('Animal não encontrado.');
}

$queries = array(
    'consultations' => array(
        'SELECT c.*, v.nome AS veterinario
         FROM consulta c
         JOIN usuarios v ON v.id = c.id_veterinario
         WHERE c.id_animal = ?
         ORDER BY c.data_consulta DESC',
    ),
    'weights' => array(
        'SELECT * FROM peso WHERE id_animal = ? ORDER BY data_peso DESC',
    ),
    'vaccinations' => array(
        "SELECT nome_vacina, data_vacina FROM vacinacao WHERE id_animal = ?
         UNION
         SELECT v.TipoVacina, va.data_aplicacao
           FROM vacinas_aplicadas va JOIN vacinas v ON v.Vacinaid = va.vacina_id
          WHERE va.animal_id = ? AND va.status = 'ativa'
         ORDER BY data_vacina DESC",
    ),
    'allergies' => array(
        'SELECT al.descricao_alergia
         FROM animal_alergia aa
         JOIN alergia al ON al.id_alergia = aa.id_alergia
         WHERE aa.id_animal = ?
         ORDER BY al.descricao_alergia',
    ),
);

foreach ($queries as $key => $query) {
    $statement = mysqli_prepare($conexao, $query[0]);
    if ($key === 'vaccinations') {
        mysqli_stmt_bind_param($statement, 'ii', $id, $id);
    } else {
        mysqli_stmt_bind_param($statement, 'i', $id);
    }
    mysqli_stmt_execute($statement);
    $queries[$key] = mysqli_stmt_get_result($statement);
}

$pageTitle = 'Ficha de ' . $animal['nome'];
include __DIR__ . '/header.php';
?>

<section class="card mb-4">
    <div class="card-body">
        <div class="row">
            <div class="col-md-8">
                <h2><?= h($animal['nome']) ?></h2>
                <p class="mb-1">
                    <strong>Espécie:</strong> <?= h($animal['especie']) ?>
                    <strong>Raça:</strong> <?= h($animal['raca'] ?: 'Não informada') ?>
                </p>
                <p class="mb-0">
                    <strong>Nascimento:</strong> <?= h($animal['data_nascimento'] ?: 'Não informado') ?>
                    <strong>Tutor:</strong> <?= h($animal['nome_tutor']) ?>
                    <strong>Telefone:</strong> <?= h($animal['telefone_tutor'] ?: 'Não informado') ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end">
                <?php if (in_array('veterinario', $_SESSION['roles'] ?? array(), true)) : ?>
                <a class="btn btn-success mb-2" href="consulta_nova.php?id_animal=<?= $id ?>">Nova consulta</a>
                <?php endif; ?>
                <a class="btn btn-outline-primary mb-2" href="peso.php?id_animal=<?= $id ?>">Registrar peso</a>
                <a class="btn btn-outline-primary mb-2" href="vacina.php?id_animal=<?= $id ?>">Registrar vacina</a>
                <a class="btn btn-outline-primary mb-2" href="alergia.php?id_animal=<?= $id ?>">Registrar alergia</a>
            </div>
        </div>
    </div>
</section>

<div class="row g-3">
    <div class="col-lg-6">
        <section class="card h-100">
            <h2 class="card-header h5">Alergias</h2>
            <div class="card-body">
                <?php if (mysqli_num_rows($queries['allergies']) > 0) : ?>
                    <ul class="mb-0">
                        <?php while ($allergy = mysqli_fetch_assoc($queries['allergies'])) : ?>
                            <li><?= h($allergy['descricao_alergia']) ?></li>
                        <?php endwhile; ?>
                    </ul>
                <?php else : ?>
                    Nenhuma alergia cadastrada.
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="col-lg-6">
        <section class="card h-100">
            <h2 class="card-header h5">Vacinação</h2>
            <div class="card-body">
                <?php if (mysqli_num_rows($queries['vaccinations']) > 0) : ?>
                    <ul class="mb-0">
                        <?php while ($vaccination = mysqli_fetch_assoc($queries['vaccinations'])) : ?>
                            <li><?= h($vaccination['nome_vacina']) ?> — <?= h($vaccination['data_vacina']) ?></li>
                        <?php endwhile; ?>
                    </ul>
                <?php else : ?>
                    Nenhuma vacina registrada.
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<section class="card mt-3">
    <h2 class="card-header h5">Histórico de peso</h2>
    <div class="card-body">
        <?php if (mysqli_num_rows($queries['weights']) > 0) : ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th scope="col">Data</th><th scope="col">Peso (kg)</th></tr></thead>
                    <tbody>
                        <?php while ($weight = mysqli_fetch_assoc($queries['weights'])) : ?>
                            <tr>
                                <td><?= h($weight['data_peso']) ?></td>
                                <td><?= h($weight['peso_kg']) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            Nenhum peso registrado.
        <?php endif; ?>
    </div>
</section>

<section class="card mt-3">
    <h2 class="card-header h5">Histórico de consultas</h2>
    <div class="card-body">
        <?php if (mysqli_num_rows($queries['consultations']) > 0) : ?>
            <?php while ($consultation = mysqli_fetch_assoc($queries['consultations'])) : ?>
                <article class="border-bottom py-3">
                    <h3 class="h5">
                        <?= h(date('d/m/Y H:i', strtotime($consultation['data_consulta']))) ?>
                        <small class="text-muted">— <?= h($consultation['veterinario']) ?></small>
                    </h3>
                    <p><strong>Local:</strong> <?= h($consultation['local_atendimento']) ?></p>
                    <p>
                        <strong>Diagnóstico:</strong><br>
                        <?= nl2br(h($consultation['diagnostico'] ?: 'Não informado')) ?>
                    </p>
                    <p class="mb-0">
                        <strong>Procedimento:</strong><br>
                        <?= nl2br(h($consultation['procedimento'] ?: 'Não informado')) ?>
                    </p>
                </article>
            <?php endwhile; ?>
        <?php else : ?>
            Sem consultas registradas.
        <?php endif; ?>
    </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
