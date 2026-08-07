<?php
declare(strict_types=1);

try {
    $config = require __DIR__ . '/config/app.php';
    $databaseConfig = $config['database'];

    $host = $databaseConfig['host'];
    $port = $databaseConfig['port'];
    $db = $databaseConfig['name'];
    $user = $databaseConfig['user'];
    $pass = $databaseConfig['password'];
    $charset = $databaseConfig['charset'] ?? 'utf8mb4';

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (RuntimeException $e) {
    error_log('Application configuration error: ' . $e->getMessage());
    throw $e;
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    throw $e;
}
