<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('financeiro'));

$dataInicio = $_GET['data_inicio'] ?? date('Y-m-01');
$dataFim = $_GET['data_fim'] ?? date('Y-m-d');
$categoriaFiltro = $_GET['categoria'] ?? 'TODAS';
$situacaoFiltro = $_GET['situacao'] ?? 'C';
$exportar = $_GET['export'] ?? '';
$categoriasLista = ['Consulta', 'Vacina', 'Banho e Tosa', 'Produtos'];

$registros = [];
$somaConfirmados = 0.00;
$conexaoPdo = isset($pdo) && $pdo instanceof PDO ? $pdo : null;

if ($conexaoPdo !== null) {
    $sql = "
        SELECT p.id_pagamento, p.data_hora, c.nome_categoria, fp.descricao AS forma_pagamento,
               p.id_usuario, p.valor, p.situacao
        FROM PAGAMENTO p
        INNER JOIN CATEGORIA_RECEITA c ON c.id_categoria = p.id_categoria
        INNER JOIN FORMA_PAGAMENTO fp ON fp.id_forma_pagamento = p.id_forma_pagamento
        WHERE DATE(p.data_hora) BETWEEN :data_inicio AND :data_fim
    ";
    $params = [
        ':data_inicio' => $dataInicio,
        ':data_fim' => $dataFim,
    ];

    if ($categoriaFiltro !== 'TODAS') {
        $sql .= " AND c.nome_categoria = :categoria";
        $params[':categoria'] = $categoriaFiltro;
    }

    if ($situacaoFiltro !== 'TODAS') {
        $sql .= " AND p.situacao = :situacao";
        $params[':situacao'] = $situacaoFiltro;
    }

    $sql .= " ORDER BY p.data_hora DESC, p.id_pagamento DESC";
    $stmt = $conexaoPdo->prepare($sql);
    $stmt->execute($params);
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sqlSoma = "
        SELECT COALESCE(SUM(p.valor), 0)
        FROM PAGAMENTO p
        INNER JOIN CATEGORIA_RECEITA c ON c.id_categoria = p.id_categoria
        WHERE p.situacao = 'C'
          AND DATE(p.data_hora) BETWEEN :data_inicio AND :data_fim
    ";
    $paramsSoma = [
        ':data_inicio' => $dataInicio,
        ':data_fim' => $dataFim,
    ];
    if ($categoriaFiltro !== 'TODAS') {
        $sqlSoma .= " AND c.nome_categoria = :categoria";
        $paramsSoma[':categoria'] = $categoriaFiltro;
    }
    $stmtSoma = $conexaoPdo->prepare($sqlSoma);
    $stmtSoma->execute($paramsSoma);
    $somaConfirmados = (float) ($stmtSoma->fetchColumn() ?? 0);
} else {
    $hoje = date('Y-m-d');
    $base = [
        ['id_pagamento' => 1, 'data_hora' => $hoje . ' 09:30:00', 'nome_categoria' => 'Consulta', 'forma_pagamento' => 'Pix', 'id_usuario' => 1, 'valor' => 150.00, 'situacao' => 'C'],
        ['id_pagamento' => 2, 'data_hora' => $hoje . ' 11:00:00', 'nome_categoria' => 'Vacina', 'forma_pagamento' => 'Cartão de Crédito', 'id_usuario' => 1, 'valor' => 110.00, 'situacao' => 'C'],
        ['id_pagamento' => 3, 'data_hora' => $hoje . ' 14:15:00', 'nome_categoria' => 'Produtos', 'forma_pagamento' => 'Dinheiro', 'id_usuario' => 2, 'valor' => 75.00, 'situacao' => 'A'],
    ];

    foreach ($base as $item) {
        $dia = substr($item['data_hora'], 0, 10);
        if ($dia < $dataInicio || $dia > $dataFim) continue;
        if ($categoriaFiltro !== 'TODAS' && $item['nome_categoria'] !== $categoriaFiltro) continue;
        if ($situacaoFiltro !== 'TODAS' && $item['situacao'] !== $situacaoFiltro) continue;
        $registros[] = $item;
        if ($item['situacao'] === 'C') {
            $somaConfirmados += (float) $item['valor'];
        }
    }
}

if ($exportar === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="relatorio_financeiro_' . date('Ymd_His') . '.xls"');
    echo "\xEF\xBB\xBF";
    echo "<table border='1'>";
    echo "<tr><th>ID Pagamento</th><th>Data / Hora</th><th>Categoria</th><th>Forma de Pagamento</th><th>ID Usuário</th><th>Valor (R$)</th><th>Situação</th></tr>";
    foreach ($registros as $r) {
        echo "<tr>";
        echo "<td>" . (int) $r['id_pagamento'] . "</td>";
        echo "<td>" . htmlspecialchars((string) $r['data_hora']) . "</td>";
        echo "<td>" . htmlspecialchars((string) $r['nome_categoria']) . "</td>";
        echo "<td>" . htmlspecialchars((string) $r['forma_pagamento']) . "</td>";
        echo "<td>" . (int) $r['id_usuario'] . "</td>";
        echo "<td>" . number_format((float) $r['valor'], 2, ',', '.') . "</td>";
        echo "<td>" . htmlspecialchars((string) $r['situacao']) . "</td>";
        echo "</tr>";
    }
    echo "<tr><td colspan='5'><strong>Total Confirmado (SUM)</strong></td><td colspan='2'><strong>" . number_format($somaConfirmados, 2, ',', '.') . "</strong></td></tr>";
    echo "</table>";
    exit;
}

function moedaRel(float $v): string
{
    return 'R$ ' . number_format($v, 2, ',', '.');
}

include __DIR__ . '/../includes/cabecalho.php';
?>

<style>
@media print {
  .no-print { display: none !important; }
}
</style>

<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
      <h1>Relatórios Financeiros</h1>
      <p class="text-muted mb-0">Consulta por período e categoria com exportação para Excel e PDF</p>
    </div>
    <div class="d-flex gap-2 no-print">
      <a href="?data_inicio=<?= urlencode($dataInicio) ?>&amp;data_fim=<?= urlencode($dataFim) ?>&amp;categoria=<?= urlencode($categoriaFiltro) ?>&amp;situacao=<?= urlencode($situacaoFiltro) ?>&amp;export=excel" class="btn btn-success">Exportar Excel</a>
      <button type="button" class="btn btn-secondary" onclick="window.print()">Exportar / Imprimir PDF</button>
      <a href="index.php" class="btn btn-outline-secondary">Voltar ao Painel</a>
    </div>
  </div>

  <form method="GET" class="card p-3 mb-4 no-print">
    <div class="row g-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label" for="data_inicio">Data inicial</label>
        <input type="date" id="data_inicio" name="data_inicio" class="form-control" value="<?= htmlspecialchars($dataInicio) ?>" required />
      </div>
      <div class="col-md-3">
        <label class="form-label" for="data_fim">Data final</label>
        <input type="date" id="data_fim" name="data_fim" class="form-control" value="<?= htmlspecialchars($dataFim) ?>" required />
      </div>
      <div class="col-md-2">
        <label class="form-label" for="categoria">Categoria</label>
        <select id="categoria" name="categoria" class="form-select">
          <option value="TODAS" <?= $categoriaFiltro === 'TODAS' ? 'selected' : '' ?>>Todas</option>
          <?php foreach ($categoriasLista as $cat): ?>
            <option value="<?= htmlspecialchars($cat) ?>" <?= $categoriaFiltro === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label" for="situacao">Situação</label>
        <select id="situacao" name="situacao" class="form-select">
          <option value="C" <?= $situacaoFiltro === 'C' ? 'selected' : '' ?>>Confirmado (C)</option>
          <option value="A" <?= $situacaoFiltro === 'A' ? 'selected' : '' ?>>Anulado (A)</option>
          <option value="TODAS" <?= $situacaoFiltro === 'TODAS' ? 'selected' : '' ?>>Todas</option>
        </select>
      </div>
      <div class="col-md-2">
        <button type="submit" class="btn btn-primary w-100">Filtrar</button>
      </div>
    </div>
  </form>

  <div class="card p-3 mb-4">
    <strong>Total Confirmado (SUM):</strong> <?= htmlspecialchars(moedaRel($somaConfirmados)) ?>
    <span class="text-muted ms-3">Registros: <?= count($registros) ?></span>
  </div>

  <div class="card p-3 mb-4">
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
        <?php if (count($registros) === 0): ?>
          <tr><td colspan="7" class="text-center text-muted">Nenhum registro encontrado.</td></tr>
        <?php else: ?>
          <?php foreach ($registros as $r): ?>
            <tr>
              <td>#<?= (int) $r['id_pagamento'] ?></td>
              <td><?= htmlspecialchars((string) $r['data_hora']) ?></td>
              <td><?= htmlspecialchars((string) $r['nome_categoria']) ?></td>
              <td><?= htmlspecialchars((string) $r['forma_pagamento']) ?></td>
              <td>#<?= (int) $r['id_usuario'] ?></td>
              <td><?= htmlspecialchars(moedaRel((float) $r['valor'])) ?></td>
              <td><?= $r['situacao'] === 'C' ? 'Confirmado (C)' : 'Anulado (A)' ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>