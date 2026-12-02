<?php
require_once __DIR__ . '/../includes/autenticacao.php';
exigir_login();
require_once __DIR__ . '/../includes/conexao.php';

if (empty($_SESSION['csrf_token_vacinas'])) {
    $_SESSION['csrf_token_vacinas'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token_vacinas'];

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
 * Calcula a situação visual da vacinação com base na data da próxima dose.
 */
function classificarSituacao(?string $dataProximaDose): array
{
    if ($dataProximaDose === null || $dataProximaDose === '') {
        return ['texto' => 'Sem reforço', 'classe' => 'secondary'];
    }

    $hoje   = date('Y-m-d');
    $limite = date('Y-m-d', strtotime('+30 days'));

    if ($dataProximaDose < $hoje) {
        return ['texto' => 'Atrasada', 'classe' => 'danger'];
    }
    if ($dataProximaDose <= $limite) {
        return ['texto' => 'Próxima (até 30 dias)', 'classe' => 'warning'];
    }

    return ['texto' => 'Em dia', 'classe' => 'success'];
}

$busca  = trim((string) ($_GET['busca'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$statusPermitidos = ['atrasadas', 'proximas', 'em_dia', 'sem_reforco'];
if ($status !== '' && !in_array($status, $statusPermitidos, true)) {
    $status = '';
}

$erros      = [];
$mensagemOk = '';

if (($_GET['sucesso'] ?? '') === 'excluido') {
    $mensagemOk = 'Registro de vacinação excluído com sucesso.';
}

// Exclusão permitida apenas via POST com validação de CSRF e ID.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $tokenRecebido = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $tokenRecebido)) {
        $erros[] = 'Token de segurança inválido. Recarregue a página e tente novamente.';
    } else {
        $excluirId = filter_var($_POST['excluir_id'] ?? null, FILTER_VALIDATE_INT);
        if ($excluirId === false || $excluirId <= 0) {
            $erros[] = 'Identificador inválido para exclusão.';
        } else {
            $stmtDelete = $conexao->prepare('DELETE FROM vacinas_aplicadas WHERE id = ? LIMIT 1');
            if ($stmtDelete) {
                $stmtDelete->bind_param('i', $excluirId);
                if ($stmtDelete->execute()) {
                    $afetados = $stmtDelete->affected_rows;
                    $stmtDelete->close();

                    if ($afetados > 0) {
                        $paramsRedirect = ['sucesso' => 'excluido'];
                        if ($busca !== '') {
                            $paramsRedirect['busca'] = $busca;
                        }
                        if ($status !== '') {
                            $paramsRedirect['status'] = $status;
                        }
                        header('Location: historico.php?' . http_build_query($paramsRedirect));
                        exit;
                    }

                    $erros[] = 'Registro de vacinação não encontrado.';
                } else {
                    $erros[] = 'Erro ao excluir o registro: ' . $stmtDelete->error;
                    $stmtDelete->close();
                }
            } else {
                $erros[] = 'Erro ao preparar a exclusão do registro.';
            }
        }
    }
}

// Montagem da consulta com JOIN entre vacinas_aplicadas, animais, tutores e vacinas.
$condicoes = ["va.status = 'ativa'"];
$tipos     = '';
$valores   = [];

if ($busca !== '') {
    $condicoes[] = '(a.Nome LIKE ? OR t.nome LIKE ? OR v.TipoVacina LIKE ?)';
    $termoLike   = '%' . $busca . '%';
    $tipos      .= 'sss';
    $valores[]   = $termoLike;
    $valores[]   = $termoLike;
    $valores[]   = $termoLike;
}

if ($status === 'atrasadas') {
    $condicoes[] = 'va.data_proxima_dose IS NOT NULL AND va.data_proxima_dose < CURDATE()';
} elseif ($status === 'proximas') {
    $condicoes[] = 'va.data_proxima_dose IS NOT NULL AND va.data_proxima_dose BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
} elseif ($status === 'em_dia') {
    $condicoes[] = 'va.data_proxima_dose IS NOT NULL AND va.data_proxima_dose > DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
} elseif ($status === 'sem_reforco') {
    $condicoes[] = 'va.data_proxima_dose IS NULL';
}

$sql = '
    SELECT
        va.id,
        va.data_aplicacao,
        va.data_proxima_dose,
        va.lote,
        va.observacoes,
        a.Nome       AS animal_nome,
        a.Especie    AS animal_especie,
        t.nome       AS tutor_nome,
        v.TipoVacina AS vacina_nome
    FROM vacinas_aplicadas va
    INNER JOIN animais a ON a.Animalid = va.animal_id
    INNER JOIN tutores t ON t.id = a.tutor_id
    INNER JOIN vacinas v ON v.Vacinaid = va.vacina_id
    WHERE ' . implode(' AND ', $condicoes) . '
    ORDER BY va.data_aplicacao DESC, va.id DESC
';

$registros = [];
$erroBanco = '';

$stmtLista = $conexao->prepare($sql);
if ($stmtLista) {
    if ($tipos !== '') {
        $stmtLista->bind_param($tipos, ...$valores);
    }
    if ($stmtLista->execute()) {
        $resultado = $stmtLista->get_result();
        while ($row = $resultado->fetch_assoc()) {
            $registros[] = $row;
        }
    } else {
        $erroBanco = $stmtLista->error;
    }
    $stmtLista->close();
} else {
    $erroBanco = $conexao->error;
}

include '../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Carteira e Histórico de Vacinas</h1>
        <p class="text-secondary mb-0">
            Consulte todas as vacinas aplicadas, filtre por situação e gerencie os registros.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="registrar.php" class="btn btn-sistema">
            <i class="bi bi-plus-lg me-1"></i> Nova vacinação
        </a>
        <a href="index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Voltar ao painel
        </a>
    </div>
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

<?php if ($erroBanco !== ''): ?>
    <div class="alert alert-danger">
        <strong>Erro ao consultar o histórico de vacinas.</strong>
        Verifique se o banco de dados está configurado corretamente.
        <br><small><?= htmlspecialchars($erroBanco) ?></small>
    </div>
<?php else: ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="get" action="historico.php" class="row g-3 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="busca" class="form-label">Buscar por animal, tutor ou vacina</label>
                    <input
                        type="text"
                        name="busca"
                        id="busca"
                        class="form-control"
                        placeholder="Digite o nome do animal, tutor ou vacina..."
                        value="<?= htmlspecialchars($busca) ?>"
                    >
                </div>

                <div class="col-12 col-md-4">
                    <label for="status" class="form-label">Situação</label>
                    <select name="status" id="status" class="form-select">
                        <option value="" <?= ($status === '') ? 'selected' : '' ?>>Todas as situações</option>
                        <option value="atrasadas" <?= ($status === 'atrasadas') ? 'selected' : '' ?>>Atrasadas</option>
                        <option value="proximas" <?= ($status === 'proximas') ? 'selected' : '' ?>>Próximas (até 30 dias)</option>
                        <option value="em_dia" <?= ($status === 'em_dia') ? 'selected' : '' ?>>Em dia (acima de 30 dias)</option>
                        <option value="sem_reforco" <?= ($status === 'sem_reforco') ? 'selected' : '' ?>>Sem reforço</option>
                    </select>
                </div>

                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sistema flex-grow-1">
                        <i class="bi bi-search me-1"></i> Filtrar
                    </button>
                    <?php if ($busca !== '' || $status !== ''): ?>
                        <a href="historico.php" class="btn btn-outline-secondary" title="Limpar filtros">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle bg-white shadow-sm">
            <thead class="table-light">
                <tr>
                    <th>Animal</th>
                    <th>Tutor</th>
                    <th>Vacina</th>
                    <th>Aplicação</th>
                    <th>Dose</th>
                    <th>Fabricante</th>
                    <th>Lote</th>
                    <th>Próxima dose</th>
                    <th>Situação</th>
                    <th class="text-end">Ações</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($registros)): ?>
                <tr>
                    <td colspan="10" class="text-center text-secondary py-4">
                        Nenhum registro de vacinação encontrado para os filtros informados.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($registros as $reg): ?>
                    <?php
                    $extras   = extrairObservacoes($reg['observacoes'] ?? '');
                    $situacao = classificarSituacao($reg['data_proxima_dose'] ?? null);
                    $queryVolta = array_filter([
                        'busca'  => $busca,
                        'status' => $status,
                    ], static fn ($v) => $v !== '');
                    $actionExcluir = 'historico.php' . (!empty($queryVolta) ? '?' . http_build_query($queryVolta) : '');
                    ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($reg['animal_nome']) ?></strong>
                            <br><small class="text-secondary"><?= htmlspecialchars($reg['animal_especie']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($reg['tutor_nome']) ?></td>
                        <td><?= htmlspecialchars($reg['vacina_nome']) ?></td>
                        <td><?= date('d/m/Y', strtotime($reg['data_aplicacao'])) ?></td>
                        <td><?= $extras['dose'] !== '' ? htmlspecialchars($extras['dose']) : '<span class="text-secondary">—</span>' ?></td>
                        <td><?= $extras['fabricante'] !== '' ? htmlspecialchars($extras['fabricante']) : '<span class="text-secondary">—</span>' ?></td>
                        <td><?= !empty($reg['lote']) ? htmlspecialchars($reg['lote']) : '<span class="text-secondary">—</span>' ?></td>
                        <td>
                            <?php if (!empty($reg['data_proxima_dose'])): ?>
                                <?= date('d/m/Y', strtotime($reg['data_proxima_dose'])) ?>
                            <?php else: ?>
                                <span class="text-secondary">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge text-bg-<?= $situacao['classe'] ?>">
                                <?= htmlspecialchars($situacao['texto']) ?>
                            </span>
                        </td>
                        <td class="text-end text-nowrap">
                            <a
                                href="registrar.php?id=<?= (int) $reg['id'] ?>"
                                class="btn btn-sm btn-outline-primary"
                                title="Editar vacinação"
                            >
                                <i class="bi bi-pencil"></i>
                            </a>

                            <form
                                method="post"
                                action="<?= htmlspecialchars($actionExcluir) ?>"
                                class="d-inline"
                                onsubmit="return confirm('Tem certeza que deseja excluir este registro de vacinação?');"
                            >
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="excluir_id" value="<?= (int) $reg['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir vacinação">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php endif; ?>

<?php include '../includes/rodape.php'; ?>
