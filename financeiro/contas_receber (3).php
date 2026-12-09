<?php
require_once __DIR__ . '/funcoes.php';
$pagina = 'contas';
$erro = null;

$f = $_GET['f'] ?? 'todas';
if (!in_array($f, ['todas', 'a_vencer', 'vencidas', 'recebidas'], true)) { $f = 'todas'; }
$mes = $_GET['mes'] ?? '';
if (!mesValido($mes)) { $mes = ''; }
$q = trim($_GET['q'] ?? '');
$volta = '?' . http_build_query(['f' => $f, 'mes' => $mes, 'q' => $q]);

$contas = [];
$totais = ['a_vencer' => 0, 'vencidas' => 0, 'recebido' => 0];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_ok()) { throw new RuntimeException('Sessão expirada. Recarregue a página.'); }
        $acao = $_POST['acao'] ?? '';
        $id = (int) ($_POST['id'] ?? 0);

        if ($acao === 'criar') {
            $cliente = trim($_POST['cliente'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $valor = (float) str_replace(',', '.', $_POST['valor'] ?? '0');
            $venc = $_POST['vencimento'] ?? '';
            if ($cliente === '' || $descricao === '' || $valor <= 0 || DateTime::createFromFormat('Y-m-d', $venc) === false) {
                throw new RuntimeException('Preencha cliente, descrição, um valor maior que zero e o vencimento.');
            }
            if (mesFechado($pdo, substr($venc, 0, 7))) {
                throw new RuntimeException('O mês de ' . nomeMes(substr($venc, 0, 7)) . ' já está fechado. Reabra o fechamento para lançar contas nele.');
            }
            $pdo->prepare('INSERT INTO contas_receber (cliente, descricao, valor, vencimento) VALUES (?, ?, ?, ?)')
                ->execute([$cliente, $descricao, $valor, $venc]);
            flash('Conta cadastrada.');
        } elseif ($acao === 'receber' || $acao === 'excluir') {
            $st = $pdo->prepare('SELECT vencimento, recebido_em FROM contas_receber WHERE id = ?');
            $st->execute([$id]);
            $c = $st->fetch();
            if (!$c) { throw new RuntimeException('Conta não encontrada.'); }

            // Meses que a operação afeta: vencimento, recebimento anterior e, ao receber, o mês de hoje.
            $comps = [substr($c['vencimento'], 0, 7)];
            if ($c['recebido_em']) { $comps[] = substr($c['recebido_em'], 0, 7); }
            if ($acao === 'receber') { $comps[] = date('Y-m'); }
            foreach (array_unique($comps) as $comp) {
                if (mesFechado($pdo, $comp)) {
                    throw new RuntimeException('Esta operação afeta ' . nomeMes($comp) . ', que já está fechado. Reabra o fechamento para alterar.');
                }
            }
            if ($acao === 'receber') {
                $pdo->prepare('UPDATE contas_receber SET recebido_em = CURDATE() WHERE id = ? AND recebido_em IS NULL')->execute([$id]);
                flash('Recebimento registrado. Ele já aparece em Pagamentos.');
            } else {
                $pdo->prepare('DELETE FROM contas_receber WHERE id = ?')->execute([$id]);
                flash('Conta excluída.');
            }
        }
        header('Location: contas_receber.php' . $volta);
        exit;
    }

    $totais = $pdo->query(
        "SELECT
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento >= CURDATE() THEN valor END), 0) AS a_vencer,
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento <  CURDATE() THEN valor END), 0) AS vencidas,
           COALESCE(SUM(CASE WHEN recebido_em IS NOT NULL THEN valor END), 0) AS recebido
         FROM contas_receber"
    )->fetch();

    $where = ['1=1'];
    $p = [];
    if ($f === 'a_vencer')  { $where[] = 'recebido_em IS NULL AND vencimento >= CURDATE()'; }
    if ($f === 'vencidas')  { $where[] = 'recebido_em IS NULL AND vencimento < CURDATE()'; }
    if ($f === 'recebidas') { $where[] = 'recebido_em IS NOT NULL'; }
    if ($mes !== '') { $where[] = "DATE_FORMAT(vencimento, '%Y-%m') = ?"; $p[] = $mes; }
    if ($q !== '')   { $where[] = '(cliente LIKE ? OR descricao LIKE ?)'; $p[] = "%$q%"; $p[] = "%$q%"; }

    $st = $pdo->prepare(
        'SELECT id, cliente, descricao, valor, vencimento, recebido_em,
                (recebido_em IS NULL AND vencimento < CURDATE()) AS vencida
         FROM contas_receber WHERE ' . implode(' AND ', $where) . '
         ORDER BY (recebido_em IS NOT NULL), vencimento ASC, id ASC'
    );
    $st->execute($p);
    $contas = $st->fetchAll();
} catch (RuntimeException $e) {
    $erro = $e->getMessage();
} catch (PDOException $e) {
    $erro = 'Erro no banco de dados. Confira se a tabela contas_receber existe (banco/05_financeiro.sql).';
}
$aviso = flash();

include '../includes/cabecalho.php';
include __DIR__ . '/_navegacao.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Contas a receber</h1>
    <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#nova">
        <i class="bi bi-plus-lg"></i> Nova conta
    </button>
</div>

<?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= h($erro) ?></div><?php endif; ?>
<?php if ($aviso): ?><div class="alert alert-success" role="status"><?= h($aviso) ?></div><?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-4"><div class="card"><div class="card-body py-2"><div class="small text-secondary">A vencer</div><div class="h5 mb-0"><?= reais($totais['a_vencer']) ?></div></div></div></div>
    <div class="col-4"><div class="card border-danger-subtle"><div class="card-body py-2"><div class="small text-secondary">Vencidas</div><div class="h5 mb-0 text-danger"><?= reais($totais['vencidas']) ?></div></div></div></div>
    <div class="col-4"><div class="card text-white" style="background:#0f766e"><div class="card-body py-2"><div class="small opacity-75">Recebido</div><div class="h5 mb-0"><?= reais($totais['recebido']) ?></div></div></div></div>
</div>

<div class="collapse mb-3" id="nova">
    <form method="post" class="card card-body">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="criar">
        <div class="row g-3">
            <div class="col-md-3"><label class="form-label" for="cliente">Cliente</label><input class="form-control" id="cliente" name="cliente" maxlength="100" required></div>
            <div class="col-md-4"><label class="form-label" for="descricao">Descrição</label><input class="form-control" id="descricao" name="descricao" maxlength="200" required></div>
            <div class="col-md-2"><label class="form-label" for="valor">Valor (R$)</label><input class="form-control" id="valor" name="valor" type="number" min="0.01" step="0.01" required></div>
            <div class="col-md-3"><label class="form-label" for="vencimento">Vencimento</label><input class="form-control" id="vencimento" name="vencimento" type="date" value="<?= date('Y-m-d') ?>" required></div>
        </div>
        <div class="mt-3"><button class="btn btn-success" type="submit">Salvar conta</button></div>
    </form>
</div>

<div class="card">
    <div class="card-body">
        <form method="get" class="row g-2 mb-3">
            <div class="col-md-5"><input class="form-control" type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar cliente ou descrição" aria-label="Buscar"></div>
            <div class="col-md-3"><input class="form-control" type="month" name="mes" value="<?= h($mes) ?>" aria-label="Mês de vencimento"></div>
            <div class="col-md-2">
                <select class="form-select" name="f" aria-label="Situação">
                    <?php foreach (['todas' => 'Todas', 'a_vencer' => 'A vencer', 'vencidas' => 'Vencidas', 'recebidas' => 'Recebidas'] as $k => $rot): ?>
                        <option value="<?= $k ?>" <?= $f === $k ? 'selected' : '' ?>><?= $rot ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-grid"><button class="btn btn-outline-secondary" type="submit">Filtrar</button></div>
        </form>
        <?php if ($mes !== ''): ?>
            <p class="small text-secondary">Vencimentos de <?= h(nomeMes($mes)) ?> ·
                <a href="fechamento_mensal.php?m=<?= h($mes) ?>">ver fechamento</a> ·
                <a href="contas_receber.php">limpar filtro</a></p>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Vencimento</th><th>Cliente e descrição</th><th class="text-end">Valor</th><th>Situação</th><th class="text-end">Ações</th></tr></thead>
                <tbody>
                <?php foreach ($contas as $c):
                    $sit = $c['recebido_em'] ? ['success', 'Recebida'] : ($c['vencida'] ? ['danger', 'Vencida'] : ['warning', 'A vencer']); ?>
                    <tr>
                        <td><?= h(dmy($c['vencimento'])) ?></td>
                        <td><?= h($c['cliente']) ?><div class="small text-secondary"><?= h($c['descricao']) ?></div></td>
                        <td class="text-end fw-semibold"><?= reais($c['valor']) ?></td>
                        <td><span class="badge text-bg-<?= $sit[0] ?>"><?= $sit[1] ?></span>
                            <?php if ($c['recebido_em']): ?><div class="small text-secondary">em <?= h(dmy($c['recebido_em'])) ?></div><?php endif; ?></td>
                        <td class="text-end text-nowrap">
                            <?php if (!$c['recebido_em']): ?>
                            <form method="post" class="d-inline"><?= csrf_campo() ?><input type="hidden" name="acao" value="receber"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <button class="btn btn-sm btn-outline-success" type="submit"><i class="bi bi-check2-circle"></i> Receber</button></form>
                            <?php endif; ?>
                            <form method="post" class="d-inline" onsubmit="return confirm('Excluir esta conta?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Excluir"><i class="bi bi-trash"></i></button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$contas): ?><p class="text-center text-secondary my-4"><?= $erro ? 'Sem dados para mostrar.' : 'Nenhuma conta encontrada.' ?></p><?php endif; ?>
    </div>
</div>

<?php include '../includes/rodape.php'; ?>
