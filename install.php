<?php
/**
 * Safe One-Click MySQL Database Schema & Sample Data Initializer
 * Allows running immediately after starting MySQL (e.g. XAMPP) without manual phpMyAdmin steps.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

ensure_session();
$config = app_config();
$dbConf = $config['db'];

/**
 * Split a SQL file into individual statements after removing single-line '--' comments
 * and replacing default database name if customized in config.
 */
function parse_sql_statements(string $filePath, string $targetDbName): array
{
    if (!is_file($filePath)) {
        throw new RuntimeException('SQL file not found: ' . basename($filePath));
    }
    $raw = file_get_contents($filePath);
    if ($raw === false) {
        throw new RuntimeException('Unable to read SQL file: ' . basename($filePath));
    }

    $lines = preg_split('/\R/', $raw);
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if (strpos($trimmed, '--') === 0 || $trimmed === '') {
            continue;
        }
        $cleanLines[] = $line;
    }

    $sql = implode("\n", $cleanLines);
    $escapedDb = str_replace('`', '``', $targetDbName);
    $sql = str_replace('institute_management', "`{$escapedDb}`", $sql);

    $parts = preg_split('/;\s*(?:\R|$)/', $sql);
    $statements = [];
    foreach ($parts as $part) {
        $stmt = trim($part);
        if ($stmt !== '') {
            $statements[] = $stmt;
        }
    }
    return $statements;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Security verification failed. Please retry.');
        redirect_to('install.php');
    }

    $loadSeed = !empty($_POST['load_seed']);

    try {
        try {
            $pdo = get_pdo();
        } catch (PDOException $connectErr) {
            $pdo = create_pdo_without_db();
        }

        $schemaStatements = parse_sql_statements(__DIR__ . '/database/schema.sql', $dbConf['name']);
        foreach ($schemaStatements as $stmt) {
            if (stripos($stmt, 'CREATE DATABASE') === 0) {
                try {
                    $pdo->exec($stmt);
                } catch (PDOException $dbCreateErr) {
                    // If database already exists (e.g. restricted DB user), verify connectivity before failing
                    get_pdo();
                }
            } else {
                $pdo->exec($stmt);
            }
        }

        $seededNote = '';
        if ($loadSeed) {
            $appPdo = get_pdo();
            $existingCourses = (int) $appPdo->query('SELECT COUNT(*) FROM courses')->fetchColumn();
            if ($existingCourses === 0) {
                $seedStatements = parse_sql_statements(__DIR__ . '/database/seed.sql', $dbConf['name']);
                foreach ($seedStatements as $stmt) {
                    $appPdo->exec($stmt);
                }
                $seededNote = ' Sample courses, students, and fee receipts were also loaded.';
            } else {
                $seededNote = ' Existing data was detected, so sample data was skipped to keep your records safe.';
            }
        }

        set_flash('success', 'Database "' . $dbConf['name'] . '" and tables initialized successfully!' . $seededNote);
        redirect_to('install.php');
    } catch (Throwable $e) {
        set_flash('error', 'Database setup failed: ' . $e->getMessage());
        redirect_to('install.php');
    }
}

$dbStatus = check_db_status();

$pageTitle = 'Database Installer';
$activePage = 'setup';
require __DIR__ . '/includes/header.php';
?>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">MySQL Connection Status</h2>
                <p class="card-subtitle">Active configuration from <code>config/config.php</code></p>
            </div>
            <span class="badge <?= ($dbStatus['connected'] && $dbStatus['schema_ready']) ? 'badge-success' : 'badge-warning' ?>">
                <?= ($dbStatus['connected'] && $dbStatus['schema_ready']) ? 'Ready' : 'Action Needed' ?>
            </span>
        </div>

        <div class="detail-grid" style="margin-bottom: 16px;">
            <div>
                <div class="detail-item-label">Host &amp; Port</div>
                <div class="detail-item-value mono"><?= e($dbConf['host']) ?>:<?= (int) $dbConf['port'] ?></div>
            </div>
            <div>
                <div class="detail-item-label">Database Name</div>
                <div class="detail-item-value mono"><?= e($dbConf['name']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">MySQL User</div>
                <div class="detail-item-value mono"><?= e($dbConf['user']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Server Version</div>
                <div class="detail-item-value mono"><?= e($dbStatus['server_version'] ?: 'Not connected') ?></div>
            </div>
        </div>

        <?php if ($dbStatus['connected'] && $dbStatus['schema_ready']): ?>
            <div class="alert alert-success">
                <span>All required tables (<code>courses</code>, <code>students</code>, <code>fee_payments</code>) exist and MySQL connectivity is verified!</span>
            </div>
            <a href="index.php" class="btn btn-primary">Go to Institute Dashboard &rarr;</a>
        <?php else: ?>
            <div class="alert alert-warning">
                <span><?= e($dbStatus['error'] ?? 'Database not initialized yet.') ?></span>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Initialize Database &amp; Tables</h2>
                <p class="card-subtitle">Creates database &amp; tables using <code>database/schema.sql</code></p>
            </div>
        </div>

        <form method="POST" action="install.php">
            <?= csrf_field() ?>
            <p class="muted" style="margin-top: 0;">
                Ensure the MySQL service is started in XAMPP / WAMP / MySQL Server. Clicking the button below runs
                <code>CREATE DATABASE IF NOT EXISTS</code> and <code>CREATE TABLE IF NOT EXISTS</code> safely without erasing existing rows.
            </p>

            <div class="form-group" style="flex-direction: row; align-items: center; gap: 10px; margin: 16px 0;">
                <input type="checkbox" id="load_seed" name="load_seed" value="1" checked style="width: auto;">
                <label for="load_seed" style="margin: 0; font-weight: 500;">
                    Also insert sample courses, students, and receipts (only if tables are empty)
                </label>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;">
                Run Database Setup Now
            </button>
        </form>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
