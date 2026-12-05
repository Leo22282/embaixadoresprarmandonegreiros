<?php

class UsuarioPessoa
{
    public static function dataNascimentoValida(string $data): bool
    {
        $dataObj = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        return $dataObj !== false && $dataObj->format('Y-m-d') === $data;
    }

    public static function telefoneEmDigitos(string $telefone): string
    {
        return preg_replace('/\D+/', '', $telefone) ?? '';
    }

    public static function senhaInicial(string $tipo, string $dataNascimento, string $telefone, string $senhaInformada): string
    {
        if ($senhaInformada !== '') {
            return $senhaInformada;
        }

        if ($tipo === 'embaixador') {
            if (!self::dataNascimentoValida($dataNascimento)) {
                throw new DomainException('Informe uma data de nascimento válida para gerar a senha padrão.');
            }
            return str_replace('-', '', $dataNascimento);
        }

        if ($tipo === 'responsavel') {
            $senhaPadrao = self::telefoneEmDigitos($telefone);
            if ($senhaPadrao === '') {
                throw new DomainException('Informe um telefone com números para gerar a senha padrão.');
            }
            return $senhaPadrao;
        }

        if ($tipo === 'conselheiro') {
            throw new DomainException('Informe uma senha para o usuário conselheiro.');
        }

        throw new DomainException('O tipo de pessoa informado não é válido.');
    }

    public static function criar(PDO $pdo, string $nome, string $tipo, string $senha, bool $ativo = true): array
    {
        $login = self::gerarLoginDisponivel($pdo, $nome);
        $hashSenha = password_hash($senha, PASSWORD_DEFAULT);
        if ($hashSenha === false) {
            throw new RuntimeException('Não foi possível proteger a senha do usuário.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO usuarios (login, senha, nivel, ativo)
            VALUES (:login, :senha, :nivel, :ativo)
        ");
        $stmt->execute([
            ':login' => $login,
            ':senha' => $hashSenha,
            ':nivel' => $tipo,
            ':ativo' => $ativo ? 1 : 0,
        ]);

        return [
            'id_usuario' => (int) $pdo->lastInsertId(),
            'login' => $login,
        ];
    }

    public static function gerarLoginDisponivel(PDO $pdo, string $nome): string
    {
        $nomeAscii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
        if ($nomeAscii === false) {
            $nomeAscii = $nome;
        }

        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '.', $nomeAscii) ?? '');
        $base = trim($base, '.');
        if ($base === '') {
            $base = 'pessoa';
        }
        $base = substr($base, 0, 70);

        $stmt = $pdo->prepare('SELECT 1 FROM usuarios WHERE login = :login LIMIT 1');
        for ($sufixo = 1; $sufixo <= 10000; $sufixo++) {
            $finalSufixo = $sufixo === 1 ? '' : '.' . $sufixo;
            $login = substr($base, 0, 80 - strlen($finalSufixo)) . $finalSufixo;
            $stmt->execute([':login' => $login]);
            if (!$stmt->fetchColumn()) {
                return $login;
            }
        }

        throw new RuntimeException('Não foi possível gerar um login único para a pessoa.');
    }
}
