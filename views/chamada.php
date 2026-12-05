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
    }

    .attendance-row:last-child {
        border-bottom: 0;
    }

    .attendance-row:hover {
        background: #f8f9fa;
    }

    .attendance-presence {
        display: flex;
        align-items: center;
        gap: .4rem;
        flex: 0 0 auto;
    }

    .attendance-presence input {
        width: 1.25rem;
        height: 1.25rem;
        flex: 0 0 auto;
    }

    .attendance-photo-button {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        width: 3rem;
        height: 3rem;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: transparent;
        cursor: pointer;
    }

    .attendance-photo-image,
    .attendance-photo-placeholder {
        width: 100%;
        height: 100%;
        border-radius: 50%;
        object-fit: cover;
    }

    .attendance-photo-placeholder {
        display: flex;
        align-items: center;
        justify-content: center;
        background: #e9ecef;
        color: #6c757d;
        font-size: 2rem;
    }

    .attendance-photo-camera {
        position: absolute;
        right: -2px;
        bottom: -2px;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 1.35rem;
        height: 1.35rem;
        border-radius: 50%;
        background: #0d6efd;
        color: #fff;
        font-size: .75rem;
    }

    .attendance-photo-status {
        min-width: 5rem;
        font-size: .75rem;
    }

    .attendance-photo-status:empty {
        display: none;
    }

    .attendance-photo-button:disabled {
        opacity: .6;
        cursor: wait;
    }

    #attendance-list.attendance-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
        gap: .75rem;
        padding: .75rem;
    }

    .attendance-grid .attendance-row {
        min-height: 14rem;
        flex-direction: column;
        align-items: center;
        gap: .45rem;
        padding: 1rem .75rem;
        border: 1px solid #dee2e6;
        border-radius: .75rem;
        text-align: center;
    }

    .attendance-grid .attendance-row.is-present {
        border-color: #198754;
        background: #f0fff4;
    }

    .attendance-grid .attendance-photo-button {
        width: 6rem;
        height: 6rem;
        order: 1;
    }

    .attendance-grid .attendance-photo-placeholder {
        font-size: 4rem;
    }

    .attendance-grid .attendance-name {
        min-height: 2.5rem;
        flex-grow: 0 !important;
        font-weight: 600;
        order: 2;
    }

    .attendance-grid .attendance-badges {
        order: 3;
    }

    .attendance-grid .attendance-presence {
        margin-top: auto;
        order: 4;
    }

    .attendance-grid .attendance-photo-status {
        order: 5;
    }

    .attendance-badges {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: .35rem;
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

        #attendance-list.attendance-grid {
            display: block;
            padding: 0;
        }

        .attendance-grid .attendance-row {
            min-height: 2.8rem;
            flex-direction: row;
            align-items: center;
            gap: 1rem;
            padding: .65rem 1rem;
            border: 0;
            border-bottom: 1px solid #e9ecef;
            border-radius: 0;
            text-align: left;
        }

        .attendance-grid .attendance-photo-button {
            width: 3rem;
            height: 3rem;
        }

        .attendance-grid .attendance-name {
            min-height: 0;
            flex-grow: 1 !important;
            font-weight: 400;
        }

        .attendance-row input,
        .attendance-presence {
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
        <div class="btn-group" role="group" aria-label="Modo de exibição da chamada">
            <button type="button" class="btn btn-outline-primary active" data-attendance-view="list" aria-pressed="true">
                <i class="bi bi-list-ul"></i> Lista
            </button>
            <button type="button" class="btn btn-outline-primary" data-attendance-view="grid" aria-pressed="false">
                <i class="bi bi-grid-3x3-gap"></i> Carômetro
            </button>
        </div>
        <button type="button" class="btn btn-outline-success" id="mark-all">Marcar todos</button>
        <button type="button" class="btn btn-outline-secondary" id="clear-all">Limpar marcações</button>
    </div>

    <div class="card mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong>Participantes</strong>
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
                    <div class="attendance-row<?php echo $presente ? ' is-present' : ''; ?>" data-name="<?php echo $nome; ?>">
                        <input type="hidden" name="participantes[]" value="<?php echo $idPessoa; ?>">
                        <span class="attendance-print-mark" aria-hidden="true"></span>
                        <button
                            type="button"
                            class="attendance-photo-button"
                            aria-label="Tirar ou atualizar a foto de <?php echo $nome; ?>"
                            title="Tirar ou atualizar foto"
                        >
                            <?php if (!empty($pessoa['foto'])): ?>
                                <img src="<?php echo htmlspecialchars($pessoa['foto'], ENT_QUOTES, 'UTF-8'); ?>" alt="" class="attendance-photo-image">
                            <?php else: ?>
                                <span class="attendance-photo-placeholder"><i class="bi bi-person-circle" aria-hidden="true"></i></span>
                            <?php endif; ?>
                            <span class="attendance-photo-camera no-print" aria-hidden="true"><i class="bi bi-camera-fill"></i></span>
                        </button>
                        <input
                            type="file"
                            class="d-none attendance-photo-input"
                            accept="image/*"
                            capture="environment"
                            data-id-pessoa="<?php echo $idPessoa; ?>"
                            aria-label="Foto de <?php echo $nome; ?>"
                        >
                        <span class="attendance-photo-status no-print" aria-live="polite"></span>
                        <div class="attendance-presence">
                            <input
                                id="attendance-presence-<?php echo $idPessoa; ?>"
                                class="form-check-input attendance-checkbox"
                                type="checkbox"
                                name="presentes[]"
                                value="<?php echo $idPessoa; ?>"
                                aria-label="Marcar <?php echo $nome; ?> como presente"<?php echo $presente ? ' checked' : ''; ?>
                            >
                            <label for="attendance-presence-<?php echo $idPessoa; ?>" class="mb-0">Presente</label>
                        </div>
                        <span class="flex-grow-1 attendance-name"><?php echo $nome; ?></span>
                        <div class="attendance-badges">
                            <?php if ($novoNaLista): ?>
                                <span class="badge text-bg-info">Novo na lista</span>
                            <?php endif; ?>
                            <span class="badge text-bg-primary"><?php echo htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="badge text-bg-light"><?php echo $tipo; ?></span>
                        </div>
                    </div>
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
        const attendanceList = document.getElementById('attendance-list');
        const viewButtons = Array.from(document.querySelectorAll('[data-attendance-view]'));
        const photoInputs = Array.from(document.querySelectorAll('.attendance-photo-input'));
        const csrfToken = document.querySelector('#attendance-form input[name="csrf_token"]').value;

        dateInput.addEventListener('change', function () {
            if (dateInput.value) {
                dateInput.form.submit();
            }
        });

        function setAttendanceView(view) {
            attendanceList.classList.toggle('attendance-grid', view === 'grid');
            viewButtons.forEach((button) => {
                const selected = button.dataset.attendanceView === view;
                button.classList.toggle('active', selected);
                button.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });
        }

        viewButtons.forEach((button) => {
            button.addEventListener('click', function () {
                setAttendanceView(button.dataset.attendanceView);
            });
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

        photoInputs.forEach((input) => {
            const participante = input.closest('.attendance-row');
            const botaoFoto = participante.querySelector('.attendance-photo-button');
            botaoFoto.addEventListener('click', function () {
                input.click();
            });

            input.addEventListener('change', async function () {
                const arquivo = input.files[0];
                if (!arquivo) {
                    return;
                }

                const statusFoto = participante.querySelector('.attendance-photo-status');
                const dados = new FormData();
                dados.append('id_pessoa', input.dataset.idPessoa);
                dados.append('csrf_token', csrfToken);
                dados.append('foto', arquivo, arquivo.name);

                botaoFoto.disabled = true;
                statusFoto.textContent = 'Enviando foto...';
                statusFoto.classList.remove('text-danger', 'text-success');

                try {
                    const resposta = await fetch('controllers/chamada/atualizar_foto.php', {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: dados
                    });
                    let resultado;
                    try {
                        resultado = await resposta.json();
                    } catch (erro) {
                        throw new Error('O servidor não retornou uma resposta válida ao atualizar a foto.');
                    }
                    if (!resposta.ok || !resultado.success) {
                        throw new Error(resultado.message || 'Não foi possível atualizar a foto.');
                    }

                    let imagem = botaoFoto.querySelector('.attendance-photo-image');
                    if (!imagem) {
                        imagem = document.createElement('img');
                        imagem.className = 'attendance-photo-image';
                        imagem.alt = '';
                        const placeholder = botaoFoto.querySelector('.attendance-photo-placeholder');
                        if (placeholder) {
                            placeholder.remove();
                        }
                        botaoFoto.insertBefore(imagem, botaoFoto.firstChild);
                    }
                    imagem.src = resultado.foto;
                    statusFoto.textContent = resultado.message;
                    statusFoto.classList.add('text-success');
                } catch (erro) {
                    statusFoto.textContent = erro instanceof Error
                        ? erro.message
                        : 'Ocorreu um erro ao atualizar a foto.';
                    statusFoto.classList.add('text-danger');
                } finally {
                    botaoFoto.disabled = false;
                    input.value = '';
                }
            });
        });
    })();
</script>
