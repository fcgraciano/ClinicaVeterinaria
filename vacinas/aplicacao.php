<?php
require_once __DIR__ . '/../includes/conexao.php';

$mensagem = isset($_GET['ok']) ? 'Aplicação registrada com triagem e peso.' : '';
$erro     = '';

$triagemOpcoes = ['Apta', 'Apta com restrição', 'Inapta'];

/**
 * Aceita "12,5" ou "12.5" e devolve float, ou null se inválido.
 */
function peso_para_float($valor)
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return null;
    }

    $valor = str_replace(' ', '', $valor);
    if (!preg_match('/^\d{1,3}(?:[.,]\d{1,2})?$/', $valor)) {
        return null;
    }

    return (float) str_replace(',', '.', $valor);
}

function data_valida_aplicacao($valor)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
        return false;
    }

    $data = DateTime::createFromFormat('!Y-m-d', $valor);

    return $data && $data->format('Y-m-d') === $valor;
}

$animais = $conexao->query('SELECT Animalid, Nome FROM animais ORDER BY Nome');
$animais = $animais ? $animais->fetch_all(MYSQLI_ASSOC) : [];

$vacinas = $conexao->query('
    SELECT Vacinaid, TipoVacina, DataValidade, QuantidadeLote
      FROM vacinas
     WHERE QuantidadeLote > 0
     ORDER BY DataValidade ASC, TipoVacina ASC
');
$vacinas = $vacinas ? $vacinas->fetch_all(MYSQLI_ASSOC) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $animalId    = (int) ($_POST['animal_id'] ?? 0);
    $vacinaId    = (int) ($_POST['vacina_id'] ?? 0);
    $aplicacao   = trim($_POST['data_aplicacao'] ?? '');
    $triagem     = trim($_POST['triagem'] ?? '');
    $peso        = peso_para_float($_POST['peso'] ?? '');
    $observacoes = trim($_POST['observacoes'] ?? '');

    // Validações feitas antes de qualquer gravação no banco.
    if ($animalId <= 0) {
        $erro = 'Selecione o animal.';
    } elseif ($vacinaId <= 0) {
        $erro = 'Selecione a vacina.';
    } elseif (!data_valida_aplicacao($aplicacao)) {
        $erro = 'Informe uma data de aplicação válida.';
    } elseif ($aplicacao > date('Y-m-d')) {
        $erro = 'A data da aplicação não pode ser futura.';
    } elseif ($triagem === '' || !in_array($triagem, $triagemOpcoes, true)) {
        $erro = 'Informe o resultado da triagem.';
    } elseif (mb_strlen($triagem) > 120) {
        $erro = 'A triagem deve ter no máximo 120 caracteres.';
    } elseif ($peso === null) {
        $erro = 'Informe o peso do animal em kg (ex.: 12,5).';
    } elseif ($peso <= 0 || $peso > 999.99) {
        $erro = 'O peso deve ser maior que zero e menor que 1000 kg.';
    } elseif (mb_strlen($observacoes) > 500) {
        $erro = 'As observações devem ter no máximo 500 caracteres.';
    } else {
        $stmtAnimal = $conexao->prepare('SELECT Animalid FROM animais WHERE Animalid = ?');
        $stmtAnimal->bind_param('i', $animalId);
        $stmtAnimal->execute();
        $animalExiste = $stmtAnimal->get_result()->fetch_assoc() !== null;
        $stmtAnimal->close();

        $stmtVacina = $conexao->prepare('
            SELECT Vacinaid, DataValidade, QuantidadeLote
              FROM vacinas
             WHERE Vacinaid = ?
        ');
        $stmtVacina->bind_param('i', $vacinaId);
        $stmtVacina->execute();
        $vacina = $stmtVacina->get_result()->fetch_assoc();
        $stmtVacina->close();

        if (!$animalExiste) {
            $erro = 'Animal não encontrado.';
        } elseif (!$vacina) {
            $erro = 'Vacina não encontrada.';
        } elseif ((int) $vacina['QuantidadeLote'] < 1) {
            $erro = 'O lote selecionado não tem mais estoque.';
        } elseif ($vacina['DataValidade'] < $aplicacao) {
            $erro = 'Este lote está vencido e não pode ser aplicado.';
        } else {
            $conexao->begin_transaction();

            try {
                $obs = $observacoes === '' ? null : $observacoes;

                // $aplicacao já foi validado com regex estrito YYYY-MM-DD.
                $stmt = $conexao->prepare("
                    INSERT INTO vacinas_aplicadas
                        (animal_id, vacina_id, data_aplicacao, triagem, peso, observacoes)
                    VALUES (?, ?, '$aplicacao', ?, ?, ?)
                ");
                $stmt->bind_param('iisds', $animalId, $vacinaId, $triagem, $peso, $obs);

                if (!$stmt->execute()) {
                    throw new Exception('Não foi possível salvar a aplicação.');
                }
                $stmt->close();

                $stmt = $conexao->prepare('
                    UPDATE vacinas
                       SET QuantidadeLote = QuantidadeLote - 1
                     WHERE Vacinaid = ?
                       AND QuantidadeLote >= 1
                       AND DataValidade >= ?
                ');
                $stmt->bind_param('is', $vacinaId, $aplicacao);

                if (!$stmt->execute()) {
                    throw new Exception('Não foi possível dar baixa no lote.');
                }
                if ($stmt->affected_rows !== 1) {
                    throw new Exception('O lote não está mais disponível. Tente novamente.');
                }
                $stmt->close();

                $conexao->commit();
                header('Location: aplicacao.php?ok=1');
                exit;
            } catch (Throwable $e) {
                $conexao->rollback();
                $erro = $e->getMessage();
            }
        }
    }
}

$recentes = $conexao->query('
    SELECT va.id, a.Nome AS animal, v.TipoVacina AS vacina,
           va.data_aplicacao, va.triagem, va.peso
      FROM vacinas_aplicadas va
      JOIN animais a ON a.Animalid = va.animal_id
      JOIN vacinas v ON v.Vacinaid = va.vacina_id
     ORDER BY va.id DESC
     LIMIT 10
');
$recentes = $recentes ? $recentes->fetch_all(MYSQLI_ASSOC) : [];

include '../includes/cabecalho.php';
?>

<h1 class="h3 mb-1">Registrar aplicação de vacina</h1>
<p class="text-secondary mb-4">A triagem e o peso são obrigatórios e validados antes de salvar.</p>

<?php if ($erro): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($erro) ?></div>
<?php endif; ?>
<?php if ($mensagem): ?>
    <div class="alert alert-success"><?= htmlspecialchars($mensagem) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-body">
                <form method="post" action="aplicacao.php" class="row g-3" novalidate>
                    <div class="col-12">
                        <label for="animal_id" class="form-label">Animal</label>
                        <select class="form-select" id="animal_id" name="animal_id" required>
                            <option value="">Selecione o animal...</option>
                            <?php foreach ($animais as $animal): ?>
                                <option value="<?= (int) $animal['Animalid'] ?>"
                                    <?= ((int) ($_POST['animal_id'] ?? 0) === (int) $animal['Animalid']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($animal['Nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="vacina_id" class="form-label">Vacina / lote</label>
                        <select class="form-select" id="vacina_id" name="vacina_id" required>
                            <option value="">Selecione o lote...</option>
                            <?php foreach ($vacinas as $vacina): ?>
                                <option value="<?= (int) $vacina['Vacinaid'] ?>"
                                    <?= ((int) ($_POST['vacina_id'] ?? 0) === (int) $vacina['Vacinaid']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($vacina['TipoVacina']) ?>
                                    — validade <?= date('d/m/Y', strtotime($vacina['DataValidade'])) ?>
                                    (<?= (int) $vacina['QuantidadeLote'] ?> doses)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="data_aplicacao" class="form-label">Data da aplicação</label>
                        <input type="date" class="form-control" id="data_aplicacao" name="data_aplicacao"
                               required value="<?= htmlspecialchars($_POST['data_aplicacao'] ?? date('Y-m-d')) ?>">
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="peso" class="form-label">Peso (kg)</label>
                        <input type="text" class="form-control" id="peso" name="peso"
                               inputmode="decimal" placeholder="Ex.: 12,5" required
                               value="<?= htmlspecialchars($_POST['peso'] ?? '') ?>">
                    </div>

                    <div class="col-12">
                        <label for="triagem" class="form-label">Triagem (screening)</label>
                        <select class="form-select" id="triagem" name="triagem" required>
                            <option value="">Selecione o resultado...</option>
                            <?php foreach ($triagemOpcoes as $opcao): ?>
                                <option value="<?= htmlspecialchars($opcao) ?>"
                                    <?= (($_POST['triagem'] ?? '') === $opcao) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($opcao) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="observacoes" class="form-label">Observações (opcional)</label>
                        <textarea class="form-control" id="observacoes" name="observacoes" rows="3"
                                  maxlength="500"><?= htmlspecialchars($_POST['observacoes'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-sistema w-100">
                            <i class="bi bi-check2-circle me-1"></i> Salvar aplicação
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card">
            <div class="card-body">
                <h2 class="h6">Últimas aplicações</h2>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Animal</th>
                                <th>Vacina</th>
                                <th>Triagem</th>
                                <th class="text-end">Peso</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (count($recentes) === 0): ?>
                            <tr><td colspan="5" class="text-center text-secondary py-4">Nenhuma aplicação registrada.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentes as $r): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($r['data_aplicacao'])) ?></td>
                                    <td><?= htmlspecialchars($r['animal']) ?></td>
                                    <td><?= htmlspecialchars($r['vacina']) ?></td>
                                    <td><?= htmlspecialchars($r['triagem'] ?? '') ?></td>
                                    <td class="text-end"><?= $r['peso'] !== null ? number_format((float) $r['peso'], 2, ',', '') . ' kg' : '-' ?></td>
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

<?php include '../includes/rodape.php'; ?>
