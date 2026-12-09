<?php
$base = '../../';
include __DIR__ . '/../../includes/cabecalho.php';
include __DIR__ . '/../../includes/conexao.php';
include __DIR__ . '/../../includes/funcoes.php';

$erro = '';

$mensagensOk = [
    'aplicacao' => 'Aplicação registrada e estoque atualizado!',
    'pagamento' => 'Status de pagamento atualizado!',
];
$ok = $_GET['ok'] ?? '';
if (!is_string($ok)) {
    $ok = '';
}

$animais = mysqli_fetch_all(
    mysqli_query(
        $conexao,
        'SELECT Animalid, Nome, Especie, Raca, DataNascimento, Cor
           FROM animais
          ORDER BY Nome'
    ),
    MYSQLI_ASSOC
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? 'aplicar';

    // Mantém a busca ativa após as ações de pagamento/aplicação
    $buscaPost = $_POST['busca'] ?? '';
    $buscaPost = is_string($buscaPost) ? mb_substr(trim($buscaPost), 0, 100) : '';

    // Alterna o pagamento de uma aplicação já registrada
    if ($acao === 'alternar_pagamento') {
        $aplicacaoid = (int) ($_POST['aplicacaoid'] ?? 0);
        $erroPagamento = '';

        if ($aplicacaoid > 0) {
            $stmt = mysqli_prepare(
                $conexao,
                'SELECT Aplicacaoid, Pago, Pagamentoid, Valor, Animalid, TipoVacina, dose
                   FROM vacinas_aplicacadas
                  WHERE Aplicacaoid = ?'
            );
            mysqli_stmt_bind_param($stmt, 'i', $aplicacaoid);
            mysqli_stmt_execute($stmt);
            $resultado = mysqli_stmt_get_result($stmt);
            $aplicacaoAtual = $resultado ? mysqli_fetch_assoc($resultado) : null;

            if ($aplicacaoAtual) {
                mysqli_begin_transaction($conexao);

                try {
                    if ((int) $aplicacaoAtual['Pago'] === 1) {
                        // Desmarca como pago e anula o lançamento no financeiro
                        if (!empty($aplicacaoAtual['Pagamentoid'])) {
                            $stmt = mysqli_prepare($conexao, "UPDATE pagamentos SET status = 'anulado' WHERE id = ?");
                            mysqli_stmt_bind_param($stmt, 'i', $aplicacaoAtual['Pagamentoid']);

                            if (!mysqli_stmt_execute($stmt)) {
                                throw new Exception('Erro ao anular o pagamento: ' . mysqli_error($conexao));
                            }
                        }

                        $stmt = mysqli_prepare(
                            $conexao,
                            'UPDATE vacinas_aplicacadas SET Pago = 0, Pagamentoid = NULL WHERE Aplicacaoid = ?'
                        );
                        mysqli_stmt_bind_param($stmt, 'i', $aplicacaoid);

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception('Erro ao atualizar o pagamento: ' . mysqli_error($conexao));
                        }
                    } else {
                        // Marca como pago e lança no financeiro
                        $valor = (float) $aplicacaoAtual['Valor'];

                        // Aplicações antigas não tinham o valor salvo: busca pelo lote
                        if ($valor <= 0) {
                            $stmt = mysqli_prepare(
                                $conexao,
                                'SELECT Valor
                                   FROM vacinas
                                  WHERE TipoVacina = ?
                                    AND Valor > 0
                                  ORDER BY DataValidade DESC
                                  LIMIT 1'
                            );
                            mysqli_stmt_bind_param($stmt, 's', $aplicacaoAtual['TipoVacina']);
                            mysqli_stmt_execute($stmt);
                            $resultado = mysqli_stmt_get_result($stmt);
                            $lote = $resultado ? mysqli_fetch_assoc($resultado) : null;

                            if ($lote) {
                                $valor = round((float) $lote['Valor'] * (int) $aplicacaoAtual['dose'], 2);
                            }
                        }

                        $dataPagamento = date('Y-m-d');
                        $animalid = (int) $aplicacaoAtual['Animalid'];
                        $descricaoVac = mb_substr('Vacina ' . $aplicacaoAtual['TipoVacina'] . ' - Animal #' . $animalid, 0, 150);

                        $stmt = mysqli_prepare(
                            $conexao,
                            "INSERT INTO pagamentos (descricao, categoria, forma_pagamento, valor_bruto, desconto, valor, data_pagamento, status, animal_id, origem, referencia_id)
                             VALUES (?, 'Vacina', 'Pix', ?, 0.00, ?, ?, 'pago', ?, 'vacina', ?)"
                        );
                        mysqli_stmt_bind_param($stmt, 'sddsii', $descricaoVac, $valor, $valor, $dataPagamento, $animalid, $aplicacaoid);

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception('Erro ao registrar o pagamento: ' . mysqli_error($conexao));
                        }

                        $pagamentoid = mysqli_insert_id($conexao);

                        $stmt = mysqli_prepare(
                            $conexao,
                            'UPDATE vacinas_aplicacadas
                                SET Pago = 1, Pagamentoid = ?, Valor = ?
                              WHERE Aplicacaoid = ?'
                        );
                        mysqli_stmt_bind_param($stmt, 'idi', $pagamentoid, $valor, $aplicacaoid);

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception('Erro ao atualizar o pagamento: ' . mysqli_error($conexao));
                        }
                    }

                    mysqli_commit($conexao);
                } catch (Exception $e) {
                    mysqli_rollback($conexao);
                    $erroPagamento = $e->getMessage();
                }
            }
        }

        $parametrosRetorno = $buscaPost !== '' ? ['busca' => $buscaPost] : [];

        if ($erroPagamento === '') {
            $parametrosRetorno['ok'] = 'pagamento';
        } else {
            $parametrosRetorno['erro_pagamento'] = 1;
        }

        header('Location: index.php?' . http_build_query($parametrosRetorno));
        exit;
    }

    $animalid  = (int) ($_POST['animalid'] ?? 0);
    $vacinaid  = (int) ($_POST['vacinaid'] ?? 0);
    $dose      = trim($_POST['dose'] ?? '');
    $aplicacao = trim($_POST['aplicacao'] ?? '');
    $retorno   = trim($_POST['retorno'] ?? '');
    $pago      = ($_POST['pago'] ?? '0') === '1' ? 1 : 0;

    if ($animalid <= 0) {
        $erro = 'Selecione o animal.';
    } elseif ($vacinaid <= 0) {
        $erro = 'Selecione a vacina.';
    } elseif (!ctype_digit($dose) || (int) $dose < 1) {
        $erro = 'Informe a quantidade aplicada (maior que zero).';
    } elseif (!data_valida($aplicacao)) {
        $erro = 'Informe uma data de aplicação válida.';
    } elseif ($retorno !== '' && !data_valida($retorno)) {
        $erro = 'Informe uma data de retorno válida.';
    } elseif ($retorno !== '' && $retorno < $aplicacao) {
        $erro = 'A data de retorno não pode ser anterior à aplicação.';
    } else {
        // Confere se o animal existe
        $stmt = mysqli_prepare($conexao, 'SELECT Animalid FROM animais WHERE Animalid = ?');
        mysqli_stmt_bind_param($stmt, 'i', $animalid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        $animalExiste = mysqli_stmt_num_rows($stmt) === 1;

        if (!$animalExiste) {
            $erro = 'Selecione um animal válido.';
        } else {
            // Busca o lote escolhido
            $stmt = mysqli_prepare(
                $conexao,
                'SELECT Vacinaid, TipoVacina, QuantidadeLote, DataValidade, Valor
                   FROM vacinas
                  WHERE Vacinaid = ?'
            );
            mysqli_stmt_bind_param($stmt, 'i', $vacinaid);
            mysqli_stmt_execute($stmt);
            $resultado = mysqli_stmt_get_result($stmt);
            $vacina = $resultado ? mysqli_fetch_assoc($resultado) : null;

            if (!$vacina) {
                $erro = 'A vacina selecionada não foi encontrada.';
            } elseif ($vacina['DataValidade'] < date('Y-m-d')) {
                $erro = 'Este lote está vencido e não pode ser aplicado.';
            } elseif ((int) $vacina['QuantidadeLote'] < (int) $dose) {
                $erro = 'Quantidade insuficiente no lote selecionado.';
            } else {
                $doseInt = (int) $dose;
                $retornoParam = $retorno === '' ? null : $retorno;
                $tipo = $vacina['TipoVacina'];
                $valorAplicacao = round($doseInt * (float) $vacina['Valor'], 2);

                mysqli_begin_transaction($conexao);

                try {
                    // Dá baixa no lote de vacinas
                    $stmt = mysqli_prepare(
                        $conexao,
                        'UPDATE vacinas
                            SET QuantidadeLote = QuantidadeLote - ?
                          WHERE Vacinaid = ? AND QuantidadeLote >= ?'
                    );
                    mysqli_stmt_bind_param($stmt, 'iii', $doseInt, $vacinaid, $doseInt);

                    if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) {
                        throw new Exception('Não foi possível dar baixa no lote. Tente novamente.');
                    }

                    // Registra a aplicação
                    $stmt = mysqli_prepare(
                        $conexao,
                        'INSERT INTO vacinas_aplicacadas
                            (DataAplicacao, Retorno, dose, TipoVacina, Animalid, Pago, Valor)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    mysqli_stmt_bind_param(
                        $stmt,
                        'ssisiid',
                        $aplicacao,
                        $retornoParam,
                        $doseInt,
                        $tipo,
                        $animalid,
                        $pago,
                        $valorAplicacao
                    );

                    if (!mysqli_stmt_execute($stmt)) {
                        throw new Exception('Erro ao salvar a aplicação: ' . mysqli_error($conexao));
                    }

                    $aplicacaoid = mysqli_insert_id($conexao);

                    // Se já foi marcada como paga, registra no financeiro
                    if ($pago === 1) {
                        $dataPagamento = date('Y-m-d');
                        $descricaoVac = mb_substr('Vacina ' . $tipo . ' - Animal #' . $animalid, 0, 150);

                        $stmt = mysqli_prepare(
                            $conexao,
                            "INSERT INTO pagamentos (descricao, categoria, forma_pagamento, valor_bruto, desconto, valor, data_pagamento, status, animal_id, origem, referencia_id)
                             VALUES (?, 'Vacina', 'Pix', ?, 0.00, ?, ?, 'pago', ?, 'vacina', ?)"
                        );
                        mysqli_stmt_bind_param($stmt, 'sddsii', $descricaoVac, $valorAplicacao, $valorAplicacao, $dataPagamento, $animalid, $aplicacaoid);

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception('Erro ao registrar o pagamento: ' . mysqli_error($conexao));
                        }

                        $pagamentoid = mysqli_insert_id($conexao);

                        $stmt = mysqli_prepare(
                            $conexao,
                            'UPDATE vacinas_aplicacadas SET Pagamentoid = ? WHERE Aplicacaoid = ?'
                        );
                        mysqli_stmt_bind_param($stmt, 'ii', $pagamentoid, $aplicacaoid);

                        if (!mysqli_stmt_execute($stmt)) {
                            throw new Exception('Erro ao vincular o pagamento: ' . mysqli_error($conexao));
                        }
                    }

                    mysqli_commit($conexao);

                    $parametrosRetorno = $buscaPost !== '' ? ['busca' => $buscaPost] : [];
                    $parametrosRetorno['ok'] = 'aplicacao';

                    header('Location: index.php?' . http_build_query($parametrosRetorno));
                    exit;
                } catch (Exception $e) {
                    mysqli_rollback($conexao);
                    $erro = $e->getMessage();
                }
            }
        }
    }
}

if ($erro === '' && isset($_GET['erro_pagamento'])) {
    $erro = 'Não foi possível atualizar o pagamento. Tente novamente.';
}

// Lotes disponíveis para aplicação (com estoque e dentro da validade)
$vacinas = mysqli_fetch_all(
    mysqli_query(
        $conexao,
        "SELECT Vacinaid, TipoVacina, DataValidade, QuantidadeLote
           FROM vacinas
          WHERE QuantidadeLote > 0
            AND DataValidade >= CURDATE()
          ORDER BY DataValidade, TipoVacina"
    ),
    MYSQLI_ASSOC
);

// Mantém o animal escolhido se o formulário voltar com erro
// ou se o usuário clicar em "Aplicar" a partir de um resultado da busca
$animalSelecionado = null;
$animalPreSelecionado = 0;

if (isset($_POST['animalid']) && is_scalar($_POST['animalid'])) {
    $animalPreSelecionado = (int) $_POST['animalid'];
} elseif (isset($_GET['animal']) && is_scalar($_GET['animal'])) {
    $animalPreSelecionado = (int) $_GET['animal'];
}

if ($animalPreSelecionado > 0) {
    foreach ($animais as $animal) {
        if ((int) $animal['Animalid'] === $animalPreSelecionado) {
            $animalSelecionado = $animal;
            break;
        }
    }
}

$pagoSelecionado = ($_POST['pago'] ?? '0') === '1';

// Busca por ID da aplicação ou nome do animal
$buscaParam = $_GET['busca'] ?? $_POST['busca'] ?? '';
$busca = is_string($buscaParam) ? trim($buscaParam) : '';
$busca = mb_substr($busca, 0, 100);
$buscaAtiva = $busca !== '';

$sqlAplicacoes = 'SELECT ap.Aplicacaoid, ap.Animalid, ap.DataAplicacao, ap.Retorno, ap.dose,
                         ap.TipoVacina, ap.Pago, an.Nome AS Animal
                    FROM vacinas_aplicacadas ap
                    LEFT JOIN animais an ON an.Animalid = ap.Animalid';

$condicoesBusca = [];
$parametrosBusca = [];
$tiposBusca = '';
$termoLike = '%' . addcslashes($busca, '%_\\') . '%';

if ($buscaAtiva) {
    $condicoesBusca[] = 'an.Nome LIKE ?';
    $parametrosBusca[] = $termoLike;
    $tiposBusca .= 's';

    if (ctype_digit($busca)) {
        $condicoesBusca[] = 'ap.Aplicacaoid = ?';
        $parametrosBusca[] = (int) $busca;
        $tiposBusca .= 'i';

        $condicoesBusca[] = 'ap.Animalid = ?';
        $parametrosBusca[] = (int) $busca;
        $tiposBusca .= 'i';
    }

    $sqlAplicacoes .= ' WHERE (' . implode(' OR ', $condicoesBusca) . ')';
}

$sqlAplicacoes .= ' ORDER BY ap.DataAplicacao DESC, ap.Aplicacaoid DESC';

if ($buscaAtiva) {
    $stmt = mysqli_prepare($conexao, $sqlAplicacoes);
    mysqli_stmt_bind_param($stmt, $tiposBusca, ...$parametrosBusca);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
    $aplicacoes = $resultado ? mysqli_fetch_all($resultado, MYSQLI_ASSOC) : [];
} else {
    $aplicacoes = mysqli_fetch_all(mysqli_query($conexao, $sqlAplicacoes), MYSQLI_ASSOC);
}

// Animais que atendem à busca mas ainda não possuem aplicações registradas.
// Assim o animal recém-cadastrado também aparece na pesquisa.
$animaisSemAplicacao = [];

if ($buscaAtiva) {
    $sqlAnimais = 'SELECT an.Animalid, an.Nome
                     FROM animais an
                     LEFT JOIN vacinas_aplicacadas ap ON ap.Animalid = an.Animalid
                    WHERE ap.Aplicacaoid IS NULL
                      AND (an.Nome LIKE ?';

    $parametrosAnimais = [$termoLike];
    $tiposAnimais = 's';

    if (ctype_digit($busca)) {
        $sqlAnimais .= ' OR an.Animalid = ?';
        $parametrosAnimais[] = (int) $busca;
        $tiposAnimais .= 'i';
    }

    $sqlAnimais .= ') ORDER BY an.Nome';

    $stmt = mysqli_prepare($conexao, $sqlAnimais);
    mysqli_stmt_bind_param($stmt, $tiposAnimais, ...$parametrosAnimais);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
    $animaisSemAplicacao = $resultado ? mysqli_fetch_all($resultado, MYSQLI_ASSOC) : [];
}

$totalResultados = count($aplicacoes) + count($animaisSemAplicacao);
?>


<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 mb-1">Aplicação Vacinas</h1>
        <p class="text-secondary mb-0">Registro das doses aplicadas</p>
    </div>
    <a href="../index.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left"></i> Voltar
    </a>
</div>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<?php if (isset($mensagensOk[$ok])): ?>
    <div class="alert alert-success"><?= h($mensagensOk[$ok]) ?></div>
<?php endif; ?>

<?php if (count($animais) === 0): ?>
    <div class="alert alert-warning">
        Nenhum animal cadastrado ainda.
        <a href="<?= $base ?>cadastro/animais/index.php" class="alert-link">Cadastre um animal</a>
        para poder registrar a aplicação.
    </div>
<?php endif; ?>

<?php if (count($vacinas) === 0): ?>
    <div class="alert alert-warning">
        Nenhum lote de vacina disponível em estoque.
        <a href="../lote/index.php" class="alert-link">Cadastre um lote</a>.
    </div>
<?php endif; ?>

<div class="row g-4">

    <div class="col-12 col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6 mb-3">
                    <i class="bi bi-plus-circle me-1"></i> Nova aplicação
                </h2>

                <form method="post" action="index.php" id="formAplicacao" class="row g-3" novalidate>
                    <input type="hidden" name="acao" value="aplicar">
                    <input type="hidden" name="busca" value="<?= h($busca) ?>">
                    <input type="hidden" name="animalid" id="animalid"
                           value="<?= $animalSelecionado ? (int) $animalSelecionado['Animalid'] : '' ?>">
                    <input type="hidden" name="vacinaid" id="vacinaid" value="">
                    <input type="hidden" name="dose" id="dose" value="">
                    <input type="hidden" name="pago" id="pago" value="<?= $pagoSelecionado ? '1' : '0' ?>">

                    <div class="col-12">
                        <label class="form-label">Animal</label>
                        <button type="button"
                                class="btn btn-outline-secondary w-100 text-start d-flex align-items-center gap-2"
                                data-bs-toggle="modal" data-bs-target="#modalAnimal">
                            <span id="animalIcone" class="icone-animal <?= $animalSelecionado ? '' : 'd-none' ?>"
                                  aria-hidden="true"><?= $animalSelecionado ? icone_especie($animalSelecionado['Especie']) : '' ?></span>
                            <span id="animalTexto" class="<?= $animalSelecionado ? '' : 'text-secondary' ?>">
                                <?= $animalSelecionado ? h($animalSelecionado['Nome']) : 'Selecione o animal' ?>
                            </span>
                            <i class="bi bi-chevron-down ms-auto"></i>
                        </button>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Tipo da vacina</label>
                        <button type="button"
                                class="btn btn-outline-secondary w-100 text-start d-flex align-items-center gap-2"
                                data-bs-toggle="modal" data-bs-target="#modalVacina">
                            <i class="bi bi-syringe"></i>
                            <span>Escolher vacina e quantidade</span>
                            <i class="bi bi-chevron-down ms-auto"></i>
                        </button>
                        <div class="form-text">
                            A quantidade é escolhida no modal e dá baixa no lote de vacinas.
                        </div>
                    </div>

                    <div class="col-12 col-sm-4">
                        <label for="aplicacao" class="form-label">Data da aplicação</label>
                        <input type="date" class="form-control" id="aplicacao" name="aplicacao"
                               required value="<?= h($_POST['aplicacao'] ?? date('Y-m-d')) ?>">
                    </div>

                    <div class="col-12 col-sm-4">
                        <label for="retorno" class="form-label">Retorno (opcional)</label>
                        <input type="date" class="form-control" id="retorno" name="retorno"
                               value="<?= h($_POST['retorno'] ?? '') ?>">
                    </div>

                    <div class="col-12 col-sm-4">
                        <label class="form-label d-block">Pagamento</label>
                        <button type="button" id="botaoPago"
                                class="btn w-100 <?= $pagoSelecionado ? 'btn-success' : 'btn-danger' ?>"
                                aria-pressed="<?= $pagoSelecionado ? 'true' : 'false' ?>">
                            <?= $pagoSelecionado ? 'PAGO' : 'NÃO PAGO' ?>
                        </button>
                    </div>

                    <div class="col-12">
                        <div class="alert alert-light border small mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            Selecione o animal, confira a data, escolha a vacina e a quantidade
                            e clique em <strong>Aplicar</strong>.
                        </div>
                    </div>

                    <div class="col-12">
                        <div id="erroAplicacao" class="alert alert-danger d-none" role="alert"></div>

                        <button type="button" id="botaoAplicarVacina"
                                class="btn btn-sistema btn-lg w-100"
                                <?= (count($animais) === 0 || count($vacinas) === 0) ? 'disabled' : '' ?>>
                            <i class="bi bi-syringe me-1"></i> Aplicar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6 mb-3">
                    <i class="bi bi-list-ul me-1"></i> Aplicações registradas
                </h2>

                <form method="get" action="index.php" class="mb-3" role="search">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="busca" name="busca"
                               placeholder="Pesquisar por ID ou nome do animal..." autocomplete="off"
                               aria-label="Pesquisar por ID da aplicação, ID do animal ou nome do animal"
                               value="<?= h($busca) ?>">
                        <?php if ($buscaAtiva): ?>
                            <a href="index.php" class="btn btn-outline-secondary" title="Limpar busca">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-sistema">
                            <i class="bi bi-search"></i> Buscar
                        </button>
                    </div>
                    <?php if ($buscaAtiva): ?>
                        <p class="small text-secondary mt-2 mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            <?= $totalResultados ?> resultado(s) para
                            <strong><?= h($busca) ?></strong>.
                        </p>
                    <?php endif; ?>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Animal</th>
                                <th>Vacina</th>
                                <th class="text-end">Dose</th>
                                <th>Aplicação</th>
                                <th>Retorno</th>
                                <th>Pagamento</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($aplicacoes) === 0 && count($animaisSemAplicacao) === 0): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-secondary py-3">
                                        <?= $buscaAtiva
                                            ? 'Nenhum animal ou aplicação encontrado para a busca informada.'
                                            : 'Nenhuma aplicação registrada.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($aplicacoes as $item): ?>
                                    <tr>
                                        <td class="text-secondary">#<?= (int) $item['Aplicacaoid'] ?></td>
                                        <td>
                                            <?= h($item['Animal'] ?? '—') ?>
                                            <?php if (!empty($item['Animalid'])): ?>
                                                <span class="badge text-bg-light text-secondary ms-1"
                                                      title="ID do animal">#<?= (int) $item['Animalid'] ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= h($item['TipoVacina']) ?></td>
                                        <td class="text-end"><?= (int) $item['dose'] ?></td>
                                        <td><?= data_br($item['DataAplicacao']) ?></td>
                                        <td><?= data_br($item['Retorno']) ?></td>
                                        <td>
                                            <form method="post" action="index.php" class="d-inline">
                                                <input type="hidden" name="acao" value="alternar_pagamento">
                                                <input type="hidden" name="busca" value="<?= h($busca) ?>">
                                                <input type="hidden" name="aplicacaoid" value="<?= (int) $item['Aplicacaoid'] ?>">
                                                <button type="submit"
                                                        class="btn btn-sm <?= (int) $item['Pago'] === 1 ? 'btn-success' : 'btn-danger' ?>">
                                                    <?= (int) $item['Pago'] === 1 ? 'PAGO' : 'NÃO PAGO' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                                <?php foreach ($animaisSemAplicacao as $animal): ?>
                                    <tr class="table-info">
                                        <td class="text-secondary">—</td>
                                        <td>
                                            <strong><?= h($animal['Nome']) ?></strong>
                                            <span class="badge text-bg-secondary ms-1"
                                                  title="ID do animal">#<?= (int) $animal['Animalid'] ?></span>
                                        </td>
                                        <td colspan="4" class="text-secondary">
                                            Nenhuma aplicação registrada para este animal.
                                        </td>
                                        <td>
                                            <a href="index.php?animal=<?= (int) $animal['Animalid'] ?>#formAplicacao"
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-syringe"></i> Aplicar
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
    </div>

</div>

<!-- ============ MODAL: ESCOLHER ANIMAL ============ -->
<div class="modal fade" id="modalAnimal" tabindex="-1" aria-labelledby="modalAnimalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalAnimalLabel">
                    <i class="bi bi-heart-pulse me-1"></i> Escolher animal
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body">
                <div class="input-group mb-3">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" id="buscaAnimal"
                           placeholder="Pesquisar por ID, nome, espécie ou raça..." autocomplete="off"
                           aria-label="Pesquisar animal por ID, nome, espécie ou raça">
                </div>

                <?php if (count($animais) === 0): ?>
                    <p class="text-secondary mb-0">
                        Nenhum animal cadastrado.
                        <a href="<?= $base ?>cadastro/animais/index.php">Cadastre um animal</a>.
                    </p>
                <?php else: ?>
                    <div class="list-group" id="listaAnimais">
                        <?php foreach ($animais as $animal): ?>
                            <?php
                            $buscaAnimal = mb_strtolower(
                                $animal['Animalid'] . ' ' . $animal['Nome'] . ' ' . $animal['Especie'] . ' ' . $animal['Raca'] . ' ' . $animal['Cor'],
                                'UTF-8'
                            );
                            ?>
                            <button type="button"
                                    class="list-group-item list-group-item-action d-flex align-items-center gap-3 animal-opcao"
                                    data-animalid="<?= (int) $animal['Animalid'] ?>"
                                    data-nome="<?= h($animal['Nome']) ?>"
                                    data-busca="<?= h($buscaAnimal) ?>">
                                <span class="icone-animal" aria-hidden="true"><?= icone_especie($animal['Especie']) ?></span>
                                <span class="visually-hidden">Espécie: <?= h($animal['Especie']) ?></span>
                                <span class="flex-grow-1 text-start">
                                    <strong class="d-block">
                                        <?= h($animal['Nome']) ?>
                                        <span class="badge text-bg-light text-secondary">#<?= (int) $animal['Animalid'] ?></span>
                                    </strong>
                                    <span class="small text-secondary">
                                        <?= h($animal['Raca']) ?> · <?= idade($animal['DataNascimento']) ?>
                                    </span>
                                </span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <p class="small text-secondary mt-3 mb-0 d-none" id="semResultadoAnimal">
                        Nenhum animal encontrado.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ============ MODAL: ESCOLHER VACINA ============ -->
<div class="modal fade" id="modalVacina" tabindex="-1" aria-labelledby="modalVacinaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="modalVacinaLabel">
                    <i class="bi bi-syringe me-1"></i> Vacinas disponíveis
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body">
                <div class="input-group mb-3">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-control" id="buscaVacina"
                           placeholder="Pesquisar vacina..." autocomplete="off"
                           aria-label="Pesquisar vacina">
                </div>

                <?php if (count($vacinas) === 0): ?>
                    <p class="text-secondary mb-0">
                        Nenhuma vacina disponível em estoque.
                        <a href="../lote/index.php">Cadastre um lote</a>.
                    </p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Vacina</th>
                                    <th>Validade</th>
                                    <th class="text-end">Disponível</th>
                                    <th class="text-center">Quantidade</th>
                                </tr>
                            </thead>
                            <tbody id="listaVacinas">
                                <?php foreach ($vacinas as $vacina): ?>
                                    <?php
                                    $buscaVacina = mb_strtolower(
                                        $vacina['TipoVacina'] . ' ' . data_br($vacina['DataValidade']),
                                        'UTF-8'
                                    );
                                    ?>
                                    <tr class="vacina-opcao" data-busca="<?= h($buscaVacina) ?>">
                                        <td class="text-center">
                                            <input type="radio" class="form-check-input vacina-radio"
                                                   name="vacina_escolhida" value="<?= (int) $vacina['Vacinaid'] ?>"
                                                   aria-label="Selecionar <?= h($vacina['TipoVacina']) ?>">
                                        </td>
                                        <td>
                                            <i class="bi bi-syringe me-1 text-secondary"></i>
                                            <strong><?= h($vacina['TipoVacina']) ?></strong>
                                        </td>
                                        <td><?= data_br($vacina['DataValidade']) ?></td>
                                        <td class="text-end"><?= (int) $vacina['QuantidadeLote'] ?></td>
                                        <td>
                                            <div class="input-group input-group-sm controle-quantidade mx-auto">
                                                <button type="button" class="btn btn-outline-secondary btn-menos"
                                                        aria-label="Diminuir quantidade">
                                                    <i class="bi bi-dash-lg"></i>
                                                </button>
                                                <input type="number" class="form-control text-center qtd-vacina"
                                                       value="0" min="0" max="<?= (int) $vacina['QuantidadeLote'] ?>"
                                                       step="1" inputmode="numeric" aria-label="Quantidade a aplicar">
                                                <button type="button" class="btn btn-outline-secondary btn-mais"
                                                        aria-label="Aumentar quantidade">
                                                    <i class="bi bi-plus-lg"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="small text-secondary mt-3 mb-0 d-none" id="semResultadoVacina">
                        Nenhuma vacina encontrada.
                    </p>

                    <p class="small text-secondary mt-3 mb-0">
                        <i class="bi bi-info-circle me-1"></i>
                        Escolha a vacina, defina a quantidade e feche esta janela.
                        Depois clique em <strong>Aplicar</strong> na tela.
                    </p>
                <?php endif; ?>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary w-100" data-bs-dismiss="modal">
                    <i class="bi bi-check2 me-1"></i> Concluir seleção
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function normalizar(texto) {
        return String(texto).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    function filtrar(itens, termo, mensagemVazio) {
        const busca = normalizar(termo.trim());
        let visiveis = 0;

        itens.forEach(function (item) {
            const texto = normalizar(item.dataset.busca || item.textContent);
            const mostrar = busca === '' || texto.includes(busca);
            item.classList.toggle('d-none', !mostrar);

            if (!mostrar) {
                const radio = item.querySelector('.vacina-radio');
                if (radio) {
                    radio.checked = false;
                }
                item.classList.remove('table-active');
            }

            if (mostrar) {
                visiveis++;
            }
        });

        if (mensagemVazio) {
            mensagemVazio.classList.toggle('d-none', visiveis > 0);
        }
    }

    // ---------- Botão de pagamento ----------
    const botaoPago = document.getElementById('botaoPago');
    const pagoInput = document.getElementById('pago');

    function atualizarBotaoPago() {
        if (!botaoPago || !pagoInput) {
            return;
        }

        const pago = pagoInput.value === '1';
        botaoPago.textContent = pago ? 'PAGO' : 'NÃO PAGO';
        botaoPago.classList.toggle('btn-success', pago);
        botaoPago.classList.toggle('btn-danger', !pago);
        botaoPago.setAttribute('aria-pressed', pago ? 'true' : 'false');
    }

    if (botaoPago && pagoInput) {
        botaoPago.addEventListener('click', function () {
            pagoInput.value = pagoInput.value === '1' ? '0' : '1';
            atualizarBotaoPago();
        });

        atualizarBotaoPago();
    }

    // ---------- Modal de animais ----------
    const modalAnimal = document.getElementById('modalAnimal');
    const buscaAnimal = document.getElementById('buscaAnimal');
    const animais = Array.from(document.querySelectorAll('.animal-opcao'));
    const semResultadoAnimal = document.getElementById('semResultadoAnimal');

    if (modalAnimal) {
        modalAnimal.addEventListener('show.bs.modal', function () {
            if (buscaAnimal) {
                buscaAnimal.value = '';
                filtrar(animais, '', semResultadoAnimal);
            }
        });
    }

    if (buscaAnimal) {
        buscaAnimal.addEventListener('input', function () {
            filtrar(animais, buscaAnimal.value, semResultadoAnimal);
        });
    }

    animais.forEach(function (opcao) {
        opcao.addEventListener('click', function () {
            const iconeOpcao = opcao.querySelector('.icone-animal');
            const iconeAlvo = document.getElementById('animalIcone');
            const textoAlvo = document.getElementById('animalTexto');

            document.getElementById('animalid').value = opcao.dataset.animalid;

            iconeAlvo.textContent = iconeOpcao ? iconeOpcao.textContent : '';
            iconeAlvo.classList.remove('d-none');

            textoAlvo.textContent = opcao.dataset.nome;
            textoAlvo.classList.remove('text-secondary');

            const modal = bootstrap.Modal.getInstance(modalAnimal);
            if (modal) {
                modal.hide();
            }
        });
    });

    // ---------- Modal de vacinas ----------
    const modalVacina = document.getElementById('modalVacina');
    const buscaVacina = document.getElementById('buscaVacina');
    const vacinas = Array.from(document.querySelectorAll('.vacina-opcao'));
    const semResultadoVacina = document.getElementById('semResultadoVacina');
    const erroAplicacao = document.getElementById('erroAplicacao');
    const form = document.getElementById('formAplicacao');

    function mostrarErroAplicacao(mensagem) {
        erroAplicacao.textContent = mensagem;
        erroAplicacao.classList.remove('d-none');
    }

    function limparErroAplicacao() {
        erroAplicacao.textContent = '';
        erroAplicacao.classList.add('d-none');
    }

    function selecionarLinhaVacina(input) {
        const linha = input.closest('tr');
        const radio = linha.querySelector('.vacina-radio');

        if (radio) {
            radio.checked = true;
        }

        document.querySelectorAll('.vacina-opcao').forEach(function (item) {
            item.classList.remove('table-active');
        });
        linha.classList.add('table-active');
    }

    if (modalVacina) {
        modalVacina.addEventListener('show.bs.modal', function () {
            limparErroAplicacao();

            if (buscaVacina) {
                buscaVacina.value = '';
                filtrar(vacinas, '', semResultadoVacina);
            }
        });
    }

    if (buscaVacina) {
        buscaVacina.addEventListener('input', function () {
            filtrar(vacinas, buscaVacina.value, semResultadoVacina);
        });
    }

    document.querySelectorAll('.vacina-radio').forEach(function (radio) {
        radio.addEventListener('change', function () {
            const linha = radio.closest('tr');

            document.querySelectorAll('.vacina-opcao').forEach(function (item) {
                item.classList.remove('table-active');
            });
            linha.classList.add('table-active');
        });
    });

    document.querySelectorAll('.qtd-vacina').forEach(function (input) {
        input.addEventListener('focus', function () {
            input.select();
            selecionarLinhaVacina(input);
        });

        input.addEventListener('change', function () {
            let valor = parseInt(input.value, 10);
            const max = parseInt(input.max, 10) || 0;

            if (isNaN(valor) || valor < 0) {
                valor = 0;
            }
            if (valor > max) {
                valor = max;
            }

            input.value = valor;
            selecionarLinhaVacina(input);
        });
    });

    document.querySelectorAll('.btn-menos, .btn-mais').forEach(function (botao) {
        botao.addEventListener('click', function () {
            const grupo = botao.closest('.controle-quantidade');
            const input = grupo.querySelector('.qtd-vacina');
            const max = parseInt(input.max, 10) || 0;
            let valor = parseInt(input.value, 10) || 0;

            valor += botao.classList.contains('btn-mais') ? 1 : -1;

            if (valor < 0) {
                valor = 0;
            }
            if (valor > max) {
                valor = max;
            }

            input.value = valor;
            selecionarLinhaVacina(input);
        });
    });

    const botaoAplicarVacina = document.getElementById('botaoAplicarVacina');

    if (botaoAplicarVacina) {
        botaoAplicarVacina.addEventListener('click', function () {
            limparErroAplicacao();

            const selecionada = document.querySelector('.vacina-radio:checked');
            const animalid = document.getElementById('animalid').value;
            const data = document.getElementById('aplicacao').value;
            const retorno = document.getElementById('retorno').value;

            if (!selecionada) {
                mostrarErroAplicacao('Selecione uma vacina na tabela.');
                return;
            }

            const linha = selecionada.closest('tr');
            const input = linha.querySelector('.qtd-vacina');
            const dose = parseInt(input.value, 10) || 0;
            const max = parseInt(input.max, 10) || 0;

            if (animalid === '') {
                mostrarErroAplicacao('Selecione o animal antes de aplicar a vacina.');
                return;
            }
            if (data === '') {
                mostrarErroAplicacao('Informe a data da aplicação.');
                return;
            }
            if (retorno !== '' && retorno < data) {
                mostrarErroAplicacao('A data de retorno não pode ser anterior à aplicação.');
                return;
            }
            if (dose < 1) {
                mostrarErroAplicacao('Informe uma quantidade maior que zero.');
                return;
            }
            if (dose > max) {
                mostrarErroAplicacao('A quantidade informada é maior que o disponível no lote.');
                return;
            }

            document.getElementById('vacinaid').value = selecionada.value;
            document.getElementById('dose').value = dose;

            botaoAplicarVacina.disabled = true;
            botaoAplicarVacina.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Aplicando...';

            form.submit();
        });
    }
})();
</script>

<?php include __DIR__ . '/../../includes/rodape.php'; ?>
