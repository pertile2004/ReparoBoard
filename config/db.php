<?php
/**
 * Conexão com banco de dados (PDO).
 *
 * Padrão: MySQL (XAMPP). Cria o banco `reparoboard` e a tabela `tarefas`
 * automaticamente na primeira requisição. Caso o MySQL esteja indisponível,
 * faz fallback para SQLite gravando em data/reparoboard.sqlite.
 */

declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'reparoboard';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $opts = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $dsnServer = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT);
        $tmp = new PDO($dsnServer, DB_USER, DB_PASS, $opts);
        $tmp->exec(sprintf(
            "CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
            DB_NAME
        ));

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        bootstrapMySQL($pdo);
        return $pdo;
    } catch (PDOException $e) {
        // Fallback: SQLite — garante que a aplicação roda mesmo sem MySQL ativo.
        $dir = __DIR__ . '/../data';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $pdo = new PDO('sqlite:' . $dir . '/reparoboard.sqlite', null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        bootstrapSQLite($pdo);
        return $pdo;
    }
}

function dbDriver(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function bootstrapMySQL(PDO $pdo): void
{
    $sql = <<<SQL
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
SQL;
    $pdo->exec($sql);
}

function bootstrapSQLite(PDO $pdo): void
{
    $sql = <<<SQL
CREATE TABLE IF NOT EXISTS tarefas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo TEXT NOT NULL,
    descricao TEXT NULL,
    categoria TEXT NOT NULL DEFAULT 'outros',
    prioridade TEXT NOT NULL DEFAULT 'media' CHECK (prioridade IN ('baixa','media','alta','urgente')),
    status TEXT NOT NULL DEFAULT 'a_fazer' CHECK (status IN ('a_fazer','em_andamento','aguardando','concluido')),
    local TEXT NULL,
    responsavel TEXT NULL,
    custo_estimado REAL NOT NULL DEFAULT 0,
    custo_real REAL NOT NULL DEFAULT 0,
    data_prazo TEXT NULL,
    data_conclusao TEXT NULL,
    posicao INTEGER NOT NULL DEFAULT 0,
    criado_em TEXT NOT NULL DEFAULT (datetime('now','localtime')),
    atualizado_em TEXT NOT NULL DEFAULT (datetime('now','localtime'))
);
CREATE INDEX IF NOT EXISTS idx_status ON tarefas(status);
CREATE INDEX IF NOT EXISTS idx_categoria ON tarefas(categoria);
CREATE INDEX IF NOT EXISTS idx_prioridade ON tarefas(prioridade);
SQL;
    $pdo->exec($sql);
}
