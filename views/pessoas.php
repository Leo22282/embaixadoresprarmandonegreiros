<?php
require_once __DIR__ . '/../helpers/categoria_embaixador.php';

$nivel = $_SESSION['nivel'] ?? 'embaixador';
$idUsuario = $_SESSION['id_usuario'] ?? 0;
$idPessoaAtual = $_SESSION['id_pessoa'] ?? 0;

if ($nivel === 'admin') {
    $sql = "SELECT * FROM pessoas ORDER BY nome ASC";
} elseif ($nivel === 'responsavel') {
    $sql = "
        SELECT 
            embaixador.*
        FROM responsavel_embaixador re
        INNER JOIN 
            pessoas responsavel on responsavel.id_pessoa = re.id_responsavel
        INNER JOIN 
            pessoas embaixador on embaixador.id_pessoa = re.id_embaixador
        where 
            responsavel.id_usuario = {$idUsuario}
        ORDER BY 
            embaixador.nome ASC
    ";
} else {
    $sql = "SELECT * FROM pessoas WHERE id_usuario = {$idUsuario} OR id_pessoa = {$idPessoaAtual} ORDER BY nome ASC";
}

$pessoas = $embaixada->list($sql);
$dataReferenciaCategoria = date('Y-m-d');
?>
<!-- Exibe o nome do usuário logado -->
<h3>Olá, <?php echo ucfirst($_SESSION['nivel']) . " " . $_SESSION['nome_pessoa'] ?? 'usuário'; ?></h3>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="page-title mb-1">
            <?php echo $nivel === 'admin' ? 'Pessoas cadastradas' : ($nivel === 'responsavel' ? 'Embaixadores vinculados' : 'Meu cadastro'); ?>
        </h2>
        <p class="text-muted mb-0">Visualização conforme o perfil de acesso.</p>
    </div>

    <?php if ($nivel !== 'embaixador'): ?>
        <a href="index.php?pagina=inserir_pessoa" class="btn btn-success">
            <i class="bi bi-plus-circle"></i> Novo cadastro
        </a>
    <?php endif; ?>
</div>

<div class="row g-2 mb-3">
    <div class="col-sm-6 col-lg-4">
        <label for="filtro-tipo-pessoa" class="form-label mb-1">Filtrar por tipo</label>
        <select id="filtro-tipo-pessoa" class="form-select">
            <option value="">Todos os tipos</option>
            <option value="embaixador">Embaixador</option>
            <option value="responsavel">Responsável</option>
            <option value="conselheiro">Conselheiro</option>
        </select>
    </div>
    <div class="col-sm-6 col-lg-4">
        <label for="filtro-categoria-embaixador" class="form-label mb-1">Filtrar por categoria</label>
        <select id="filtro-categoria-embaixador" class="form-select">
            <option value="">Todas as categorias</option>
            <option value="junior">Júnior</option>
            <option value="adolescente">Adolescente</option>
            <option value="juvenil">Juvenil</option>
            <option value="fora">Fora de idade</option>
        </select>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body d-flex align-items-center justify-content-between">
        <div>
            <div class="text-muted small">Pessoas exibidas</div>
            <div class="fs-3 fw-bold" id="pessoas-filtradas"><?php echo count($pessoas); ?></div>
        </div>
        <i class="bi bi-people fs-2 text-primary" aria-hidden="true"></i>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Foto</th>
                        <th>Nome</th>
                        <th>Nascimento</th>
                        <th>Tipo</th>
                        <th>Categoria</th>
                        <th>Telefone</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pessoas)): ?>
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">Nenhum cadastro encontrado para este perfil.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pessoas as $index => $pessoa): ?>
                            <?php
                            $tipoPessoa = $pessoa['tipo'] ?? '';
                            $dataNascimento = $pessoa['data_nascimento'] ?? '';
                            $nascimento = DateTimeImmutable::createFromFormat('!Y-m-d', $dataNascimento);
                            $dataNascimentoFormatada = $nascimento && $nascimento->format('Y-m-d') === $dataNascimento
                                ? $nascimento->format('d/m/Y')
                                : '-';
                            $categoria = $tipoPessoa === 'embaixador'
                                ? obterCategoriaEmbaixador($pessoa['data_nascimento'] ?? null, $dataReferenciaCategoria)
                                : '';
                            $categoriaFiltro = [
                                'Júnior' => 'junior',
                                'Adolescente' => 'adolescente',
                                'Juvenil' => 'juvenil',
                                'Fora de idade' => 'fora',
                            ][$categoria] ?? '';
                            ?>
                            <tr data-tipo="<?php echo htmlspecialchars($tipoPessoa, ENT_QUOTES, 'UTF-8'); ?>" data-categoria="<?php echo htmlspecialchars($categoriaFiltro, ENT_QUOTES, 'UTF-8'); ?>">
                                <td class="sequencial"><?php echo $index + 1; ?></td>
                                <td>
                                    <?php if (!empty($pessoa['foto'])): ?>
                                        <img
                                            src="<?php echo htmlspecialchars($pessoa['foto'], ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="Foto de <?php echo htmlspecialchars($pessoa['nome'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                            class="rounded object-fit-cover"
                                            width="44"
                                            height="44"
                                        >
                                    <?php else: ?>
                                        <span class="text-muted"><i class="bi bi-person-circle fs-4"></i></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($pessoa['nome'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($dataNascimentoFormatada, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $tipoPessoa))) ?: '-'; ?></td>
                                <td><?php echo $categoria !== '' ? htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8') : '-'; ?></td>
                                <td><?php echo htmlspecialchars($pessoa['telefone'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($pessoa['email'] ?? '-'); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo ($pessoa['status'] ?? 'ativo') === 'ativo' ? 'success' : 'secondary'; ?>">
                                        <?php echo htmlspecialchars($pessoa['status'] ?? 'ativo'); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="index.php?pagina=inserir_pessoa&id=<?php echo $pessoa['id_pessoa']; ?>" class="btn btn-sm btn-outline-primary me-2">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
                                    <a href="controllers/pessoas/deletar.php?id=<?php echo $pessoa['id_pessoa']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Deseja excluir este cadastro?');">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="filtro-sem-resultados" class="d-none">
                            <td colspan="10" class="text-center text-muted py-4">Nenhuma pessoa corresponde aos filtros.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        (function () {
            const filtroTipo = document.getElementById('filtro-tipo-pessoa');
            const filtroCategoria = document.getElementById('filtro-categoria-embaixador');
            const linhas = Array.from(document.querySelectorAll('tr[data-tipo]'));
            const semResultados = document.getElementById('filtro-sem-resultados');
            const pessoasFiltradas = document.getElementById('pessoas-filtradas');

            function aplicarFiltros() {
                const tipo = filtroTipo.value;
                const categoria = filtroCategoria.value;
                let visiveis = 0;

                linhas.forEach((linha) => {
                    const corresponde = (!tipo || linha.dataset.tipo === tipo)
                        && (!categoria || linha.dataset.categoria === categoria);
                    linha.classList.toggle('d-none', !corresponde);
                    if (corresponde) {
                        visiveis++;
                        linha.querySelector('.sequencial').textContent = visiveis;
                    }
                });

                pessoasFiltradas.textContent = visiveis;
                if (semResultados) {
                    semResultados.classList.toggle('d-none', visiveis > 0 || linhas.length === 0);
                }
            }

            filtroTipo.addEventListener('change', aplicarFiltros);
            filtroCategoria.addEventListener('change', aplicarFiltros);
            aplicarFiltros();
        })();
    </script>
</div>
