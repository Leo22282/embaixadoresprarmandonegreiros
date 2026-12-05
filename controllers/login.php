<?php
session_start();

require_once '../db/db.php';

$login = $_POST['login'] ?? '';
$senha = $_POST['senha'] ?? '';
if (!is_string($login) || !is_string($senha) || trim($login) === '' || trim($senha) === '') {
    header('Location: ../index.php?erro=1');
    exit;
}

$login = trim($login);
$senha = trim($senha);

try {
    $pdo = (new Embaixada())->pdo();
    $consultaUsuario = $pdo->prepare("
        SELECT id_usuario, login, senha, nivel, ativo
        FROM usuarios
        WHERE login = :login
        LIMIT 1
    ");
    $consultaUsuario->execute([':login' => $login]);
    $usuario = $consultaUsuario->fetch();

    if (!$usuario || (int) $usuario['ativo'] !== 1) {
        header('Location: ../index.php?erro=1');
        exit;
    }

    $senhaBanco = (string) $usuario['senha'];
    $senhaValida = password_verify($senha, $senhaBanco);
    if (!$senhaValida && strlen($senhaBanco) === 32 && ctype_xdigit($senhaBanco)) {
        $senhaValida = hash_equals(strtolower($senhaBanco), md5($senha));
    }
    if (!$senhaValida) {
        $senhaValida = hash_equals($senhaBanco, $senha);
    }

    if (!$senhaValida) {
        header('Location: ../index.php?erro=1');
        exit;
    }

    if (!password_verify($senha, $senhaBanco)) {
        $hashSenha = password_hash($senha, PASSWORD_DEFAULT);
        if ($hashSenha === false) {
            throw new RuntimeException('Não foi possível atualizar a senha protegida.');
        }
        $atualizaSenha = $pdo->prepare('UPDATE usuarios SET senha = :senha WHERE id_usuario = :id_usuario');
        $atualizaSenha->execute([
            ':senha' => $hashSenha,
            ':id_usuario' => $usuario['id_usuario'],
        ]);
    }

    $consultaPessoa = $pdo->prepare("
        SELECT id_pessoa, nome, tipo
        FROM pessoas
        WHERE id_usuario = :id_usuario
        ORDER BY id_pessoa ASC
        LIMIT 1
    ");
    $consultaPessoa->execute([':id_usuario' => $usuario['id_usuario']]);
    $pessoa = $consultaPessoa->fetch();

    session_regenerate_id(true);
    $_SESSION['logado'] = true;
    $_SESSION['id_usuario'] = $usuario['id_usuario'];
    $_SESSION['login'] = $usuario['login'];
    $_SESSION['nivel'] = $usuario['nivel'];
    $_SESSION['nome'] = $pessoa['nome'] ?? $usuario['login'];
    unset($_SESSION['id_pessoa'], $_SESSION['tipo_pessoa'], $_SESSION['nome_pessoa']);

    if ($pessoa) {
        $_SESSION['id_pessoa'] = $pessoa['id_pessoa'];
        $_SESSION['tipo_pessoa'] = $pessoa['tipo'];
        $_SESSION['nome_pessoa'] = $pessoa['nome'];
    }

    header('Location: ../index.php?pagina=pessoas');
    exit;
} catch (Throwable $erro) {
    error_log('Erro ao autenticar usuário: ' . $erro->getMessage());
    header('Location: ../index.php?erro=1');
    exit;
}
