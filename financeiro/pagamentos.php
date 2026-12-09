<?php
require_once __DIR__ . '/funcoes.php';
$pagina = 'pagamentos';
$erro = null;

// Pagamentos = contas a receber que já foram recebidas (mesma tabela, sem cadastro duplicado).
$mes = $_GET['mes'] ?? date('Y-m');
if ($mes !== '' && !mesValido($mes)) { $mes = date('Y-m'); }
$todos = isset($_GET['mes']) && $_GET['mes'] === '';
if ($todos) { $mes = ''; }
$q = trim($_GET['q'] ?? '');

$pagos = [];
$fechado = false;
try {
    $where = ['recebido_em IS NOT NULL'];
    $p = [];
    if ($mes !== '') { $where[] = "DATE_FORMAT(recebido_em, '%Y-%m') = ?"; $p[] = $mes; }
    if ($q !== '')   { $where[] = '(cliente LIKE ? OR descricao LIKE ?)'; $p[] = "%$q%"; $p[] = "%$q%"; }
    $st = $pdo->prepare(
        'SELECT cliente, descricao, valor, vencimento, recebido_em, DATEDIFF(recebido_em, vencimento) AS atraso
         FROM contas_receber WHERE ' . implode(' AND ', $where) . ' ORDER BY recebido_em DESC, id DESC'
    );
    $st->execute($p);
    $pagos = $st->fetchAll();
    if ($mes !== '') { $fechado = mesFechado($pdo, $mes); }
} catch (PDOException $e) {
    $erro = 'Erro no banco de dados. Confira se a tabela contas_receber existe (banco/05_financeiro.sql).';
}
$total = array_sum(array_column($pagos, 'valor'));

include '../includes/cabecalho.php';
include __DIR__ . '/_navegacao.php';
?>

<h1 class="h3 mb-3">Pagamentos</h1>
<?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= h($erro) ?></div><?php endif; ?>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2">
            <div class="col-md-5"><input class="form-control" type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar cliente ou descrição" aria-label="Buscar"></div>
            <div class="col-md-3"><input class="form-control" type="month" name="mes" value="<?= h($mes) ?>" aria-label="Mês do recebimento"></div>
            <div class="col-md-2 d-grid"><button class="btn btn-outline-secondary" type="submit">Filtrar</button></div>
            <div class="col-md-2 d-grid"><a class="btn btn-link" href="?mes=">Todos os meses</a></div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
    <p class="mb-0"><strong><?= count($pagos) ?></strong> pagamento(s) · total <strong><?= reais($total) ?></strong>
        <?php if ($mes !== ''): ?>em <?= h(nomeMes($mes)) ?>
            <?= $fechado ? '<span class="badge text-bg-success"><i class="bi bi-lock-fill"></i> mês fechado</span>' : '' ?><?php endif; ?></p>
    <?php if ($mes !== ''): ?><a class="btn btn-sm btn-outline-success" href="fechamento_mensal.php?m=<?= h($mes) ?>">Ver fechamento do mês</a><?php endif; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Recebido em</th><th>Cliente e descrição</th><th>Vencimento</th><th class="text-end">Valor</th></tr></thead>
            <tbody>
            <?php foreach ($pagos as $x): ?>
                <tr>
                    <td><?= h(dmy($x['recebido_em'])) ?></td>
                    <td><?= h($x['cliente']) ?><div class="small text-secondary"><?= h($x['descricao']) ?></div></td>
                    <td><?= h(dmy($x['vencimento'])) ?>
                        <?php if ((int) $x['atraso'] > 0): ?><span class="badge text-bg-warning"><?= (int) $x['atraso'] ?> dia(s) de atraso</span>
                        <?php else: ?><span class="badge text-bg-light border">no prazo</span><?php endif; ?></td>
                    <td class="text-end fw-semibold"><?= reais($x['valor']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$pagos): ?><p class="text-center text-secondary my-4">Nenhum pagamento neste filtro. Os recebimentos aparecem aqui quando você dá baixa em <a href="contas_receber.php">Contas a receber</a>.</p><?php endif; ?>
</div>

<?php include '../includes/rodape.php'; ?>
