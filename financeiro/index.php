<?php require_once __DIR__ . '/../includes/autenticacao.php'; exigir_role(array('financeiro')); include '../includes/cabecalho.php'; ?>
<?php
require __DIR__ . '/conexao.php';

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function reais($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }

$filtro = $_GET['status'] ?? 'todos';
if (!in_array($filtro, ['todos', 'pago', 'pendente'], true)) { $filtro = 'todos'; }
$busca = trim($_GET['busca'] ?? '');

$erro = null;
$pagamentos = [];
$totais = ['pago' => 0, 'pendente' => 0, 'qtd' => 0];

try {
    $pdo = conectar();

    // Totais gerais
    $linha = $pdo->query(
        "SELECT COALESCE(SUM(CASE WHEN status = 'pago' THEN valor END), 0) AS pago,
                COALESCE(SUM(CASE WHEN status = 'pendente' THEN valor END), 0) AS pendente,
                COUNT(*) AS qtd
         FROM pagamentos"
    )->fetch();
    $totais = $linha;

    // Lista com filtros
    $sql = "SELECT id, data, tutor, pet, servico, forma, valor, status FROM pagamentos WHERE 1=1";
    $params = [];
    if ($filtro !== 'todos') { $sql .= " AND status = :status"; $params[':status'] = $filtro; }
    if ($busca !== '')       { $sql .= " AND (tutor LIKE :busca OR pet LIKE :busca)"; $params[':busca'] = "%$busca%"; }
    $sql .= " ORDER BY data DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $pagamentos = $stmt->fetchAll();
} catch (PDOException $e) {
    // Em produção, grave $e->getMessage() em um log em vez de mostrar na tela.
    $erro = 'Não foi possível acessar o banco de dados. Confira os dados em conexao.php e se o servidor MySQL está ligado.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pagamentos · Clínica Veterinária</title>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<style>
:root{--paper:#F2F6F5;--card:#fff;--ink:#12292B;--muted:#5B7276;--line:#D3E0DD;--teal:#0E6F6B;--ok-bg:#DDF0EC;--wait:#8A5A00;--wait-bg:#FBEBC8;--bad:#B42318;--bad-bg:#FDE7E4}
*{box-sizing:border-box}
html{font-family:"Figtree",system-ui,sans-serif;color:var(--ink);background:var(--paper)}
body{margin:0;line-height:1.5}
h1,h2{font-family:"Bricolage Grotesque","Figtree",sans-serif;margin:0;letter-spacing:-.01em}
.wrap{max-width:980px;margin:0 auto;padding:28px 20px 56px}
header{margin-bottom:24px}
h1{font-size:2rem;line-height:1.1}
header p{margin:4px 0 0;color:var(--muted)}
.totals{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:24px}
.tot{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.tot span{display:block;color:var(--muted);font-size:.875rem}
.tot strong{font-family:"Bricolage Grotesque",sans-serif;font-size:1.6rem}
.tot.main{background:var(--teal);border-color:var(--teal);color:#fff}
.tot.main span{color:#CBE8E4}
.panel{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:20px}
.bar{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;margin-bottom:14px}
.bar h2{font-size:1.2rem}
.tools{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
form{display:flex;gap:6px}
input[type=search]{font:inherit;color:inherit;border:1px solid #B9CCC8;border-radius:8px;padding:7px 10px;width:200px}
button,.chip{font:inherit;font-size:.875rem;border:1px solid var(--line);background:#fff;color:inherit;border-radius:99px;padding:5px 14px;cursor:pointer;text-decoration:none}
.chip[aria-current="true"]{background:var(--ink);color:#fff;border-color:var(--ink)}
input:focus,button:focus-visible,.chip:focus-visible{outline:3px solid #7CC4BD;outline-offset:1px}
.filters{display:flex;gap:6px}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:620px}
th{text-align:left;font-size:.8rem;color:var(--muted);font-weight:600;padding:8px 10px;border-bottom:1px solid var(--line)}
td{padding:11px 10px;border-bottom:1px solid var(--line);vertical-align:top}
td small{display:block;color:var(--muted)}
td.val{font-weight:600;white-space:nowrap}
.tag{display:inline-block;font-size:.8rem;font-weight:600;border-radius:99px;padding:2px 10px}
.tag.pago{background:var(--ok-bg);color:var(--teal)}
.tag.pendente{background:var(--wait-bg);color:var(--wait)}
.empty{text-align:center;color:var(--muted);padding:36px 12px}
.erro{background:var(--bad-bg);color:var(--bad);border-radius:8px;padding:12px 14px;margin-bottom:16px}
@media (max-width:700px){.totals{grid-template-columns:1fr}input[type=search]{width:100%}form,.tools{width:100%}}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <h1>Pagamentos da clínica</h1>
    <p>Todos os pagamentos cadastrados, do mais recente para o mais antigo.</p>
  </header>

  <?php if ($erro): ?>
    <div class="erro" role="alert"><?= h($erro) ?></div>
  <?php endif; ?>

  <section class="totals" aria-label="Resumo">
    <div class="tot main"><span>Recebido</span><strong><?= reais($totais['pago']) ?></strong></div>
    <div class="tot"><span>A receber</span><strong><?= reais($totais['pendente']) ?></strong></div>
    <div class="tot"><span>Cadastros</span><strong><?= (int) $totais['qtd'] ?></strong></div>
  </section>

  <section class="panel" aria-labelledby="l-title">
    <div class="bar">
      <h2 id="l-title">Cadastros de pagamento</h2>
      <div class="tools">
        <form method="get">
          <input type="hidden" name="status" value="<?= h($filtro) ?>">
          <input type="search" name="busca" value="<?= h($busca) ?>" placeholder="Buscar tutor ou animal" aria-label="Buscar por tutor ou animal">
          <button type="submit">Buscar</button>
        </form>
        <div class="filters">
          <?php foreach (['todos' => 'Todos', 'pago' => 'Pagos', 'pendente' => 'Pendentes'] as $valor => $rotulo): ?>
            <a class="chip" href="?status=<?= $valor ?>&busca=<?= urlencode($busca) ?>"
               <?= $filtro === $valor ? 'aria-current="true"' : '' ?>><?= $rotulo ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="scroll">
      <table>
        <thead><tr><th>Data</th><th>Tutor e animal</th><th>Serviço</th><th>Valor</th><th>Situação</th></tr></thead>
        <tbody>
        <?php foreach ($pagamentos as $p): ?>
          <tr>
            <td><?= h(date('d/m/Y', strtotime($p['data']))) ?></td>
            <td><?= h($p['tutor']) ?><small><?= h($p['pet']) ?></small></td>
            <td><?= h($p['servico']) ?><small><?= h($p['forma']) ?></small></td>
            <td class="val"><?= reais($p['valor']) ?></td>
            <td><span class="tag <?= h($p['status']) ?>"><?= $p['status'] === 'pago' ? 'Pago' : 'Pendente' ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (!$pagamentos): ?>
      <p class="empty"><?= $erro ? 'Sem conexão com o banco de dados.' : 'Nenhum pagamento encontrado.' ?></p>
    <?php endif; ?>
  </section>
</div>
</body>
</html>