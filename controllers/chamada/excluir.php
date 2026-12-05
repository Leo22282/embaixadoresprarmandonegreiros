<?php
session_start();
require_once '../../db/db.php';

function voltarAposExclusao(string $data, string $tipo, string $mensagem): void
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
    exit('Você não tem permissão para excluir chamadas.');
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
    voltarAposExclusao(date('Y-m-d'), 'erro', 'A data da chamada é inválida.');
}

$tokenEnviado = $_POST['csrf_token'] ?? '';
$tokenEsperado = $_SESSION['csrf_chamada'] ?? '';
if (!is_string($tokenEnviado) || !is_string($tokenEsperado) || $tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenEnviado)) {
    voltarAposExclusao($dataChamada, 'erro', 'A sessão expirou. Recarregue a página e tente novamente.');
}

$pdo = (new Embaixada())->pdo();

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('DELETE FROM chamadas WHERE data_chamada = :data');
    $stmt->execute([':data' => $dataChamada]);

    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        voltarAposExclusao($dataChamada, 'erro', 'Não foi encontrada uma chamada salva para essa data.');
    }

    $pdo->commit();
    voltarAposExclusao($dataChamada, 'sucesso', 'A chamada e suas presenças foram excluídas.');
} catch (PDOException $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro ao excluir chamada: ' . $erro->getMessage());
    voltarAposExclusao($dataChamada, 'erro', 'Não foi possível excluir a chamada. Tente novamente.');
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Erro inesperado ao excluir chamada: ' . $erro->getMessage());
    voltarAposExclusao($dataChamada, 'erro', 'Ocorreu um erro inesperado ao excluir a chamada.');
}
