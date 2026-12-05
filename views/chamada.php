<?php
require_once __DIR__ . '/../helpers/categoria_embaixador.php';

$dataChamada = $_GET['data'] ?? date('Y-m-d');
$dataValida = is_string($dataChamada)
    ? DateTime::createFromFormat('!Y-m-d', $dataChamada)
    : false;

if (!$dataValida || $dataValida->format('Y-m-d') !== $dataChamada) {
    $dataChamada = date('Y-m-d');
    $mensagemErro = 'A data informada é inválida.';
}

$dataExibicao = DateTime::createFromFormat('!Y-m-d', $dataChamada)->format('d/m/Y');
$tokenCsrf = $_SESSION['csrf_chamada'] ?? bin2hex(random_bytes(32));
$_SESSION['csrf_chamada'] = $tokenCsrf;
$flashChamada = $_SESSION['flash_chamada'] ?? null;
unset($_SESSION['flash_chamada']);

$pdo = $embaixada->pdo();
$consultaChamada = $pdo->prepare('SELECT id_chamada FROM chamadas WHERE data_chamada = :data');
$consultaChamada->execute([':data' => $dataChamada]);
$chamada = $consultaChamada->fetch();
$chamadaSalva = $chamada !== false;

if ($chamadaSalva) {
    $consultaPessoas = $pdo->prepare("
        SELECT cp.id_pessoa, cp.nome_pessoa AS nome, cp.tipo_pessoa AS tipo, cp.presente, p.data_nascimento, p.foto, 1 AS ja_salvo
        FROM chamada_presencas cp
        LEFT JOIN pessoas p ON p.id_pessoa = cp.id_pessoa
        WHERE cp.id_chamada = :id_chamada
    ");
    $consultaPessoas->execute([':id_chamada' => $chamada['id_chamada']]);
    $pessoas = $consultaPessoas->fetchAll();

    $idsJaSalvos = [];
    foreach ($pessoas as $pessoa) {
        $idsJaSalvos[(int) $pessoa['id_pessoa']] = true;
    }

    $pessoasAtivas = $pdo->query("
        SELECT id_pessoa, nome, tipo, data_nascimento, foto, 0 AS presente, 0 AS ja_salvo
        FROM pessoas
        WHERE status = 'ativo' AND tipo = 'embaixador'
    ")->fetchAll();
    foreach ($pessoasAtivas as $pessoa) {
        if (!isset($idsJaSalvos[(int) $pessoa['id_pessoa']])) {
            $pessoas[] = $pessoa;
        }
    }

    usort($pessoas, function ($a, $b) {
        $comparacao = strnatcasecmp($a['nome'], $b['nome']);
        return $comparacao !== 0 ? $comparacao : ((int) $a['id_pessoa'] <=> (int) $b['id_pessoa']);
    });
} else {
    $pessoas = $embaixada->list("
        SELECT id_pessoa, nome, tipo, data_nascimento, foto, 0 AS presente, 0 AS ja_salvo
        FROM pessoas
        WHERE status = 'ativo' AND tipo = 'embaixador'
        ORDER BY nome ASC
    ");
}

$novosNaLista = $chamadaSalva
    ? count(array_filter($pessoas, function ($pessoa) {
        return (int) $pessoa['ja_salvo'] === 0;
    }))
    : 0;
$quantidadePresentes = count(array_filter($pessoas, function ($pessoa) {
    return (int) $pessoa['presente'] === 1;
}));
?>

<style>
    .attendance-row {
        display: flex;
        align-items: center;
        gap: 1rem;
        min-height: 3.5rem;
        padding: .65rem 1rem;
        border-bottom: 1px solid #e9ecef;
        cursor: pointer;
    }

    .attendance-row:last-child {
        border-bottom: 0;
    }

    .attendance-row:hover {
        background: #f8f9fa;
    }

    .attendance-row input {
        width: 1.25rem;
        height: 1.25rem;
        flex: 0 0 auto;
    }

    .attendance-print-mark {
        display: none;
    }

    @media print {
        body {
            background: #fff !important;
        }

        nav,
        .no-print,
        footer {
            display: none !important;
        }

        main.container {
            width: 100%;
            max-width: none;
            padding: 0 !important;
        }

        .card {
            box-shadow: none !important;
            border: 1px solid #dee2e6 !important;
        }

        .attendance-row {
            min-height: 2.8rem;
            break-inside: avoid;
        }

        .attendance-row input,
        .attendance-row input[name="participantes[]"] {
            display: none;
        }

        .attendance-print-mark {
            display: inline-flex;
            width: 1.1rem;
            height: 1.1rem;
            border: 1px solid #333;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }

        .attendance-row.is-present .attendance-print-mark::after {
            content: "X";
            font-size: .8rem;
            font-weight: 700;
        }
    }
</style>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div>
        <h1 class="page-title mb-1">Chamada da reunião</h1>
        <p class="text-muted mb-0">Leia os nomes e marque quem está presente.</p>
        <small class="text-muted">Data da chamada: <?php echo htmlspecialchars($dataExibicao, ENT_QUOTES, 'UTF-8'); ?></small>
        <div class="small mt-1">
            <?php if ($chamadaSalva): ?>
                <span class="text-success"><i class="bi bi-check-circle"></i> Chamada salva</span>
            <?php else: ?>
                <span class="text-muted">Ainda não salva</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
        <?php if ($chamadaSalva): ?>
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#confirmarExclusaoChamada">
                <i class="bi bi-trash"></i> Excluir chamada
            </button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">
            <i class="bi bi-printer"></i> Imprimir lista
        </button>
    </div>
</div>

<?php if ($chamadaSalva): ?>
    <div class="modal fade" id="confirmarExclusaoChamada" tabindex="-1" aria-labelledby="tituloConfirmarExclusaoChamada" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="tituloConfirmarExclusaoChamada">Excluir chamada?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    Tem certeza que deseja excluir a chamada de <strong><?php echo htmlspecialchars($dataExibicao, ENT_QUOTES, 'UTF-8'); ?></strong>?
                    As presenças registradas também serão excluídas. Esta ação não pode ser desfeita.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <form method="post" action="controllers/chamada/excluir.php">
                        <input type="hidden" name="data_chamada" value="<?php echo htmlspecialchars($dataChamada, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8'); ?>">
                        <button type="submit" class="btn btn-danger">Excluir chamada</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($mensagemErro)): ?>
    <div class="alert alert-warning"><?php echo htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>
<?php if (is_array($flashChamada)): ?>
    <div class="alert alert-<?php echo $flashChamada['tipo'] === 'sucesso' ? 'success' : 'danger'; ?>">
        <?php echo htmlspecialchars($flashChamada['mensagem'], ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>
<?php if ($novosNaLista > 0): ?>
    <div class="alert alert-info">
        <?php echo $novosNaLista; ?> embaixador(es) ativo(s) cadastrado(s) depois desta chamada foram incluídos desmarcados. Marque as presenças e salve para adicioná-los ao histórico.
    </div>
<?php endif; ?>

<form method="get" action="index.php" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
    <input type="hidden" name="pagina" value="chamada">
    <div>
        <label for="attendance-date" class="form-label mb-1">Escolher data da reunião</label>
        <input type="date" class="form-control" id="attendance-date" name="data" value="<?php echo htmlspecialchars($dataChamada, ENT_QUOTES, 'UTF-8'); ?>" required>
    </div>
    <button type="submit" class="btn btn-outline-primary">Abrir chamada</button>
</form>

<form method="post" action="controllers/chamada/salvar.php" id="attendance-form">
    <input type="hidden" name="data_chamada" value="<?php echo htmlspecialchars($dataChamada, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8'); ?>">

    <div class="row g-3 mb-3 no-print">
        <div class="col-sm-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Pessoas na lista</div>
                    <div class="fs-3 fw-bold" id="total-count"><?php echo count($pessoas); ?></div>
                </div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Presentes</div>
                    <div class="fs-3 fw-bold text-success" id="present-count"><?php echo $quantidadePresentes; ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3 no-print">
        <div class="input-group flex-grow-1" style="max-width: 28rem;">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="search" class="form-control" id="attendance-search" placeholder="Buscar pessoa pelo nome" aria-label="Buscar pessoa pelo nome">
        </div>
        <button type="button" class="btn btn-outline-success" id="mark-all">Marcar todos</button>
        <button type="button" class="btn btn-outline-secondary" id="clear-all">Limpar marcações</button>
    </div>

    <div class="card mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Lista de participantes</strong>
            <span class="text-muted small"><?php echo count($pessoas); ?> pessoa(s)</span>
        </div>
        <div id="attendance-list">
            <?php if (empty($pessoas)): ?>
                <p class="text-center text-muted py-4 mb-0">Não há participantes nesta chamada.</p>
            <?php else: ?>
                <?php foreach ($pessoas as $pessoa): ?>
                    <?php
                    $idPessoa = (int) $pessoa['id_pessoa'];
                    $nome = htmlspecialchars($pessoa['nome'] ?? '', ENT_QUOTES, 'UTF-8');
                    $tipo = htmlspecialchars(ucfirst(str_replace('_', ' ', $pessoa['tipo'] ?? '')), ENT_QUOTES, 'UTF-8');
                    $presente = (int) $pessoa['presente'] === 1;
                    $novoNaLista = $chamadaSalva && (int) $pessoa['ja_salvo'] === 0;
                    $categoria = obterCategoriaEmbaixador($pessoa['data_nascimento'] ?? null, $dataChamada);
                    ?>
                    <label class="attendance-row<?php echo $presente ? ' is-present' : ''; ?>" data-name="<?php echo $nome; ?>">
                        <input type="hidden" name="participantes[]" value="<?php echo $idPessoa; ?>">
                        <input class="form-check-input attendance-checkbox" type="checkbox" name="presentes[]" value="<?php echo $idPessoa; ?>" aria-label="Marcar <?php echo $nome; ?> como presente"<?php echo $presente ? ' checked' : ''; ?>>
                        <span class="attendance-print-mark" aria-hidden="true"></span>
                        <?php if (!empty($pessoa['foto'])): ?>
                            <img
                                src="<?php echo htmlspecialchars($pessoa['foto'], ENT_QUOTES, 'UTF-8'); ?>"
                                alt=""
                                class="rounded-circle object-fit-cover"
                                width="36"
                                height="36"
                            >
                        <?php endif; ?>
                        <span class="flex-grow-1"><?php echo $nome; ?></span>
                        <?php if ($novoNaLista): ?>
                            <span class="badge text-bg-info">Novo na lista</span>
                        <?php endif; ?>
                        <span class="badge text-bg-primary"><?php echo htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="badge text-bg-light"><?php echo $tipo; ?></span>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div id="empty-search" class="text-center text-muted py-4 d-none">Nenhuma pessoa encontrada.</div>
    </div>

    <div class="d-flex justify-content-end no-print">
        <button type="submit" class="btn btn-success">
            <i class="bi bi-save"></i> Salvar chamada
        </button>
    </div>
</form>

<script>
    (function () {
        const dateInput = document.getElementById('attendance-date');
        const checkboxes = Array.from(document.querySelectorAll('.attendance-checkbox'));
        const presentCount = document.getElementById('present-count');
        const search = document.getElementById('attendance-search');
        const rows = Array.from(document.querySelectorAll('.attendance-row'));
        const emptySearch = document.getElementById('empty-search');

        dateInput.addEventListener('change', function () {
            if (dateInput.value) {
                dateInput.form.submit();
            }
        });

        function updateCount() {
            presentCount.textContent = checkboxes.filter((checkbox) => checkbox.checked).length;
            checkboxes.forEach((checkbox) => {
                checkbox.closest('.attendance-row').classList.toggle('is-present', checkbox.checked);
            });
        }

        checkboxes.forEach((checkbox) => checkbox.addEventListener('change', updateCount));

        document.getElementById('mark-all').addEventListener('click', function () {
            checkboxes.forEach((checkbox) => {
                if (!checkbox.closest('.attendance-row').hidden) {
                    checkbox.checked = true;
                }
            });
            updateCount();
        });

        document.getElementById('clear-all').addEventListener('click', function () {
            checkboxes.forEach((checkbox) => {
                checkbox.checked = false;
            });
            updateCount();
        });

        search.addEventListener('input', function () {
            const query = search.value.trim().toLocaleLowerCase('pt-BR');
            let visibleCount = 0;

            rows.forEach((row) => {
                row.hidden = !row.dataset.name.toLocaleLowerCase('pt-BR').includes(query);
                if (!row.hidden) {
                    visibleCount++;
                }
            });

            emptySearch.classList.toggle('d-none', visibleCount > 0 || rows.length === 0);
        });
    })();
</script>
