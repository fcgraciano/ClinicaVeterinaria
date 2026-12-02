<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_login();
require_once __DIR__ . '/../includes/conexao.php';

/**
 * Valida uma data no formato YYYY-MM-DD.
 */
function validarDataIso(string $data): bool
{
    if ($data === '') {
        return false;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $data);
    return $dt !== false && $dt->format('Y-m-d') === $data;
}

/**
 * Monta o texto de observações preservando dose e fabricante no cabeçalho.
 */
function montarObservacoes(string $dose, string $fabricante, string $observacoes): ?string
{
    $linhas = [];
    if ($dose !== '') {
        $linhas[] = 'Dose: ' . $dose;
    }
    if ($fabricante !== '') {
        $linhas[] = 'Fabricante: ' . $fabricante;
    }
    if ($observacoes !== '') {
        $linhas[] = $observacoes;
    }

    return empty($linhas) ? null : implode("\n", $linhas);
}

/**
 * Extrai dose, fabricante e observações livres do campo observacoes.
 */
function extrairObservacoes(?string $texto): array
{
    $resultado = [
        'dose'        => '',
        'fabricante'  => '',
        'observacoes' => '',
    ];

    if ($texto === null || $texto === '') {
        return $resultado;
    }

    $linhasRestantes = [];
    $linhas = preg_split("/\r\n|\n|\r/", $texto);

    foreach ($linhas as $linha) {
        if ($resultado['dose'] === '' && stripos($linha, 'Dose: ') === 0) {
            $resultado['dose'] = trim(substr($linha, 6));
            continue;
        }
        if ($resultado['fabricante'] === '' && stripos($linha, 'Fabricante: ') === 0) {
            $resultado['fabricante'] = trim(substr($linha, 12));
            continue;
        }
        $linhasRestantes[] = $linha;
    }

    $resultado['observacoes'] = trim(implode("\n", $linhasRestantes));
    return $resultado;
}

/**
 * Obtém o Vacinaid pelo nome da vacina ou cadastra uma nova entrada em vacinas.
 */
function obterOuCriarVacinaId(mysqli $conexao, string $nomeVacina, ?string $dataValidadeReferencia): ?int
{
    $stmtBusca = $conexao->prepare('SELECT Vacinaid FROM vacinas WHERE LOWER(TipoVacina) = LOWER(?) LIMIT 1');
    if (!$stmtBusca) {
        return null;
    }

    $stmtBusca->bind_param('s', $nomeVacina);
    $stmtBusca->execute();
    $resBusca = $stmtBusca->get_result();

    if ($resBusca && ($row = $resBusca->fetch_assoc())) {
        $stmtBusca->close();
        return (int) $row['Vacinaid'];
    }
    $stmtBusca->close();

    $validade = $dataValidadeReferencia ?: date('Y-m-d', strtotime('+1 year'));
    $stmtInsere = $conexao->prepare('INSERT INTO vacinas (DataValidade, QuantidadeLote, Valor, TipoVacina) VALUES (?, 1, 0.00, ?)');
    if (!$stmtInsere) {
        return null;
    }

    $stmtInsere->bind_param('ss', $validade, $nomeVacina);
    if (!$stmtInsere->execute()) {
        $stmtInsere->close();
        return null;
    }

    $vacinaId = (int) $conexao->insert_id;
    $stmtInsere->close();

    return $vacinaId;
}

$dosesComuns = [
    '1ª Dose',
    '2ª Dose',
    '3ª Dose',
    'Reforço Anual',
    'Dose Única',
];

$erros        = [];
$mensagemOk   = '';
$modoEdicao   = false;
$idEdicao     = 0;

if (($_GET['sucesso'] ?? '') === 'cadastro') {
    $mensagemOk = 'Vacinação registrada com sucesso!';
} elseif (($_GET['sucesso'] ?? '') === 'edicao') {
    $mensagemOk = 'Vacinação atualizada com sucesso!';
}

$form = [
    'animal_id'         => '',
    'nome_vacina'       => '',
    'numero_dose'       => '',
    'numero_dose_outra' => '',
    'data_aplicacao'    => date('Y-m-d'),
    'data_proxima_dose' => '',
    'fabricante'        => '',
    'numero_lote'       => '',
    'observacoes'       => '',
];

// Verifica se há ID válido na URL para modo edição.
if (isset($_GET['id']) && $_GET['id'] !== '') {
    $idParam = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($idParam === false || $idParam <= 0) {
        $erros[] = 'Identificador de vacinação inválido.';
    } else {
        $idEdicao   = $idParam;
        $modoEdicao = true;
    }
}

// Processamento do formulário (POST).
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postId = $_POST['id'] ?? '';
    if ($postId !== '') {
        $idPostValidado = filter_var($postId, FILTER_VALIDATE_INT);
        if ($idPostValidado === false || $idPostValidado <= 0) {
            $erros[] = 'Identificador de vacinação inválido para edição.';
        } else {
            $idEdicao   = $idPostValidado;
            $modoEdicao = true;
        }
    }

    $form['animal_id']         = trim((string) ($_POST['animal_id'] ?? ''));
    $form['nome_vacina']       = trim((string) ($_POST['nome_vacina'] ?? ''));
    $form['numero_dose']       = trim((string) ($_POST['numero_dose'] ?? ''));
    $form['numero_dose_outra'] = trim((string) ($_POST['numero_dose_outra'] ?? ''));
    $form['data_aplicacao']    = trim((string) ($_POST['data_aplicacao'] ?? ''));
    $form['data_proxima_dose'] = trim((string) ($_POST['data_proxima_dose'] ?? ''));
    $form['fabricante']        = trim((string) ($_POST['fabricante'] ?? ''));
    $form['numero_lote']       = trim((string) ($_POST['numero_lote'] ?? ''));
    $form['observacoes']       = trim((string) ($_POST['observacoes'] ?? ''));

    // Validação do animal selecionado.
    $animalId = filter_var($form['animal_id'], FILTER_VALIDATE_INT);
    if ($animalId === false || $animalId <= 0) {
        $erros[] = 'Selecione um animal válido.';
    } else {
        $stmtAnimal = $conexao->prepare('
            SELECT a.Animalid
            FROM animais a
            INNER JOIN tutores t ON t.id = a.tutor_id
            WHERE a.Animalid = ? AND a.ativo = 1
            LIMIT 1
        ');
        if ($stmtAnimal) {
            $stmtAnimal->bind_param('i', $animalId);
            $stmtAnimal->execute();
            $resAnimal = $stmtAnimal->get_result();
            if (!$resAnimal || $resAnimal->num_rows === 0) {
                $erros[] = 'O animal selecionado não existe ou não está ativo no sistema.';
            }
            $stmtAnimal->close();
        } else {
            $erros[] = 'Erro ao validar o animal selecionado.';
        }
    }

    // Validação do nome da vacina.
    if ($form['nome_vacina'] === '') {
        $erros[] = 'Informe o nome da vacina.';
    } elseif (mb_strlen($form['nome_vacina']) > 100) {
        $erros[] = 'O nome da vacina deve ter no máximo 100 caracteres.';
    }

    // Validação da dose.
    $doseFinal = '';
    if ($form['numero_dose'] === '') {
        $erros[] = 'Selecione o número da dose.';
    } elseif ($form['numero_dose'] === 'outra') {
        if ($form['numero_dose_outra'] === '') {
            $erros[] = 'Informe o número da dose personalizada.';
        } elseif (mb_strlen($form['numero_dose_outra']) > 50) {
            $erros[] = 'A dose informada deve ter no máximo 50 caracteres.';
        } else {
            $doseFinal = $form['numero_dose_outra'];
        }
    } elseif (!in_array($form['numero_dose'], $dosesComuns, true)) {
        $erros[] = 'Opção de dose inválida.';
    } else {
        $doseFinal = $form['numero_dose'];
    }

    // Validação das datas.
    if (!validarDataIso($form['data_aplicacao'])) {
        $erros[] = 'Informe uma data de aplicação válida.';
    }

    $dataProximaSql = null;
    if ($form['data_proxima_dose'] !== '') {
        if (!validarDataIso($form['data_proxima_dose'])) {
            $erros[] = 'Informe uma data da próxima dose válida.';
        } elseif (validarDataIso($form['data_aplicacao']) && $form['data_proxima_dose'] < $form['data_aplicacao']) {
            $erros[] = 'A data da próxima dose não pode ser anterior à data da aplicação.';
        } else {
            $dataProximaSql = $form['data_proxima_dose'];
        }
    }

    if (mb_strlen($form['fabricante']) > 100) {
        $erros[] = 'O fabricante deve ter no máximo 100 caracteres.';
    }
    if (mb_strlen($form['numero_lote']) > 50) {
        $erros[] = 'O número do lote deve ter no máximo 50 caracteres.';
    }

    if (empty($erros)) {
        $vacinaId = obterOuCriarVacinaId($conexao, $form['nome_vacina'], $dataProximaSql);
        if ($vacinaId === null) {
            $erros[] = 'Não foi possível localizar ou registrar o tipo de vacina.';
        } else {
            $loteSql        = $form['numero_lote'] !== '' ? $form['numero_lote'] : null;
            $observacoesSql = montarObservacoes($doseFinal, $form['fabricante'], $form['observacoes']);
            $veterinarioSql = isset($_SESSION['usuario_nome']) ? trim((string) $_SESSION['usuario_nome']) : null;

            if ($modoEdicao) {
                $stmtUpdate = $conexao->prepare('
                    UPDATE vacinas_aplicadas
                    SET animal_id = ?,
                        vacina_id = ?,
                        data_aplicacao = ?,
                        data_proxima_dose = ?,
                        lote = ?,
                        observacoes = ?
                    WHERE id = ?
                ');

                if ($stmtUpdate) {
                    $stmtUpdate->bind_param(
                        'iissssi',
                        $animalId,
                        $vacinaId,
                        $form['data_aplicacao'],
                        $dataProximaSql,
                        $loteSql,
                        $observacoesSql,
                        $idEdicao
                    );

                    if ($stmtUpdate->execute()) {
                        $stmtUpdate->close();
                        header('Location: registrar.php?id=' . $idEdicao . '&sucesso=edicao');
                        exit;
                    }

                    $erros[] = 'Erro ao atualizar a vacinação: ' . $stmtUpdate->error;
                    $stmtUpdate->close();
                } else {
                    $erros[] = 'Erro ao preparar a atualização da vacinação.';
                }
            } else {
                $stmtInsert = $conexao->prepare('
                    INSERT INTO vacinas_aplicadas
                        (animal_id, vacina_id, data_aplicacao, data_proxima_dose, lote, veterinario, observacoes)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');

                if ($stmtInsert) {
                    $stmtInsert->bind_param(
                        'iisssss',
                        $animalId,
                        $vacinaId,
                        $form['data_aplicacao'],
                        $dataProximaSql,
                        $loteSql,
                        $veterinarioSql,
                        $observacoesSql
                    );

                    if ($stmtInsert->execute()) {
                        $stmtInsert->close();
                        header('Location: registrar.php?sucesso=cadastro');
                        exit;
                    }

                    $erros[] = 'Erro ao registrar a vacinação: ' . $stmtInsert->error;
                    $stmtInsert->close();
                } else {
                    $erros[] = 'Erro ao preparar o cadastro da vacinação.';
                }
            }
        }
    }
} elseif ($modoEdicao) {
    // Carrega dados existentes no modo edição (GET ?id=).
    $stmtBuscaReg = $conexao->prepare('
        SELECT
            va.id,
            va.animal_id,
            va.data_aplicacao,
            va.data_proxima_dose,
            va.lote,
            va.observacoes,
            v.TipoVacina
        FROM vacinas_aplicadas va
        INNER JOIN vacinas v ON v.Vacinaid = va.vacina_id
        WHERE va.id = ?
        LIMIT 1
    ');

    if ($stmtBuscaReg) {
        $stmtBuscaReg->bind_param('i', $idEdicao);
        $stmtBuscaReg->execute();
        $resReg = $stmtBuscaReg->get_result();

        if ($resReg && ($registro = $resReg->fetch_assoc())) {
            $extras = extrairObservacoes($registro['observacoes'] ?? '');

            $form['animal_id']         = (string) $registro['animal_id'];
            $form['nome_vacina']       = (string) $registro['TipoVacina'];
            $form['data_aplicacao']    = (string) $registro['data_aplicacao'];
            $form['data_proxima_dose'] = (string) ($registro['data_proxima_dose'] ?? '');
            $form['numero_lote']       = (string) ($registro['lote'] ?? '');
            $form['fabricante']        = $extras['fabricante'];
            $form['observacoes']       = $extras['observacoes'];

            if ($extras['dose'] !== '') {
                if (in_array($extras['dose'], $dosesComuns, true)) {
                    $form['numero_dose'] = $extras['dose'];
                } else {
                    $form['numero_dose']       = 'outra';
                    $form['numero_dose_outra'] = $extras['dose'];
                }
            }
        } else {
            $erros[]    = 'Registro de vacinação não encontrado.';
            $modoEdicao = false;
            $idEdicao   = 0;
        }
        $stmtBuscaReg->close();
    } else {
        $erros[] = 'Erro ao consultar o registro de vacinação.';
    }
}

// Carregamento dos animais cadastrados com INNER JOIN em tutores.
$animaisQuery = $conexao->query("
    SELECT
        a.Animalid,
        a.Nome,
        a.Especie,
        a.Raca,
        t.nome AS tutor_nome
    FROM animais a
    INNER JOIN tutores t ON t.id = a.tutor_id
    WHERE a.ativo = 1
    ORDER BY a.Nome ASC
");

$erroBanco = !$animaisQuery ? $conexao->error : '';
$animais   = [];

if ($animaisQuery) {
    while ($row = $animaisQuery->fetch_assoc()) {
        $animais[] = $row;
    }
}

include '../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">
            <?= $modoEdicao ? 'Editar Vacinação' : 'Registrar Vacinação' ?>
            <?php if ($modoEdicao): ?>
                <span class="badge text-bg-warning ms-2 fs-6 align-middle">Edição #<?= (int) $idEdicao ?></span>
            <?php endif; ?>
        </h1>
        <p class="text-secondary mb-0">
            <?= $modoEdicao
                ? 'Atualize os dados da aplicação de vacina selecionada.'
                : 'Preencha os dados da aplicação para registrar uma nova dose no histórico do animal.' ?>
        </p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Voltar ao painel
    </a>
</div>

<?php if ($mensagemOk !== ''): ?>
    <div class="alert alert-success d-flex align-items-center mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2 flex-shrink-0"></i>
        <div><?= htmlspecialchars($mensagemOk) ?></div>
    </div>
<?php endif; ?>

<?php if (!empty($erros)): ?>
    <div class="alert alert-danger mb-4" role="alert">
        <strong>Não foi possível concluir a operação:</strong>
        <ul class="mb-0 mt-1">
            <?php foreach ($erros as $erro): ?>
                <li><?= htmlspecialchars($erro) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($erroBanco): ?>
    <div class="alert alert-danger">
        <strong>Erro ao carregar os animais cadastrados.</strong>
        Verifique se o banco de dados está configurado corretamente.
        <br><small><?= htmlspecialchars($erroBanco) ?></small>
    </div>
<?php else: ?>

    <?php if (empty($animais)): ?>
        <div class="alert alert-warning d-flex align-items-center mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 flex-shrink-0"></i>
            <div>
                Nenhum animal ativo com tutor vinculado foi encontrado. Cadastre o tutor e o animal antes de registrar uma vacinação.
            </div>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm <?= $modoEdicao ? 'border-warning' : '' ?>">
        <div class="card-body p-4">
            <form method="post" action="<?= $modoEdicao ? 'registrar.php?id=' . (int) $idEdicao : 'registrar.php' ?>">
                <?php if ($modoEdicao): ?>
                    <input type="hidden" name="id" value="<?= (int) $idEdicao ?>">
                <?php endif; ?>

                <div class="row g-3">

                    <div class="col-12">
                        <label for="animal_id" class="form-label">Animal <span class="text-danger">*</span></label>
                        <select name="animal_id" id="animal_id" class="form-select" required <?= empty($animais) ? 'disabled' : '' ?>>
                            <option value="">Selecione o animal e seu tutor...</option>
                            <?php foreach ($animais as $animal): ?>
                                <option
                                    value="<?= (int) $animal['Animalid'] ?>"
                                    <?= ((string) $animal['Animalid'] === $form['animal_id']) ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($animal['Nome']) ?>
                                    (<?= htmlspecialchars($animal['Especie']) ?><?= !empty($animal['Raca']) ? ' - ' . htmlspecialchars($animal['Raca']) : '' ?>)
                                    — Tutor: <?= htmlspecialchars($animal['tutor_nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="nome_vacina" class="form-label">Nome da vacina <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            name="nome_vacina"
                            id="nome_vacina"
                            class="form-control"
                            maxlength="100"
                            placeholder="Ex.: V10, Antirrábica, V4 Felina"
                            value="<?= htmlspecialchars($form['nome_vacina']) ?>"
                            required
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="numero_dose" class="form-label">Número da dose <span class="text-danger">*</span></label>
                        <select name="numero_dose" id="numero_dose" class="form-select" required>
                            <option value="">Selecione a dose...</option>
                            <?php foreach ($dosesComuns as $dose): ?>
                                <option
                                    value="<?= htmlspecialchars($dose) ?>"
                                    <?= ($form['numero_dose'] === $dose) ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($dose) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="outra" <?= ($form['numero_dose'] === 'outra') ? 'selected' : '' ?>>Outra...</option>
                        </select>
                        <div id="campo_outra_dose" class="mt-2 <?= ($form['numero_dose'] === 'outra') ? '' : 'd-none' ?>">
                            <label for="numero_dose_outra" class="form-label small text-secondary mb-1">Informe a dose</label>
                            <input
                                type="text"
                                name="numero_dose_outra"
                                id="numero_dose_outra"
                                class="form-control"
                                maxlength="50"
                                placeholder="Ex.: 4ª Dose, Reforço Semestral"
                                value="<?= htmlspecialchars($form['numero_dose_outra']) ?>"
                            >
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="data_aplicacao" class="form-label">Data da aplicação <span class="text-danger">*</span></label>
                        <input
                            type="date"
                            name="data_aplicacao"
                            id="data_aplicacao"
                            class="form-control"
                            value="<?= htmlspecialchars($form['data_aplicacao']) ?>"
                            required
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="data_proxima_dose" class="form-label">Data da próxima dose</label>
                        <input
                            type="date"
                            name="data_proxima_dose"
                            id="data_proxima_dose"
                            class="form-control"
                            value="<?= htmlspecialchars($form['data_proxima_dose']) ?>"
                        >
                        <div class="form-text">Opcional. Deixe em branco se não houver previsão de reforço.</div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="fabricante" class="form-label">Fabricante</label>
                        <input
                            type="text"
                            name="fabricante"
                            id="fabricante"
                            class="form-control"
                            maxlength="100"
                            placeholder="Ex.: Zoetis, MSD, Boehringer"
                            value="<?= htmlspecialchars($form['fabricante']) ?>"
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="numero_lote" class="form-label">Número do lote</label>
                        <input
                            type="text"
                            name="numero_lote"
                            id="numero_lote"
                            class="form-control"
                            maxlength="50"
                            placeholder="Ex.: L2026-01"
                            value="<?= htmlspecialchars($form['numero_lote']) ?>"
                        >
                    </div>

                    <div class="col-12">
                        <label for="observacoes" class="form-label">Observações</label>
                        <textarea
                            name="observacoes"
                            id="observacoes"
                            class="form-control"
                            rows="3"
                            placeholder="Informações adicionais sobre a aplicação, reações ou recomendações..."
                        ><?= htmlspecialchars($form['observacoes']) ?></textarea>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                        <button type="submit" class="btn btn-sistema" <?= empty($animais) ? 'disabled' : '' ?>>
                            <i class="bi bi-check-lg me-1"></i>
                            <?= $modoEdicao ? 'Salvar alterações' : 'Registrar vacinação' ?>
                        </button>
                        <?php if ($modoEdicao): ?>
                            <a href="registrar.php" class="btn btn-outline-primary">Novo registro</a>
                        <?php endif; ?>
                        <a href="index.php" class="btn btn-outline-secondary">Cancelar</a>
                    </div>

                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const selectDose = document.getElementById('numero_dose');
            const campoOutra = document.getElementById('campo_outra_dose');
            const inputOutra = document.getElementById('numero_dose_outra');

            if (!selectDose || !campoOutra || !inputOutra) {
                return;
            }

            function atualizarCampoDose() {
                const ehOutra = selectDose.value === 'outra';
                campoOutra.classList.toggle('d-none', !ehOutra);
                inputOutra.required = ehOutra;
                if (!ehOutra) {
                    inputOutra.value = '';
                }
            }

            selectDose.addEventListener('change', atualizarCampoDose);
            atualizarCampoDose();
        })();
    </script>

<?php endif; ?>

<?php include '../includes/rodape.php'; ?>
