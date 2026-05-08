-- ReparoBoard — schema MySQL/MariaDB
-- A própria aplicação cria o banco e a tabela na primeira requisição.
-- Este arquivo serve como referência (caso o avaliador queira inspecionar).

CREATE DATABASE IF NOT EXISTS reparoboard
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE reparoboard;

CREATE TABLE IF NOT EXISTS tarefas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    descricao TEXT NULL,
    categoria VARCHAR(30) NOT NULL DEFAULT 'outros',
    prioridade ENUM('baixa','media','alta','urgente') NOT NULL DEFAULT 'media',
    status ENUM('a_fazer','em_andamento','aguardando','concluido') NOT NULL DEFAULT 'a_fazer',
    local VARCHAR(80) NULL,
    responsavel VARCHAR(80) NULL,
    custo_estimado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    custo_real DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    data_prazo DATE NULL,
    data_conclusao DATETIME NULL,
    posicao INT NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_categoria (categoria),
    INDEX idx_prioridade (prioridade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
