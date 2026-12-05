<?php
require_once '../../db/db.php';
require_once '../../helpers/FotosPessoa.php';

$embaixada = new Embaixada;

$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $pdo = $embaixada->pdo();
    $pdo->beginTransaction();
    $consultaPessoa = $pdo->prepare('SELECT foto, id_usuario FROM pessoas WHERE id_pessoa = :id');
    $consultaPessoa->execute([':id' => $id]);
    $pessoa = $consultaPessoa->fetch();

    $stmt = $pdo->prepare('DELETE FROM pessoas WHERE id_pessoa = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0 && !empty($pessoa['id_usuario'])) {
        $contaAindaUsada = $pdo->prepare('SELECT COUNT(*) FROM pessoas WHERE id_usuario = :id_usuario');
        $contaAindaUsada->execute([':id_usuario' => $pessoa['id_usuario']]);
        if ((int) $contaAindaUsada->fetchColumn() === 0) {
            $desativaUsuario = $pdo->prepare('UPDATE usuarios SET ativo = 0 WHERE id_usuario = :id_usuario');
            $desativaUsuario->execute([':id_usuario' => $pessoa['id_usuario']]);
        }
    }

    $pdo->commit();

    if ($stmt->rowCount() > 0 && !empty($pessoa['foto'])) {
        FotosPessoa::remover($pessoa['foto'], $pastaImagens);
    }
}

header('Location: ../../index.php?pagina=pessoas');
exit;
