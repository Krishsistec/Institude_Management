<?php
/**
 * Live Database Health Check Endpoint (GET /api/health.php)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

$status = check_db_status();
$httpCode = ($status['connected'] && $status['schema_ready']) ? 200 : 503;
http_response_code($httpCode);

$counts = null;
if ($status['connected'] && $status['schema_ready']) {
    try {
        $pdo = get_pdo();
        $counts = [
            'courses' => (int) $pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn(),
            'students' => (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
            'fee_payments' => (int) $pdo->query('SELECT COUNT(*) FROM fee_payments')->fetchColumn(),
        ];
    } catch (Throwable $e) {
        // Ignore secondary count failures
    }
}

echo json_encode([
    'success' => $status['connected'] && $status['schema_ready'],
    'database' => app_config()['db']['name'],
    'connected' => $status['connected'],
    'schema_ready' => $status['schema_ready'],
    'server_version' => $status['server_version'],
    'counts' => $counts,
    'error' => $status['error'],
    'timestamp' => date('c'),
], JSON_PRETTY_PRINT);
