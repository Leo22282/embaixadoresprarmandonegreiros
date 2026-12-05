<?php
$nivelAtual = $_SESSION['nivel'] ?? 'embaixador';
$acao = 'controllers/pessoas/inserir.php';
$idPessoa = $_GET['id'] ?? null;

if ($idPessoa) {
    $dadosPessoa = $embaixada->list("SELECT * FROM pessoas WHERE id_pessoa = " . (int)$idPessoa);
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
}

$permiteAlterarTipo = ($nivelAtual === 'admin' || $nivelAtual === 'conselheiro');
$tipoEscolhido = $nivelAtual === 'responsavel' ? 'embaixador' : ($tipo ?? 'embaixador');
$responsaveis = [];
$idResponsavelSelecionado = 0;
$permiteSelecionarResponsavel = in_array($nivelAtual, ['admin', 'conselheiro'], true);

if ($permiteSelecionarResponsavel) {
    $responsaveis = $embaixada->list(
        "SELECT DISTINCT pessoas.id_pessoa, pessoas.nome
         FROM pessoas
         LEFT JOIN usuarios ON usuarios.id_usuario = pessoas.id_usuario
         WHERE pessoas.status = 'ativo'
           AND pessoas.id_pessoa <> " . (int) $idPessoa . "
           AND (pessoas.tipo IN ('responsavel', 'conselheiro')
                OR usuarios.nivel IN ('responsavel', 'conselheiro'))
         ORDER BY pessoas.nome ASC"
    );

    if ($idPessoa && $tipoEscolhido === 'embaixador') {
        $consultaResponsavelAtual = $embaixada->pdo()->prepare(
            "SELECT id_responsavel
             FROM responsavel_embaixador
             WHERE id_embaixador = :id_embaixador AND ativo = 1
             ORDER BY id_relacao ASC
             LIMIT 1"
        );
        $consultaResponsavelAtual->execute([':id_embaixador' => (int) $idPessoa]);
        $idResponsavelSelecionado = (int) ($consultaResponsavelAtual->fetchColumn() ?: 0);
    }
}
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
        <div class="alert alert-danger">O responsável selecionado não está ativo ou não pode ser vinculado. Revise a seleção.</div>
    <?php elseif (($_GET['erro'] ?? '') === 'salvar'): ?>
        <div class="alert alert-danger">Não foi possível salvar as alterações. Tente novamente.</div>
    <?php endif; ?>

    <form action="<?php echo $acao; ?>" method="post">
        <?php if ($idPessoa): ?>
            <input type="hidden" name="id" value="<?php echo (int)$idPessoa; ?>">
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

            <?php if ($permiteSelecionarResponsavel): ?>
                <div class="col-md-6<?php echo $tipoEscolhido !== 'embaixador' ? ' d-none' : ''; ?>" id="campo-responsavel">
                    <label for="id_responsavel" class="form-label">Responsável ou conselheiro</label>
                    <select
                        class="form-select"
                        id="id_responsavel"
                        name="id_responsavel"
                        data-obrigatorio="<?php echo $nivelAtual === 'conselheiro' ? '1' : '0'; ?>"
                        <?php echo $nivelAtual === 'conselheiro' ? 'required' : ''; ?>
                    >
                        <option value=""><?php echo $nivelAtual === 'conselheiro' ? 'Selecione o responsável' : 'Sem vínculo'; ?></option>
                        <?php foreach ($responsaveis as $responsavel): ?>
                            <option value="<?php echo (int) $responsavel['id_pessoa']; ?>" <?php echo $idResponsavelSelecionado === (int) $responsavel['id_pessoa'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($responsavel['nome']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        <?php echo $nivelAtual === 'conselheiro'
                            ? 'Selecione um responsável ou conselheiro para vincular o embaixador.'
                            : 'Opcional. Escolha um responsável ou conselheiro para vincular o embaixador.'; ?>
                    </div>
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

<?php if ($permiteSelecionarResponsavel): ?>
    <script>
        (function () {
            const tipo = document.getElementById('tipo');
            const campoResponsavel = document.getElementById('campo-responsavel');
            const responsavel = document.getElementById('id_responsavel');

            function atualizarCampoResponsavel() {
                const mostrar = tipo.value === 'embaixador';
                campoResponsavel.classList.toggle('d-none', !mostrar);
                responsavel.required = mostrar && responsavel.dataset.obrigatorio === '1';
            }

            tipo.addEventListener('change', atualizarCampoResponsavel);
            atualizarCampoResponsavel();
        })();
    </script>
<?php endif; ?>
