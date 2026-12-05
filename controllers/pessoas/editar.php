<?php
session_start();
require_once '../../db/db.php';

$embaixada = new Embaixada;

$id = (int)($_POST['id'] ?? 0);
$nome = trim($_POST['nome'] ?? '');
$nivelAtual = $_SESSION['nivel'] ?? '';
$tipo = trim($_POST['tipo'] ?? 'embaixador');
$telefone = trim($_POST['telefone'] ?? '');
$email = trim($_POST['email'] ?? '');
$dataNascimento = trim($_POST['data_nascimento'] ?? '');
$genero = trim($_POST['genero'] ?? '');
$status = trim($_POST['status'] ?? 'ativo');
$observacao = trim($_POST['observacao'] ?? '');
$gerenciaResponsavel = in_array($nivelAtual, ['admin', 'conselheiro'], true)
    && array_key_exists('id_responsavel', $_POST);
$idResponsavelSelecionado = 0;

if ($gerenciaResponsavel) {
    $responsavelEnviado = $_POST['id_responsavel'];
    $idResponsavelValidado = $responsavelEnviado === ''
        ? 0
        : (is_scalar($responsavelEnviado) ? filter_var($responsavelEnviado, FILTER_VALIDATE_INT) : false);

    if ($idResponsavelValidado === false || $idResponsavelValidado < 0) {
        header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=responsavel');
        exit;
    }

    $idResponsavelSelecionado = (int) $idResponsavelValidado;
}

if ($id <= 0 || $nome === '') {
    header('Location: ../../index.php?pagina=inserir_pessoa&erro=1');
    exit;
}

if ($nivelAtual === 'responsavel') {
    $tipo = 'embaixador';
}

if ($nivelAtual !== 'admin' && $nivelAtual !== 'conselheiro' && $nivelAtual !== 'responsavel') {
    $tipo = 'embaixador';
}

$pdo = $embaixada->pdo();

try {
    $pdo->beginTransaction();

    $sql = "UPDATE pessoas SET nome = :nome, tipo = :tipo, telefone = :telefone, email = :email, data_nascimento = :data_nascimento, genero = :genero, status = :status, observacao = :observacao WHERE id_pessoa = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':nome' => $nome,
        ':tipo' => $tipo,
        ':telefone' => $telefone,
        ':email' => $email,
        ':data_nascimento' => $dataNascimento !== '' ? $dataNascimento : null,
        ':genero' => $genero !== '' ? $genero : null,
        ':status' => $status,
        ':observacao' => $observacao,
        ':id' => $id,
    ]);

    if ($gerenciaResponsavel) {
        if ($tipo === 'embaixador' && $nivelAtual === 'conselheiro' && $idResponsavelSelecionado === 0) {
            throw new DomainException('Selecione um responsável ou conselheiro.');
        }

        if ($tipo === 'embaixador' && $idResponsavelSelecionado > 0) {
            $pessoaResponsavel = $pdo->prepare(
                'SELECT pessoas.id_pessoa
                 FROM pessoas
                 LEFT JOIN usuarios ON usuarios.id_usuario = pessoas.id_usuario
                 WHERE pessoas.id_pessoa = :id_responsavel
                   AND pessoas.id_pessoa <> :id_embaixador
                   AND pessoas.status = \'ativo\'
                   AND (pessoas.tipo IN (\'responsavel\', \'conselheiro\')
                        OR usuarios.nivel IN (\'responsavel\', \'conselheiro\'))'
            );
            $pessoaResponsavel->execute([
                ':id_responsavel' => $idResponsavelSelecionado,
                ':id_embaixador' => $id,
            ]);

            if (!$pessoaResponsavel->fetchColumn()) {
                throw new DomainException('O responsável selecionado não está ativo ou não pode ser vinculado.');
            }
        }

        $desativaVinculos = $pdo->prepare(
            'UPDATE responsavel_embaixador SET ativo = 0 WHERE id_embaixador = :id_embaixador AND ativo = 1'
        );
        $desativaVinculos->execute([':id_embaixador' => $id]);

        if ($tipo === 'embaixador' && $idResponsavelSelecionado > 0) {
            $vinculo = $pdo->prepare(
                "INSERT INTO responsavel_embaixador (id_responsavel, id_embaixador, relacionamento, ativo)
                 VALUES (:id_responsavel, :id_embaixador, 'responsavel', 1)
                 ON DUPLICATE KEY UPDATE relacionamento = VALUES(relacionamento), ativo = 1"
            );
            $vinculo->execute([
                ':id_responsavel' => $idResponsavelSelecionado,
                ':id_embaixador' => $id,
            ]);
        }
    }

    $pdo->commit();
} catch (DomainException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=responsavel');
    exit;
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro ao editar pessoa: ' . $erro->getMessage());
    header('Location: ../../index.php?pagina=inserir_pessoa&id=' . $id . '&erro=salvar');
    exit;
}

header('Location: ../../index.php?pagina=pessoas&sucesso=1');
exit;
