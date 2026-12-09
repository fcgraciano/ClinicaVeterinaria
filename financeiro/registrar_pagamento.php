<?php
require_once __DIR__ . '/_helpers.php';

$esquema = fin_esquema($conexao);
$categorias = fin_categorias($conexao);
$formas = fin_formas_pagamento();

$tutores = [];
if ($esquema['tutores']) {
    $filtroAtivo = fin_coluna_existe($conexao, 'tutores', 'ativo') ? 'WHERE ativo = 1' : '';
    $resTut = mysqli_query($conexao, "SELECT id, nome FROM tutores $filtroAtivo ORDER BY nome ASC");
    if ($resTut) {
        $tutores = mysqli_fetch_all($resTut, MYSQLI_ASSOC);
    }
}

$animais = [];
if ($esquema['animais']) {
    $colTutor = $esquema['animais_tutor_id'] ? 'tutor_id' : 'NULL AS tutor_id';
    $filtroAtivo = fin_coluna_existe($conexao, 'animais', 'ativo') ? 'WHERE ativo = 1' : '';
    $resAni = mysqli_query($conexao, "SELECT {$esquema['animais_chave']} AS id, nome AS nome, especie AS especie, $colTutor FROM animais $filtroAtivo ORDER BY nome ASC");
    if ($resAni) {
        $animais = mysqli_fetch_all($resAni, MYSQLI_ASSOC);
    }
}

// Produtos vindos do módulo de Estoque
$produtosEstoque = [];
if (fin_tabela_existe($conexao, 'produtos')) {
    $temCatEst = fin_tabela_existe($conexao, 'categorias');
    $colCatEst = $temCatEst ? 'c.nome AS categoria_estoque' : 'NULL AS categoria_estoque';
    $joinCatEst = $temCatEst ? 'LEFT JOIN categorias c ON c.id = p.categoria_id' : '';
    $resProd = mysqli_query(
        $conexao,
        "SELECT p.id, p.nome, p.codigo_barras, $colCatEst
           FROM produtos p
           $joinCatEst
          ORDER BY p.nome ASC"
    );
    if ($resProd) {
        $produtosEstoque = mysqli_fetch_all($resProd, MYSQLI_ASSOC);
    }
}

$erro = '';
$ehPost = ($_SERVER['REQUEST_METHOD'] === 'POST');
$fonte = $ehPost ? $_POST : $_GET;

$descricao    = trim((string) ($fonte['descricao'] ?? ''));
$categoria    = trim((string) ($fonte['categoria'] ?? 'Consulta'));
$forma        = trim((string) ($fonte['forma_pagamento'] ?? 'Pix'));
$valorRaw     = trim((string) ($fonte['valor_bruto'] ?? ($fonte['valor'] ?? '')));
$descRaw      = trim((string) ($fonte['desconto'] ?? '0,00'));
$dataPag      = trim((string) ($fonte['data_pagamento'] ?? date('Y-m-d')));
$animalId     = (int) ($fonte['animal_id'] ?? 0);
$tutorId      = (int) ($fonte['tutor_id'] ?? 0);
$obs          = trim((string) ($fonte['observacoes'] ?? ''));
$origem       = trim((string) ($fonte['origem'] ?? 'manual'));
$referenciaId = (int) ($fonte['referencia_id'] ?? 0);
$produtoId    = (int) ($fonte['produto_id'] ?? 0);

if ($origem === '') {
    $origem = 'manual';
}

if ($ehPost && $esquema['pagamentos']) {
    $valorBruto = numero_br($valorRaw);
    $desconto   = $descRaw === '' ? 0.0 : numero_br($descRaw);

    if ($descricao === '') {
        $erro = 'Informe a descrição do pagamento.';
    } elseif (mb_strlen($descricao) > 150) {
        $erro = 'A descrição deve ter no máximo 150 caracteres.';
    } elseif ($categoria === '') {
        $erro = 'Selecione a categoria.';
    } elseif (!in_array($forma, $formas, true)) {
        $erro = 'Selecione uma forma de pagamento válida.';
    } elseif ($valorBruto === null || $valorBruto <= 0) {
        $erro = 'Informe um valor válido maior que zero.';
    } elseif ($desconto === null || $desconto < 0) {
        $erro = 'O desconto não pode ser negativo.';
    } elseif ($desconto >= $valorBruto) {
        $erro = 'O desconto deve ser menor que o valor bruto.';
    } elseif (!data_valida($dataPag)) {
        $erro = 'Informe uma data de pagamento válida.';
    } else {
        $valorLiquido = round($valorBruto - $desconto, 2);
        $usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);

        if ($produtoId > 0 && $origem === 'manual') {
            $origem = 'produto';
            $referenciaId = $produtoId;
        }

        $campos = ['descricao', 'categoria', 'valor', 'data_pagamento', 'status'];
        $placeholders = ['?', '?', '?', '?', "'pago'"];
        $types = 'ssds';
        $params = [$descricao, $categoria, $valorLiquido, $dataPag];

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
            $params[] = $valorBruto;
        }
        if ($esquema['col_desconto']) {
            $campos[] = 'desconto';
            $placeholders[] = '?';
            $types .= 'd';
            $params[] = $desconto;
        }
        if ($esquema['col_animal_id'] && $animalId > 0) {
            $campos[] = 'animal_id';
            $placeholders[] = '?';
            $types .= 'i';
            $params[] = $animalId;
        }
        if ($esquema['col_tutor_id'] && $tutorId > 0) {
            $campos[] = 'tutor_id';
            $placeholders[] = '?';
            $types .= 'i';
            $params[] = $tutorId;
        }
        if ($esquema['col_usuario_id'] && $usuarioId > 0) {
            $campos[] = 'usuario_id';
            $placeholders[] = '?';
            $types .= 'i';
            $params[] = $usuarioId;
        }
        if ($esquema['col_origem']) {
            $campos[] = 'origem';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = mb_substr($origem, 0, 40);
        }
        if ($esquema['col_referencia_id'] && $referenciaId > 0) {
            $campos[] = 'referencia_id';
            $placeholders[] = '?';
            $types .= 'i';
            $params[] = $referenciaId;
        }
        if ($esquema['col_observacoes'] && $obs !== '') {
            $campos[] = 'observacoes';
            $placeholders[] = '?';
            $types .= 's';
            $params[] = mb_substr($obs, 0, 255);
        }

        $sql = 'INSERT INTO pagamentos (' . implode(', ', $campos) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $stmt = mysqli_prepare($conexao, $sql);
        mysqli_stmt_bind_param($stmt, $types, ...$params);

        if (mysqli_stmt_execute($stmt)) {
            $novoId = mysqli_insert_id($conexao);
            mysqli_stmt_close($stmt);
            header('Location: registrar_pagamento.php?ok=' . $novoId);
            exit;
        }

        $erro = 'Erro ao registrar pagamento: ' . mysqli_error($conexao);
        mysqli_stmt_close($stmt);
    }
}

$okId = (int) ($_GET['ok'] ?? 0);

include __DIR__ . '/../includes/cabecalho.php';
fin_render_topo($conexao, 'novo', 'Registrar Novo Pagamento', 'Lançamento no caixa da clínica com vínculo ao Estoque, Tutores e Animais');
?>

<?php if ($okId > 0): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>Pagamento <strong>#<?= $okId ?></strong> registrado com sucesso!</span>
        <div class="d-flex gap-2">
            <a href="recibo.php?id=<?= $okId ?>" class="btn btn-sm btn-success">
                <i class="bi bi-printer"></i> Imprimir Recibo
            </a>
            <a href="historico.php" class="btn btn-sm btn-outline-success">Ver Histórico</a>
        </div>
    </div>
<?php endif; ?>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<form method="POST" class="card shadow-sm">
    <input type="hidden" name="origem" id="origem" value="<?= h($origem) ?>">
    <input type="hidden" name="referencia_id" id="referencia_id" value="<?= (int) $referenciaId ?>">

    <div class="card-body">
        <div class="row g-3">
            <?php if (!empty($produtosEstoque)): ?>
            <div class="col-12">
                <label class="form-label" for="produto_id">
                    <i class="bi bi-box-seam text-primary"></i> Produto do Estoque (opcional — preenche descrição e categoria)
                </label>
                <select id="produto_id" name="produto_id" class="form-select">
                    <option value="0">— Lançamento avulso / Serviço clínico —</option>
                    <?php foreach ($produtosEstoque as $prod): ?>
                        <option value="<?= (int) $prod['id'] ?>"
                                data-nome="<?= h($prod['nome']) ?>"
                                data-codigo="<?= h($prod['codigo_barras']) ?>"
                                <?= $produtoId === (int) $prod['id'] ? 'selected' : '' ?>>
                            <?= h($prod['nome']) ?>
                            <?= !empty($prod['codigo_barras']) ? ' · Cód: ' . h($prod['codigo_barras']) : '' ?>
                            <?= !empty($prod['categoria_estoque']) ? ' (' . h($prod['categoria_estoque']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="col-md-8">
                <label class="form-label" for="descricao">Descrição do serviço / item <span class="text-danger">*</span></label>
                <input type="text" id="descricao" name="descricao" class="form-control" maxlength="150"
                       placeholder="Ex: Consulta clínica - Thor" value="<?= h($descricao) ?>" required>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="data_pagamento">Data do pagamento <span class="text-danger">*</span></label>
                <input type="date" id="data_pagamento" name="data_pagamento" class="form-control"
                       value="<?= h($dataPag) ?>" required>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="categoria">Categoria <span class="text-danger">*</span></label>
                <select id="categoria" name="categoria" class="form-select" required>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= h($cat) ?>" <?= $categoria === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label" for="forma_pagamento">Forma de pagamento <span class="text-danger">*</span></label>
                <select id="forma_pagamento" name="forma_pagamento" class="form-select" required>
                    <?php foreach ($formas as $fp): ?>
                        <option value="<?= h($fp) ?>" <?= $forma === $fp ? 'selected' : '' ?>><?= h($fp) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="valor_bruto">Valor (R$) <span class="text-danger">*</span></label>
                <input type="text" id="valor_bruto" name="valor_bruto" class="form-control"
                       placeholder="0,00" value="<?= h($valorRaw) ?>" required>
            </div>

            <div class="col-md-2">
                <label class="form-label" for="desconto">Desconto (R$)</label>
                <input type="text" id="desconto" name="desconto" class="form-control"
                       placeholder="0,00" value="<?= h($descRaw) ?>">
            </div>

            <?php if (!empty($tutores)): ?>
            <div class="col-md-6">
                <label class="form-label" for="tutor_id">Tutor (opcional)</label>
                <select id="tutor_id" name="tutor_id" class="form-select">
                    <option value="0">— Não vinculado —</option>
                    <?php foreach ($tutores as $t): ?>
                        <option value="<?= (int) $t['id'] ?>" <?= $tutorId === (int) $t['id'] ? 'selected' : '' ?>>
                            <?= h($t['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (!empty($animais)): ?>
            <div class="col-md-6">
                <label class="form-label" for="animal_id">Animal (opcional)</label>
                <select id="animal_id" name="animal_id" class="form-select">
                    <option value="0">— Não vinculado —</option>
                    <?php foreach ($animais as $a): ?>
                        <option value="<?= (int) $a['id'] ?>"
                                data-tutor="<?= (int) ($a['tutor_id'] ?? 0) ?>"
                                <?= $animalId === (int) $a['id'] ? 'selected' : '' ?>>
                            <?= h($a['nome']) ?> (<?= h($a['especie']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="col-md-8">
                <label class="form-label" for="observacoes">Observações (opcional)</label>
                <input type="text" id="observacoes" name="observacoes" class="form-control" maxlength="255"
                       placeholder="Informações adicionais do recebimento" value="<?= h($obs) ?>">
            </div>

            <div class="col-md-4 d-flex align-items-end">
                <div class="w-100 p-2 bg-light border rounded text-end">
                    <span class="small text-muted d-block">Total líquido a receber</span>
                    <strong class="fs-5 text-success" id="total-liquido">R$ 0,00</strong>
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between">
        <a href="index.php" class="btn btn-outline-secondary">Voltar</a>
        <button type="submit" class="btn btn-success">
            <i class="bi bi-check-circle"></i> Confirmar Pagamento
        </button>
    </div>
</form>

<script>
(function () {
    const campoValor = document.getElementById('valor_bruto');
    const campoDesc  = document.getElementById('desconto');
    const visorTotal = document.getElementById('total-liquido');
    const selectAnimal = document.getElementById('animal_id');
    const selectTutor  = document.getElementById('tutor_id');
    const selectProduto = document.getElementById('produto_id');
    const campoDescTexto = document.getElementById('descricao');
    const selectCategoria = document.getElementById('categoria');
    const campoOrigem = document.getElementById('origem');
    const campoRefId = document.getElementById('referencia_id');

    function parseNum(v) {
        const n = parseFloat(String(v || '0').replace(/\./g, '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }

    function atualizarTotal() {
        const bruto = parseNum(campoValor.value);
        const desc  = parseNum(campoDesc.value);
        const liq   = Math.max(0, bruto - desc);
        visorTotal.textContent = liq.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    campoValor.addEventListener('input', atualizarTotal);
    campoDesc.addEventListener('input', atualizarTotal);
    atualizarTotal();

    if (selectAnimal && selectTutor) {
        selectAnimal.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            const tutor = opt ? opt.getAttribute('data-tutor') : '0';
            if (tutor && tutor !== '0') {
                selectTutor.value = tutor;
            }
        });
    }

    if (selectProduto) {
        selectProduto.addEventListener('change', function () {
            const id = parseInt(this.value || '0', 10);
            if (id > 0) {
                const opt = this.options[this.selectedIndex];
                const nome = opt.getAttribute('data-nome') || '';
                const cod = opt.getAttribute('data-codigo') || '';
                campoDescTexto.value = ('Produto: ' + nome + (cod ? ' (' + cod + ')' : '')).slice(0, 150);
                selectCategoria.value = 'Produtos';
                campoOrigem.value = 'produto';
                campoRefId.value = String(id);
            } else {
                campoOrigem.value = 'manual';
                campoRefId.value = '0';
            }
        });
    }
})();
</script>

<?php include __DIR__ . '/../includes/rodape.php'; ?>
