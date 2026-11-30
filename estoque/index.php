<?php include __DIR__ . '/../includes/cabecalho.php'; ?>
<h1>Estoque</h1>
<a class="btn btn-primary" href="listar-produtos.php">Consultar produtos</a>
<a class="btn btn-primary" href="adicionar-produto.php">Adicionar produto</a>

<a class="btn btn-primary" href="cadastrar-categoria.php">Cadastrar categoria</a>
<a class="btn btn-primary" href="cadastrar-fornecedor.php">Cadastrar fornecedor</a>
<a class="btn btn-primary" href="registrar-entrada-de-lote.php">Registrar entrada de lote</a>
<a class="btn btn-primary" href="registrar-saida-de-estoque.php">Registrar saída de estoque</a>
<a class="btn btn-primary" href="alerta-estoque-minimo.php">Consultar itens para reposição</a>
<a class="btn btn-primary" href="registrar-perda-ou-descarte.php">Registrar perda ou descarte</a>
<a class="btn btn-primary" href="historico-movimentacoes.php">Consultar histórico</a>
<a class="btn btn-primary" href="relatorio-vencimentos.php">Consultar vencimentos de lotes</a>
<a class="btn btn-primary" href="lotes-do-produto.php">Consultar lotes de um produto</a>
<?php include __DIR__ . '/painel-alerta-estoque-minimo.php'; ?>

<?php include __DIR__ . '/painel-alerta-vencimento.php'; ?>

<?php include '../includes/rodape.php'; ?>
