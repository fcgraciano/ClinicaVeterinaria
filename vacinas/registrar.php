<?php
require_once __DIR__ . '/../includes/conexao.php';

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

$dosesComuns = [
    '1ª Dose',
    '2ª Dose',
    '3ª Dose',
    'Reforço Anual',
    'Dose Única',
];

include '../includes/cabecalho.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Registrar Vacinação</h1>
        <p class="text-secondary mb-0">
            Preencha os dados da aplicação para registrar uma nova dose no histórico do animal.
        </p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Voltar ao painel
    </a>
</div>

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

    <div class="card shadow-sm">
        <div class="card-body p-4">
            <form method="post" action="">
                <div class="row g-3">

                    <div class="col-12">
                        <label for="animal_id" class="form-label">Animal <span class="text-danger">*</span></label>
                        <select name="animal_id" id="animal_id" class="form-select" required <?= empty($animais) ? 'disabled' : '' ?>>
                            <option value="">Selecione o animal e seu tutor...</option>
                            <?php foreach ($animais as $animal): ?>
                                <option value="<?= (int) $animal['Animalid'] ?>">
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
                            required
                        >
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="numero_dose" class="form-label">Número da dose <span class="text-danger">*</span></label>
                        <select name="numero_dose" id="numero_dose" class="form-select" required>
                            <option value="">Selecione a dose...</option>
                            <?php foreach ($dosesComuns as $dose): ?>
                                <option value="<?= htmlspecialchars($dose) ?>"><?= htmlspecialchars($dose) ?></option>
                            <?php endforeach; ?>
                            <option value="outra">Outra...</option>
                        </select>
                        <div id="campo_outra_dose" class="mt-2 d-none">
                            <label for="numero_dose_outra" class="form-label small text-secondary mb-1">Informe a dose</label>
                            <input
                                type="text"
                                name="numero_dose_outra"
                                id="numero_dose_outra"
                                class="form-control"
                                maxlength="50"
                                placeholder="Ex.: 4ª Dose, Reforço Semestral"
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
                            value="<?= date('Y-m-d') ?>"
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
                        ></textarea>
                    </div>

                    <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                        <button type="submit" class="btn btn-sistema" <?= empty($animais) ? 'disabled' : '' ?>>
                            <i class="bi bi-check-lg me-1"></i> Registrar vacinação
                        </button>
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
