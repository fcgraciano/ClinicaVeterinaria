<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_login();
require_once __DIR__ . '/../includes/conexao.php';
require_once __DIR__ . '/../includes/funcoes.php';

$mensagem     = '';
$tipoMensagem = 'success';

$prazosPermitidos = ['todos', 'vencidas', '7', '30', '60', '90'];

$prazoParam = $_GET['prazo'] ?? $_POST['prazo'] ?? 'todos';
$prazo      = is_string($prazoParam) && in_array($prazoParam, $prazosPermitidos, true)
    ? $prazoParam
    : 'todos';

$buscaParam = $_GET['busca'] ?? $_POST['busca'] ?? '';
$busca      = is_string($buscaParam) ? mb_substr(trim($buscaParam), 0, 100) : '';

$incluirZerados = (($_GET['incluir_zerados'] ?? $_POST['incluir_zerados'] ?? '0') === '1');

// Ações POST processadas antes de enviar qualquer HTML.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'gerar') {
        $diasNotif = ctype_digit($prazo) ? (int) $prazo : 30;

        $antesRes = $conexao->query('SELECT COUNT(*) AS total FROM notificacoes');
        $antes    = $antesRes ? (int) $antesRes->fetch_assoc()['total'] : 0;

        if ($conexao->query('CALL sp_gerar_notificacoes_vacinas(' . $diasNotif . ')')) {
            while ($conexao->more_results() && $conexao->next_result()) {
                // descarta resultados extras da procedure
            }

            $depoisRes = $conexao->query('SELECT COUNT(*) AS total FROM notificacoes');
            $depois    = $depoisRes ? (int) $depoisRes->fetch_assoc()['total'] : $antes;
            $criadas   = max(0, $depois - $antes);

            if ($criadas > 0) {
                $mensagem = $criadas . ' nova(s) notificação(ões) gerada(s) para os próximos ' . $diasNotif . ' dias.';
            } else {
                $tipoMensagem = 'info';
                $mensagem     = 'Nenhuma nova notificação foi gerada (é necessário haver aplicação com data de retorno dentro de '
                    . $diasNotif . ' dias e animal vinculado a um tutor com e-mail válido).';
            }
        } else {
            $tipoMensagem = 'danger';
            $mensagem     = 'Erro ao gerar notificações: ' . $conexao->error;
        }
    } elseif ($acao === 'zerar_lote') {
        $vacinaId = (int) ($_POST['vacina_id'] ?? 0);

        if ($vacinaId > 0) {
            $stmt = $conexao->prepare(
                'UPDATE vacinas
                    SET QuantidadeLote = 0
                  WHERE Vacinaid = ?
                    AND DataValidade < CURDATE()
                    AND QuantidadeLote > 0'
            );
            $stmt->bind_param('i', $vacinaId);

            if ($stmt->execute()) {
                if ($stmt->affected_rows === 1) {
                    $mensagem = 'Estoque do lote vencido baixado para zero.';
                } else {
                    $tipoMensagem = 'warning';
                    $mensagem     = 'O lote não pôde ser baixado (já está zerado ou ainda não venceu).';
                }
            } else {
                $tipoMensagem = 'danger';
                $mensagem     = 'Erro ao baixar lote vencido: ' . $conexao->error;
            }
            $stmt->close();
        }
    }
}

// ------------------------------------------------------------
// 1) Resumos do topo (sempre refletem o estado real do BD)
// ------------------------------------------------------------
$resumoLotes = $conexao->query("
    SELECT
        COALESCE(SUM(QuantidadeLote > 0 AND DataValidade < CURDATE()), 0)                                     AS lotes_vencidos,
        COALESCE(SUM(CASE WHEN QuantidadeLote > 0 AND DataValidade < CURDATE() THEN QuantidadeLote ELSE 0 END), 0) AS doses_vencidas,
        COALESCE(SUM(QuantidadeLote > 0 AND DataValidade BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)), 0) AS lotes_30d,
        COALESCE(SUM(QuantidadeLote > 0 AND DataValidade >= CURDATE()), 0)                                    AS lotes_validos
    FROM vacinas
");

$resumoRetornos = $conexao->query("
    SELECT
        COALESCE(SUM(dias_para_vencer < 0), 0)               AS vencidas,
        COALESCE(SUM(dias_para_vencer BETWEEN 0 AND 30), 0)  AS ate30
    FROM vw_vacinas_a_vencer
    WHERE dias_para_vencer <= 30
");

$resumoNotif = $conexao->query("
    SELECT
        COALESCE(SUM(status = 'pendente'), 0) AS pendentes,
        COALESCE(SUM(status = 'enviada'), 0)  AS enviadas
    FROM notificacoes
");

// ------------------------------------------------------------
// 2) Consulta filtrada de lotes em estoque (tabela vacinas)
// ------------------------------------------------------------
$condicoesLotes  = [];
$parametrosLotes = [];
$tiposLotes      = '';

if (!$incluirZerados) {
    $condicoesLotes[] = 'QuantidadeLote > 0';
}

if ($prazo === 'vencidas') {
    $condicoesLotes[] = 'DataValidade < CURDATE()';
} elseif (ctype_digit($prazo)) {
    $condicoesLotes[]  = 'DATEDIFF(DataValidade, CURDATE()) <= ?';
    $parametrosLotes[] = (int) $prazo;
    $tiposLotes       .= 'i';
}

if ($busca !== '') {
    $termoLike         = '%' . addcslashes($busca, '%_\\') . '%';
    $condicoesLotes[]  = 'TipoVacina LIKE ?';
    $parametrosLotes[] = $termoLike;
    $tiposLotes       .= 's';
}

$sqlLotes = "
    SELECT
        Vacinaid,
        TipoVacina,
        DataValidade,
        QuantidadeLote,
        Valor,
        DATEDIFF(DataValidade, CURDATE()) AS dias_para_vencer,
        CASE
            WHEN DataValidade < CURDATE()               THEN 'vencida'
            WHEN DATEDIFF(DataValidade, CURDATE()) <= 7  THEN 'vence_em_breve'
            WHEN DATEDIFF(DataValidade, CURDATE()) <= 30 THEN 'a_vencer'
            ELSE 'em_dia'
        END AS situacao
    FROM vacinas
";

if (count($condicoesLotes) > 0) {
    $sqlLotes .= ' WHERE ' . implode(' AND ', $condicoesLotes);
}
$sqlLotes .= ' ORDER BY DataValidade ASC, TipoVacina ASC';

$lotes    = [];
$erroSqlL = '';
$stmtLotes = $conexao->prepare($sqlLotes);
if ($stmtLotes) {
    if ($tiposLotes !== '') {
        $stmtLotes->bind_param($tiposLotes, ...$parametrosLotes);
    }
    if ($stmtLotes->execute()) {
        $resL = $stmtLotes->get_result();
        $lotes = $resL ? $resL->fetch_all(MYSQLI_ASSOC) : [];
    } else {
        $erroSqlL = $stmtLotes->error;
    }
    $stmtLotes->close();
} else {
    $erroSqlL = $conexao->error;
}

// ------------------------------------------------------------
// 3) Consulta filtrada de próximas doses (vw_vacinas_a_vencer)
// ------------------------------------------------------------
$condicoesRetornos  = [];
$parametrosRetornos = [];
$tiposRetornos      = '';

if ($prazo === 'vencidas') {
    $condicoesRetornos[] = 'dias_para_vencer < 0';
} elseif (ctype_digit($prazo)) {
    $condicoesRetornos[]  = 'dias_para_vencer <= ?';
    $parametrosRetornos[] = (int) $prazo;
    $tiposRetornos       .= 'i';
}

if ($busca !== '') {
    $termoLike            = '%' . addcslashes($busca, '%_\\') . '%';
    $condicoesRetornos[]  = '(animal LIKE ? OR vacina LIKE ? OR COALESCE(tutor, \'\') LIKE ?)';
    $parametrosRetornos[] = $termoLike;
    $parametrosRetornos[] = $termoLike;
    $parametrosRetornos[] = $termoLike;
    $tiposRetornos       .= 'sss';
}

$sqlRetornos = 'SELECT * FROM vw_vacinas_a_vencer';
if (count($condicoesRetornos) > 0) {
    $sqlRetornos .= ' WHERE ' . implode(' AND ', $condicoesRetornos);
}
$sqlRetornos .= ' ORDER BY dias_para_vencer ASC, animal ASC';

$retornos    = [];
$erroSqlR    = '';
$stmtRetornos = $conexao->prepare($sqlRetornos);
if ($stmtRetornos) {
    if ($tiposRetornos !== '') {
        $stmtRetornos->bind_param($tiposRetornos, ...$parametrosRetornos);
    }
    if ($stmtRetornos->execute()) {
        $resR = $stmtRetornos->get_result();
        $retornos = $resR ? $resR->fetch_all(MYSQLI_ASSOC) : [];
    } else {
        $erroSqlR = $stmtRetornos->error;
    }
    $stmtRetornos->close();
} else {
    $erroSqlR = $conexao->error;
}

// ------------------------------------------------------------
// 4) Faturamento agrupado por categoria de vacina
// ------------------------------------------------------------
$faturamentoCategoria = $conexao->query("
    SELECT
        v.TipoVacina AS categoria,
        COUNT(*) AS aplicacoes,
        COALESCE(SUM(va.dose), 0) AS doses,
        COALESCE(SUM(CASE WHEN va.valor > 0 THEN va.valor ELSE ROUND(v.Valor * va.dose, 2) END), 0) AS total,
        COALESCE(SUM(CASE WHEN va.pago = 1 THEN (CASE WHEN va.valor > 0 THEN va.valor ELSE ROUND(v.Valor * va.dose, 2) END) ELSE 0 END), 0) AS recebido
    FROM vacinas_aplicadas va
    JOIN vacinas v ON v.Vacinaid = va.vacina_id
    WHERE va.status = 'ativa'
    GROUP BY v.TipoVacina
    ORDER BY total DESC, categoria ASC
");

$erroBanco = (!$resumoLotes || !$resumoRetornos || !$resumoNotif || !$faturamentoCategoria || $erroSqlL !== '' || $erroSqlR !== '')
    ? ($erroSqlL ?: $erroSqlR ?: $conexao->error)
    : '';

$dadosLotes = $resumoLotes
    ? $resumoLotes->fetch_assoc()
    : ['lotes_vencidos' => 0, 'doses_vencidas' => 0, 'lotes_30d' => 0, 'lotes_validos' => 0];

$dadosRetornos = $resumoRetornos
    ? $resumoRetornos->fetch_assoc()
    : ['vencidas' => 0, 'ate30' => 0];

$dadosNotif = $resumoNotif
    ? $resumoNotif->fetch_assoc()
    : ['pendentes' => 0, 'enviadas' => 0];

$totalRetornos30 = (int) $dadosRetornos['vencidas'] + (int) $dadosRetornos['ate30'];
$totalPendentes = (int) $dadosNotif['pendentes'];

function texto_prazo_dias(int $dias): string
{
    if ($dias < 0) {
        return 'Venceu há ' . abs($dias) . ' dia(s)';
    }
    if ($dias === 0) {
        return 'Vence hoje';
    }
    return 'Faltam ' . $dias . ' dia(s)';
}

$coresSituacao = [
    'vencida'        => 'danger',
    'vence_em_breve' => 'warning',
    'a_vencer'       => 'info',
    'em_dia'         => 'success',
];
$rotulosSituacao = [
    'vencida'        => 'Vencida',
    'vence_em_breve' => 'Vence em breve',
    'a_vencer'       => 'A vencer',
    'em_dia'         => 'Em dia',
];

include __DIR__ . '/../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Vacinas a vencer</h1>
        <p class="text-secondary mb-0">
            Monitoramento de validade dos lotes em estoque e próximas doses dos animais.
        </p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Voltar
    </a>
</div>

<?php if ($mensagem !== ''): ?>
    <div class="alert alert-<?= h($tipoMensagem) ?>"><?= h($mensagem) ?></div>
<?php endif; ?>

<?php if ($erroBanco !== ''): ?>
    <div class="alert alert-danger">
        <strong>Banco de dados não configurado.</strong>
        Rode o arquivo <code>banco/04_vacinas.sql</code> no phpMyAdmin.
        <br><small><?= h($erroBanco) ?></small>
    </div>
<?php else: ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card h-100 border-danger">
            <div class="card-body">
                <div class="text-secondary small">Lotes vencidos</div>
                <div class="fs-3 fw-bold text-danger"><?= (int) $dadosLotes['lotes_vencidos'] ?></div>
                <div class="small text-secondary"><?= (int) $dadosLotes['doses_vencidas'] ?> dose(s) em estoque</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100 border-warning">
            <div class="card-body">
                <div class="text-secondary small">Lotes vencem em até 30 dias</div>
                <div class="fs-3 fw-bold text-warning"><?= (int) $dadosLotes['lotes_30d'] ?></div>
                <div class="small text-secondary"><?= (int) $dadosLotes['lotes_validos'] ?> lote(s) válido(s) no total</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100 border-info">
            <div class="card-body">
                <div class="text-secondary small">Retornos (até 30 dias)</div>
                <div class="fs-3 fw-bold text-info"><?= $totalRetornos30 ?></div>
                <div class="small text-secondary">
                    <?= (int) $dadosRetornos['vencidas'] ?> vencida(s) · <?= (int) $dadosRetornos['ate30'] ?> a vencer
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-secondary small">Notificações pendentes</div>
                <div class="fs-3 fw-bold"><?= $totalPendentes ?></div>
                <div class="small text-secondary"><?= (int) $dadosNotif['enviadas'] ?> enviada(s)</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" action="vencer.php" class="row g-3 align-items-end">
            <div class="col-12 col-sm-4 col-lg-3">
                <label for="prazo" class="form-label">Prazo de vencimento</label>
                <select class="form-select" id="prazo" name="prazo">
                    <option value="todos" <?= $prazo === 'todos' ? 'selected' : '' ?>>Todos os prazos</option>
                    <option value="vencidas" <?= $prazo === 'vencidas' ? 'selected' : '' ?>>Somente vencidas</option>
                    <option value="7" <?= $prazo === '7' ? 'selected' : '' ?>>Vencidas ou em até 7 dias</option>
                    <option value="30" <?= $prazo === '30' ? 'selected' : '' ?>>Vencidas ou em até 30 dias</option>
                    <option value="60" <?= $prazo === '60' ? 'selected' : '' ?>>Vencidas ou em até 60 dias</option>
                    <option value="90" <?= $prazo === '90' ? 'selected' : '' ?>>Vencidas ou em até 90 dias</option>
                </select>
            </div>

            <div class="col-12 col-sm-5 col-lg-4">
                <label for="busca" class="form-label">Buscar vacina, animal ou tutor</label>
                <input type="search" class="form-control" id="busca" name="busca"
                       placeholder="Ex.: V8, Antirrábica, Rex..."
                       value="<?= h($busca) ?>">
            </div>

            <div class="col-12 col-sm-3 col-lg-3">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="incluir_zerados"
                           name="incluir_zerados" value="1" <?= $incluirZerados ? 'checked' : '' ?>>
                    <label class="form-check-label" for="incluir_zerados">
                        Incluir lotes zerados
                    </label>
                </div>
            </div>

            <div class="col-12 col-lg-2 d-flex gap-2">
                <button type="submit" class="btn btn-sistema flex-grow-1">
                    <i class="bi bi-funnel"></i> Filtrar
                </button>
                <a href="vencer.php" class="btn btn-outline-secondary" title="Limpar filtros">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- 1) Validade dos lotes em estoque -->
<div class="card mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-box-seam me-1"></i> Validade dos lotes em estoque
            <span class="badge text-bg-secondary ms-1"><?= count($lotes) ?></span>
        </span>
        <a href="lote/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-upc-scan me-1"></i> Gerenciar lotes
        </a>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Vacina</th>
                        <th>Validade</th>
                        <th>Prazo</th>
                        <th class="text-end">Estoque</th>
                        <th class="text-end">Valor unit.</th>
                        <th>Situação</th>
                        <th class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($lotes) === 0): ?>
                    <tr>
                        <td colspan="7" class="text-center text-secondary py-4">
                            Nenhum lote encontrado para os filtros informados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lotes as $lote): ?>
                        <?php
                        $dias    = (int) $lote['dias_para_vencer'];
                        $qtd     = (int) $lote['QuantidadeLote'];
                        $cor     = $coresSituacao[$lote['situacao']] ?? 'secondary';
                        $rotulo  = $rotulosSituacao[$lote['situacao']] ?? $lote['situacao'];
                        ?>
                        <tr class="<?= $lote['situacao'] === 'vencida' && $qtd > 0 ? 'table-danger' : '' ?>">
                            <td><strong><?= h($lote['TipoVacina']) ?></strong></td>
                            <td><?= data_br($lote['DataValidade']) ?></td>
                            <td><?= h(texto_prazo_dias($dias)) ?></td>
                            <td class="text-end"><?= $qtd ?> dose(s)</td>
                            <td class="text-end"><?= moeda_br($lote['Valor']) ?></td>
                            <td><span class="badge text-bg-<?= $cor ?>"><?= h($rotulo) ?></span></td>
                            <td class="text-end">
                                <?php if ($qtd <= 0): ?>
                                    <span class="badge text-bg-secondary">Sem estoque</span>
                                <?php elseif ($dias < 0): ?>
                                    <form method="post" action="vencer.php" class="d-inline"
                                          onsubmit="return confirm('Zerar o estoque deste lote vencido?');">
                                        <input type="hidden" name="acao" value="zerar_lote">
                                        <input type="hidden" name="vacina_id" value="<?= (int) $lote['Vacinaid'] ?>">
                                        <input type="hidden" name="prazo" value="<?= h($prazo) ?>">
                                        <input type="hidden" name="busca" value="<?= h($busca) ?>">
                                        <input type="hidden" name="incluir_zerados" value="<?= $incluirZerados ? '1' : '0' ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-trash"></i> Baixar vencido
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <a href="aplicacao.php" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-syringe"></i> Aplicar
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 2) Próximas doses dos animais (retornos) -->
<div class="card mb-4">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-calendar-event me-1"></i> Próximas doses dos animais (retornos)
            <span class="badge text-bg-secondary ms-1"><?= count($retornos) ?></span>
        </span>
        <div class="d-flex flex-wrap gap-2">
            <form method="post" action="vencer.php" class="d-inline">
                <input type="hidden" name="acao" value="gerar">
                <input type="hidden" name="prazo" value="<?= h($prazo) ?>">
                <input type="hidden" name="busca" value="<?= h($busca) ?>">
                <input type="hidden" name="incluir_zerados" value="<?= $incluirZerados ? '1' : '0' ?>">
                <button type="submit" class="btn btn-success btn-sm">
                    <i class="bi bi-bell"></i> Gerar notificações agora
                </button>
            </form>

            <a href="notificar.php" class="btn btn-primary btn-sm">
                <i class="bi bi-envelope"></i> Processar envios
                <?php if ($totalPendentes > 0): ?>
                    <span class="badge text-bg-light ms-1"><?= $totalPendentes ?></span>
                <?php endif; ?>
            </a>
        </div>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Animal</th>
                        <th>Vacina</th>
                        <th>Aplicada em</th>
                        <th>Próxima dose</th>
                        <th>Prazo</th>
                        <th>Tutor / Contato</th>
                        <th>Situação</th>
                        <th class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($retornos) === 0): ?>
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-4">
                            Nenhuma próxima dose agendada para os filtros informados.
                            <div class="mt-2">
                                <a href="aplicacao.php" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-syringe me-1"></i> Registrar aplicação
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($retornos as $v): ?>
                        <?php
                        $dias   = (int) $v['dias_para_vencer'];
                        $cor    = $coresSituacao[$v['situacao']] ?? 'secondary';
                        $rotulo = $rotulosSituacao[$v['situacao']] ?? $v['situacao'];
                        ?>
                        <tr>
                            <td>
                                <strong><?= h($v['animal']) ?></strong>
                                <br><small class="text-secondary"><?= h($v['especie']) ?></small>
                            </td>
                            <td><?= h($v['vacina']) ?></td>
                            <td><?= data_br($v['data_aplicacao']) ?></td>
                            <td><?= data_br($v['data_proxima_dose']) ?></td>
                            <td><?= h(texto_prazo_dias($dias)) ?></td>
                            <td>
                                <?php if (empty($v['tutor'])): ?>
                                    <span class="badge text-bg-secondary">Sem tutor</span>
                                    <br>
                                    <a href="../cadastro/animais/index.php?voltar=vacinas" class="small">
                                        Vincular tutor
                                    </a>
                                <?php else: ?>
                                    <?= h($v['tutor']) ?>
                                    <?php if (!empty($v['tutor_email'])): ?>
                                        <br><a href="mailto:<?= h($v['tutor_email']) ?>" class="small"><?= h($v['tutor_email']) ?></a>
                                    <?php endif; ?>
                                    <?php if (!empty($v['tutor_telefone'])): ?>
                                        <br><small class="text-secondary"><?= h($v['tutor_telefone']) ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge text-bg-<?= $cor ?>"><?= h($rotulo) ?></span></td>
                            <td class="text-end">
                                <a href="aplicacao.php?animal=<?= (int) $v['animal_id'] ?>#formAplicacao"
                                   class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-syringe"></i> Aplicar reforço
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- 3) Faturamento por categoria de vacina -->
<div class="card">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-bar-chart me-1"></i> Faturamento por categoria de vacina
        </span>
        <a href="../relatorios/relatorio_faturamento_vacinas/index.php" class="btn btn-outline-secondary btn-sm">
            Relatório completo
        </a>
    </div>

    <div class="card-body">
        <?php if ($faturamentoCategoria->num_rows === 0): ?>
            <p class="text-secondary mb-0">Nenhuma aplicação de vacina registrada.</p>
        <?php else: ?>
            <?php
            $totalAplicacoes = 0;
            $totalDoses = 0;
            $totalRecebido = 0.0;
            $totalFaturado = 0.0;
            ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Categoria</th>
                            <th class="text-end">Aplicações</th>
                            <th class="text-end">Doses</th>
                            <th class="text-end">Recebido</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while ($categoria = $faturamentoCategoria->fetch_assoc()): ?>
                        <?php
                        $totalAplicacoes += (int) $categoria['aplicacoes'];
                        $totalDoses += (int) $categoria['doses'];
                        $totalRecebido += (float) $categoria['recebido'];
                        $totalFaturado += (float) $categoria['total'];
                        ?>
                        <tr>
                            <td><?= h($categoria['categoria']) ?></td>
                            <td class="text-end"><?= (int) $categoria['aplicacoes'] ?></td>
                            <td class="text-end"><?= (int) $categoria['doses'] ?></td>
                            <td class="text-end text-success"><?= moeda_br($categoria['recebido']) ?></td>
                            <td class="text-end"><?= moeda_br($categoria['total']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total</th>
                            <th class="text-end"><?= $totalAplicacoes ?></th>
                            <th class="text-end"><?= $totalDoses ?></th>
                            <th class="text-end text-success"><?= moeda_br($totalRecebido) ?></th>
                            <th class="text-end"><?= moeda_br($totalFaturado) ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php endif; ?>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
