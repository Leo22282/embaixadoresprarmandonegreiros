<?php
session_start();
require_once '../../db/db.php';

function voltarParaChamada(string $data, string $tipo, string $mensagem): void
{
    $_SESSION['flash_chamada'] = [
        'tipo' => $tipo,
        'mensagem' => $mensagem,
    ];
    header('Location: ../../index.php?pagina=chamada&data=' . rawurlencode($data));
    exit;
}

if (!isset($_SESSION['logado'])) {
    header('Location: ../../index.php');
    exit;
}

if (!in_array($_SESSION['nivel'] ?? '', ['admin', 'conselheiro'], true)) {
    http_response_code(403);
    exit('Você não tem permissão para salvar chamadas.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método não permitido.');
}

$dataChamada = $_POST['data_chamada'] ?? '';
$dataObj = is_string($dataChamada)
    ? DateTime::createFromFormat('!Y-m-d', $dataChamada)
    : false;

if (!$dataObj || $dataObj->format('Y-m-d') !== $dataChamada) {
    voltarParaChamada(date('Y-m-d'), 'erro', 'A data da chamada é inválida.');
}

$tokenEnviado = $_POST['csrf_token'] ?? '';
$tokenEsperado = $_SESSION['csrf_chamada'] ?? '';
if (!is_string($tokenEnviado) || !is_string($tokenEsperado) || $tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenEnviado)) {
    voltarParaChamada($dataChamada, 'erro', 'A sessão expirou. Recarregue a página e tente novamente.');
}

$participantesEnviados = $_POST['participantes'] ?? [];
$presentesEnviados = $_POST['presentes'] ?? [];
if (!is_array($participantesEnviados) || !is_array($presentesEnviados)) {
    voltarParaChamada($dataChamada, 'erro', 'A lista de participantes enviada é inválida.');
}

$participantes = [];
foreach ($participantesEnviados as $idEnviado) {
    if (!is_scalar($idEnviado)) {
        voltarParaChamada($dataChamada, 'erro', 'A lista de participantes enviada é inválida.');
    }
    $id = filter_var($idEnviado, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0 || isset($participantes[$id])) {
        voltarParaChamada($dataChamada, 'erro', 'A lista de participantes enviada é inválida.');
    }
    $participantes[$id] = true;
}

$presentes = [];
foreach ($presentesEnviados as $idEnviado) {
    if (!is_scalar($idEnviado)) {
        voltarParaChamada($dataChamada, 'erro', 'A lista de presenças enviada é inválida.');
    }
    $id = filter_var($idEnviado, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0 || isset($presentes[$id])) {
        voltarParaChamada($dataChamada, 'erro', 'A lista de presenças enviada é inválida.');
    }
    $presentes[$id] = true;
}

if (array_diff_key($presentes, $participantes)) {
    voltarParaChamada($dataChamada, 'erro', 'Há presenças que não pertencem à lista desta chamada.');
}

$idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
if ($idUsuario <= 0) {
    voltarParaChamada($dataChamada, 'erro', 'Não foi possível identificar o usuário responsável.');
}

$pdo = (new Embaixada())->pdo();

try {
    $pdo->beginTransaction();

    $consultaChamada = $pdo->prepare('SELECT id_chamada FROM chamadas WHERE data_chamada = :data FOR UPDATE');
    $consultaChamada->execute([':data' => $dataChamada]);
    $chamada = $consultaChamada->fetch();

    $consultaAtivos = $pdo->query("
        SELECT id_pessoa, nome, tipo
        FROM pessoas
        WHERE status = 'ativo' AND tipo = 'embaixador'
        ORDER BY nome ASC
    ");
    $pessoasAtivas = $consultaAtivos->fetchAll();
    $pessoasAtivasPorId = [];
    foreach ($pessoasAtivas as $pessoa) {
        $pessoasAtivasPorId[(int) $pessoa['id_pessoa']] = $pessoa;
    }

    if ($chamada) {
        $idChamada = (int) $chamada['id_chamada'];
        $consultaParticipantes = $pdo->prepare('SELECT id_pessoa FROM chamada_presencas WHERE id_chamada = :id_chamada');
        $consultaParticipantes->execute([':id_chamada' => $idChamada]);
        $permitidos = [];
        foreach ($consultaParticipantes->fetchAll(PDO::FETCH_COLUMN) as $idPessoa) {
            $permitidos[(int) $idPessoa] = true;
        }
        $idsJaSalvos = $permitidos;
        foreach (array_keys($pessoasAtivasPorId) as $idPessoa) {
            $permitidos[$idPessoa] = true;
        }
    } else {
        $permitidos = [];
        $idsJaSalvos = [];
        foreach ($pessoasAtivas as $pessoa) {
            $permitidos[(int) $pessoa['id_pessoa']] = true;
        }
    }

    $idsEnviados = array_keys($participantes);
    $idsPermitidos = array_keys($permitidos);
    sort($idsEnviados);
    sort($idsPermitidos);
    if ($idsEnviados !== $idsPermitidos) {
        throw new DomainException('A lista de participantes mudou. Recarregue a chamada antes de salvar.');
    }

    if ($chamada) {
        $idChamada = (int) $chamada['id_chamada'];
        $atualizaChamada = $pdo->prepare('UPDATE chamadas SET atualizado_por = :usuario WHERE id_chamada = :id_chamada');
        $atualizaChamada->execute([
            ':usuario' => $idUsuario,
            ':id_chamada' => $idChamada,
        ]);
        $atualizaPresenca = $pdo->prepare('UPDATE chamada_presencas SET presente = :presente WHERE id_chamada = :id_chamada AND id_pessoa = :id_pessoa');
        $inserePresenca = $pdo->prepare("
            INSERT INTO chamada_presencas (id_chamada, id_pessoa, nome_pessoa, tipo_pessoa, presente)
            VALUES (:id_chamada, :id_pessoa, :nome, :tipo, :presente)
        ");
        foreach ($idsEnviados as $idPessoa) {
            if (isset($idsJaSalvos[$idPessoa])) {
                $atualizaPresenca->execute([
                    ':presente' => isset($presentes[$idPessoa]) ? 1 : 0,
                    ':id_chamada' => $idChamada,
                    ':id_pessoa' => $idPessoa,
                ]);
            } else {
                $pessoa = $pessoasAtivasPorId[$idPessoa];
                $inserePresenca->execute([
                    ':id_chamada' => $idChamada,
                    ':id_pessoa' => $idPessoa,
                    ':nome' => $pessoa['nome'],
                    ':tipo' => $pessoa['tipo'],
                    ':presente' => isset($presentes[$idPessoa]) ? 1 : 0,
                ]);
            }
        }
    } else {
        $insereChamada = $pdo->prepare('INSERT INTO chamadas (data_chamada, criado_por, atualizado_por) VALUES (:data, :criado_por, :atualizado_por)');
        $insereChamada->execute([
            ':data' => $dataChamada,
            ':criado_por' => $idUsuario,
            ':atualizado_por' => $idUsuario,
        ]);
        $idChamada = (int) $pdo->lastInsertId();

        $inserePresenca = $pdo->prepare("
            INSERT INTO chamada_presencas (id_chamada, id_pessoa, nome_pessoa, tipo_pessoa, presente)
            VALUES (:id_chamada, :id_pessoa, :nome, :tipo, :presente)
        ");
        foreach ($pessoasAtivas as $pessoa) {
            $idPessoa = (int) $pessoa['id_pessoa'];
            $inserePresenca->execute([
                ':id_chamada' => $idChamada,
                ':id_pessoa' => $idPessoa,
                ':nome' => $pessoa['nome'],
                ':tipo' => $pessoa['tipo'],
                ':presente' => isset($presentes[$idPessoa]) ? 1 : 0,
            ]);
        }
    }

    $pdo->commit();
    voltarParaChamada($dataChamada, 'sucesso', 'A chamada foi salva com sucesso.');
} catch (DomainException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    voltarParaChamada($dataChamada, 'erro', $erro->getMessage());
} catch (PDOException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro ao salvar chamada: ' . $erro->getMessage());
    voltarParaChamada($dataChamada, 'erro', 'Não foi possível salvar a chamada. Verifique a configuração do banco de dados e tente novamente.');
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro inesperado ao salvar chamada: ' . $erro->getMessage());
    voltarParaChamada($dataChamada, 'erro', 'Ocorreu um erro inesperado ao salvar a chamada.');
}
