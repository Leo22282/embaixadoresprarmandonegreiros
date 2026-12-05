<?php
require_once __DIR__ . '/../helpers/VinculosEmbaixadores.php';

$nivelAtual = $_SESSION['nivel'] ?? 'embaixador';
$acao = 'controllers/pessoas/inserir.php';
$idPessoa = isset($_GET['id']) ? (int) $_GET['id'] : null;
$dadosPessoa = null;
$nivelVinculoPessoa = $nivelAtual;

if ($idPessoa) {
    $dadosPessoa = $embaixada->list("SELECT * FROM pessoas WHERE id_pessoa = " . $idPessoa);
    $dadosPessoa = $dadosPessoa[0] ?? null;
    if ($dadosPessoa) {
        $acao = 'controllers/pessoas/editar.php';
        $nome = $dadosPessoa['nome'];
        $tipo = $dadosPessoa['tipo'];
        $telefone = $dadosPessoa['telefone'] ?? '';
        $email = $dadosPessoa['email'] ?? '';
        $dataNascimento = $dadosPessoa['data_nascimento'] ?? '';
        $genero = $dadosPessoa['genero'] ?? '';
        $status = $dadosPessoa['status'] ?? 'ativo';
        $observacao = $dadosPessoa['observacao'] ?? '';
        $foto = $dadosPessoa['foto'] ?? null;

        if (!empty($dadosPessoa['id_usuario'])) {
            $consultaNivelVinculo = $embaixada->pdo()->prepare(
                'SELECT nivel FROM usuarios WHERE id_usuario = :id_usuario'
            );
            $consultaNivelVinculo->execute([':id_usuario' => $dadosPessoa['id_usuario']]);
            $nivelVinculoPessoa = $consultaNivelVinculo->fetchColumn() ?: '';
        }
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
$tipoEscolhido = $nivelAtual === 'responsavel' ? 'embaixador' : ($tipo ?? 'embaixador');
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
$mostrarCampoEmbaixadores = in_array($tipoEscolhido, ['responsavel', 'conselheiro'], true)
    || ($nivelVinculoPessoa === 'admin' && $tipoEscolhido === 'embaixador');
?>

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="page-title mb-1"><?php echo $idPessoa ? 'Editar cadastro' : 'Cadastrar pessoa'; ?></h2>
            <p class="text-muted mb-0">Dados do perfil da pessoa no sistema.</p>
        </div>
        <a href="index.php?pagina=pessoas" class="btn btn-outline-secondary">Voltar</a>
    </div>

    <?php if (($_GET['erro'] ?? '') === 'responsavel'): ?>
        <div class="alert alert-danger">Um ou mais perfis selecionados não estão ativos ou não podem ser vinculados. Revise as seleções.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'foto'): ?>
        <div class="alert alert-danger">Não foi possível enviar a foto. Use uma imagem JPEG, PNG, GIF ou WebP de até 5 MB.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'salvar'): ?>
        <div class="alert alert-danger">Não foi possível salvar as alterações. Tente novamente.</div>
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
                    <input type="text" class="form-control" value="Embaixador" readonly>
                    <input type="hidden" name="tipo" value="embaixador">
                <?php endif; ?>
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
                <input type="text" class="form-control" id="telefone" name="telefone" value="<?php echo htmlspecialchars($telefone); ?>">
            </div>

            <div class="col-md-6">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>">
            </div>

            <div class="col-md-4">
                <label for="data_nascimento" class="form-label">Data de nascimento</label>
                <input type="date" class="form-control" id="data_nascimento" name="data_nascimento" value="<?php echo htmlspecialchars($dataNascimento); ?>">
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
                <label for="foto" class="form-label">Foto</label>
                <input type="file" class="form-control" id="foto" name="foto" accept="image/jpeg,image/png,image/gif,image/webp">
                <div class="form-text">JPEG, PNG, GIF ou WebP. Tamanho máximo: 5 MB.</div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="abrir-camera">
                        <i class="bi bi-camera"></i> Tirar foto agora
                    </button>
                    <button type="button" class="btn btn-success btn-sm d-none" id="capturar-foto">
                        Capturar foto
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="fechar-camera">
                        Fechar câmera
                    </button>
                </div>
                <div id="erro-camera" class="alert alert-warning mt-2 d-none" role="alert" aria-live="polite"></div>
                <div id="camera-container" class="mt-2 d-none">
                    <video id="camera-preview" class="rounded w-100" style="max-width: 24rem; max-height: 18rem; background: #111;" autoplay playsinline muted></video>
                    <canvas id="camera-canvas" class="d-none"></canvas>
                </div>
                <img
                    id="previsualizacao-foto"
                    src="<?php echo !empty($foto) ? htmlspecialchars($foto, ENT_QUOTES, 'UTF-8') : ''; ?>"
                    alt="Pré-visualização da foto"
                    class="rounded object-fit-cover mt-2<?php echo empty($foto) ? ' d-none' : ''; ?>"
                    width="120"
                    height="120"
                >
                <div class="form-text">A câmera requer permissão do navegador.</div>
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
                    || tipo.value === 'conselheiro'
                    || (<?php echo json_encode($nivelVinculoPessoa === 'admin'); ?> && tipo.value === 'embaixador');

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
        const fotoInput = document.getElementById('foto');
        const preview = document.getElementById('previsualizacao-foto');
        const video = document.getElementById('camera-preview');
        const canvas = document.getElementById('camera-canvas');
        const cameraContainer = document.getElementById('camera-container');
        const abrirCamera = document.getElementById('abrir-camera');
        const capturarFoto = document.getElementById('capturar-foto');
        const fecharCamera = document.getElementById('fechar-camera');
        const erroCamera = document.getElementById('erro-camera');
        const removerFoto = document.querySelector('[name="remover_foto"]');
        const fotoAtual = <?php echo json_encode($foto ?: null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        let cameraStream = null;
        let previewUrl = null;

        function mostrarErro(mensagem) {
            erroCamera.textContent = mensagem;
            erroCamera.classList.remove('d-none');
        }

        function limparErro() {
            erroCamera.textContent = '';
            erroCamera.classList.add('d-none');
        }

        function pararCamera() {
            if (cameraStream) {
                cameraStream.getTracks().forEach((track) => track.stop());
                cameraStream = null;
            }
            video.srcObject = null;
            cameraContainer.classList.add('d-none');
            capturarFoto.classList.add('d-none');
            fecharCamera.classList.add('d-none');
            abrirCamera.classList.remove('d-none');
        }

        fotoInput.addEventListener('change', function () {
            const arquivo = fotoInput.files[0];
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
        });

        abrirCamera.addEventListener('click', async function () {
            limparErro();
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                mostrarErro('Este navegador não permite acessar a câmera aqui. Use HTTPS ou localhost, ou escolha uma foto do dispositivo.');
                return;
            }

            abrirCamera.disabled = true;
            try {
                cameraStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false
                });
                video.srcObject = cameraStream;
                await video.play();
                cameraContainer.classList.remove('d-none');
                capturarFoto.classList.remove('d-none');
                fecharCamera.classList.remove('d-none');
                abrirCamera.classList.add('d-none');
            } catch (erro) {
                pararCamera();
                mostrarErro('Não foi possível acessar a câmera. Verifique a permissão do navegador e tente novamente.');
            } finally {
                abrirCamera.disabled = false;
            }
        });

        capturarFoto.addEventListener('click', function () {
            limparErro();
            if (!video.videoWidth || !video.videoHeight) {
                mostrarErro('A câmera ainda está iniciando. Aguarde um instante e tente novamente.');
                return;
            }

            const escala = Math.min(1, 1600 / Math.max(video.videoWidth, video.videoHeight));
            canvas.width = Math.round(video.videoWidth * escala);
            canvas.height = Math.round(video.videoHeight * escala);
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            canvas.toBlob(function (blob) {
                if (!blob) {
                    mostrarErro('Não foi possível capturar a foto. Tente novamente.');
                    return;
                }
                if (blob.size > 5242880) {
                    mostrarErro('A foto capturada excede 5 MB. Tente novamente ou escolha uma imagem menor.');
                    return;
                }

                try {
                    const arquivo = new File([blob], 'foto-cadastro.jpg', { type: 'image/jpeg' });
                    const transferencia = new DataTransfer();
                    transferencia.items.add(arquivo);
                    fotoInput.files = transferencia.files;
                    fotoInput.dispatchEvent(new Event('change', { bubbles: true }));
                    pararCamera();
                } catch (erro) {
                    mostrarErro('Este navegador não permite anexar a foto capturada. Escolha uma imagem do dispositivo.');
                }
            }, 'image/jpeg', 0.9);
        });

        fecharCamera.addEventListener('click', pararCamera);
        window.addEventListener('pagehide', pararCamera);
    })();
</script>
