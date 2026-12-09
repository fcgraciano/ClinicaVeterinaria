<?php
require_once __DIR__ . '/funcoes.php';
$pagina = 'painel';
$erro = null;
$r = ['a_vencer' => 0, 'vencidas' => 0, 'recebido_mes' => 0];
$fechado = false;

try {
    $r = $pdo->query(
        "SELECT
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento >= CURDATE() THEN valor END), 0) AS a_vencer,
           COALESCE(SUM(CASE WHEN recebido_em IS NULL AND vencimento <  CURDATE() THEN valor END), 0) AS vencidas,
           COALESCE(SUM(CASE WHEN DATE_FORMAT(recebido_em, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN valor END), 0) AS recebido_mes
         FROM contas_receber"
    )->fetch();
    $fechado = mesFechado($pdo, date('Y-m'));
} catch (PDOException $e) {
    $erro = 'Não foi possível ler as tabelas do financeiro. Rode o arquivo banco/05_financeiro.sql no banco usado por conexaoBD.php.';
}

$modulos = [
    ['contas_receber.php', 'bi-cash-stack', 'Contas a receber', 'Cadastre cobranças, acompanhe vencimentos e dê baixa nos recebimentos.'],
    ['pagamentos.php', 'bi-receipt', 'Pagamentos', 'Histórico de tudo o que já foi recebido, com busca e filtro por mês.'],
    ['fechamento_mensal.php', 'bi-calendar2-check', 'Fechamento mensal', 'Previsto, recebido e em aberto do mês, e o fechamento do período.'],
];
include '../includes/cabecalho.php';
include __DIR__ . '/_navegacao.php';
?>

<div class="boas-vindas">
    <h1 class="h2">Financeiro</h1>
    <p class="lead mb-0">Olá, <?= h($_SESSION['usuario_nome']) ?>! Aqui está o resumo de <?= h(nomeMes(date('Y-m'))) ?>.</p>
</div>

<?php if ($erro): ?><div class="alert alert-danger"><?= h($erro) ?></div><?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-12 col-md-3">
        <a href="pagamentos.php" class="card card-modulo h-100 text-decoration-none text-white" style="background:#0f766e">
            <div class="card-body"><div class="small opacity-75">Recebido neste mês</div><div class="h4 mb-0"><?= reais($r['recebido_mes']) ?></div></div>
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="contas_receber.php?f=a_vencer" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body"><div class="small text-secondary">A vencer</div><div class="h4 mb-0 text-dark"><?= reais($r['a_vencer']) ?></div></div>
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="contas_receber.php?f=vencidas" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body"><div class="small text-secondary">Vencidas</div><div class="h4 mb-0 text-danger"><?= reais($r['vencidas']) ?></div></div>
        </a>
    </div>
    <div class="col-12 col-md-3">
        <a href="fechamento_mensal.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body"><div class="small text-secondary">Fechamento do mês</div>
                <div class="h5 mb-0 text-dark"><?= $fechado ? '<i class="bi bi-lock-fill text-success"></i> Fechado' : '<i class="bi bi-unlock text-warning"></i> Em aberto' ?></div></div>
        </a>
    </div>
</div>

<h2 class="h5 mb-3">Funcionalidades</h2>
<div class="row g-3 mb-4">
    <?php foreach ($modulos as [$href, $icone, $titulo, $desc]): ?>
    <div class="col-12 col-md-4">
        <a href="<?= $href ?>" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi <?= $icone ?>"></i>
                <h3 class="h6 mt-2 text-dark"><?= $titulo ?></h3>
                <p class="small text-secondary mb-0"><?= $desc ?></p>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
    <?php if (($_SESSION['usuario_tipo'] ?? '') === 'admin'): ?>
    <div class="col-12 col-md-4">
        <a href="../seguranca/index.php" class="card card-modulo h-100 text-decoration-none">
            <div class="card-body">
                <i class="bi bi-shield-lock"></i>
                <h3 class="h6 mt-2 text-dark">Usuários (administração)</h3>
                <p class="small text-secondary mb-0">Login e usuários do sistema.</p>
            </div>
        </a>
    </div>
    <?php endif; ?>
</div>

<div class="row g-0 border rounded bg-white small text-center">
    <div class="col-12 col-md-4 p-3 border-end"><strong>1. Cadastrar</strong><br><span class="text-secondary">Lance a cobrança em Contas a receber.</span></div>
    <div class="col-12 col-md-4 p-3 border-end"><strong>2. Receber</strong><br><span class="text-secondary">A baixa vira um registro em Pagamentos.</span></div>
    <div class="col-12 col-md-4 p-3"><strong>3. Fechar</strong><br><span class="text-secondary">No fim do mês, o Fechamento trava os números.</span></div>
</div>

<?php include '../includes/rodape.php'; ?>
