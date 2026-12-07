<?php
/**
 * MySQL PDO database connection and health utilities.
 */

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    return $config;
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        (int) $db['port'],
        $db['name'],
        $db['charset']
    );

    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function create_pdo_without_db(): PDO
{
    $db = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;charset=%s',
        $db['host'],
        (int) $db['port'],
        $db['charset']
    );

    return new PDO($dsn, $db['user'], $db['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function check_db_status(): array
{
    $dbName = app_config()['db']['name'];

    try {
        $pdo = get_pdo();
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

        $requiredTables = ['courses', 'students', 'fee_payments'];
        $placeholders = implode(',', array_fill(0, count($requiredTables), '?'));
        $stmt = $pdo->prepare(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ($placeholders)"
        );
        $params = array_merge([$dbName], $requiredTables);
        $stmt->execute($params);
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $missing = array_values(array_diff($requiredTables, $existing));
        if (!empty($missing)) {
            return [
                'connected' => true,
                'schema_ready' => false,
                'server_version' => $version,
                'error' => 'Database connected, but required tables are missing: ' . implode(', ', $missing),
            ];
        }

        return [
            'connected' => true,
            'schema_ready' => true,
            'server_version' => $version,
            'error' => null,
        ];
    } catch (PDOException $e) {
        return [
            'connected' => false,
            'schema_ready' => false,
            'server_version' => null,
            'error' => $e->getMessage(),
        ];
    }
}
