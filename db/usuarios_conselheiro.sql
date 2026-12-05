ALTER TABLE usuarios
    MODIFY nivel ENUM('admin', 'responsavel', 'embaixador', 'conselheiro')
    NOT NULL DEFAULT 'responsavel';
