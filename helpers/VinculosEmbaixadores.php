<?php

class VinculosEmbaixadores
{
    public static function normalizarIds($valor): array
    {
        if (!is_array($valor)) {
            throw new DomainException('A lista de vínculos enviada é inválida.');
        }

        $ids = [];
        foreach ($valor as $valorId) {
            if (!is_scalar($valorId)) {
                throw new DomainException('A lista de vínculos enviada é inválida.');
            }

            $id = filter_var($valorId, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0 || isset($ids[$id])) {
                throw new DomainException('A lista de vínculos enviada é inválida.');
            }

            $ids[$id] = (int) $id;
        }

        return array_values($ids);
    }

    public static function listarResponsaveis(PDO $pdo, int $idEmbaixador = 0): array
    {
        $stmt = $pdo->prepare("
            SELECT DISTINCT p.id_pessoa, p.nome, p.status
            FROM pessoas p
            LEFT JOIN usuarios u ON u.id_usuario = p.id_usuario
            WHERE p.id_pessoa <> :id_embaixador
              AND (
                    (p.status = 'ativo'
                     AND (p.tipo IN ('responsavel', 'conselheiro')
                          OR u.nivel IN ('responsavel', 'conselheiro', 'admin')))
                    OR EXISTS (
                        SELECT 1
                        FROM responsavel_embaixador re
                        WHERE re.id_responsavel = p.id_pessoa
                          AND re.id_embaixador = :id_embaixador_existente
                          AND re.ativo = 1
                    )
              )
            ORDER BY p.nome ASC
        ");
        $stmt->execute([
            ':id_embaixador' => $idEmbaixador,
            ':id_embaixador_existente' => $idEmbaixador,
        ]);
        return $stmt->fetchAll();
    }

    public static function listarEmbaixadores(PDO $pdo, int $idResponsavel = 0): array
    {
        $stmt = $pdo->prepare("
            SELECT p.id_pessoa, p.nome, p.status
            FROM pessoas p
            WHERE p.id_pessoa <> :id_responsavel_excluir
              AND (
                    (p.status = 'ativo' AND p.tipo = 'embaixador')
                    OR EXISTS (
                    SELECT 1
                    FROM responsavel_embaixador re
                    WHERE re.id_embaixador = p.id_pessoa
                      AND re.id_responsavel = :id_responsavel_existente
                      AND re.ativo = 1
                    )
              )
            ORDER BY p.nome ASC
        ");
        $stmt->execute([
            ':id_responsavel_excluir' => $idResponsavel,
            ':id_responsavel_existente' => $idResponsavel,
        ]);
        return $stmt->fetchAll();
    }

    public static function idsResponsaveis(PDO $pdo, int $idEmbaixador): array
    {
        $stmt = $pdo->prepare('SELECT id_responsavel FROM responsavel_embaixador WHERE id_embaixador = :id AND ativo = 1');
        $stmt->execute([':id' => $idEmbaixador]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function idsEmbaixadores(PDO $pdo, int $idResponsavel): array
    {
        $stmt = $pdo->prepare('SELECT id_embaixador FROM responsavel_embaixador WHERE id_responsavel = :id AND ativo = 1');
        $stmt->execute([':id' => $idResponsavel]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public static function validarResponsaveis(PDO $pdo, array $ids, int $idEmbaixador): void
    {
        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            SELECT DISTINCT p.id_pessoa
            FROM pessoas p
            LEFT JOIN usuarios u ON u.id_usuario = p.id_usuario
            WHERE p.id_pessoa IN ($placeholders)
              AND p.id_pessoa <> ?
              AND (
                    (p.status = 'ativo'
                     AND (p.tipo IN ('responsavel', 'conselheiro')
                          OR u.nivel IN ('responsavel', 'conselheiro', 'admin')))
                    OR EXISTS (
                        SELECT 1
                        FROM responsavel_embaixador re
                        WHERE re.id_responsavel = p.id_pessoa
                          AND re.id_embaixador = ?
                          AND re.ativo = 1
                    )
              )
        ");
        $stmt->execute(array_merge($ids, [$idEmbaixador, $idEmbaixador]));

        if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) {
            throw new DomainException('Um ou mais responsáveis não estão ativos ou não podem ser vinculados.');
        }
    }

    public static function validarEmbaixadores(PDO $pdo, array $ids, int $idResponsavel): void
    {
        if (empty($ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            SELECT p.id_pessoa
            FROM pessoas p
            WHERE p.id_pessoa IN ($placeholders)
              AND p.id_pessoa <> ?
              AND (
                    (p.status = 'ativo' AND p.tipo = 'embaixador')
                    OR EXISTS (
                        SELECT 1
                        FROM responsavel_embaixador re
                        WHERE re.id_embaixador = p.id_pessoa
                          AND re.id_responsavel = ?
                          AND re.ativo = 1
                    )
              )
        ");
        $stmt->execute(array_merge($ids, [$idResponsavel, $idResponsavel]));

        if (count($stmt->fetchAll(PDO::FETCH_COLUMN)) !== count($ids)) {
            throw new DomainException('Um ou mais embaixadores não estão ativos ou não podem ser vinculados.');
        }
    }

    public static function sincronizarResponsaveis(PDO $pdo, int $idEmbaixador, array $ids): void
    {
        $stmt = $pdo->prepare('UPDATE responsavel_embaixador SET ativo = 0 WHERE id_embaixador = :id AND ativo = 1');
        $stmt->execute([':id' => $idEmbaixador]);
        self::inserirVinculos($pdo, $ids, $idEmbaixador, true);
    }

    public static function sincronizarEmbaixadores(PDO $pdo, int $idResponsavel, array $ids): void
    {
        $stmt = $pdo->prepare('UPDATE responsavel_embaixador SET ativo = 0 WHERE id_responsavel = :id AND ativo = 1');
        $stmt->execute([':id' => $idResponsavel]);
        self::inserirVinculos($pdo, $ids, $idResponsavel, false);
    }

    private static function inserirVinculos(PDO $pdo, array $ids, int $idPessoa, bool $pessoaEhEmbaixador): void
    {
        $stmt = $pdo->prepare("
            INSERT INTO responsavel_embaixador (id_responsavel, id_embaixador, relacionamento, ativo)
            VALUES (:id_responsavel, :id_embaixador, 'responsavel', 1)
            ON DUPLICATE KEY UPDATE relacionamento = VALUES(relacionamento), ativo = 1
        ");

        foreach ($ids as $idVinculado) {
            $stmt->execute([
                ':id_responsavel' => $pessoaEhEmbaixador ? $idVinculado : $idPessoa,
                ':id_embaixador' => $pessoaEhEmbaixador ? $idPessoa : $idVinculado,
            ]);
        }
    }
}
