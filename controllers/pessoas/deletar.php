<?php
require_once '../../db/db.php';
require_once '../../helpers/FotosPessoa.php';

$embaixada = new Embaixada;

$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $pdo = $embaixada->pdo();
    $consultaFoto = $pdo->prepare('SELECT foto FROM pessoas WHERE id_pessoa = :id');
    $consultaFoto->execute([':id' => $id]);
    $foto = $consultaFoto->fetchColumn();

    $sql = 'DELETE FROM pessoas WHERE id_pessoa = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0 && $foto) {
        FotosPessoa::remover($foto, $pastaImagens);
    }
}

header('Location: ../../index.php?pagina=pessoas');
exit;
