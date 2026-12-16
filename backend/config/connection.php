<?php
declare(strict_types=1);

function spendwiseConfig(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $configPath = __DIR__ . '/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Missing backend/config/config.php. Copy config.example.php and set local database values.');
    }

    $config = require $configPath;
    if (!is_array($config)) {
        throw new RuntimeException('Database configuration is invalid.');
    }
    foreach (['dsn', 'username', 'password'] as $key) {
        if (!array_key_exists($key, $config) || !is_string($config[$key]) || ($key !== 'password' && $config[$key] === '')) {
            throw new RuntimeException("Database configuration must include a non-empty {$key}.");
        }
    }

    return $config;
}

function spendwisePdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = spendwiseConfig();
    $pdo = new PDO($config['dsn'], $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
