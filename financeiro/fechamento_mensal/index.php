<?php
session_start();
require __DIR__ . '/conexao.php';

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function reais($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }
function dmy(string $d): string { return date('d/m/Y', strtotime($d)); }

const MESES = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
               'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

/** Totais do período: previsto (vencimentos), recebido (entradas) e em aberto. */
function totaisMes(PDO $pdo, string $ini, string $fim): array
{
    $st = $pdo->prepare(
        "SELECT
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? THEN valor END), 0) AS previsto,
           COALESCE(SUM(CASE WHEN recebido_em BETWEEN ? AND ? THEN valor END), 0) AS recebido,
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? AND recebido_em IS NULL THEN valor END), 0) AS aberto,
           COALESCE(SUM(CASE WHEN vencimento BETWEEN ? AND ? THEN 1 END), 0) AS qtd
         FROM contas_receber"
    );
    $st->execute([$ini, $fim, $ini, $fim, $ini, $fim, $ini, $fim]);
    return $st->fetch();
}

if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
$aviso = $_SESSION['aviso'] ?? null;
unset($_SESSION['aviso']);

$m = $_GET['m'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) { $m = date('Y-m'); }
$ini = "$m-01";
$fim = date('Y-m-t', strtotime($ini));
$ant = date('Y-m', strtotime("$ini -1 month"));
$prox = date('Y-m', strtotime("$ini +1 month"));
$titulo = MESES[(int) substr($m, 5, 2)] . ' de ' . substr($m, 0, 4);
$futuro = $m > date('Y-m');

$erro = null;
$vivo = $antTot = $fech = null;
$porCliente = $abertas = [];

try {
    $pdo = conectar();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { throw new RuntimeException('Sessão expirada. Recarregue a página.'); }
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'fechar') {
            if ($futuro) { throw new RuntimeException('Não é possível fechar um mês que ainda não começou.'); }
            $t = totaisMes($pdo, $ini, $fim);
            $pdo->prepare('INSERT IGNORE INTO fechamento_mensal (competencia, total_previsto, total_recebido, total_aberto, qtd_contas) VALUES (?, ?, ?, ?, ?)')
                ->execute([$m, $t['previsto'], $t['recebido'], $t['aberto'], $t['qtd']]);
            $_SESSION['aviso'] = 'Mês de ' . $titulo . ' fechado.';
        } elseif ($acao === 'reabrir') {
            $pdo->prepare('DELETE FROM fechamento_mensal WHERE competencia = ?')->execute([$m]);
            $_SESSION['aviso'] = 'Mês de ' . $titulo . ' reaberto.';
        }
        header('Location: ?m=' . urlencode($m));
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
    // Em produção, grave $e->getMessage() em um log em vez de mostrar na tela.
    $erro = 'Não foi possível acessar o banco de dados. Confira conexao.php e se as tabelas existem (veja banco.sql).';
}

// Valores exibidos: se o mês está fechado, mostra o retrato salvo no fechamento.
$zero = ['previsto' => 0, 'recebido' => 0, 'aberto' => 0, 'qtd' => 0];
$vivo = $vivo ?? $zero;
$antTot = $antTot ?? $zero;
$exib = $fech
    ? ['previsto' => $fech['total_previsto'], 'recebido' => $fech['total_recebido'], 'aberto' => $fech['total_aberto'], 'qtd' => $fech['qtd_contas']]
    : $vivo;
$mudou = $fech && (abs($vivo['previsto'] - $exib['previsto']) > 0.005 || abs($vivo['recebido'] - $exib['recebido']) > 0.005 || abs($vivo['aberto'] - $exib['aberto']) > 0.005);

if ($antTot['recebido'] > 0) {
    $var = ($exib['recebido'] - $antTot['recebido']) / $antTot['recebido'] * 100;
    $comparativo = ($var >= 0 ? '+' : '−') . number_format(abs($var), 1, ',', '.') . '% em relação a ' . MESES[(int) substr($ant, 5, 2)];
} else {
    $comparativo = 'Sem recebimentos em ' . MESES[(int) substr($ant, 5, 2)] . ' para comparar';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fechamento mensal · Clínica Veterinária</title>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<style>
:root{--paper:#F2F6F5;--card:#fff;--ink:#12292B;--muted:#5B7276;--line:#D3E0DD;--teal:#0E6F6B;--teal-d:#0A524F;--ok-bg:#DDF0EC;--wait:#8A5A00;--wait-bg:#FBEBC8;--bad:#B42318;--bad-bg:#FDE7E4}
*{box-sizing:border-box}
html{font-family:"Figtree",system-ui,sans-serif;color:var(--ink);background:var(--paper)}
body{margin:0;line-height:1.5}
h1,h2{font-family:"Bricolage Grotesque","Figtree",sans-serif;margin:0;letter-spacing:-.01em}
.wrap{max-width:1000px;margin:0 auto;padding:28px 20px 56px}
header{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:end;gap:14px;margin-bottom:22px}
h1{font-size:2rem;line-height:1.1}
header p{margin:4px 0 0;color:var(--muted)}
.nav{display:flex;align-items:center;gap:8px}
.nav strong{min-width:150px;text-align:center;text-transform:capitalize}
.nav a{border:1px solid var(--line);background:#fff;color:inherit;border-radius:8px;padding:6px 12px;text-decoration:none}
a:focus-visible,button:focus-visible{outline:3px solid #7CC4BD;outline-offset:1px}
.status{display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center;border-radius:10px;padding:14px 18px;margin-bottom:18px;border:1px solid var(--line);background:var(--card)}
.status.fechado{background:var(--ok-bg);border-color:#B6DCD5}
.status p{margin:0}
.btn{font:inherit;font-weight:600;border:0;border-radius:8px;padding:9px 16px;cursor:pointer;background:var(--teal);color:#fff}
.btn:hover{background:var(--teal-d)}
.btn.ghost{background:#fff;color:var(--teal);border:1px solid var(--teal)}
.btn[disabled]{opacity:.5;cursor:not-allowed}
.totals{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:8px}
.tot{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.tot span{display:block;color:var(--muted);font-size:.875rem}
.tot strong{font-family:"Bricolage Grotesque",sans-serif;font-size:1.6rem}
.tot.main{background:var(--teal);border-color:var(--teal);color:#fff}
.tot.main span{color:#CBE8E4}
.tot.late{background:var(--wait-bg);border-color:#EBD08D}
.nota{color:var(--muted);font-size:.9rem;margin:0 0 22px}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.panel{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:20px}
.panel h2{font-size:1.15rem;margin-bottom:10px}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:.8rem;color:var(--muted);font-weight:600;padding:6px 8px;border-bottom:1px solid var(--line)}
td{padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:top}
td small{display:block;color:var(--muted)}
td.val{font-weight:600;white-space:nowrap;text-align:right}
th.val{text-align:right}
.empty{color:var(--muted);padding:14px 4px;margin:0}
.msg{border-radius:8px;padding:12px 14px;margin-bottom:16px}
.msg.erro{background:var(--bad-bg);color:var(--bad)}
.msg.ok{background:var(--ok-bg);color:var(--teal)}
.msg.warn{background:var(--wait-bg);color:var(--wait)}
@media (max-width:760px){.totals,.cols{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div>
      <h1>Fechamento mensal</h1>
      <p>Confira os números do mês e feche o período quando estiver tudo certo.</p>
    </div>
    <nav class="nav" aria-label="Escolher mês">
      <a href="?m=<?= h($ant) ?>" aria-label="Mês anterior">‹</a>
      <strong><?= h($titulo) ?></strong>
      <a href="?m=<?= h($prox) ?>" aria-label="Próximo mês">›</a>
    </nav>
  </header>

  <?php if ($erro): ?><div class="msg erro" role="alert"><?= h($erro) ?></div><?php endif; ?>
  <?php if ($aviso): ?><div class="msg ok" role="status"><?= h($aviso) ?></div><?php endif; ?>
  <?php if ($mudou): ?>
    <div class="msg warn" role="status">Contas deste mês foram alteradas depois do fechamento. Os valores abaixo são os do dia em que o mês foi fechado. Para atualizar, reabra e feche o mês de novo.</div>
  <?php endif; ?>

  <div class="status <?= $fech ? 'fechado' : '' ?>">
    <?php if ($fech): ?>
      <p><strong>Mês fechado</strong> em <?= h(date('d/m/Y \à\s H:i', strtotime($fech['fechado_em']))) ?>.</p>
      <form method="post" onsubmit="return confirm('Reabrir este mês?')">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="acao" value="reabrir">
        <button class="btn ghost" type="submit">Reabrir mês</button>
      </form>
    <?php else: ?>
      <p><strong>Mês em aberto.</strong> <?= $futuro ? 'Este mês ainda não começou.' : 'Os valores mudam conforme novas contas são recebidas.' ?></p>
      <form method="post" onsubmit="return confirm('Fechar <?= h($titulo) ?>? Os totais atuais serão salvos.')">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
        <input type="hidden" name="acao" value="fechar">
        <button class="btn" type="submit" <?= ($futuro || $erro) ? 'disabled' : '' ?>>Fechar mês</button>
      </form>
    <?php endif; ?>
  </div>

  <section class="totals" aria-label="Totais do mês">
    <div class="tot"><span>Previsto (contas que vencem no mês)</span><strong><?= reais($exib['previsto']) ?></strong></div>
    <div class="tot main"><span>Recebido no mês</span><strong><?= reais($exib['recebido']) ?></strong></div>
    <div class="tot late"><span>Ainda em aberto</span><strong><?= reais($exib['aberto']) ?></strong></div>
  </section>
  <p class="nota"><?= (int) $exib['qtd'] ?> conta(s) com vencimento no mês. <?= h($comparativo) ?>.</p>

  <div class="cols">
    <section class="panel" aria-labelledby="c-title">
      <h2 id="c-title">Recebido por cliente</h2>
      <?php if ($porCliente): ?>
      <table>
        <thead><tr><th>Cliente</th><th class="val">Total</th></tr></thead>
        <tbody>
        <?php foreach ($porCliente as $c): ?>
          <tr><td><?= h($c['cliente']) ?><small><?= (int) $c['qtd'] ?> recebimento(s)</small></td><td class="val"><?= reais($c['total']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?><p class="empty">Nenhum recebimento neste mês.</p><?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="a-title">
      <h2 id="a-title">Contas do mês ainda em aberto</h2>
      <?php if ($abertas): ?>
      <table>
        <thead><tr><th>Vencimento</th><th>Cliente</th><th class="val">Valor</th></tr></thead>
        <tbody>
        <?php foreach ($abertas as $a): ?>
          <tr><td><?= h(dmy($a['vencimento'])) ?></td><td><?= h($a['cliente']) ?><small><?= h($a['descricao']) ?></small></td><td class="val"><?= reais($a['valor']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php else: ?><p class="empty">Nenhuma conta em aberto neste mês.</p><?php endif; ?>
    </section>
  </div>
</div>
</body>
</html>
