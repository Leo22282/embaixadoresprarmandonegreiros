<?php
session_start();
require_once '../../db/db.php';
require_once '../../helpers/FotosPessoa.php';

header('Content-Type: application/json; charset=utf-8');

function responderAtualizacaoFoto(int $status, array $resposta): void
{
    http_response_code($status);
    echo json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!isset($_SESSION['logado'])) {
    responderAtualizacaoFoto(401, ['success' => false, 'message' => 'Sua sessão expirou. Entre novamente.']);
}

if (!in_array($_SESSION['nivel'] ?? '', ['admin', 'conselheiro'], true)) {
    responderAtualizacaoFoto(403, ['success' => false, 'message' => 'Você não tem permissão para atualizar fotos.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderAtualizacaoFoto(405, ['success' => false, 'message' => 'Método não permitido.']);
}

$tokenEnviado = $_POST['csrf_token'] ?? '';
$tokenEsperado = $_SESSION['csrf_chamada'] ?? '';
if (!is_string($tokenEnviado) || !is_string($tokenEsperado) || $tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenEnviado)) {
    responderAtualizacaoFoto(403, ['success' => false, 'message' => 'A sessão expirou. Recarregue a chamada e tente novamente.']);
}

$idPessoa = filter_var($_POST['id_pessoa'] ?? null, FILTER_VALIDATE_INT);
if ($idPessoa === false || $idPessoa === null || $idPessoa <= 0) {
    responderAtualizacaoFoto(400, ['success' => false, 'message' => 'O participante informado é inválido.']);
}

try {
    $arquivoFoto = FotosPessoa::uploadRecebido($_FILES);
} catch (Throwable $erro) {
    responderAtualizacaoFoto(400, ['success' => false, 'message' => 'O arquivo enviado é inválido.']);
}

if ($arquivoFoto === null || ($arquivoFoto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    responderAtualizacaoFoto(400, ['success' => false, 'message' => 'Selecione ou tire uma foto antes de enviar.']);
}

try {
    $pdo = (new Embaixada())->pdo();
    $consultaPessoa = $pdo->prepare("SELECT foto FROM pessoas WHERE id_pessoa = :id AND tipo = 'embaixador'");
    $consultaPessoa->execute([':id' => $idPessoa]);
    $fotoAnterior = $consultaPessoa->fetchColumn();
} catch (Throwable $erro) {
    error_log('Erro ao consultar embaixador para atualização de foto: ' . $erro->getMessage());
    responderAtualizacaoFoto(500, ['success' => false, 'message' => 'Ocorreu um erro ao localizar o participante.']);
}

if ($fotoAnterior === false) {
    responderAtualizacaoFoto(404, ['success' => false, 'message' => 'O embaixador não foi encontrado.']);
}

try {
    $fotoNova = FotosPessoa::salvar($arquivoFoto, $pastaImagens);
} catch (Throwable $erro) {
    responderAtualizacaoFoto(422, ['success' => false, 'message' => 'Não foi possível salvar a foto. Use JPEG, PNG, GIF ou WebP de até 5 MB.']);
}

try {
    $pdo->beginTransaction();
    $atualizaFoto = $pdo->prepare("UPDATE pessoas SET foto = :foto WHERE id_pessoa = :id AND tipo = 'embaixador'");
    $atualizaFoto->execute([
        ':foto' => $fotoNova,
        ':id' => $idPessoa,
    ]);
    if ($atualizaFoto->rowCount() !== 1) {
        throw new RuntimeException('A foto do embaixador não foi atualizada.');
    }
    $pdo->commit();
} catch (Throwable $erro) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    FotosPessoa::remover($fotoNova, $pastaImagens);
    error_log('Erro ao atualizar foto pela chamada: ' . $erro->getMessage());
    responderAtualizacaoFoto(500, ['success' => false, 'message' => 'Ocorreu um erro ao atualizar a foto. Tente novamente.']);
}

if (is_string($fotoAnterior) && $fotoAnterior !== '') {
    FotosPessoa::remover($fotoAnterior, $pastaImagens);
}

responderAtualizacaoFoto(200, [
    'success' => true,
    'foto' => $fotoNova,
    'message' => 'Foto atualizada.',
]);
