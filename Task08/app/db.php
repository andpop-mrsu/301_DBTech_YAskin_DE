<?php

declare(strict_types=1);

$dbPath = dirname(__DIR__) . '/data/clinic.db';

if (!file_exists($dbPath)) {
    throw new RuntimeException('Файл базы данных не найден.');
}

$pdo = new PDO('sqlite:' . $dbPath);

$pdo->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$pdo->setAttribute(
    PDO::ATTR_DEFAULT_FETCH_MODE,
    PDO::FETCH_ASSOC
);

$pdo->setAttribute(
    PDO::ATTR_EMULATE_PREPARES,
    false
);

$pdo->exec('PRAGMA foreign_keys = ON');