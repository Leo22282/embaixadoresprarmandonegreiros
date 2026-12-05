<?php
require_once __DIR__ . '/../helpers/VinculosEmbaixadores.php';
require_once __DIR__ . '/../helpers/UsuarioPessoa.php';

$nivelAtual = $_SESSION['nivel'] ?? 'embaixador';
$acao = 'controllers/pessoas/inserir.php';
$idPessoa = isset($_GET['id']) ? (int) $_GET['id'] : null;
$editandoProprioCadastro = $idPessoa && $idPessoa === (int) ($_SESSION['id_pessoa'] ?? 0);
$dadosPessoa = null;
$contaPessoa = null;
$contaPrecisaCriar = true;
$tipoOriginal = '';

if ($idPessoa) {
    $dadosPessoa = $embaixada->list("SELECT * FROM pessoas WHERE id_pessoa = " . $idPessoa);
    $dadosPessoa = $dadosPessoa[0] ?? null;
    if ($dadosPessoa) {
        $acao = 'controllers/pessoas/editar.php';
        $nome = $dadosPessoa['nome'];
        $tipo = $dadosPessoa['tipo'];
        $tipoOriginal = $tipo;
        $telefone = $dadosPessoa['telefone'] ?? '';
        $email = $dadosPessoa['email'] ?? '';
        $dataNascimento = $dadosPessoa['data_nascimento'] ?? '';
        $genero = $dadosPessoa['genero'] ?? '';
        $status = $dadosPessoa['status'] ?? 'ativo';
        $observacao = $dadosPessoa['observacao'] ?? '';
        $foto = $dadosPessoa['foto'] ?? null;

        if (!empty($dadosPessoa['id_usuario'])) {
            $consultaConta = $embaixada->pdo()->prepare("
                SELECT u.id_usuario, u.login, u.nivel,
                       (SELECT COUNT(*) FROM pessoas p WHERE p.id_usuario = u.id_usuario) AS quantidade_pessoas
                FROM usuarios u
                WHERE u.id_usuario = :id_usuario
            ");
            $consultaConta->execute([':id_usuario' => $dadosPessoa['id_usuario']]);
            $contaPessoa = $consultaConta->fetch() ?: null;
        }

        $contaPrecisaCriar = !$contaPessoa
            || (int) $contaPessoa['quantidade_pessoas'] > 1
            || $contaPessoa['nivel'] !== $tipoOriginal;
    } else {
        $idPessoa = null;
    }
}

if (!isset($nome)) {
    $nome = '';
    $tipo = $nivelAtual === 'responsavel' ? 'embaixador' : 'embaixador';
    $telefone = '';
    $email = '';
    $dataNascimento = '';
    $genero = '';
    $status = 'ativo';
    $observacao = '';
    $foto = null;
}

$permiteAlterarTipo = ($nivelAtual === 'admin' || $nivelAtual === 'conselheiro');
$tipoEscolhido = $nivelAtual === 'responsavel' && !$editandoProprioCadastro
    ? 'embaixador'
    : ($tipo ?? 'embaixador');
$senhaObrigatoria = $tipoEscolhido === 'conselheiro'
    && (!$idPessoa || $contaPrecisaCriar || $tipoOriginal !== 'conselheiro');
$permiteGerenciarVinculos = in_array($nivelAtual, ['admin', 'conselheiro'], true);
$responsaveis = $permiteGerenciarVinculos
    ? VinculosEmbaixadores::listarResponsaveis($embaixada->pdo(), (int) $idPessoa)
    : [];
$embaixadoresVinculaveis = $permiteGerenciarVinculos
    ? VinculosEmbaixadores::listarEmbaixadores($embaixada->pdo(), (int) $idPessoa)
    : [];
$responsaveisSelecionados = $idPessoa
    ? VinculosEmbaixadores::idsResponsaveis($embaixada->pdo(), (int) $idPessoa)
    : [];
$embaixadoresSelecionados = $idPessoa
    ? VinculosEmbaixadores::idsEmbaixadores($embaixada->pdo(), (int) $idPessoa)
    : [];
$mostrarCampoEmbaixadores = in_array($tipoEscolhido, ['responsavel', 'conselheiro'], true);
?>

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="page-title mb-1"><?php echo $idPessoa ? 'Editar cadastro' : 'Cadastrar pessoa'; ?></h2>
            <p class="text-muted mb-0">Dados do perfil da pessoa no sistema.</p>
        </div>
        <a href="index.php?pagina=pessoas" class="btn btn-outline-secondary">Voltar</a>
    </div>

    <?php if (($_GET['erro'] ?? '') === 'data_nascimento'): ?>
        <div class="alert alert-danger">Informe uma data de nascimento válida para o embaixador.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'telefone'): ?>
        <div class="alert alert-danger">Informe um telefone com números para o responsável.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'senha'): ?>
        <div class="alert alert-danger">Informe uma senha para criar o usuário conselheiro.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'responsavel'): ?>
        <div class="alert alert-danger">Um ou mais perfis selecionados não estão ativos ou não podem ser vinculados. Revise as seleções.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'foto'): ?>
        <div class="alert alert-danger">Não foi possível enviar a foto. Use uma imagem JPEG, PNG, GIF ou WebP de até 5 MB.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'salvar'): ?>
        <div class="alert alert-danger">Não foi possível salvar as alterações. Tente novamente.</div>
    <?php endif; ?>
    <?php if (($_GET['usuario_criado'] ?? '') === '1' && !empty($contaPessoa['login'])): ?>
        <div class="alert alert-success">
            Usuário de acesso criado. Login: <strong><?php echo htmlspecialchars($contaPessoa['login'], ENT_QUOTES, 'UTF-8'); ?></strong>
        </div>
    <?php endif; ?>
    <?php if ($idPessoa && $contaPrecisaCriar): ?>
        <div class="alert alert-warning">
            Este cadastro compartilha um usuário com outro perfil ou está sem usuário próprio. Ao salvar, será criado um login exclusivo para esta pessoa.
        </div>
    <?php endif; ?>

    <form action="<?php echo $acao; ?>" method="post" enctype="multipart/form-data">
        <?php if ($idPessoa): ?>
            <input type="hidden" name="id" value="<?php echo $idPessoa; ?>">
        <?php endif; ?>
        <?php if ($permiteGerenciarVinculos): ?>
            <input type="hidden" name="gerenciar_vinculos" value="1">
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="nome" class="form-label">Nome</label>
                <input type="text" class="form-control" id="nome" name="nome" value="<?php echo htmlspecialchars($nome); ?>" required>
            </div>

            <div class="col-md-6">
                <label for="tipo" class="form-label">Tipo</label>
                <?php if ($permiteAlterarTipo): ?>
                    <select class="form-select" id="tipo" name="tipo" required>
                        <option value="responsavel" <?php echo ($tipo ?? '') === 'responsavel' ? 'selected' : ''; ?>>Responsável</option>
                        <option value="embaixador" <?php echo ($tipo ?? '') === 'embaixador' ? 'selected' : ''; ?>>Embaixador</option>
                        <option value="conselheiro" <?php echo ($tipo ?? '') === 'conselheiro' ? 'selected' : ''; ?>>Conselheiro</option>
                    </select>
                <?php else: ?>
                    <?php
                    $rotulosTipo = [
                        'responsavel' => 'Responsável',
                        'conselheiro' => 'Conselheiro',
                        'embaixador' => 'Embaixador',
                    ];
                    ?>
                    <input type="text" class="form-control" id="tipo-display" value="<?php echo htmlspecialchars($rotulosTipo[$tipoEscolhido] ?? 'Embaixador', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                    <input type="hidden" id="tipo" name="tipo" value="<?php echo htmlspecialchars($tipoEscolhido, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label for="login-acesso" class="form-label">Login de acesso</label>
                <input
                    type="text"
                    class="form-control"
                    id="login-acesso"
                    value="<?php echo !$contaPrecisaCriar && !empty($contaPessoa['login']) ? htmlspecialchars($contaPessoa['login'], ENT_QUOTES, 'UTF-8') : ''; ?>"
                    placeholder="<?php echo $contaPrecisaCriar ? 'Gerado automaticamente ao salvar' : ''; ?>"
                    readonly
                >
                <div class="form-text">O login é criado automaticamente a partir do nome, com sufixo se necessário.</div>
            </div>

            <div class="col-md-6">
                <label for="senha" class="form-label">Senha de acesso</label>
                <input
                    type="password"
                    class="form-control"
                    id="senha"
                    name="senha"
                    autocomplete="new-password"
                    <?php echo $senhaObrigatoria ? 'required' : ''; ?>
                >
                <div class="form-text" id="senha-ajuda">
                    <?php if ($idPessoa && !$contaPrecisaCriar): ?>
                        Opcional: deixe em branco para manter a senha atual.
                    <?php elseif ($tipoEscolhido === 'embaixador'): ?>
                        Se deixar em branco, a senha será a data de nascimento somente com números.
                    <?php elseif ($tipoEscolhido === 'responsavel'): ?>
                        Se deixar em branco, a senha será o telefone somente com números.
                    <?php else: ?>
                        Obrigatória para criar o usuário conselheiro.
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($permiteGerenciarVinculos): ?>
                <div class="col-md-6<?php echo $tipoEscolhido !== 'embaixador' ? ' d-none' : ''; ?>" id="campo-responsaveis">
                    <label for="id_responsaveis" class="form-label">Responsáveis, conselheiros ou admins</label>
                    <select
                        class="form-select"
                        id="id_responsaveis"
                        name="id_responsaveis[]"
                        multiple
                        size="6"
                        data-obrigatorio="<?php echo $nivelAtual === 'conselheiro' ? '1' : '0'; ?>"
                        <?php echo $nivelAtual === 'conselheiro' && $tipoEscolhido === 'embaixador' ? 'required' : ''; ?>
                    >
                        <?php foreach ($responsaveis as $responsavel): ?>
                            <option value="<?php echo (int) $responsavel['id_pessoa']; ?>" <?php echo in_array((int) $responsavel['id_pessoa'], $responsaveisSelecionados, true) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($responsavel['nome'] . ($responsavel['status'] === 'ativo' ? '' : ' (inativo)'), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        <?php echo $nivelAtual === 'conselheiro'
                            ? 'Selecione pelo menos um responsável, conselheiro ou admin.'
                            : 'Use Ctrl (Windows) ou Command (Mac) para selecionar mais de uma pessoa. A seleção é opcional.'; ?>
                    </div>
                </div>

                <div class="col-md-6<?php echo $mostrarCampoEmbaixadores ? '' : ' d-none'; ?>" id="campo-embaixadores">
                    <label for="id_embaixadores" class="form-label">Embaixadores vinculados</label>
                    <select class="form-select" id="id_embaixadores" name="id_embaixadores[]" multiple size="6">
                        <?php foreach ($embaixadoresVinculaveis as $embaixador): ?>
                            <option value="<?php echo (int) $embaixador['id_pessoa']; ?>" <?php echo in_array((int) $embaixador['id_pessoa'], $embaixadoresSelecionados, true) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($embaixador['nome'] . ($embaixador['status'] === 'ativo' ? '' : ' (inativo)'), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Selecione todos os embaixadores vinculados a este perfil. Deixe vazio para remover os vínculos atuais.</div>
                </div>
            <?php endif; ?>

            <div class="col-md-6">
                <label for="telefone" class="form-label">Telefone</label>
                <input type="text" class="form-control" id="telefone" name="telefone" value="<?php echo htmlspecialchars($telefone); ?>"<?php echo $tipoEscolhido === 'responsavel' ? ' required' : ''; ?>>
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>">
            </div>

            <div class="col-md-4">
                <label for="data_nascimento" class="form-label">Data de nascimento</label>
                <input type="date" class="form-control" id="data_nascimento" name="data_nascimento" value="<?php echo htmlspecialchars($dataNascimento); ?>"<?php echo $tipoEscolhido === 'embaixador' ? ' required' : ''; ?>>
            </div>

            <div class="col-md-4">
                <label for="genero" class="form-label">Gênero</label>
                <select class="form-select" id="genero" name="genero">
                    <option value="">Selecione</option>
                    <option value="masculino" <?php echo ($genero ?? '') === 'masculino' ? 'selected' : ''; ?>>Masculino</option>
                    <option value="feminino" <?php echo ($genero ?? '') === 'feminino' ? 'selected' : ''; ?>>Feminino</option>
                    <option value="outro" <?php echo ($genero ?? '') === 'outro' ? 'selected' : ''; ?>>Outro</option>
                </select>
            </div>

            <div class="col-md-4">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="ativo" <?php echo ($status ?? 'ativo') === 'ativo' ? 'selected' : ''; ?>>Ativo</option>
                    <option value="inativo" <?php echo ($status ?? 'ativo') === 'inativo' ? 'selected' : ''; ?>>Inativo</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Como deseja adicionar a foto?</label>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary" id="escolher-foto">
                        <i class="bi bi-image"></i> Escolher imagem
                    </button>
                    <button type="button" class="btn btn-outline-primary" id="tirar-foto">
                        <i class="bi bi-camera"></i> Abrir câmera
                    </button>
                </div>
                <input type="file" class="d-none" id="foto" name="foto" accept="image/*">
                <input type="file" class="d-none" id="foto-camera" name="foto_camera" accept="image/*" capture="environment">
                <div class="form-text">JPEG, PNG, GIF ou WebP. Tamanho máximo: 5 MB.</div>
                <img
                    id="previsualizacao-foto"
                    src="<?php echo !empty($foto) ? htmlspecialchars($foto, ENT_QUOTES, 'UTF-8') : ''; ?>"
                    alt="Pré-visualização da foto"
                    class="rounded object-fit-cover mt-2<?php echo empty($foto) ? ' d-none' : ''; ?>"
                    width="120"
                    height="120"
                >
                <div class="form-text">Escolha uma imagem do dispositivo ou abra a câmera para tirar uma foto.</div>
                <?php if (!empty($foto)): ?>
                    <div class="d-flex align-items-center gap-3 mt-2">
                        <label class="form-check-label">
                            <input type="checkbox" class="form-check-input" name="remover_foto" value="1">
                            Remover foto atual
                        </label>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-12">
                <label for="observacao" class="form-label">Observação</label>
                <textarea class="form-control" id="observacao" name="observacao" rows="4"><?php echo htmlspecialchars($observacao); ?></textarea>
            </div>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-success"><?php echo $idPessoa ? 'Salvar alterações' : 'Cadastrar'; ?></button>
            <a href="index.php?pagina=pessoas" class="btn btn-outline-secondary">Cancelar</a>
        </div>
    </form>
</div>

<?php if ($permiteGerenciarVinculos): ?>
    <script>
        (function () {
            const tipo = document.getElementById('tipo');
            const campoResponsaveis = document.getElementById('campo-responsaveis');
            const responsaveis = document.getElementById('id_responsaveis');
            const campoEmbaixadores = document.getElementById('campo-embaixadores');

            function atualizarCamposVinculos() {
                const mostrarResponsaveis = tipo.value === 'embaixador';
                const mostrarEmbaixadores = tipo.value === 'responsavel'
                    || tipo.value === 'conselheiro';

                campoResponsaveis.classList.toggle('d-none', !mostrarResponsaveis);
                responsaveis.required = mostrarResponsaveis && responsaveis.dataset.obrigatorio === '1';
                campoEmbaixadores.classList.toggle('d-none', !mostrarEmbaixadores);
            }

            tipo.addEventListener('change', atualizarCamposVinculos);
            atualizarCamposVinculos();
        })();
    </script>
<?php endif; ?>

<script>
    (function () {
        const tipo = document.getElementById('tipo');
        const telefone = document.getElementById('telefone');
        const dataNascimento = document.getElementById('data_nascimento');
        const senha = document.getElementById('senha');
        const senhaAjuda = document.getElementById('senha-ajuda');
        const pessoaExistente = <?php echo json_encode((bool) $idPessoa); ?>;
        const contaPrecisaCriar = <?php echo json_encode($contaPrecisaCriar); ?>;
        const tipoOriginal = <?php echo json_encode($tipoOriginal); ?>;

        function atualizarRequisitos() {
            const senhaCounselorObrigatoria = tipo.value === 'conselheiro'
                && (!pessoaExistente || contaPrecisaCriar || tipoOriginal !== 'conselheiro');

            dataNascimento.required = tipo.value === 'embaixador';
            telefone.required = tipo.value === 'responsavel';
            senha.required = senhaCounselorObrigatoria;

            if (senhaCounselorObrigatoria) {
                senhaAjuda.textContent = 'Obrigatória para criar ou separar o usuário conselheiro.';
            } else if (pessoaExistente && !contaPrecisaCriar) {
                senhaAjuda.textContent = 'Opcional: deixe em branco para manter a senha atual.';
            } else if (tipo.value === 'embaixador') {
                senhaAjuda.textContent = 'Se deixar em branco, a senha será a data de nascimento somente com números.';
            } else if (tipo.value === 'responsavel') {
                senhaAjuda.textContent = 'Se deixar em branco, a senha será o telefone somente com números.';
            } else {
                senhaAjuda.textContent = 'Informe a senha que será usada pelo conselheiro.';
            }
        }

        tipo.addEventListener('change', atualizarRequisitos);
        atualizarRequisitos();
    })();
</script>

<script>
    (function () {
        const fotoInput = document.getElementById('foto');
        const cameraInput = document.getElementById('foto-camera');
        const escolherFoto = document.getElementById('escolher-foto');
        const tirarFoto = document.getElementById('tirar-foto');
        const preview = document.getElementById('previsualizacao-foto');
        const removerFoto = document.querySelector('[name="remover_foto"]');
        const fotoAtual = <?php echo json_encode($foto ?: null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        let previewUrl = null;

        function exibirArquivo(arquivo) {
            if (!arquivo) {
                if (fotoAtual) {
                    preview.src = fotoAtual;
                    preview.classList.remove('d-none');
                } else {
                    preview.classList.add('d-none');
                }
                return;
            }

            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
            previewUrl = URL.createObjectURL(arquivo);
            preview.src = previewUrl;
            preview.classList.remove('d-none');
            if (removerFoto) {
                removerFoto.checked = false;
            }
        }

        escolherFoto.addEventListener('click', function () {
            fotoInput.click();
        });

        tirarFoto.addEventListener('click', function () {
            cameraInput.click();
        });

        fotoInput.addEventListener('change', function () {
            if (fotoInput.files[0]) {
                cameraInput.value = '';
                exibirArquivo(fotoInput.files[0]);
            }
        });

        cameraInput.addEventListener('change', function () {
            if (cameraInput.files[0]) {
                fotoInput.value = '';
                exibirArquivo(cameraInput.files[0]);
            }
        });
    })();
</script>
