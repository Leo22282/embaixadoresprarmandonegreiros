<?php
session_start();
require_once '../../db/db.php';
require_once '../../helpers/FotosPessoa.php';
require_once '../../helpers/VinculosEmbaixadores.php';
require_once '../../helpers/UsuarioPessoa.php';

$embaixada = new Embaixada;
$pdo = $embaixada->pdo();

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
$fotoNova = null;

if ($nome === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=1');
    exit;
}

if ($nivelAtual === 'responsavel') {
    $tipo = 'embaixador';
}

if (!in_array($nivelAtual, ['admin', 'conselheiro', 'responsavel'], true)) {
    $tipo = 'embaixador';
}

if (!in_array($tipo, ['responsavel', 'embaixador', 'conselheiro'], true)) {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=salvar');
    exit;
}

if ($tipo === 'embaixador' && !UsuarioPessoa::dataNascimentoValida($dataNascimento)) {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=data_nascimento');
    exit;
}

if ($tipo === 'responsavel' && UsuarioPessoa::telefoneEmDigitos($telefone) === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=telefone');
    exit;
}

if ($tipo === 'conselheiro' && $senhaInformada === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=senha');
    exit;
}

$senhaUsuario = UsuarioPessoa::senhaInicial($tipo, $dataNascimento, $telefone, $senhaInformada);

try {
    $arquivoFoto = FotosPessoa::uploadRecebido($_FILES);
    if ($arquivoFoto !== null) {
        if ($arquivoFoto['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('O envio da foto falhou.');
        }
        $fotoNova = FotosPessoa::salvar($arquivoFoto, $pastaImagens);
    }
} catch (Throwable $erro) {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=foto');
    exit;
}

$idUsuarioOperador = $_SESSION['id_usuario'] ?? null;

try {
    $pdo->beginTransaction();

    $usuarioCriado = UsuarioPessoa::criar($pdo, $nome, $tipo, $senhaUsuario, $status === 'ativo');
    $idUsuarioPessoa = $usuarioCriado['id_usuario'];

    $stmt = $pdo->prepare("
        INSERT INTO pessoas
            (id_usuario, nome, tipo, telefone, email, data_nascimento, genero, status, observacao, foto)
        VALUES
            (:id_usuario, :nome, :tipo, :telefone, :email, :data_nascimento, :genero, :status, :observacao, :foto)
    ");
    $stmt->execute([
        ':id_usuario' => $idUsuarioPessoa,
        ':nome' => $nome,
        ':tipo' => $tipo,
        ':telefone' => $telefone,
        ':email' => $email,
        ':data_nascimento' => $dataNascimento !== '' ? $dataNascimento : null,
        ':genero' => $genero !== '' ? $genero : null,
        ':status' => $status,
        ':observacao' => $observacao,
        ':foto' => $fotoNova,
    ]);

    $idPessoa = (int) $pdo->lastInsertId();
    $gerenciaVinculos = in_array($nivelAtual, ['admin', 'conselheiro'], true)
        && isset($_POST['gerenciar_vinculos']);

    if ($tipo === 'embaixador' && $nivelAtual === 'responsavel') {
        $idResponsavel = (int) ($_SESSION['id_pessoa'] ?? 0);
        $pessoaResponsavel = $pdo->prepare("
            SELECT id_pessoa
            FROM pessoas
            WHERE id_pessoa = :id_pessoa
              AND id_usuario = :id_usuario
              AND tipo IN ('responsavel', 'conselheiro')
            LIMIT 1
        ");
        $pessoaResponsavel->execute([
            ':id_pessoa' => $idResponsavel,
            ':id_usuario' => $idUsuarioOperador,
        ]);
        if (!$pessoaResponsavel->fetchColumn()) {
            $pessoaResponsavel = $pdo->prepare("
                SELECT id_pessoa
                FROM pessoas
                WHERE id_usuario = :id_usuario
                  AND id_pessoa <> :id_embaixador
                  AND tipo IN ('responsavel', 'conselheiro')
                ORDER BY id_pessoa ASC
                LIMIT 1
            ");
            $pessoaResponsavel->execute([
                ':id_usuario' => $idUsuarioOperador,
                ':id_embaixador' => $idPessoa,
            ]);
            $idResponsavel = (int) ($pessoaResponsavel->fetchColumn() ?: 0);
        }

        if ($idResponsavel <= 0) {
            throw new DomainException('Não foi possível identificar o perfil do responsável.');
        }

        VinculosEmbaixadores::validarResponsaveis($pdo, [$idResponsavel], $idPessoa);
        VinculosEmbaixadores::sincronizarResponsaveis($pdo, $idPessoa, [$idResponsavel]);
    } elseif ($tipo === 'embaixador' && $gerenciaVinculos) {
        $idsResponsaveis = VinculosEmbaixadores::normalizarIds($_POST['id_responsaveis'] ?? []);
        if ($nivelAtual === 'conselheiro' && empty($idsResponsaveis)) {
            throw new DomainException('Selecione pelo menos um responsável, conselheiro ou admin.');
        }
        VinculosEmbaixadores::validarResponsaveis($pdo, $idsResponsaveis, $idPessoa);
        VinculosEmbaixadores::sincronizarResponsaveis($pdo, $idPessoa, $idsResponsaveis);
    }

    $podeGerenciarEmbaixadores = $gerenciaVinculos
        && ($tipo !== 'embaixador' || $nivelAtual === 'admin');
    if ($podeGerenciarEmbaixadores) {
        $idsEmbaixadores = VinculosEmbaixadores::normalizarIds($_POST['id_embaixadores'] ?? []);
        VinculosEmbaixadores::validarEmbaixadores($pdo, $idsEmbaixadores, $idPessoa);
        VinculosEmbaixadores::sincronizarEmbaixadores($pdo, $idPessoa, $idsEmbaixadores);
    }

    $pdo->commit();
} catch (DomainException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($fotoNova !== null) {
        FotosPessoa::remover($fotoNova, $pastaImagens);
    }
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=responsavel');
    exit;
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($fotoNova !== null) {
        FotosPessoa::remover($fotoNova, $pastaImagens);
    }
    error_log('Erro ao inserir pessoa: ' . $erro->getMessage());
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=salvar');
    exit;
}

header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $idPessoa . '&usuario_criado=1');
exit;
