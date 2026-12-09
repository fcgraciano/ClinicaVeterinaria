<?php
require_once __DIR__ . '/functions.php';

$pageTitle = 'Prontuário eletrônico';
$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $like = '%' . $q . '%';
    $statement = mysqli_prepare(
        $conexao,
        'SELECT * FROM animal WHERE nome LIKE ? OR nome_tutor LIKE ? ORDER BY nome'
    );
    mysqli_stmt_bind_param($statement, 'ss', $like, $like);
    mysqli_stmt_execute($statement);
    $animals = mysqli_stmt_get_result($statement);
} else {
    $animals = mysqli_query($conexao, 'SELECT * FROM animal ORDER BY nome LIMIT 100');
}

include __DIR__ . '/header.php';
?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form class="row g-2" method="get">
            <div class="col-md-9">
                <label class="form-label" for="q">Buscar por animal ou tutor</label>
                <input
                    class="form-control"
                    id="q"
                    name="q"
                    value="<?= h($q) ?>"
                    placeholder="Nome do animal ou tutor"
                >
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button class="btn btn-primary w-100" type="submit">
                    <i class="bi bi-search" aria-hidden="true"></i> Buscar
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($animals && mysqli_num_rows($animals) > 0) : ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle">
            <thead>
                <tr>
                    <th scope="col">Animal</th>
                    <th scope="col">Espécie</th>
                    <th scope="col">Raça</th>
                    <th scope="col">Tutor</th>
                    <th scope="col">Telefone</th>
                    <th scope="col"><span class="visually-hidden">Ações</span></th>
                </tr>
            </thead>
            <tbody>
                <?php while ($animal = mysqli_fetch_assoc($animals)) : ?>
                    <tr>
                        <td><strong><?= h($animal['nome']) ?></strong></td>
                        <td><?= h($animal['especie']) ?></td>
                        <td><?= h($animal['raca'] ?? '') ?></td>
                        <td><?= h($animal['nome_tutor']) ?></td>
                        <td><?= h($animal['telefone_tutor'] ?? '') ?></td>
                        <td>
                            <a
                                class="btn btn-sm btn-primary"
                                href="animal.php?id=<?= (int) $animal['id_animal'] ?>"
                            >Abrir prontuário</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
<?php else : ?>
    <div class="alert alert-warning">Nenhum animal encontrado.</div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
