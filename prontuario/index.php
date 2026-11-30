<?php require_once __DIR__ . '/functions.php';
$pageTitle = 'Prontuário eletrônico';
include __DIR__ . '/header.php';
$q = trim($_GET['q'] ? ? '');
if ($q !== '')
{
    $like = '%' . $q . '%';
    $sql = 'SELECT * FROM animal WHERE nome LIKE ? OR nome_tutor LIKE ? ORDER BY nome';
    $st = mysqli_prepare($conexao, $sql);
    mysqli_stmt_bind_param($st, 'ss', $like, $like);
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);
}
else
{
    $res = mysqli_query($conexao, 'SELECT * FROM animal ORDER BY nome LIMIT 100');
}
?>
<div class="card shadow-sm mb-4"><div class="card-body"><form class="row g-2" method="get"><div class="col-md-9"><label class="form-label">Buscar por animal ou tutor</label><input class="form-control" name="q" value="<?=h($q) ?>" placeholder="Nome do animal ou tutor"></div><div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="bi bi-search"></i> Buscar</button></div></form></div></div>
<?php if (mysqli_num_rows($res)) : ?><div class="table-responsive"><table class="table table-striped table-hover align-middle"><thead><tr><th>Animal</th><th>Espécie</th><th>Raça</th><th>Tutor</th><th>Telefone</th><th></th></tr></thead><tbody><?php while ($a = mysqli_fetch_assoc($res)) : ?><tr><td><strong><?=h($a['nome']) ?></strong></td><td><?=h($a['especie']) ?></td><td><?=h($a['raca']) ?></td><td><?=h($a['nome_tutor']) ?></td><td><?=h($a['telefone_tutor']) ?></td><td><a class="btn btn-sm btn-primary" href="animal.php?id=<?=$a['id_animal'] ?>">Abrir prontuário</a></td></tr><?php
endwhile; ?></tbody></table></div><?php
else: ?><div class="alert alert-warning">Nenhum animal encontrado.</div><?php
endif; ?>
<?php include __DIR__ . '/footer.php'; ?>
