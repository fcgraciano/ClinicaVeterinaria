<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('estoque'));
$atalhos = [
    'Cadastros' => [
        ['Cadastrar categoria', 'cadastrar-categoria.php', 'tags'],
        ['Cadastrar fornecedor', 'cadastrar-fornecedor.php', 'truck'],
    ],
    'Movimentações' => [
        ['Registrar entrada de lote', 'registrar-entrada-de-lote.php', 'box-arrow-in-down'],
        ['Registrar saída de estoque', 'registrar-saida-de-estoque.php', 'box-arrow-up'],
        ['Registrar perda ou descarte', 'registrar-perda-ou-descarte.php', 'trash3'],
    ],
    'Consultas' => [
        ['Lotes por produto', 'lotes-do-produto.php', 'boxes'],
        ['Histórico de movimentações', 'historico-movimentacoes.php', 'clock-history'],
        ['Itens para reposição', 'alerta-estoque-minimo.php', 'clipboard-check'],
        ['Relatório de vencimentos', 'relatorio-vencimentos.php', 'calendar3'],
    ],
];
include __DIR__ . '/../includes/cabecalho.php';
?>

<link rel="stylesheet" href="painel-estoque.css">
<div class="painel-estoque">
    <header class="estoque-capa">
        <div class="estoque-capa-titulo">
            <span class="estoque-capa-icone"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
            <h1>Estoque</h1>
        </div>
        <div class="estoque-acoes">
            <a class="btn btn-light" href="listar-produtos.php"><i class="bi bi-search" aria-hidden="true"></i> Consultar produtos</a>
            <a class="btn btn-outline-light" href="adicionar-produto.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Adicionar produto</a>
        </div>
    </header>

    <nav class="estoque-atalhos" aria-label="Atalhos do estoque">
        <?php foreach ($atalhos as $titulo => $itens): ?>
            <section class="estoque-grupo">
                <h2><?= htmlspecialchars($titulo) ?></h2>
                <ul>
                    <?php foreach ($itens as [$rotulo, $destino, $icone]): ?>
                        <li>
                            <a href="<?= htmlspecialchars($destino) ?>">
                                <i class="bi bi-<?= htmlspecialchars($icone) ?> estoque-atalho-icone" aria-hidden="true"></i>
                                <span><?= htmlspecialchars($rotulo) ?></span>
                                <i class="bi bi-chevron-right estoque-seta" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </nav>

    <div class="estoque-alertas">
        <?php include __DIR__ . '/painel-alerta-estoque-minimo.php'; ?>
        <?php include __DIR__ . '/painel-alerta-vencimento.php'; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
