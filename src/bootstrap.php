<?php
declare(strict_types=1);

$config = require getenv('PHPSONIC_CONFIG') ?: __DIR__.'/../config/local.php';
$db = new PDO($config['dsn'], $config['user'] ?? null, $config['password'] ?? null, [
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
if ($sqlite) {
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec('PRAGMA busy_timeout=5000');
} else {
    $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_bin');
}

function query(string $sql, array $values = []): PDOStatement {
    global $db;
    $q = $db->prepare($sql);
    $q->execute($values);
    return $q;
}

function musicRoot(): string {
    global $config;
    $root = realpath($config['music']);
    if (!$root || $root === '/' || !is_dir($root) || !is_readable($root)) {
        throw new RuntimeException('Check music directory');
    }
    return $root;
}

function migrate(): void {
    global $db, $sqlite;
    if ($sqlite) $db->exec('PRAGMA journal_mode=WAL');
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT PRIMARY KEY AUTO_INCREMENT';
    $opts = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin';
    $tables = [
        "users" => "id $id, username VARCHAR(100) NOT NULL UNIQUE, passhash VARCHAR(255) NOT NULL",
        "media" => "id $id, pathkey CHAR(64) UNIQUE NOT NULL, path TEXT NOT NULL,
            parent BIGINT NOT NULL, isdir INTEGER NOT NULL, title TEXT NOT NULL,
            artist TEXT NOT NULL, album TEXT NOT NULL, genre TEXT NOT NULL,
            seconds INTEGER NOT NULL, bytes BIGINT NOT NULL, mtime BIGINT NOT NULL,
            needle TEXT NOT NULL, present INTEGER NOT NULL",
        "lists" => "id $id, owner BIGINT NOT NULL, name VARCHAR(255) NOT NULL,
            FOREIGN KEY(owner) REFERENCES users(id)",
        "entries" => "list_id BIGINT NOT NULL, pos INTEGER NOT NULL, song BIGINT NOT NULL,
            PRIMARY KEY(list_id,pos), FOREIGN KEY(list_id) REFERENCES lists(id) ON DELETE CASCADE,
            FOREIGN KEY(song) REFERENCES media(id)",
        "stars" => "uid BIGINT NOT NULL, song BIGINT NOT NULL, created VARCHAR(32) NOT NULL,
            PRIMARY KEY(uid,song), FOREIGN KEY(uid) REFERENCES users(id), FOREIGN KEY(song) REFERENCES media(id)",
    ];
    foreach ($tables as $name => $fields) $db->exec("CREATE TABLE IF NOT EXISTS $name ($fields)$opts");
    $db->exec('CREATE INDEX IF NOT EXISTS media_parent ON media(parent,present,isdir)');
}
