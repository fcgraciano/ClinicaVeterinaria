<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/funcoes.php';
require_once __DIR__ . '/rel_funcoes.php';
require_once __DIR__ . '/rel_consultas.php';
exigir_role(array('recepcao', 'veterinario'));

// Vacinas pendentes: próxima dose vencida ou que vence nos próximos dias
$dias = rel_ler_int('dias', 30);
$erro = '';
$linhas = array();
try {
    $linhas = rel_vacinas_pendentes($conexao, $dias);
} catch (mysqli_sql_exception $e) {
    // Acontece quando a view ainda não foi criada no banco
    $erro = 'Não foi possível consultar as vacinas. Rode o arquivo banco/04_vacinas.sql no phpMyAdmin.';
}

// Cor e texto de cada situação (vêm da view vw_vacinas_a_vencer)
$situacoes = array(
    'vencida' => array('text-bg-danger', 'Vencida'),
    'vence_em_breve' => array('text-bg-warning', 'Vence em breve'),
    'a_vencer' => array('text-bg-info', 'A vencer'),
    'em_dia' => array('text-bg-success', 'Em dia'),
);

include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Vacinas pendentes</h1>
        <p class="text-secondary mb-0">Animais com a próxima dose vencida ou perto de vencer.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
</div>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-12 col-sm-8">
                <label for="dias" class="form-label">Mostrar doses que vencem em até (dias)</label>
                <input type="number" min="0" class="form-control" id="dias" name="dias" value="<?= (int) $dias ?>">
            </div>
            <div class="col-12 col-sm-4">
                <button type="submit" class="btn btn-sistema w-100"><i class="bi bi-search"></i> Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="bi bi-shield-exclamation me-1"></i> Doses pendentes</span>
        <span class="badge text-bg-secondary"><?= count($linhas) ?> registro(s)</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Animal</th><th>Tutor</th><th>Telefone</th><th>Vacina</th>
                        <th>Próxima dose</th><th>Situação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($linhas as $l): ?>
                        <?php
                        $sit = isset($situacoes[$l['situacao']]) ? $situacoes[$l['situacao']] : array('text-bg-secondary', $l['situacao']);
                        $d = (int) $l['dias_para_vencer'];
                        ?>
                        <tr>
                            <td><?= icone_especie($l['especie']) ?> <?= h($l['animal']) ?></td>
                            <td><?= h($l['tutor']) ?></td>
                            <td><?= h($l['tutor_telefone'] ?? '—') ?></td>
                            <td><?= h($l['vacina']) ?></td>
                            <td>
                                <?= data_br($l['data_proxima_dose']) ?>
                                <span class="small text-secondary">
                                    (<?= $d < 0 ? 'há ' . abs($d) . ' dia(s)' : ($d === 0 ? 'hoje' : 'em ' . $d . ' dia(s)') ?>)
                                </span>
                            </td>
                            <td><span class="badge <?= $sit[0] ?>"><?= h($sit[1]) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($linhas) === 0 && $erro === ''): ?>
                        <tr><td colspan="6" class="text-center text-secondary py-4">Nenhuma vacina pendente neste prazo.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
