<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$vacinaInfo = fin_detectar_vacinas($conexao);
$temProntuario = fin_tabela_existe($conexao, 'consulta') && fin_tabela_existe($conexao, 'animal');
$temViewVencer = fin_tabela_existe($conexao, 'vw_vacinas_a_vencer');
$formas = fin_formas_pagamento();
$erro = '';

// 1. Baixa em 1 clique: Vacina ou Consulta do Prontuário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $esquema['pagamentos']) {
    $acao = $_POST['acao'] ?? '';
    $forma = trim((string) ($_POST['forma_pagamento'] ?? 'Pix'));
    if (!in_array($forma, $formas, true)) {
        $forma = 'Pix';
    }
    $hoje = date('Y-m-d');
    $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);

    if ($acao === 'receber' && $vacinaInfo !== null) {
        $aplicacaoId = (int) ($_POST['aplicacao_id'] ?? 0);

        if ($aplicacaoId > 0) {
            mysqli_begin_transaction($conexao);
            try {
                if ($vacinaInfo['esquema'] === 'padrao') {
                    $temDose = fin_coluna_existe($conexao, 'vacinas_aplicadas', 'dose');
                    $colDose = $temDose ? 'va.dose' : '1 AS dose';
                    $colValorLote = fin_coluna_existe($conexao, 'vacinas', 'Valor') ? 'v.Valor AS valor_lote' : '0 AS valor_lote';
                    $stmt = mysqli_prepare(
                        $conexao,
                        "SELECT va.id, va.animal_id, va.vacina_id, va.pago, va.valor, $colDose,
                                a.Nome AS animal_nome, v.TipoVacina AS tipo_vacina, $colValorLote
                           FROM vacinas_aplicadas va
                           LEFT JOIN animais a ON a.{$esquema['animais_chave']} = va.animal_id
                           LEFT JOIN vacinas v ON v.Vacinaid = va.vacina_id
                          WHERE va.id = ? AND va.pago = 0 AND va.status = 'ativa'
                          FOR UPDATE"
                    );
                    mysqli_stmt_bind_param($stmt, 'i', $aplicacaoId);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $ap = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($stmt);

                    if (!$ap) {
                        throw new RuntimeException('Aplicação não encontrada ou já paga.');
                    }

                    $valor = (float) ($ap['valor'] ?? 0);
                    if ($valor <= 0) {
                        $doses = max(1, (int) ($ap['dose'] ?? 1));
                        $valor = round((float) ($ap['valor_lote'] ?? 0) * $doses, 2);
                    }
                    if ($valor <= 0) {
                        $valorDigitado = numero_br($_POST['valor_manual'] ?? '');
                        if ($valorDigitado === null || $valorDigitado <= 0) {
                            throw new RuntimeException('Informe um valor válido para esta aplicação (lote sem preço cadastrado).');
                        }
                        $valor = $valorDigitado;
                    }

                    $animalId = (int) $ap['animal_id'];
                    $descricao = mb_substr(
                        'Vacina ' . ($ap['tipo_vacina'] ?: 'Aplicação') . ' - ' . ($ap['animal_nome'] ?: 'Animal #' . $animalId),
                        0,
                        150
                    );
                } else {
                    $stmt = mysqli_prepare(
                        $conexao,
                        "SELECT va.Aplicacaoid AS id, va.Animalid AS animal_id, va.Pago AS pago,
                                va.Valor AS valor, va.dose, va.TipoVacina AS tipo_vacina, a.Nome AS animal_nome
                           FROM vacinas_aplicacadas va
                           LEFT JOIN animais a ON a.{$esquema['animais_chave']} = va.Animalid
                          WHERE va.Aplicacaoid = ? AND va.Pago = 0
                          FOR UPDATE"
                    );
                    mysqli_stmt_bind_param($stmt, 'i', $aplicacaoId);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $ap = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($stmt);

                    if (!$ap) {
                        throw new RuntimeException('Aplicação não encontrada ou já paga.');
                    }

                    $valor = (float) ($ap['valor'] ?? 0);
                    if ($valor <= 0) {
                        $valorDigitado = numero_br($_POST['valor_manual'] ?? '');
                        if ($valorDigitado === null || $valorDigitado <= 0) {
                            throw new RuntimeException('Informe um valor válido para esta aplicação.');
                        }
                        $valor = $valorDigitado;
                    }

                    $animalId = (int) $ap['animal_id'];
                    $descricao = mb_substr(
                        'Vacina ' . ($ap['tipo_vacina'] ?: 'Aplicação') . ' - ' . ($ap['animal_nome'] ?: 'Animal #' . $animalId),
                        0,
                        150
                    );
                }

                $campos = ['descricao', 'categoria', 'valor', 'data_pagamento', 'status'];
                $placeholders = ['?', "'Vacina'", '?', '?', "'pago'"];
                $types = 'sds';
                $params = [$descricao, $valor, $hoje];

                if ($esquema['col_forma']) {
                    $campos[] = 'forma_pagamento';
                    $placeholders[] = '?';
                    $types .= 's';
                    $params[] = $forma;
                }
                if ($esquema['col_valor_bruto']) {
                    $campos[] = 'valor_bruto';
                    $placeholders[] = '?';
                    $types .= 'd';
                    $params[] = $valor;
                }
                if ($esquema['col_animal_id'] && $animalId > 0) {
                    $campos[] = 'animal_id';
                    $placeholders[] = '?';
                    $types .= 'i';
                    $params[] = $animalId;
                }
                if ($esquema['col_usuario_id'] && $usuarioId > 0) {
                    $campos[] = 'usuario_id';
                    $placeholders[] = '?';
                    $types .= 'i';
                    $params[] = $usuarioId;
                }
                if ($esquema['col_tutor_id'] && $esquema['animais_tutor_id'] && $animalId > 0) {
                    $campos[] = 'tutor_id';
                    $placeholders[] = " (SELECT tutor_id FROM animais WHERE {$esquema['animais_chave']} = ?)";
                    $types .= 'i';
                    $params[] = $animalId;
                }
                if ($esquema['col_origem']) {
                    $campos[] = 'origem';
                    $placeholders[] = "'vacina'";
                }
                if ($esquema['col_referencia_id']) {
                    $campos[] = 'referencia_id';
                    $placeholders[] = '?';
                    $types .= 'i';
                    $params[] = $aplicacaoId;
                }

                $sqlIns = 'INSERT INTO pagamentos (' . implode(', ', $campos) . ') VALUES (' . implode(', ', $placeholders) . ')';
                $stmtIns = mysqli_prepare($conexao, $sqlIns);
                mysqli_stmt_bind_param($stmtIns, $types, ...$params);
                if (!mysqli_stmt_execute($stmtIns)) {
                    throw new RuntimeException('Erro ao lançar pagamento: ' . mysqli_error($conexao));
                }
                $pagamentoId = mysqli_insert_id($conexao);
                mysqli_stmt_close($stmtIns);

                if ($vacinaInfo['esquema'] === 'padrao') {
                    $stmtUpd = mysqli_prepare(
                        $conexao,
                        'UPDATE vacinas_aplicadas SET pago = 1, pagamento_id = ?, valor = ? WHERE id = ?'
                    );
                    mysqli_stmt_bind_param($stmtUpd, 'idi', $pagamentoId, $valor, $aplicacaoId);
                } else {
                    $stmtUpd = mysqli_prepare(
                        $conexao,
                        'UPDATE vacinas_aplicacadas SET Pago = 1, Pagamentoid = ?, Valor = ? WHERE Aplicacaoid = ?'
                    );
                    mysqli_stmt_bind_param($stmtUpd, 'idi', $pagamentoId, $valor, $aplicacaoId);
                }
                if (!mysqli_stmt_execute($stmtUpd)) {
                    throw new RuntimeException('Erro ao atualizar aplicação de vacina: ' . mysqli_error($conexao));
                }
                mysqli_stmt_close($stmtUpd);

                mysqli_commit($conexao);
                $_SESSION['pagamento_vacina_recebido'] = $pagamentoId;
                header('Location: historico.php#pagamento-' . $pagamentoId, true, 303);
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conexao);
                $erro = $e->getMessage();
            }
        }
    } elseif ($acao === 'receber_consulta' && $temProntuario) {
        $consultaId = (int) ($_POST['consulta_id'] ?? 0);
        $valor = numero_br($_POST['valor_consulta'] ?? '');

        if ($consultaId <= 0 || $valor === null || $valor <= 0) {
            $erro = 'Informe um valor válido maior que zero para receber a consulta.';
        } else {
            try {
                // Garante que a consulta existe e ainda não foi paga
                $stmtC = mysqli_prepare(
                    $conexao,
                    "SELECT c.id_consulta, c.procedimento, a.nome AS animal_nome, a.nome_tutor
                       FROM consulta c
                       JOIN animal a ON a.id_animal = c.id_animal
                      WHERE c.id_consulta = ?
                        AND NOT EXISTS (
                            SELECT 1 FROM pagamentos p
                             WHERE p.origem = 'consulta' AND p.referencia_id = c.id_consulta AND p.status = 'pago'
                        )"
                );
                mysqli_stmt_bind_param($stmtC, 'i', $consultaId);
                mysqli_stmt_execute($stmtC);
                $resC = mysqli_stmt_get_result($stmtC);
                $cons = $resC ? mysqli_fetch_assoc($resC) : null;
                mysqli_stmt_close($stmtC);

                if (!$cons) {
                    throw new RuntimeException('Consulta não encontrada ou já recebida no caixa.');
                }

                $proc = trim((string) ($cons['procedimento'] ?? ''));
                $textoBase = 'Consulta #' . $consultaId . ' - ' . ($cons['animal_nome'] ?: 'Animal');
                if ($proc !== '') {
                    $textoBase .= ' (' . $proc . ')';
                }
                $descricao = mb_substr($textoBase, 0, 150);
                $obs = !empty($cons['nome_tutor']) ? 'Tutor: ' . $cons['nome_tutor'] : '';

                $campos = ['descricao', 'categoria', 'valor', 'data_pagamento', 'status'];
                $placeholders = ['?', "'Consulta'", '?', '?', "'pago'"];
                $types = 'sds';
                $params = [$descricao, $valor, $hoje];

                if ($esquema['col_forma']) {
                    $campos[] = 'forma_pagamento';
                    $placeholders[] = '?';
                    $types .= 's';
                    $params[] = $forma;
                }
                if ($esquema['col_valor_bruto']) {
                    $campos[] = 'valor_bruto';
                    $placeholders[] = '?';
                    $types .= 'd';
                    $params[] = $valor;
                }
                if ($esquema['col_usuario_id'] && $usuarioId > 0) {
                    $campos[] = 'usuario_id';
                    $placeholders[] = '?';
                    $types .= 'i';
                    $params[] = $usuarioId;
                }
                if ($esquema['col_origem']) {
                    $campos[] = 'origem';
                    $placeholders[] = "'consulta'";
                }
                if ($esquema['col_referencia_id']) {
                    $campos[] = 'referencia_id';
                    $placeholders[] = '?';
                    $types .= 'i';
                    $params[] = $consultaId;
                }
                if ($esquema['col_observacoes'] && $obs !== '') {
                    $campos[] = 'observacoes';
                    $placeholders[] = '?';
                    $types .= 's';
                    $params[] = $obs;
                }

                $sqlIns = 'INSERT INTO pagamentos (' . implode(', ', $campos) . ') VALUES (' . implode(', ', $placeholders) . ')';
                $stmtIns = mysqli_prepare($conexao, $sqlIns);
                mysqli_stmt_bind_param($stmtIns, $types, ...$params);
                if (!mysqli_stmt_execute($stmtIns)) {
                    throw new RuntimeException('Erro ao lançar consulta: ' . mysqli_error($conexao));
                }
                $pagamentoId = mysqli_insert_id($conexao);
                mysqli_stmt_close($stmtIns);

                header('Location: pendencias.php?recebido=' . $pagamentoId);
                exit;
            } catch (Throwable $e) {
                $erro = $e->getMessage();
            }
        }
    }
}

// 2. Listar vacinas pendentes
$pendentes = [];
$totalPendente = 0.0;

if ($vacinaInfo !== null) {
    if ($vacinaInfo['esquema'] === 'padrao') {
        $temDose = fin_coluna_existe($conexao, 'vacinas_aplicadas', 'dose');
        $colDose = $temDose ? 'va.dose' : '1 AS dose';
        $colValorLote = fin_coluna_existe($conexao, 'vacinas', 'Valor') ? 'v.Valor AS valor_lote' : '0 AS valor_lote';
        $colTutor = ($esquema['tutores'] && $esquema['animais_tutor_id']) ? 't.nome AS tutor_nome' : 'NULL AS tutor_nome';
        $joinTutor = ($esquema['tutores'] && $esquema['animais_tutor_id']) ? 'LEFT JOIN tutores t ON t.id = a.tutor_id' : '';

        $sqlLista = "
            SELECT va.id, va.data_aplicacao, $colDose, va.valor,
                   a.Nome AS animal_nome, a.Especie AS especie,
                   $colTutor,
                   v.TipoVacina AS tipo_vacina, $colValorLote
              FROM vacinas_aplicadas va
              LEFT JOIN animais a ON a.{$esquema['animais_chave']} = va.animal_id
              $joinTutor
              LEFT JOIN vacinas v ON v.Vacinaid = va.vacina_id
             WHERE va.pago = 0 AND va.status = 'ativa'
             ORDER BY va.data_aplicacao DESC, va.id DESC
        ";
    } else {
        $sqlLista = "
            SELECT va.Aplicacaoid AS id, va.DataAplicacao AS data_aplicacao, va.dose, va.Valor AS valor,
                   a.Nome AS animal_nome, a.Especie AS especie, NULL AS tutor_nome,
                   va.TipoVacina AS tipo_vacina, va.Valor AS valor_lote
              FROM vacinas_aplicacadas va
              LEFT JOIN animais a ON a.{$esquema['animais_chave']} = va.Animalid
             WHERE va.Pago = 0
             ORDER BY va.DataAplicacao DESC, va.Aplicacaoid DESC
        ";
    }

    $resLista = mysqli_query($conexao, $sqlLista);
    if ($resLista) {
        while ($row = mysqli_fetch_assoc($resLista)) {
            $val = (float) ($row['valor'] ?? 0);
            if ($val <= 0) {
                $doses = max(1, (int) ($row['dose'] ?? 1));
                $val = round((float) ($row['valor_lote'] ?? 0) * $doses, 2);
            }
            $row['valor_calculado'] = $val;
            $totalPendente += $val;
            $pendentes[] = $row;
        }
    }
}

// 3. Listar consultas do Prontuário ainda não pagas
$consultasPendentes = [];
if ($temProntuario && $esquema['pagamentos']) {
    $temVet = fin_tabela_existe($conexao, 'veterinario');
    $colVet = $temVet ? 'vet.nome AS veterinario_nome' : 'NULL AS veterinario_nome';
    $joinVet = $temVet ? 'LEFT JOIN veterinario vet ON vet.id_veterinario = c.id_veterinario' : '';

    $condPago = ($esquema['col_origem'] && $esquema['col_referencia_id'])
        ? "AND NOT EXISTS (SELECT 1 FROM pagamentos p WHERE p.origem = 'consulta' AND p.referencia_id = c.id_consulta AND p.status = 'pago')"
        : '';

    $sqlCons = "
        SELECT c.id_consulta, c.data_consulta, c.diagnostico, c.procedimento, c.local_atendimento,
               a.nome AS animal_nome, a.especie, a.nome_tutor,
               $colVet
          FROM consulta c
          JOIN animal a ON a.id_animal = c.id_animal
          $joinVet
         WHERE 1=1 $condPago
         ORDER BY c.data_consulta DESC, c.id_consulta DESC
         LIMIT 50
    ";
    $resCons = mysqli_query($conexao, $sqlCons);
    if ($resCons) {
        $consultasPendentes = mysqli_fetch_all($resCons, MYSQLI_ASSOC);
    }
}

// 4. Previsão de receita: reforços de vacinas a vencer nos próximos 30 dias
$reforcos = [];
$totalPrevistoReforcos = 0.0;
if ($temViewVencer) {
    $temValorVac = fin_coluna_existe($conexao, 'vacinas', 'Valor');
    $colValVac = $temValorVac ? 'COALESCE(v.Valor, 0) AS valor_estimado' : '0 AS valor_estimado';
    $joinVac = $temValorVac ? 'LEFT JOIN vacinas v ON v.Vacinaid = vw.vacina_id' : '';

    $sqlRef = "
        SELECT vw.*, $colValVac
          FROM vw_vacinas_a_vencer vw
          $joinVac
         WHERE vw.dias_para_vencer <= 30
         ORDER BY vw.dias_para_vencer ASC
         LIMIT 20
    ";
    try {
        $resRef = mysqli_query($conexao, $sqlRef);
    } catch (mysqli_sql_exception $e) {
        // Uma view de reforços incompatível com o cadastro não bloqueia o caixa.
        if ((int) $e->getCode() !== 1356) {
            throw $e;
        }
        $temViewVencer = false;
        $resRef = false;
    }
    if ($resRef) {
        while ($r = mysqli_fetch_assoc($resRef)) {
            $totalPrevistoReforcos += (float) ($r['valor_estimado'] ?? 0);
            $reforcos[] = $r;
        }
    }
}

$recebidoId = (int) ($_GET['recebido'] ?? 0);

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'pendencias', 'Pendências e Previsão de Receita', 'Receba vacinas, consultas do Prontuário e acompanhe reforços a vencer');
?>

<?php if ($recebidoId > 0): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>Recebimento registrado com sucesso no pagamento <strong>#<?= $recebidoId ?></strong>!</span>
        <a href="recibo.php?id=<?= $recebidoId ?>" class="btn btn-sm btn-success">
            <i class="bi bi-printer"></i> Imprimir Recibo
        </a>
    </div>
<?php endif; ?>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-warning shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Vacinas Pendentes</div>
                <div class="h4 mb-0 text-warning"><?= count($pendentes) ?> (<?= h(moeda_br($totalPendente)) ?>)</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-primary shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Consultas do Prontuário em Aberto</div>
                <div class="h4 mb-0 text-primary"><?= count($consultasPendentes) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-info shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted">Previsão de Reforços (30 dias)</div>
                <div class="h4 mb-0 text-info"><?= count($reforcos) ?> (<?= h(moeda_br($totalPrevistoReforcos)) ?>)</div>
            </div>
        </div>
    </div>
</div>

<!-- SEÇÃO 1: CONSULTAS DO PRONTUÁRIO -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard2-pulse text-primary"></i> Consultas do Prontuário Aguardando Pagamento</span>
        <span class="badge bg-primary"><?= count($consultasPendentes) ?></span>
    </div>
    <div class="table-responsive">
        <?php if (!$temProntuario): ?>
            <div class="p-3 text-muted small">
                Tabelas do Prontuário (<code>consulta</code> / <code>animal</code>) não encontradas neste banco. Importe <code>banco/03_prontuario.sql</code> para integrar.
            </div>
        <?php else: ?>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Data</th>
                        <th>Animal / Tutor</th>
                        <th>Procedimento / Diagnóstico</th>
                        <th>Veterinário</th>
                        <th class="text-end">Receber no Caixa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($consultasPendentes)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Nenhuma consulta pendente de pagamento no momento.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($consultasPendentes as $c): ?>
                            <tr>
                                <td>
                                    <?= h(data_br(substr($c['data_consulta'], 0, 10))) ?>
                                    <div class="small text-muted"><?= h(date('H:i', strtotime($c['data_consulta']))) ?></div>
                                </td>
                                <td>
                                    <strong><?= h($c['animal_nome']) ?></strong>
                                    <span class="small text-muted">(<?= h($c['especie']) ?>)</span>
                                    <div class="small text-muted">Tutor: <?= h($c['nome_tutor']) ?></div>
                                </td>
                                <td>
                                    <?= h($c['procedimento'] ?: 'Consulta clínica') ?>
                                    <?php if (!empty($c['diagnostico'])): ?>
                                        <div class="small text-muted text-truncate" style="max-width: 240px;">
                                            <?= h($c['diagnostico']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($c['veterinario_nome'] ?? '—') ?></td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline-flex gap-2 align-items-center justify-content-end flex-wrap">
                                        <input type="hidden" name="acao" value="receber_consulta">
                                        <input type="hidden" name="consulta_id" value="<?= (int) $c['id_consulta'] ?>">
                                        <input type="text" name="valor_consulta" class="form-control form-control-sm"
                                               style="width: 95px;" placeholder="Valor R$" value="150,00" required>
                                        <select name="forma_pagamento" class="form-select form-select-sm" style="width: 150px;">
                                            <?php foreach ($formas as $fp): ?>
                                                <option value="<?= h($fp) ?>"><?= h($fp) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <i class="bi bi-check2-circle"></i> Receber
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- SEÇÃO 2: VACINAS PENDENTES -->
<div class="card shadow-sm mb-4" id="vacinas-pendentes">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-eyedropper text-success"></i> Vacinas Aplicadas Aguardando Pagamento</span>
        <span class="badge bg-warning text-dark"><?= count($pendentes) ?></span>
    </div>
    <div class="table-responsive">
        <?php if ($vacinaInfo === null): ?>
            <div class="p-3 text-muted small">
                Nenhuma tabela de vacinas aplicadas com controle de pagamento (<code>pago</code>) encontrada. Você pode lançar manualmente em
                <a href="registrar_pagamento.php">Novo Pagamento</a>.
            </div>
        <?php else: ?>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Data</th>
                        <th>Animal / Tutor</th>
                        <th>Vacina</th>
                        <th class="text-center">Dose</th>
                        <th>Valor</th>
                        <th class="text-end">Receber no Caixa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pendentes)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Nenhuma vacina pendente de pagamento no momento.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pendentes as $p): ?>
                            <tr>
                                <td><?= h(data_br($p['data_aplicacao'])) ?></td>
                                <td>
                                    <strong><?= h($p['animal_nome'] ?? 'Animal não identificado') ?></strong>
                                    <?php if (!empty($p['especie'])): ?>
                                        <span class="small text-muted">(<?= h($p['especie']) ?>)</span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['tutor_nome'])): ?>
                                        <div class="small text-muted">Tutor: <?= h($p['tutor_nome']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($p['tipo_vacina'] ?? 'Vacina') ?></td>
                                <td class="text-center"><?= (int) ($p['dose'] ?? 1) ?></td>
                                <td>
                                    <?php if ($p['valor_calculado'] > 0): ?>
                                        <span class="fw-semibold"><?= h(moeda_br($p['valor_calculado'])) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Sem preço</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline-flex gap-2 align-items-center justify-content-end flex-wrap">
                                        <input type="hidden" name="acao" value="receber">
                                        <input type="hidden" name="aplicacao_id" value="<?= (int) $p['id'] ?>">
                                        <?php if ($p['valor_calculado'] <= 0): ?>
                                            <input type="text" name="valor_manual" class="form-control form-control-sm"
                                                   style="width: 95px;" placeholder="Valor R$" required>
                                        <?php endif; ?>
                                        <select name="forma_pagamento" class="form-select form-select-sm" style="width: 155px;">
                                            <?php foreach ($formas as $fp): ?>
                                                <option value="<?= h($fp) ?>"><?= h($fp) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-success btn-sm">
                                            <i class="bi bi-check2-circle"></i> Receber
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- SEÇÃO 3: PREVISÃO DE RECEITA (REFORÇOS A VENCER) -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-graph-up-arrow text-info"></i> Previsão de Receita — Reforços de Vacinas (próximos 30 dias)</span>
        <span class="badge bg-info text-dark"><?= count($reforcos) ?></span>
    </div>
    <div class="table-responsive">
        <?php if (!$temViewVencer): ?>
            <div class="p-3 text-muted small">
                A previsão de reforços está indisponível. Confira se a view <code>vw_vacinas_a_vencer</code> é compatível com o cadastro de animais.
            </div>
        <?php else: ?>
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Próxima Dose</th>
                        <th>Animal / Tutor</th>
                        <th>Vacina</th>
                        <th>Situação</th>
                        <th>Valor Estimado</th>
                        <th class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reforcos)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">
                                Nenhum reforço previsto para os próximos 30 dias.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($reforcos as $r): ?>
                            <?php
                            $descRef = 'Reforço ' . $r['vacina'] . ' - ' . $r['animal'];
                            $urlNovo = 'registrar_pagamento.php?' . http_build_query([
                                'categoria' => 'Vacina',
                                'descricao' => $descRef,
                                'valor'     => (float) $r['valor_estimado'] > 0 ? number_format((float) $r['valor_estimado'], 2, ',', '.') : '',
                                'animal_id' => (int) $r['animal_id'],
                                'tutor_id'  => (int) $r['tutor_id'],
                            ]);
                            ?>
                            <tr>
                                <td><?= h(data_br($r['data_proxima_dose'])) ?></td>
                                <td>
                                    <strong><?= h($r['animal']) ?></strong>
                                    <div class="small text-muted">
                                        Tutor: <?= h($r['tutor']) ?>
                                        <?= !empty($r['tutor_telefone']) ? ' (' . h($r['tutor_telefone']) . ')' : '' ?>
                                    </div>
                                </td>
                                <td><?= h($r['vacina']) ?></td>
                                <td>
                                    <?php if ((int) $r['dias_para_vencer'] < 0): ?>
                                        <span class="badge bg-danger">Vencida há <?= abs((int) $r['dias_para_vencer']) ?>d</span>
                                    <?php elseif ((int) $r['dias_para_vencer'] === 0): ?>
                                        <span class="badge bg-warning text-dark">Vence hoje</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Em <?= (int) $r['dias_para_vencer'] ?> dias</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= (float) $r['valor_estimado'] > 0 ? h(moeda_br($r['valor_estimado'])) : '—' ?></td>
                                <td class="text-end">
                                    <a href="<?= h($urlNovo) ?>" class="btn btn-outline-primary btn-sm">Lançar no Caixa</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
