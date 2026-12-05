<?php
session_start();
require_once '../../db/db.php';
require_once '../../helpers/FotosPessoa.php';
require_once '../../helpers/VinculosEmbaixadores.php';
require_once '../../helpers/UsuarioPessoa.php';

$embaixada = new Embaixada;
$pdo = $embaixada->pdo();

$id = (int) ($_POST['id'] ?? 0);
$nome = trim($_POST['nome'] ?? '');
$nivelAtual = $_SESSION['nivel'] ?? '';
$tipo = trim($_POST['tipo'] ?? 'embaixador');
$telefone = trim($_POST['telefone'] ?? '');
$email = trim($_POST['email'] ?? '');
$dataNascimento = trim($_POST['data_nascimento'] ?? '');
$genero = trim($_POST['genero'] ?? '');
$status = trim($_POST['status'] ?? 'ativo');
$observacao = trim($_POST['observacao'] ?? '');
$senhaInformada = trim($_POST['senha'] ?? '');
$gerenciaVinculos = in_array($nivelAtual, ['admin', 'conselheiro'], true)
    && isset($_POST['gerenciar_vinculos']);
$fotoNova = null;

if ($id <= 0 || $nome === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=1');
    exit;
}

if ($nivelAtual === 'responsavel' && $id !== (int) ($_SESSION['id_pessoa'] ?? 0)) {
    $tipo = 'embaixador';
}

if (!in_array($nivelAtual, ['admin', 'conselheiro', 'responsavel'], true)) {
    $tipo = 'embaixador';
}

if (!in_array($tipo, ['responsavel', 'embaixador', 'conselheiro'], true)) {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=salvar');
    exit;
}

try {
    $consultaPessoa = $pdo->prepare('SELECT tipo, id_usuario, foto FROM pessoas WHERE id_pessoa = :id');
    $consultaPessoa->execute([':id' => $id]);
    $pessoaAnterior = $consultaPessoa->fetch();
    if (!$pessoaAnterior) {
        header('Location: ../../index.php?pagina=pessoas&erro=salvar');
        exit;
    }

    $fotoAtual = $pessoaAnterior['foto'] ?? null;
    $idUsuarioAnterior = (int) ($pessoaAnterior['id_usuario'] ?? 0);
    $contaAtual = null;
    $nivelUsuarioAnterior = '';
    if ($idUsuarioAnterior > 0) {
        $consultaConta = $pdo->prepare("
            SELECT u.nivel,
                   (SELECT COUNT(*) FROM pessoas p WHERE p.id_usuario = u.id_usuario) AS quantidade_pessoas
            FROM usuarios u
            WHERE u.id_usuario = :id_usuario
        ");
        $consultaConta->execute([':id_usuario' => $idUsuarioAnterior]);
        $contaAtual = $consultaConta->fetch() ?: null;
    }
    $nivelUsuarioAnterior = $contaAtual['nivel'] ?? '';
    $contaPrecisaCriar = !$contaAtual
        || (int) $contaAtual['quantidade_pessoas'] > 1
        || $contaAtual['nivel'] !== $pessoaAnterior['tipo'];
} catch (Throwable $erro) {
    error_log('Erro ao preparar edição de pessoa: ' . $erro->getMessage());
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=salvar');
    exit;
}

if ($tipo === 'embaixador' && !UsuarioPessoa::dataNascimentoValida($dataNascimento)) {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=data_nascimento');
    exit;
}

if ($tipo === 'responsavel' && UsuarioPessoa::telefoneEmDigitos($telefone) === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=telefone');
    exit;
}

$senhaObrigatoria = $tipo === 'conselheiro'
    && ($contaPrecisaCriar || $pessoaAnterior['tipo'] !== 'conselheiro');
if ($senhaObrigatoria && $senhaInformada === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=senha');
    exit;
}

try {
    $arquivoFoto = FotosPessoa::uploadRecebido($_FILES);
    if ($arquivoFoto !== null) {
        if ($arquivoFoto['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('O envio da foto falhou.');
        }
        $fotoNova = FotosPessoa::salvar($arquivoFoto, $pastaImagens);
    }
} catch (Throwable $erro) {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=foto');
    exit;
}

$removerFoto = isset($_POST['remover_foto']) && $_POST['remover_foto'] === '1' && $fotoNova === null;
$fotoFinal = $fotoNova !== null ? $fotoNova : ($removerFoto ? null : $fotoAtual);

try {
    $pdo->beginTransaction();

    $usuarioCriado = false;
    $idUsuarioFinal = $idUsuarioAnterior;
    if ($contaPrecisaCriar) {
        $senhaInicial = UsuarioPessoa::senhaInicial($tipo, $dataNascimento, $telefone, $senhaInformada);
        $novaConta = UsuarioPessoa::criar($pdo, $nome, $tipo, $senhaInicial, $status === 'ativo');
        $idUsuarioFinal = $novaConta['id_usuario'];
        $usuarioCriado = true;
    } else {
        $hashSenha = null;
        if ($senhaInformada !== '') {
            $hashSenha = password_hash($senhaInformada, PASSWORD_DEFAULT);
            if ($hashSenha === false) {
                throw new RuntimeException('Não foi possível proteger a senha do usuário.');
            }
        }

        $atualizaConta = $pdo->prepare(
            $hashSenha === null
                ? 'UPDATE usuarios SET nivel = :nivel, ativo = :ativo WHERE id_usuario = :id_usuario'
                : 'UPDATE usuarios SET nivel = :nivel, senha = :senha, ativo = :ativo WHERE id_usuario = :id_usuario'
        );
        $dadosConta = [
            ':nivel' => $tipo,
            ':ativo' => $status === 'ativo' ? 1 : 0,
            ':id_usuario' => $idUsuarioFinal,
        ];
        if ($hashSenha !== null) {
            $dadosConta[':senha'] = $hashSenha;
        }
        $atualizaConta->execute($dadosConta);
    }

    $stmt = $pdo->prepare("
        UPDATE pessoas
        SET id_usuario = :id_usuario,
            nome = :nome,
            tipo = :tipo,
            telefone = :telefone,
            email = :email,
            data_nascimento = :data_nascimento,
            genero = :genero,
            status = :status,
            observacao = :observacao,
            foto = :foto
        WHERE id_pessoa = :id
    ");
    $stmt->execute([
        ':id_usuario' => $idUsuarioFinal,
        ':nome' => $nome,
        ':tipo' => $tipo,
        ':telefone' => $telefone,
        ':email' => $email,
        ':data_nascimento' => $dataNascimento !== '' ? $dataNascimento : null,
        ':genero' => $genero !== '' ? $genero : null,
        ':status' => $status,
        ':observacao' => $observacao,
        ':foto' => $fotoFinal,
        ':id' => $id,
    ]);

    if ($gerenciaVinculos) {
        if ($tipo === 'embaixador') {
            $idsResponsaveis = VinculosEmbaixadores::normalizarIds($_POST['id_responsaveis'] ?? []);
            if ($nivelAtual === 'conselheiro' && empty($idsResponsaveis)) {
                throw new DomainException('Selecione pelo menos um responsável, conselheiro ou admin.');
            }
            VinculosEmbaixadores::validarResponsaveis($pdo, $idsResponsaveis, $id);
            VinculosEmbaixadores::sincronizarResponsaveis($pdo, $id, $idsResponsaveis);
        } elseif ($pessoaAnterior['tipo'] === 'embaixador') {
            VinculosEmbaixadores::sincronizarResponsaveis($pdo, $id, []);
        }

        $podeGerenciarEmbaixadores = in_array($tipo, ['responsavel', 'conselheiro'], true);

        if ($podeGerenciarEmbaixadores) {
            $idsEmbaixadores = VinculosEmbaixadores::normalizarIds($_POST['id_embaixadores'] ?? []);
            VinculosEmbaixadores::validarEmbaixadores($pdo, $idsEmbaixadores, $id);
            VinculosEmbaixadores::sincronizarEmbaixadores($pdo, $id, $idsEmbaixadores);
        } elseif (in_array($pessoaAnterior['tipo'], ['responsavel', 'conselheiro'], true)
            || $nivelUsuarioAnterior === 'admin') {
            VinculosEmbaixadores::sincronizarEmbaixadores($pdo, $id, []);
        }
    }

    $pdo->commit();
} catch (DomainException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($fotoNova !== null) {
        FotosPessoa::remover($fotoNova, $pastaImagens);
    }
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=responsavel');
    exit;
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($fotoNova !== null) {
        FotosPessoa::remover($fotoNova, $pastaImagens);
    }
    error_log('Erro ao editar pessoa: ' . $erro->getMessage());
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=salvar');
    exit;
}

if ($fotoAtual !== $fotoFinal) {
    FotosPessoa::remover($fotoAtual, $pastaImagens);
}

if ($usuarioCriado) {
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&usuario_criado=1');
    exit;
}

header('Location: ../../index.php?pagina=pessoas&sucesso=1');
exit;
