<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('financeiro'));
include __DIR__ . '/../includes/cabecalho.php';

$hoje = date('Y-m-d');
$faturamentoDiario = 0.00;
$qtdConfirmadosHoje = 0;
$totalGeralConfirmado = 0.00;
$porCategoriaHoje = [];
$ultimosPagamentos = [];

$conexaoPdo = isset($pdo) && $pdo instanceof PDO ? $pdo : null;

if ($conexaoPdo !== null) {
    $stmtHoje = $conexaoPdo->prepare("
        SELECT COALESCE(SUM(valor), 0) AS total_dia, COUNT(*) AS qtd_dia
        FROM PAGAMENTO
        WHERE situacao = 'C'
          AND DATE(data_hora) = :hoje
    ");
    $stmtHoje->execute([':hoje' => $hoje]);
    $rowHoje = $stmtHoje->fetch(PDO::FETCH_ASSOC);
    $faturamentoDiario = (float) ($rowHoje['total_dia'] ?? 0);
    $qtdConfirmadosHoje = (int) ($rowHoje['qtd_dia'] ?? 0);

    $stmtTotal = $conexaoPdo->query("
        SELECT COALESCE(SUM(valor), 0) AS total_geral
        FROM PAGAMENTO
        WHERE situacao = 'C'
    ");
    $totalGeralConfirmado = (float) ($stmtTotal->fetchColumn() ?? 0);

    $stmtCat = $conexaoPdo->prepare("
        SELECT c.nome_categoria, COALESCE(SUM(p.valor), 0) AS subtotal
        FROM CATEGORIA_RECEITA c
        LEFT JOIN PAGAMENTO p
            ON p.id_categoria = c.id_categoria
           AND p.situacao = 'C'
           AND DATE(p.data_hora) = :hoje
        GROUP BY c.id_categoria, c.nome_categoria
        ORDER BY c.id_categoria ASC
    ");
    $stmtCat->execute([':hoje' => $hoje]);
    $porCategoriaHoje = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

    $stmtLista = $conexaoPdo->query("
        SELECT p.id_pagamento, p.data_hora, c.nome_categoria, fp.descricao AS forma_pagamento,
               p.id_usuario, p.valor, p.situacao
        FROM PAGAMENTO p
        INNER JOIN CATEGORIA_RECEITA c ON c.id_categoria = p.id_categoria
        INNER JOIN FORMA_PAGAMENTO fp ON fp.id_forma_pagamento = p.id_forma_pagamento
        ORDER BY p.data_hora DESC, p.id_pagamento DESC
        LIMIT 10
    ");
    $ultimosPagamentos = $stmtLista->fetchAll(PDO::FETCH_ASSOC);
} else {
    $exemplos = [
        [
            'id_pagamento' => 1,
            'data_hora' => $hoje . ' 09:30:00',
            'nome_categoria' => 'Consulta',
            'forma_pagamento' => 'Pix',
            'id_usuario' => 1,
            'valor' => 150.00,
            'situacao' => 'C',
        ],
        [
            'id_pagamento' => 2,
            'data_hora' => $hoje . ' 11:00:00',
            'nome_categoria' => 'Vacina',
            'forma_pagamento' => 'Cartão de Crédito',
            'id_usuario' => 1,
            'valor' => 110.00,
            'situacao' => 'C',
        ],
        [
            'id_pagamento' => 3,
            'data_hora' => $hoje . ' 14:15:00',
            'nome_categoria' => 'Produtos',
            'forma_pagamento' => 'Dinheiro',
            'id_usuario' => 2,
            'valor' => 75.00,
            'situacao' => 'A',
        ],
    ];

    foreach ($exemplos as $item) {
        if ($item['situacao'] === 'C') {
            $totalGeralConfirmado += (float) $item['valor'];
            if (substr($item['data_hora'], 0, 10) === $hoje) {
                $faturamentoDiario += (float) $item['valor'];
                $qtdConfirmadosHoje++;
            }
        }
    }

    foreach (['Consulta', 'Vacina', 'Banho e Tosa', 'Produtos'] as $cat) {
        $soma = 0.00;
        foreach ($exemplos as $item) {
            if ($item['situacao'] === 'C' && $item['nome_categoria'] === $cat && substr($item['data_hora'], 0, 10) === $hoje) {
                $soma += (float) $item['valor'];
            }
        }
        $porCategoriaHoje[] = ['nome_categoria' => $cat, 'subtotal' => $soma];
    }

    $ultimosPagamentos = $exemplos;
}

function moedaBr(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}
?>

<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
      <h1>Financeiro — Painel Principal</h1>
      <p class="text-muted mb-0">Faturamento diário e resumo dos pagamentos confirmados ('C')</p>
    </div>
    <a href="relatorios.php" class="btn btn-primary">Relatórios (Período / Categoria / PDF / Excel)</a>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card p-3">
        <small class="text-muted">Faturamento Diário (Hoje)</small>
        <h3 class="mb-0"><?= htmlspecialchars(moedaBr($faturamentoDiario)) ?></h3>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card p-3">
        <small class="text-muted">Pagamentos Confirmados Hoje</small>
        <h3 class="mb-0"><?= (int) $qtdConfirmadosHoje ?></h3>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card p-3">
        <small class="text-muted">Total Geral Confirmado</small>
        <h3 class="mb-0"><?= htmlspecialchars(moedaBr($totalGeralConfirmado)) ?></h3>
      </div>
    </div>
  </div>

  <div class="card p-3 mb-4">
    <h5>Faturamento de Hoje por Categoria</h5>
    <table class="table table-bordered table-sm mb-0">
      <thead>
        <tr>
          <th>Categoria</th>
          <th>Subtotal Hoje</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($porCategoriaHoje as $cat): ?>
          <tr>
            <td><?= htmlspecialchars((string) $cat['nome_categoria']) ?></td>
            <td><?= htmlspecialchars(moedaBr((float) $cat['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card p-3 mb-4">
    <h5>Movimentações Recentes</h5>
    <table class="table table-striped table-sm mb-0">
      <thead>
        <tr>
          <th>ID</th>
          <th>Data / Hora</th>
          <th>Categoria</th>
          <th>Forma de Pagamento</th>
          <th>Usuário</th>
          <th>Valor</th>
          <th>Situação</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($ultimosPagamentos as $p): ?>
          <tr>
            <td>#<?= (int) $p['id_pagamento'] ?></td>
            <td><?= htmlspecialchars((string) $p['data_hora']) ?></td>
            <td><?= htmlspecialchars((string) $p['nome_categoria']) ?></td>
            <td><?= htmlspecialchars((string) $p['forma_pagamento']) ?></td>
            <td>#<?= (int) $p['id_usuario'] ?></td>
            <td><?= htmlspecialchars(moedaBr((float) $p['valor'])) ?></td>
            <td><?= $p['situacao'] === 'C' ? 'Confirmado (C)' : 'Anulado (A)' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>