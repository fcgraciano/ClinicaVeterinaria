<?php
session_start();
require __DIR__ . '/conexao.php';

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function reais($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }

if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }

$erro = null;
$aviso = $_SESSION['aviso'] ?? null;
unset($_SESSION['aviso']);

$filtro = $_GET['f'] ?? 'todas';
if (!in_array($filtro, ['todas', 'a_vencer', 'vencidas', 'recebidas'], true)) { $filtro = 'todas'; }

try {
    $pdo = conectar();

    // Ações (cadastrar, receber, excluir)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { throw new RuntimeException('Sessão expirada. Recarregue a página.'); }
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'criar') {
            $cliente = trim($_POST['cliente'] ?? '');
            $descricao = trim($_POST['descricao'] ?? '');
            $valor = (float) str_replace(',', '.', $_POST['valor'] ?? '0');
            $venc = $_POST['vencimento'] ?? '';
            $dataOk = DateTime::createFromFormat('Y-m-d', $venc) !== false;
            if ($cliente === '' || $descricao === '' || $valor <= 0 || !$dataOk) {
                throw new RuntimeException('Preencha cliente, descrição, um valor maior que zero e o vencimento.');
            }
            $pdo->prepare('INSERT INTO contas_receber (cliente, descricao, valor, vencimento) VALUES (?, ?, ?, ?)')
                ->execute([$cliente, $descricao, $valor, $venc]);
            $_SESSION['aviso'] = 'Conta cadastrada.';
        } elseif ($acao === 'receber') {
            $pdo->prepare('UPDATE contas_receber SET recebido_em = CURDATE() WHERE id = ? AND recebido_em IS NULL')
                ->execute([(int) ($_POST['id'] ?? 0)]);
            $_SESSION['aviso'] = 'Recebimento registrado.';
        } elseif ($acao === 'excluir') {
            $pdo->prepare('DELETE FROM contas_receber WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            $_SESSION['aviso'] = 'Conta excluída.';
        }
        header('Location: ?f=' . urlencode($filtro));
        exit;
    }

    // Totais
    $totais = $pdo->query(
        "SELECT
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento >= CURDATE() THEN valor END), 0) AS a_vencer,
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento <  CURDATE() THEN valor END), 0) AS vencidas,
           COALESCE(SUM(CASE WHEN recebido_em IS NOT NULL THEN valor END), 0) AS recebido
         FROM contas_receber"
    )->fetch();

    // Lista
    $where = ['todas' => '1=1',
              'a_vencer' => 'recebido_em IS NULL AND vencimento >= CURDATE()',
              'vencidas' => 'recebido_em IS NULL AND vencimento < CURDATE()',
              'recebidas' => 'recebido_em IS NOT NULL'][$filtro];
    $contas = $pdo->query(
        "SELECT id, cliente, descricao, valor, vencimento, recebido_em,
                (recebido_em IS NULL AND vencimento < CURDATE()) AS vencida
         FROM contas_receber WHERE $where
         ORDER BY (recebido_em IS NOT NULL), vencimento ASC, id ASC"
    )->fetchAll();
} catch (RuntimeException $e) {
    $erro = $e->getMessage();
} catch (PDOException $e) {
    // Em produção, grave $e->getMessage() em um log em vez de mostrar na tela.
    $erro = 'Não foi possível acessar o banco de dados. Confira conexao.php e se a tabela contas_receber existe (veja banco.sql).';
}
$totais = $totais ?? ['a_vencer' => 0, 'vencidas' => 0, 'recebido' => 0];
$contas = $contas ?? [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Contas a receber · Clínica Veterinária</title>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<style>
:root{--paper:#F2F6F5;--card:#fff;--ink:#12292B;--muted:#5B7276;--line:#D3E0DD;--teal:#0E6F6B;--teal-d:#0A524F;--ok-bg:#DDF0EC;--wait:#8A5A00;--wait-bg:#FBEBC8;--bad:#B42318;--bad-bg:#FDE7E4}
*{box-sizing:border-box}
html{font-family:"Figtree",system-ui,sans-serif;color:var(--ink);background:var(--paper)}
body{margin:0;line-height:1.5}
h1,h2{font-family:"Bricolage Grotesque","Figtree",sans-serif;margin:0;letter-spacing:-.01em}
.wrap{max-width:1020px;margin:0 auto;padding:28px 20px 56px}
header{margin-bottom:24px}
h1{font-size:2rem;line-height:1.1}
header p{margin:4px 0 0;color:var(--muted)}
.totals{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:24px}
.tot{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.tot span{display:block;color:var(--muted);font-size:.875rem}
.tot strong{font-family:"Bricolage Grotesque",sans-serif;font-size:1.6rem}
.tot.late{background:var(--bad-bg);border-color:#F3BDB7}
.tot.late strong{color:var(--bad)}
.tot.main{background:var(--teal);border-color:var(--teal);color:#fff}
.tot.main span{color:#CBE8E4}
.panel{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:20px;margin-bottom:20px}
.bar{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;margin-bottom:14px}
.bar h2,summary{font-size:1.2rem}
summary{font-family:"Bricolage Grotesque",sans-serif;font-weight:600;cursor:pointer}
.grid{display:grid;grid-template-columns:1fr 1fr 140px 160px;gap:12px;margin-top:14px;align-items:end}
label{display:block;font-size:.875rem;font-weight:600;margin-bottom:4px}
input{width:100%;font:inherit;color:inherit;border:1px solid #B9CCC8;border-radius:8px;padding:9px 10px}
input:focus,button:focus-visible,a:focus-visible,summary:focus-visible{outline:3px solid #7CC4BD;outline-offset:1px}
.btn{font:inherit;font-weight:600;border:0;border-radius:8px;padding:10px 16px;cursor:pointer;background:var(--teal);color:#fff;margin-top:14px}
.btn:hover{background:var(--teal-d)}
.filters{display:flex;gap:6px;flex-wrap:wrap}
.chip{font-size:.875rem;border:1px solid var(--line);background:#fff;color:inherit;border-radius:99px;padding:5px 14px;text-decoration:none}
.chip[aria-current="true"]{background:var(--ink);color:#fff;border-color:var(--ink)}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:680px}
th{text-align:left;font-size:.8rem;color:var(--muted);font-weight:600;padding:8px 10px;border-bottom:1px solid var(--line)}
td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:top}
td small{display:block;color:var(--muted)}
td.val{font-weight:600;white-space:nowrap}
.tag{display:inline-block;font-size:.8rem;font-weight:600;border-radius:99px;padding:2px 10px}
.tag.recebida{background:var(--ok-bg);color:var(--teal)}
.tag.a_vencer{background:var(--wait-bg);color:var(--wait)}
.tag.vencida{background:var(--bad-bg);color:var(--bad)}
.acoes{display:flex;gap:6px;white-space:nowrap}
.acoes form{margin:0}
.mini{font:inherit;font-size:.85rem;border-radius:8px;padding:4px 10px;cursor:pointer;border:1px solid var(--teal);background:#fff;color:var(--teal)}
.mini:hover{background:var(--ok-bg)}
.mini.del{border-color:transparent;color:var(--bad)}
.mini.del:hover{background:var(--bad-bg)}
.msg{border-radius:8px;padding:12px 14px;margin-bottom:16px}
.msg.erro{background:var(--bad-bg);color:var(--bad)}
.msg.ok{background:var(--ok-bg);color:var(--teal)}
.empty{text-align:center;color:var(--muted);padding:36px 12px}
@media (max-width:760px){.totals{grid-template-columns:1fr}.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <h1>Contas a receber</h1>
    <p>Acompanhe o que a clínica tem a receber, o que venceu e o que já entrou.</p>
  </header>

  <?php if ($erro): ?><div class="msg erro" role="alert"><?= h($erro) ?></div><?php endif; ?>
  <?php if ($aviso): ?><div class="msg ok" role="status"><?= h($aviso) ?></div><?php endif; ?>

  <section class="totals" aria-label="Resumo">
    <div class="tot"><span>A vencer</span><strong><?= reais($totais['a_vencer']) ?></strong></div>
    <div class="tot late"><span>Vencidas</span><strong><?= reais($totais['vencidas']) ?></strong></div>
    <div class="tot main"><span>Recebido</span><strong><?= reais($totais['recebido']) ?></strong></div>
  </section>

  <details class="panel">
    <summary>Nova conta a receber</summary>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
      <input type="hidden" name="acao" value="criar">
      <div class="grid">
        <div><label for="cliente">Cliente</label><input id="cliente" name="cliente" maxlength="100" required></div>
        <div><label for="descricao">Descrição</label><input id="descricao" name="descricao" maxlength="200" required></div>
        <div><label for="valor">Valor (R$)</label><input id="valor" name="valor" type="number" min="0.01" step="0.01" inputmode="decimal" required></div>
        <div><label for="vencimento">Vencimento</label><input id="vencimento" name="vencimento" type="date" value="<?= date('Y-m-d') ?>" required></div>
      </div>
      <button class="btn" type="submit">Salvar conta</button>
    </form>
  </details>

  <section class="panel" aria-labelledby="l-title">
    <div class="bar">
      <h2 id="l-title">Lançamentos</h2>
      <div class="filters">
        <?php foreach (['todas' => 'Todas', 'a_vencer' => 'A vencer', 'vencidas' => 'Vencidas', 'recebidas' => 'Recebidas'] as $k => $rotulo): ?>
          <a class="chip" href="?f=<?= $k ?>" <?= $filtro === $k ? 'aria-current="true"' : '' ?>><?= $rotulo ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="scroll">
      <table>
        <thead><tr><th>Vencimento</th><th>Cliente e descrição</th><th>Valor</th><th>Situação</th><th>Ações</th></tr></thead>
        <tbody>
        <?php foreach ($contas as $c):
            $sit = $c['recebido_em'] ? 'recebida' : ($c['vencida'] ? 'vencida' : 'a_vencer');
            $rot = ['recebida' => 'Recebida', 'vencida' => 'Vencida', 'a_vencer' => 'A vencer'][$sit]; ?>
          <tr>
            <td><?= h(date('d/m/Y', strtotime($c['vencimento']))) ?></td>
            <td><?= h($c['cliente']) ?><small><?= h($c['descricao']) ?></small></td>
            <td class="val"><?= reais($c['valor']) ?></td>
            <td><span class="tag <?= $sit ?>"><?= $rot ?></span>
                <?php if ($c['recebido_em']): ?><small>em <?= h(date('d/m/Y', strtotime($c['recebido_em']))) ?></small><?php endif; ?></td>
            <td class="acoes">
              <?php if (!$c['recebido_em']): ?>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="acao" value="receber">
                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <button class="mini" type="submit">Marcar como recebida</button>
              </form>
              <?php endif; ?>
              <form method="post" onsubmit="return confirm('Excluir esta conta?')">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="acao" value="excluir">
                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <button class="mini del" type="submit">Excluir</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (!$contas): ?>
      <p class="empty"><?= $erro ? 'Sem conexão com o banco de dados.' : 'Nenhuma conta por aqui. Use “Nova conta a receber” para cadastrar a primeira.' ?></p>
    <?php endif; ?>
  </section>
</div>
</body>
</html>
