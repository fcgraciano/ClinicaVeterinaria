<?php
require_once __DIR__ . '/funcoes.php';
$pagina = 'fechamento';
$erro = null;

$m = $_GET['m'] ?? date('Y-m');
if (!mesValido($m)) { $m = date('Y-m'); }
$ini = "$m-01";
$fim = date('Y-m-t', strtotime($ini));
$ant = date('Y-m', strtotime("$ini -1 month"));
$prox = date('Y-m', strtotime("$ini +1 month"));
$futuro = $m > date('Y-m');

$zero = ['previsto' => 0, 'recebido' => 0, 'aberto' => 0, 'qtd' => 0];
$vivo = $antTot = $zero;
$fech = null;
$porCliente = $abertas = [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_ok()) { throw new RuntimeException('Sessão expirada. Recarregue a página.'); }
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'fechar') {
            if ($futuro) { throw new RuntimeException('Não é possível fechar um mês que ainda não começou.'); }
            $t = totaisMes($pdo, $ini, $fim);
            $pdo->prepare('INSERT IGNORE INTO fechamento_mensal (competencia, total_previsto, total_recebido, total_aberto, qtd_contas) VALUES (?, ?, ?, ?, ?)')
                ->execute([$m, $t['previsto'], $t['recebido'], $t['aberto'], $t['qtd']]);
            flash('Mês de ' . nomeMes($m) . ' fechado. Lançamentos desse mês ficam protegidos contra alterações.');
        } elseif ($acao === 'reabrir') {
            $pdo->prepare('DELETE FROM fechamento_mensal WHERE competencia = ?')->execute([$m]);
            flash('Mês de ' . nomeMes($m) . ' reaberto.');
        }
        header('Location: fechamento_mensal.php?m=' . urlencode($m));
        exit;
    }

    $vivo = totaisMes($pdo, $ini, $fim);
    $antTot = totaisMes($pdo, "$ant-01", date('Y-m-t', strtotime("$ant-01")));

    $st = $pdo->prepare('SELECT * FROM fechamento_mensal WHERE competencia = ?');
    $st->execute([$m]);
    $fech = $st->fetch() ?: null;

    $st = $pdo->prepare('SELECT cliente, SUM(valor) AS total, COUNT(*) AS qtd FROM contas_receber WHERE recebido_em BETWEEN ? AND ? GROUP BY cliente ORDER BY total DESC');
    $st->execute([$ini, $fim]);
    $porCliente = $st->fetchAll();

    $st = $pdo->prepare('SELECT cliente, descricao, valor, vencimento FROM contas_receber WHERE vencimento BETWEEN ? AND ? AND recebido_em IS NULL ORDER BY vencimento, id');
    $st->execute([$ini, $fim]);
    $abertas = $st->fetchAll();
} catch (RuntimeException $e) {
    $erro = $e->getMessage();
} catch (PDOException $e) {
    $erro = 'Erro no banco de dados. Confira se as tabelas existem (banco/05_financeiro.sql).';
}
$aviso = flash();

// Mês fechado mostra o retrato salvo; mês aberto mostra os números atuais.
$exib = $fech
    ? ['previsto' => $fech['total_previsto'], 'recebido' => $fech['total_recebido'], 'aberto' => $fech['total_aberto'], 'qtd' => $fech['qtd_contas']]
    : $vivo;
$mudou = $fech && (abs($vivo['previsto'] - $exib['previsto']) > 0.005 || abs($vivo['recebido'] - $exib['recebido']) > 0.005 || abs($vivo['aberto'] - $exib['aberto']) > 0.005);

$nomeAnt = MESES[(int) substr($ant, 5, 2)];
if ($antTot['recebido'] > 0) {
    $var = ($exib['recebido'] - $antTot['recebido']) / $antTot['recebido'] * 100;
    $comparativo = ($var >= 0 ? '+' : '−') . number_format(abs($var), 1, ',', '.') . '% em relação a ' . $nomeAnt;
} else {
    $comparativo = 'sem recebimentos em ' . $nomeAnt . ' para comparar';
}

include '../includes/cabecalho.php';
include __DIR__ . '/_navegacao.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Fechamento mensal</h1>
    <div class="btn-group" role="group" aria-label="Escolher mês">
        <a class="btn btn-outline-secondary" href="?m=<?= h($ant) ?>" aria-label="Mês anterior">‹</a>
        <span class="btn btn-outline-secondary disabled text-dark text-capitalize" style="min-width:160px"><?= h(nomeMes($m)) ?></span>
        <a class="btn btn-outline-secondary" href="?m=<?= h($prox) ?>" aria-label="Próximo mês">›</a>
    </div>
</div>

<?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= h($erro) ?></div><?php endif; ?>
<?php if ($aviso): ?><div class="alert alert-success" role="status"><?= h($aviso) ?></div><?php endif; ?>
<?php if ($mudou): ?><div class="alert alert-warning">Contas deste mês foram alteradas depois do fechamento. Os valores abaixo são os do dia do fechamento. Para atualizar, reabra e feche o mês de novo.</div><?php endif; ?>

<div class="alert <?= $fech ? 'alert-success' : 'alert-secondary' ?> d-flex flex-wrap justify-content-between align-items-center gap-2">
    <?php if ($fech): ?>
        <span><i class="bi bi-lock-fill"></i> <strong>Mês fechado</strong> em <?= h(date('d/m/Y \à\s H:i', strtotime($fech['fechado_em']))) ?>. Contas desse mês não podem ser criadas, recebidas ou excluídas.</span>
        <form method="post" onsubmit="return confirm('Reabrir este mês?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="reabrir">
            <button class="btn btn-outline-success btn-sm" type="submit">Reabrir mês</button></form>
    <?php else: ?>
        <span><i class="bi bi-unlock"></i> <strong>Mês em aberto.</strong> <?= $futuro ? 'Este mês ainda não começou.' : 'Os valores mudam conforme as contas são recebidas.' ?></span>
        <form method="post" onsubmit="return confirm('Fechar <?= h(nomeMes($m)) ?>? Os totais atuais serão salvos.')"><?= csrf_campo() ?><input type="hidden" name="acao" value="fechar">
            <button class="btn btn-success btn-sm" type="submit" <?= ($futuro || $erro) ? 'disabled' : '' ?>>Fechar mês</button></form>
    <?php endif; ?>
</div>

<div class="row g-3 mb-2">
    <div class="col-md-4"><div class="card"><div class="card-body"><div class="small text-secondary">Previsto (vencem no mês)</div><div class="h4 mb-0"><?= reais($exib['previsto']) ?></div></div></div></div>
    <div class="col-md-4"><div class="card text-white" style="background:#0f766e"><div class="card-body"><div class="small opacity-75">Recebido no mês</div><div class="h4 mb-0"><?= reais($exib['recebido']) ?></div></div></div></div>
    <div class="col-md-4"><div class="card border-warning"><div class="card-body"><div class="small text-secondary">Ainda em aberto</div><div class="h4 mb-0"><?= reais($exib['aberto']) ?></div></div></div></div>
</div>
<p class="small text-secondary"><?= (int) $exib['qtd'] ?> conta(s) com vencimento no mês · <?= h($comparativo) ?>.
    <a href="contas_receber.php?mes=<?= h($m) ?>">Ver contas do mês</a> · <a href="pagamentos.php?mes=<?= h($m) ?>">Ver pagamentos do mês</a></p>

<div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h2 class="h6">Recebido por cliente</h2>
        <?php if ($porCliente): ?>
        <table class="table table-sm align-middle mb-0"><tbody>
            <?php foreach ($porCliente as $c): ?>
                <tr><td><?= h($c['cliente']) ?><div class="small text-secondary"><?= (int) $c['qtd'] ?> recebimento(s)</div></td><td class="text-end fw-semibold"><?= reais($c['total']) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php else: ?><p class="text-secondary mb-0">Nenhum recebimento neste mês.</p><?php endif; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h2 class="h6">Contas do mês ainda em aberto</h2>
        <?php if ($abertas): ?>
        <table class="table table-sm align-middle mb-0"><tbody>
            <?php foreach ($abertas as $a): ?>
                <tr><td><?= h(dmy($a['vencimento'])) ?></td><td><?= h($a['cliente']) ?><div class="small text-secondary"><?= h($a['descricao']) ?></div></td><td class="text-end fw-semibold"><?= reais($a['valor']) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table>
        <?php else: ?><p class="text-secondary mb-0">Nenhuma conta em aberto neste mês.</p><?php endif; ?>
    </div></div></div>
</div>

<?php include '../includes/rodape.php'; ?>
