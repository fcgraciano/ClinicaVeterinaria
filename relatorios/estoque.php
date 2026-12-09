<?php
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/autenticacao.php';
require_once __DIR__ . '/../includes/funcoes.php';
require_once __DIR__ . '/rel_funcoes.php';
require_once __DIR__ . '/rel_consultas.php';
exigir_role(array('estoque', 'financeiro'));

// O estoque mínimo vem do cadastro de cada produto; só o prazo de vencimento é escolhido na tela
$dias = rel_ler_int('dias', 30);
$limite = date('Y-m-d', strtotime('+' . $dias . ' days'));
$hoje = date('Y-m-d');

$vencendo = rel_lotes_vencendo($conexao, $limite);
$baixo = rel_estoque_baixo($conexao);
$saidas = rel_produtos_mais_saidas($conexao);

include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Estoque: validade e reposição</h1>
        <p class="text-secondary mb-0">Lotes vencendo, produtos abaixo do mínimo e produtos mais usados.</p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-12 col-sm-8">
                <label for="dias" class="form-label">Mostrar lotes que vencem em até (dias)</label>
                <input type="number" min="0" class="form-control" id="dias" name="dias" value="<?= (int) $dias ?>">
            </div>
            <div class="col-12 col-sm-4">
                <button type="submit" class="btn btn-sistema w-100"><i class="bi bi-search"></i> Atualizar</button>
            </div>
        </form>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-hourglass-split me-1"></i> Lotes vencidos ou perto do vencimento</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Produto</th><th>Lote</th><th class="text-end">Saldo</th><th>Validade</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($vencendo as $v): ?>
                        <?php $vencido = $v['data_validade'] < $hoje; ?>
                        <tr>
                            <td><?= h($v['produto']) ?></td>
                            <td><?= h($v['numero_lote']) ?></td>
                            <td class="text-end"><?= rel_quantidade($v['saldo']) ?></td>
                            <td>
                                <?= data_br($v['data_validade']) ?>
                                <?php if ($vencido): ?><span class="badge text-bg-danger">Vencido</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($vencendo) === 0): ?>
                        <tr><td colspan="4" class="text-center text-secondary py-4">Nenhum lote com saldo neste prazo.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i> Produtos no estoque mínimo ou abaixo</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Produto</th><th>Categoria</th><th class="text-end">Saldo</th><th class="text-end">Mínimo</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($baixo as $b): ?>
                        <tr>
                            <td><?= h($b['produto']) ?></td>
                            <td><?= h($b['categoria']) ?></td>
                            <td class="text-end <?= $b['saldo'] <= 0 ? 'text-danger fw-bold' : '' ?>"><?= rel_quantidade($b['saldo']) ?></td>
                            <td class="text-end"><?= (int) $b['estoque_minimo'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($baixo) === 0): ?>
                        <tr><td colspan="4" class="text-center text-secondary py-4">Nenhum produto abaixo do mínimo.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-graph-down-arrow me-1"></i> Produtos com mais saídas nos últimos 30 dias</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Produto</th><th class="text-end">Movimentações</th><th class="text-end">Quantidade que saiu</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($saidas as $s): ?>
                        <tr>
                            <td><?= h($s['produto']) ?></td>
                            <td class="text-end"><?= (int) $s['movimentacoes'] ?></td>
                            <td class="text-end"><?= rel_quantidade($s['total_saida']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($saidas) === 0): ?>
                        <tr><td colspan="3" class="text-center text-secondary py-4">Nenhuma saída registrada.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
