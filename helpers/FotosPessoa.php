<?php

require_once __DIR__ . '/../validators/ValidadorImagem.php';

class FotosPessoa
{
    public static function salvar(array $arquivo, string $diretorioImagens): string
    {
        $extensao = ValidadorImagem::validar($arquivo);
        $diretorio = rtrim($diretorioImagens, '/\\') . DIRECTORY_SEPARATOR . 'pessoas';

        if (!is_dir($diretorio) && !mkdir($diretorio, 0755, true) && !is_dir($diretorio)) {
            throw new RuntimeException('Não foi possível criar a pasta de fotos.');
        }

        $nome = bin2hex(random_bytes(16)) . '.' . $extensao;
        if (!move_uploaded_file($arquivo['tmp_name'], $diretorio . DIRECTORY_SEPARATOR . $nome)) {
            throw new RuntimeException('Não foi possível salvar a foto.');
        }

        return 'images/pessoas/' . $nome;
    }

    public static function remover(?string $foto, string $diretorioImagens): void
    {
        if (!is_string($foto) || !preg_match('#\Aimages/pessoas/[a-f0-9]{32}\.(jpg|png|gif|webp)\z#', $foto)) {
            return;
        }

        $caminho = rtrim($diretorioImagens, '/\\')
            . DIRECTORY_SEPARATOR . 'pessoas'
            . DIRECTORY_SEPARATOR . basename($foto);

        if (is_file($caminho) && !unlink($caminho)) {
            error_log('Não foi possível remover a foto de uma pessoa: ' . $caminho);
        }
    }
}
