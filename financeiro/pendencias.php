<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$vacinaInfo = fin_detectar_vacinas($conexao);
$formas = fin_formas_pagamento();
$erro = '';

// Baixa em 1 clique de uma vacina pendente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'receber' && $vacinaInfo !== null && $esquema['pagamentos']) {
    $aplicacaoId = (int) ($_POST['aplicacao_id'] ?? 0);
    $forma = trim((string) ($_POST['forma_pagamento'] ?? 'Pix'));
    if (!in_array($forma, $formas, true)) {
        $forma = 'Pix';
    }

    if ($aplicacaoId > 0) {
        mysqli_begin_transaction($conexao);
        try {
            if ($vacinaInfo['esquema'] === 'padrao') {
                $temDose = fin_coluna_existe($conexao, 'vacinas_aplicadas', 'dose');
                $colDose = $temDose ? 'va.dose' : '1 AS dose';
                $stmt = mysqli_prepare(
                    $conexao,
                    "SELECT va.id, va.animal_id, va.vacina_id, va.pago, va.valor, $colDose,
                            a.Nome AS animal_nome, v.TipoVacina AS tipo_vacina, v.Valor AS valor_lote
                       FROM vacinas_aplicadas va
                       LEFT JOIN animais a ON a.Animalid = va.animal_id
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
                    'SELECT va.Aplicacaoid AS id, va.Animalid AS animal_id, va.Pago AS pago,
                            va.Valor AS valor, va.dose, va.TipoVacina AS tipo_vacina, a.Nome AS animal_nome
                       FROM vacinas_aplicacadas va
                       LEFT JOIN animais a ON a.Animalid = va.Animalid
                      WHERE va.Aplicacaoid = ? AND va.Pago = 0
                      FOR UPDATE'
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

            $hoje = date('Y-m-d');
            $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);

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
            header('Location: pendencias.php?recebido=' . $pagamentoId);
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conexao);
            $erro = $e->getMessage();
        }
    }
}

$pendentes = [];
$totalPendente = 0.0;

if ($vacinaInfo !== null) {
    if ($vacinaInfo['esquema'] === 'padrao') {
        $temDose = fin_coluna_existe($conexao, 'vacinas_aplicadas', 'dose');
        $colDose = $temDose ? 'va.dose' : '1 AS dose';
        $colTutor = ($esquema['tutores'] && $esquema['animais_tutor_id']) ? 't.nome AS tutor_nome' : 'NULL AS tutor_nome';
        $joinTutor = ($esquema['tutores'] && $esquema['animais_tutor_id']) ? 'LEFT JOIN tutores t ON t.id = a.tutor_id' : '';

        $sqlLista = "
            SELECT va.id, va.data_aplicacao, $colDose, va.valor,
                   a.Nome AS animal_nome, a.Especie AS especie,
                   $colTutor,
                   v.TipoVacina AS tipo_vacina, v.Valor AS valor_lote
              FROM vacinas_aplicadas va
              LEFT JOIN animais a ON a.Animalid = va.animal_id
              $joinTutor
              LEFT JOIN vacinas v ON v.Vacinaid = va.vacina_id
             WHERE va.pago = 0 AND va.status = 'ativa'
             ORDER BY va.data_aplicacao DESC, va.id DESC
        ";
    } else {
        $sqlLista = '
            SELECT va.Aplicacaoid AS id, va.DataAplicacao AS data_aplicacao, va.dose, va.Valor AS valor,
                   a.Nome AS animal_nome, a.Especie AS especie, NULL AS tutor_nome,
                   va.TipoVacina AS tipo_vacina, va.Valor AS valor_lote
              FROM vacinas_aplicacadas va
              LEFT JOIN animais a ON a.Animalid = va.Animalid
             WHERE va.Pago = 0
             ORDER BY va.DataAplicacao DESC, va.Aplicacaoid DESC
        ';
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

$recebidoId = (int) ($_GET['recebido'] ?? 0);

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'pendencias', 'Pendências de Vacinas', 'Aplicações registradas pelo módulo de Vacinas aguardando recebimento no caixa');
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

<?php if ($vacinaInfo === null): ?>
    <div class="alert alert-info">
        <p class="mb-2">
            Nenhuma tabela de vacinas aplicadas com controle de pagamento (<code>pago</code>) foi encontrada ainda neste banco.
        </p>
        <p class="mb-0">
            Você ainda pode registrar qualquer recebimento de vacina manualmente na tela de
            <a href="registrar_pagamento.php" class="alert-link">Novo Pagamento</a>.
        </p>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card border-warning shadow-sm">
                <div class="card-body">
                    <div class="small text-muted">Aplicações Pendentes</div>
                    <div class="h4 mb-0 text-warning"><?= count($pendentes) ?></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-primary shadow-sm">
                <div class="card-body">
                    <div class="small text-muted">Total Previsto a Receber</div>
                    <div class="h4 mb-0 text-primary"><?= h(moeda_br($totalPendente)) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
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
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
