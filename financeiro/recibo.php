<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$id = (int) ($_GET['id'] ?? 0);
$pagamento = null;

if ($id > 0 && $esquema['pagamentos']) {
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
        'p.criado_em',
        $esquema['col_observacoes'] ? 'p.observacoes' : 'NULL AS observacoes',
    ];

    $joins = '';
    if ($esquema['col_animal_id'] && $esquema['animais']) {
        $cols[] = 'a.Nome AS animal_nome, a.Especie AS animal_especie';
        $joins .= " LEFT JOIN animais a ON a.{$esquema['animais_chave']} = p.animal_id";
    } else {
        $cols[] = 'NULL AS animal_nome, NULL AS animal_especie';
    }

    if ($esquema['col_tutor_id'] && $esquema['tutores']) {
        $colCpf = fin_coluna_existe($conexao, 'tutores', 'cpf') ? 't.cpf AS tutor_cpf' : 'NULL AS tutor_cpf';
        $cols[] = "t.nome AS tutor_nome, $colCpf";
        $joins .= ' LEFT JOIN tutores t ON t.id = p.tutor_id';
    } else {
        $cols[] = 'NULL AS tutor_nome, NULL AS tutor_cpf';
    }

    if ($esquema['col_usuario_id'] && $esquema['usuarios']) {
        $cols[] = 'u.nome AS usuario_nome';
        $joins .= ' LEFT JOIN usuarios u ON u.id = p.usuario_id';
    } else {
        $cols[] = 'NULL AS usuario_nome';
    }

    $sql = 'SELECT ' . implode(', ', $cols) . ' FROM pagamentos p' . $joins . ' WHERE p.id = ? LIMIT 1';
    $stmt = mysqli_prepare($conexao, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $pagamento = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
    }
}

include __DIR__ . '/../includes/cabecalho.php';
?>
<style>
@media print {
    .no-print, nav.navbar, footer { display: none !important; }
    body { background: #fff !important; }
    .recibo-card { border: 1px solid #333 !important; box-shadow: none !important; }
}
.recibo-card {
    max-width: 720px;
    margin: 0 auto;
    border: 1px solid #d1d5db;
    border-radius: 12px;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-3 no-print" style="max-width: 720px; margin: 0 auto;">
    <a href="historico.php" class="btn btn-outline-secondary btn-sm">&larr; Voltar ao Histórico</a>
    <?php if ($pagamento): ?>
        <button type="button" class="btn btn-success btn-sm" onclick="window.print()">
            <i class="bi bi-printer"></i> Imprimir / Salvar PDF
        </button>
    <?php endif; ?>
</div>

<?php if (!$pagamento): ?>
    <div class="alert alert-warning" style="max-width: 720px; margin: 0 auto;">
        Pagamento não encontrado.
    </div>
<?php else: ?>
    <?php
        $valorBruto = $pagamento['valor_bruto'] !== null ? (float) $pagamento['valor_bruto'] : (float) $pagamento['valor'];
        $desconto   = (float) ($pagamento['desconto'] ?? 0);
        $numeroFmt  = str_pad((string) $pagamento['id'], 6, '0', STR_PAD_LEFT);
    ?>
    <div class="card shadow-sm recibo-card">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3 flex-wrap gap-2">
                <div>
                    <h1 class="h4 mb-1 text-success">
                        <i class="bi bi-heart-pulse-fill"></i> Patas &amp; Cia — Clínica Veterinária
                    </h1>
                    <div class="small text-muted">Comprovante de Pagamento</div>
                </div>
                <div class="text-md-end">
                    <div class="fw-bold fs-5">Recibo Nº <?= h($numeroFmt) ?></div>
                    <?php if ($pagamento['status'] === 'pago'): ?>
                        <span class="badge bg-success">PAGAMENTO CONFIRMADO</span>
                    <?php else: ?>
                        <span class="badge bg-danger">PAGAMENTO ANULADO</span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($pagamento['status'] === 'anulado'): ?>
                <div class="alert alert-danger py-2">
                    <strong>Este recibo foi anulado</strong>
                    <?php if (!empty($pagamento['anulado_em'])): ?>
                        em <?= h(date('d/m/Y H:i', strtotime($pagamento['anulado_em']))) ?>
                    <?php endif; ?>.
                    <?php if (!empty($pagamento['motivo_anulacao'])): ?>
                        <br>Motivo: <?= h($pagamento['motivo_anulacao']) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <div class="small text-muted">Data do Pagamento</div>
                    <div class="fw-semibold"><?= h(data_br($pagamento['data_pagamento'])) ?></div>
                </div>
                <div class="col-sm-6">
                    <div class="small text-muted">Forma de Pagamento</div>
                    <div class="fw-semibold"><?= h($pagamento['forma_pagamento']) ?></div>
                </div>

                <?php if (!empty($pagamento['tutor_nome'])): ?>
                <div class="col-sm-6">
                    <div class="small text-muted">Tutor / Pagador</div>
                    <div class="fw-semibold">
                        <?= h($pagamento['tutor_nome']) ?>
                        <?php if (!empty($pagamento['tutor_cpf'])): ?>
                            <span class="small text-muted">(CPF: <?= h($pagamento['tutor_cpf']) ?>)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($pagamento['animal_nome'])): ?>
                <div class="col-sm-6">
                    <div class="small text-muted">Paciente (Animal)</div>
                    <div class="fw-semibold">
                        <?= h($pagamento['animal_nome']) ?>
                        <?php if (!empty($pagamento['animal_especie'])): ?>
                            <span class="small text-muted">(<?= h($pagamento['animal_especie']) ?>)</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <table class="table table-bordered mb-3">
                <thead class="table-light">
                    <tr>
                        <th>Descrição</th>
                        <th>Categoria</th>
                        <th class="text-end">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= h($pagamento['descricao']) ?></td>
                        <td><?= h($pagamento['categoria']) ?></td>
                        <td class="text-end"><?= h(moeda_br($valorBruto)) ?></td>
                    </tr>
                    <?php if ($desconto > 0): ?>
                    <tr>
                        <td colspan="2" class="text-end text-muted">Desconto</td>
                        <td class="text-end text-danger">- <?= h(moeda_br($desconto)) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr class="table-light">
                        <td colspan="2" class="text-end fw-bold">Total Pago</td>
                        <td class="text-end fw-bold fs-5 text-success"><?= h(moeda_br($pagamento['valor'])) ?></td>
                    </tr>
                </tbody>
            </table>

            <?php if (!empty($pagamento['observacoes'])): ?>
                <div class="small text-muted mb-3">
                    <strong>Observações:</strong> <?= h($pagamento['observacoes']) ?>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-end pt-3 border-top small text-muted flex-wrap gap-2">
                <div>
                    Emitido em <?= date('d/m/Y H:i') ?>
                    <?php if (!empty($pagamento['usuario_nome'])): ?>
                        · Atendente: <?= h($pagamento['usuario_nome']) ?>
                    <?php endif; ?>
                </div>
                <div>Patas &amp; Cia — Documento sem valor fiscal</div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
