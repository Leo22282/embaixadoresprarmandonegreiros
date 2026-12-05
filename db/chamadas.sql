CREATE TABLE IF NOT EXISTS chamadas (
    id_chamada INT(11) NOT NULL AUTO_INCREMENT,
    data_chamada DATE NOT NULL,
    criado_por INT(11) NOT NULL,
    atualizado_por INT(11) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_chamada),
    UNIQUE KEY uq_chamadas_data (data_chamada)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chamada_presencas (
    id_chamada_presenca INT(11) NOT NULL AUTO_INCREMENT,
    id_chamada INT(11) NOT NULL,
    id_pessoa INT(11) NOT NULL,
    nome_pessoa VARCHAR(150) NOT NULL,
    tipo_pessoa VARCHAR(32) NOT NULL,
    presente TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id_chamada_presenca),
    UNIQUE KEY uq_chamada_pessoa (id_chamada, id_pessoa),
    CONSTRAINT fk_chamada_presencas_chamada
        FOREIGN KEY (id_chamada) REFERENCES chamadas (id_chamada)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
