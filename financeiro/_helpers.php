<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_role(array('financeiro'));
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/funcoes.php';

/**
 * Verifica se uma tabela existe no banco atual.
 */
function fin_tabela_existe(mysqli $conexao, string $tabela): bool
{
    static $cache = [];
    if (isset($cache[$tabela])) {
        return $cache[$tabela];
    }

    $stmt = mysqli_prepare(
        $conexao,
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
    );
    if (!$stmt) {
        return $cache[$tabela] = false;
    }
    mysqli_stmt_bind_param($stmt, 's', $tabela);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $existe = $res && mysqli_num_rows($res) > 0;
    mysqli_stmt_close($stmt);

    return $cache[$tabela] = $existe;
}

/**
 * Verifica se uma coluna existe em uma tabela do banco atual.
 */
function fin_coluna_existe(mysqli $conexao, string $tabela, string $coluna): bool
{
    static $cache = [];
    $chave = $tabela . '.' . $coluna;
    if (isset($cache[$chave])) {
        return $cache[$chave];
    }

    if (!fin_tabela_existe($conexao, $tabela)) {
        return $cache[$chave] = false;
    }

    $stmt = mysqli_prepare(
        $conexao,
        'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
    );
    if (!$stmt) {
        return $cache[$chave] = false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $tabela, $coluna);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $existe = $res && mysqli_num_rows($res) > 0;
    mysqli_stmt_close($stmt);

    return $cache[$chave] = $existe;
}

/**
 * Mapeia quais tabelas e colunas opcionais existem no schema financeiro.
 */
function fin_esquema(mysqli $conexao): array
{
    static $esquema = null;
    if ($esquema !== null) {
        return $esquema;
    }

    $esquema = [
        'pagamentos'          => fin_tabela_existe($conexao, 'pagamentos'),
        'despesas'            => fin_tabela_existe($conexao, 'despesas'),
        'fechamentos_mensais' => fin_tabela_existe($conexao, 'fechamentos_mensais'),
        'animais'             => fin_tabela_existe($conexao, 'animais'),
        'tutores'             => fin_tabela_existe($conexao, 'tutores'),
        'usuarios'            => fin_tabela_existe($conexao, 'usuarios'),
        'col_forma'           => fin_coluna_existe($conexao, 'pagamentos', 'forma_pagamento'),
        'col_valor_bruto'     => fin_coluna_existe($conexao, 'pagamentos', 'valor_bruto'),
        'col_desconto'        => fin_coluna_existe($conexao, 'pagamentos', 'desconto'),
        'col_animal_id'       => fin_coluna_existe($conexao, 'pagamentos', 'animal_id'),
        'col_tutor_id'        => fin_coluna_existe($conexao, 'pagamentos', 'tutor_id'),
        'col_usuario_id'      => fin_coluna_existe($conexao, 'pagamentos', 'usuario_id'),
        'col_origem'          => fin_coluna_existe($conexao, 'pagamentos', 'origem'),
        'col_referencia_id'   => fin_coluna_existe($conexao, 'pagamentos', 'referencia_id'),
        'col_observacoes'     => fin_coluna_existe($conexao, 'pagamentos', 'observacoes'),
        'animais_chave'       => fin_coluna_existe($conexao, 'animais', 'id') ? 'id' : 'Animalid',
        'animais_tutor_id'    => fin_coluna_existe($conexao, 'animais', 'tutor_id'),
    ];

    return $esquema;
}

/**
 * Detecta o schema de aplicações de vacina com suporte a pagamento.
 */
function fin_detectar_vacinas(mysqli $conexao): ?array
{
    $temPadrao = fin_tabela_existe($conexao, 'vacinas_aplicadas') && fin_coluna_existe($conexao, 'vacinas_aplicadas', 'pago');
    $temLegado = fin_tabela_existe($conexao, 'vacinas_aplicacadas') && fin_coluna_existe($conexao, 'vacinas_aplicacadas', 'Pago');

    if ($temPadrao) {
        $res = mysqli_query($conexao, "SELECT 1 FROM vacinas_aplicadas WHERE pago = 0 AND status = 'ativa' LIMIT 1");
        if ($res && mysqli_num_rows($res) > 0) {
            return ['esquema' => 'padrao', 'tabela' => 'vacinas_aplicadas'];
        }
    }

    if ($temLegado) {
        return ['esquema' => 'legado', 'tabela' => 'vacinas_aplicacadas'];
    }

    if ($temPadrao) {
        return ['esquema' => 'padrao', 'tabela' => 'vacinas_aplicadas'];
    }

    return null;
}


/**
 * Lista formas de pagamento aceitas no caixa.
 */
function fin_formas_pagamento(): array
{
    return [
        'Pix',
        'Dinheiro',
        'Cartão de Crédito',
        'Cartão de Débito',
        'Transferência',
    ];
}

/**
 * Retorna categorias padrão combinadas às já gravadas no banco.
 */
function fin_categorias(mysqli $conexao): array
{
    $padrao = [
        'Consulta',
        'Vacina',
        'Exame',
        'Banho e Tosa',
        'Cirurgia',
        'Internação',
        'Produtos',
        'Outros',
    ];

    if (!fin_tabela_existe($conexao, 'pagamentos')) {
        return $padrao;
    }

    $res = mysqli_query($conexao, 'SELECT DISTINCT categoria FROM pagamentos ORDER BY categoria ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $cat = trim((string) ($row['categoria'] ?? ''));
            if ($cat !== '' && !in_array($cat, $padrao, true)) {
                $padrao[] = $cat;
            }
        }
    }

    return $padrao;
}

/**
 * Consulta pagamentos com filtros compartilhados entre histórico, relatórios e exportação.
 */
function fin_consultar_pagamentos(mysqli $conexao, array $filtros): array
{
    $esquema = fin_esquema($conexao);
    if (!$esquema['pagamentos']) {
        return ['registros' => [], 'total_pago' => 0.0, 'qtd_pago' => 0, 'total_anulado' => 0.0, 'qtd_anulado' => 0];
    }

    $cols = [
        'p.id',
        'p.descricao',
        'p.categoria',
        $esquema['col_forma'] ? 'p.forma_pagamento' : "'—' AS forma_pagamento",
        $esquema['col_valor_bruto'] ? 'p.valor_bruto' : 'p.valor AS valor_bruto',
        $esquema['col_desconto'] ? 'p.desconto' : '0.00 AS desconto',
        'p.valor',
        'p.data_pagamento',
        'p.status',
        'p.motivo_anulacao',
        'p.anulado_em',
        $esquema['col_origem'] ? 'p.origem' : "'manual' AS origem",
        $esquema['col_observacoes'] ? 'p.observacoes' : 'NULL AS observacoes',
    ];

    $joins = '';
    if ($esquema['col_animal_id'] && $esquema['animais']) {
        $cols[] = 'a.Nome AS animal_nome';
        $joins .= " LEFT JOIN animais a ON a.{$esquema['animais_chave']} = p.animal_id";
    } else {
        $cols[] = 'NULL AS animal_nome';
    }

    if ($esquema['col_tutor_id'] && $esquema['tutores']) {
        $cols[] = 't.nome AS tutor_nome';
        $joins .= ' LEFT JOIN tutores t ON t.id = p.tutor_id';
    } else {
        $cols[] = 'NULL AS tutor_nome';
    }

    if ($esquema['col_usuario_id'] && $esquema['usuarios']) {
        $cols[] = 'u.nome AS usuario_nome';
        $joins .= ' LEFT JOIN usuarios u ON u.id = p.usuario_id';
    } else {
        $cols[] = 'NULL AS usuario_nome';
    }

    $where = [];
    $params = [];
    $types = '';

       $dataInicio = trim((string) ($filtros['data_inicio'] ?? ''));
    $dataFim    = trim((string) ($filtros['data_fim'] ?? ''));
    $categoria  = trim((string) ($filtros['categoria'] ?? ''));
    $status     = trim((string) ($filtros['status'] ?? ''));
    $forma      = trim((string) ($filtros['forma_pagamento'] ?? ''));
    $busca      = trim((string) ($filtros['busca'] ?? ''));
    $animalId   = (int) ($filtros['animal_id'] ?? 0);
    $tutorId    = (int) ($filtros['tutor_id'] ?? 0);

    if ($dataInicio !== '' && data_valida($dataInicio)) {
        $where[]  = 'p.data_pagamento >= ?';
        $params[] = $dataInicio;
        $types   .= 's';
    }
    if ($dataFim !== '' && data_valida($dataFim)) {
        $where[]  = 'p.data_pagamento <= ?';
        $params[] = $dataFim;
        $types   .= 's';
    }
    if ($categoria !== '' && $categoria !== 'TODAS') {
        $where[]  = 'p.categoria = ?';
        $params[] = $categoria;
        $types   .= 's';
    }
    if ($status !== '' && $status !== 'todos') {
        $where[]  = 'p.status = ?';
        $params[] = $status;
        $types   .= 's';
    }
    if ($forma !== '' && $forma !== 'TODAS' && $esquema['col_forma']) {
        $where[]  = 'p.forma_pagamento = ?';
        $params[] = $forma;
        $types   .= 's';
    }
    if ($busca !== '') {
        $where[]  = 'p.descricao LIKE ?';
        $params[] = '%' . $busca . '%';
        $types   .= 's';
    }
    if ($animalId > 0 && $esquema['col_animal_id']) {
        $where[]  = 'p.animal_id = ?';
        $params[] = $animalId;
        $types   .= 'i';
    }
    if ($tutorId > 0 && $esquema['col_tutor_id']) {
        $where[]  = 'p.tutor_id = ?';
        $params[] = $tutorId;
        $types   .= 'i';
    }


    $sql = 'SELECT ' . implode(', ', $cols) . ' FROM pagamentos p' . $joins;
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY p.data_pagamento DESC, p.id DESC';

    $stmt = mysqli_prepare($conexao, $sql);
    if (!$stmt) {
        return ['registros' => [], 'total_pago' => 0.0, 'qtd_pago' => 0, 'total_anulado' => 0.0, 'qtd_anulado' => 0];
    }
    if (!empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $registros = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    $totalPago = 0.0;
    $qtdPago = 0;
    $totalAnulado = 0.0;
    $qtdAnulado = 0;

    foreach ($registros as $item) {
        if ($item['status'] === 'pago') {
            $totalPago += (float) $item['valor'];
            $qtdPago++;
        } else {
            $totalAnulado += (float) $item['valor'];
            $qtdAnulado++;
        }
    }

    return [
        'registros'     => $registros,
        'total_pago'    => $totalPago,
        'qtd_pago'      => $qtdPago,
        'total_anulado' => $totalAnulado,
        'qtd_anulado'   => $qtdAnulado,
    ];
}

/**
 * Conta aplicações de vacinas pendentes de pagamento (se a tabela existir).
 */
function fin_contar_pendencias_vacinas(mysqli $conexao): int
{
    $info = fin_detectar_vacinas($conexao);
    if ($info === null) {
        return 0;
    }

    if ($info['esquema'] === 'padrao') {
        $sql = "SELECT COUNT(*) AS total FROM vacinas_aplicadas WHERE pago = 0 AND status = 'ativa'";
    } else {
        $sql = 'SELECT COUNT(*) AS total FROM vacinas_aplicacadas WHERE Pago = 0';
    }

    $res = mysqli_query($conexao, $sql);
    if (!$res) {
        return 0;
    }
    $row = mysqli_fetch_assoc($res);
    return (int) ($row['total'] ?? 0);
}

/**
 * Exibe a barra de navegação interna do módulo financeiro e avisos de schema.
 */
function fin_render_topo(mysqli $conexao, string $ativo, string $titulo, string $subtitulo = ''): void
{
    $esquema = fin_esquema($conexao);
    $itens = [
        'index'       => ['href' => 'index.php',               'label' => 'Visão Geral',         'icon' => 'bi-speedometer2'],
        'novo'        => ['href' => 'registrar_pagamento.php', 'label' => 'Novo Pagamento',      'icon' => 'bi-plus-circle'],
        'pendencias'  => ['href' => 'pendencias.php',          'label' => 'Pendências',          'icon' => 'bi-hourglass-split'],
        'historico'   => ['href' => 'historico.php',           'label' => 'Histórico e Recibos', 'icon' => 'bi-receipt'],
        'diario'      => ['href' => 'faturamentoDiario.php',   'label' => 'Faturamento Diário',  'icon' => 'bi-calendar-day'],
                'despesas'    => ['href' => 'despesas.php',            'label' => 'Despesas',            'icon' => 'bi-cash-stack'],

        'relatorios'  => ['href' => 'exportacao.php',          'label' => 'Relatórios / Exportar', 'icon' => 'bi-file-earmark-spreadsheet'],
        'fechamento'  => ['href' => 'fechamento.php',          'label' => 'Fechamento Mensal',   'icon' => 'bi-lock'],
    ];
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 mb-0"><?= h($titulo) ?></h1>
            <?php if ($subtitulo !== ''): ?>
                <p class="text-muted mb-0 small"><?= h($subtitulo) ?></p>
            <?php endif; ?>
        </div>
        <a href="../inicio/index.php" class="btn btn-outline-secondary btn-sm no-print">
            <i class="bi bi-house"></i> Início do sistema
        </a>
    </div>

    <ul class="nav nav-pills mb-4 gap-1 flex-wrap no-print">
        <?php foreach ($itens as $chave => $item): ?>
            <li class="nav-item">
                <a class="nav-link <?= $ativo === $chave ? 'active bg-success' : 'text-dark bg-white border' ?>"
                   href="<?= h($item['href']) ?>">
                    <i class="bi <?= h($item['icon']) ?>"></i> <?= h($item['label']) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!$esquema['pagamentos'] || !$esquema['col_forma'] || !$esquema['fechamentos_mensais']): ?>
        <div class="alert alert-warning no-print">
            <strong>Banco de dados desatualizado:</strong> execute o script
            <code>banco/06_financeiro.sql</code> no phpMyAdmin para liberar todos os campos (forma de pagamento, desconto, vínculo com animal/tutor e fechamento mensal).
        </div>
    <?php endif;
}

/**
 * Carrega Chart.js e helpers compartilhados de formatação em reais (R$).
 */
function fin_render_chart_assets(): void
{
    ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <script>
    (function () {
        const PALETA = ['#0f766e', '#0d6efd', '#f59e0b', '#198754', '#dc3545', '#6f42c1', '#20c997', '#6c757d'];

        function formatarMoeda(valor) {
            return Number(valor || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        }

        window.finRenderLineChart = function (canvasId, labels, valores, titulo) {
            const el = document.getElementById(canvasId);
            if (!el || typeof Chart === 'undefined') return;
            new Chart(el, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: titulo || 'Receita',
                        data: valores,
                        borderColor: '#0f766e',
                        backgroundColor: 'rgba(15, 118, 110, 0.14)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 4,
                        pointHoverRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: ctx => (titulo ? titulo + ': ' : '') + formatarMoeda(ctx.parsed.y)
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: v => formatarMoeda(v) }
                        }
                    }
                }
            });
        };

        window.finRenderBarChart = function (canvasId, labels, valores, titulo) {
            const el = document.getElementById(canvasId);
            if (!el || typeof Chart === 'undefined') return;
            new Chart(el, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: titulo || 'Total',
                        data: valores,
                        backgroundColor: labels.map((_, i) => PALETA[i % PALETA.length]),
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: ctx => formatarMoeda(ctx.parsed.y)
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: { callback: v => formatarMoeda(v) }
                        }
                    }
                }
            });
        };

        window.finRenderDoughnutChart = function (canvasId, labels, valores) {
            const el = document.getElementById(canvasId);
            if (!el || typeof Chart === 'undefined') return;
            new Chart(el, {
                type: 'doughnut',
                data: {
                    labels: labels,
                    datasets: [{
                        data: valores,
                        backgroundColor: labels.map((_, i) => PALETA[i % PALETA.length]),
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: ctx => ctx.label + ': ' + formatarMoeda(ctx.parsed)
                            }
                        }
                    }
                }
            });
        };
    })();
    </script>
    <?php
}
