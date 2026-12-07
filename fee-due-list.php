<?php
/**
 * Dedicated Fee Due List Generator Page
 * Filters pending dues by course, payment status, student status, admission dates, and minimum due;
 * supports print report and server-side CSV export.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'course_id' => trim((string) ($_GET['course_id'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? 'active_or_completed')),
    'fee_status' => trim((string) ($_GET['fee_status'] ?? 'pending')),
    'min_due' => trim((string) ($_GET['min_due'] ?? '')),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    'sort' => trim((string) ($_GET['sort'] ?? 'due_desc')),
];

$courses = $pdo ? get_courses($pdo) : [];
$dueRows = $pdo ? get_students_with_fee_summary($pdo, $filters) : [];

$totalNet = 0.0;
$totalPaid = 0.0;
$totalDue = 0.0;
foreach ($dueRows as $row) {
    $totalNet += (float) $row['net_fee'];
    $totalPaid += (float) $row['total_paid'];
    $totalDue += (float) $row['balance_due'];
}

$exportQuery = http_build_query($filters);
$config = app_config();

$pageTitle = 'Fee Due List Generator';
$activePage = 'dues';
require __DIR__ . '/includes/header.php';
?>

<div class="print-only-header">
    <h2><?= e($config['institute_name']) ?> — Fee Due Report</h2>
    <div>Generated on <?= e(date('d M Y, h:i A')) ?> &middot; Matching Records: <?= count($dueRows) ?> &middot; Total Outstanding Due: <?= e(format_currency($totalDue)) ?></div>
</div>

<section class="card no-print">
    <div class="card-header">
        <div>
            <h2 class="card-title">Generate Fee Due List</h2>
            <p class="card-subtitle">Filter students with pending balances, print formatted reports, or export CSV</p>
        </div>
        <div class="actions-cell">
            <a href="api/export-due-list.php?<?= e($exportQuery) ?>" class="btn btn-outline">Export CSV</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print Due List</button>
        </div>
    </div>

    <form method="GET" action="fee-due-list.php" class="filter-bar" style="margin-bottom: 0;">
        <div class="filter-item grow-2">
            <label for="search">Student / Enrollment / Phone</label>
            <input type="search" id="search" name="search" placeholder="Search..." value="<?= e($filters['search']) ?>">
        </div>

        <div class="filter-item">
            <label for="course_id">Course</label>
            <select id="course_id" name="course_id">
                <option value="">All Courses</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (string) $filters['course_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['course_code']) ?> — <?= e($c['course_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-item">
            <label for="fee_status">Due Category</label>
            <select id="fee_status" name="fee_status">
                <option value="pending" <?= $filters['fee_status'] === 'pending' ? 'selected' : '' ?>>All With Dues (&gt; 0)</option>
                <option value="unpaid" <?= $filters['fee_status'] === 'unpaid' ? 'selected' : '' ?>>Completely Unpaid (0 Paid)</option>
                <option value="partial" <?= $filters['fee_status'] === 'partial' ? 'selected' : '' ?>>Partially Paid Only</option>
                <option value="paid" <?= $filters['fee_status'] === 'paid' ? 'selected' : '' ?>>Fully Paid (0 Due)</option>
                <option value="all" <?= $filters['fee_status'] === 'all' ? 'selected' : '' ?>>All Students</option>
            </select>
        </div>

        <div class="filter-item">
            <label for="status">Student Status</label>
            <select id="status" name="status">
                <option value="active_or_completed" <?= $filters['status'] === 'active_or_completed' ? 'selected' : '' ?>>Active &amp; Completed</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active Only</option>
                <option value="completed" <?= $filters['status'] === 'completed' ? 'selected' : '' ?>>Completed Only</option>
                <option value="dropped" <?= $filters['status'] === 'dropped' ? 'selected' : '' ?>>Dropped Only</option>
                <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
            </select>
        </div>

        <div class="filter-item">
            <label for="min_due">Min Due (<?= e($config['currency_symbol']) ?>)</label>
            <input type="number" id="min_due" name="min_due" min="0" step="1" placeholder="0" value="<?= e($filters['min_due']) ?>">
        </div>

        <div class="filter-item">
            <label for="date_from">Admission From</label>
            <input type="date" id="date_from" name="date_from" value="<?= e($filters['date_from']) ?>">
        </div>

        <div class="filter-item">
            <label for="date_to">Admission To</label>
            <input type="date" id="date_to" name="date_to" value="<?= e($filters['date_to']) ?>">
        </div>

        <div class="filter-item">
            <label for="sort">Sort Order</label>
            <select id="sort" name="sort">
                <option value="due_desc" <?= $filters['sort'] === 'due_desc' ? 'selected' : '' ?>>Highest Due First</option>
                <option value="due_asc" <?= $filters['sort'] === 'due_asc' ? 'selected' : '' ?>>Lowest Due First</option>
                <option value="name_asc" <?= $filters['sort'] === 'name_asc' ? 'selected' : '' ?>>Student Name (A–Z)</option>
                <option value="enrollment_asc" <?= $filters['sort'] === 'enrollment_asc' ? 'selected' : '' ?>>Enrollment No.</option>
                <option value="admission_desc" <?= $filters['sort'] === 'admission_desc' ? 'selected' : '' ?>>Newest Admission</option>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Generate List</button>
            <a href="fee-due-list.php" class="btn btn-outline">Reset</a>
        </div>
    </form>
</section>

<div class="kpi-grid">
    <div class="kpi-card accent-primary">
        <div class="kpi-label">Matching Students</div>
        <div class="kpi-value"><?= count($dueRows) ?></div>
        <div class="kpi-meta">Records in generated list</div>
    </div>
    <div class="kpi-card accent-primary">
        <div class="kpi-label">Total Net Fee</div>
        <div class="kpi-value"><?= e(format_currency($totalNet)) ?></div>
        <div class="kpi-meta">Total fee for listed students</div>
    </div>
    <div class="kpi-card accent-success">
        <div class="kpi-label">Total Paid</div>
        <div class="kpi-value text-success"><?= e(format_currency($totalPaid)) ?></div>
        <div class="kpi-meta">Collected against listed students</div>
    </div>
    <div class="kpi-card accent-danger">
        <div class="kpi-label">Total Outstanding Due</div>
        <div class="kpi-value text-danger"><?= e(format_currency($totalDue)) ?></div>
        <div class="kpi-meta">Pending balance to collect</div>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h3 class="card-title">Generated Fee Due List</h3>
            <p class="card-subtitle">Live calculation from MySQL student contracts &amp; fee receipts</p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Enrollment No</th>
                    <th>Student &amp; Phone</th>
                    <th>Course</th>
                    <th>Admission</th>
                    <th>Last Paid</th>
                    <th class="num">Net Fee</th>
                    <th class="num">Paid</th>
                    <th class="num">Balance Due</th>
                    <th class="no-print">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dueRows)): ?>
                    <tr><td colspan="10" class="empty-state">No students matched the selected due list filters.</td></tr>
                <?php else: ?>
                    <?php foreach ($dueRows as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td class="mono">
                                <a href="student-details.php?id=<?= (int) $row['id'] ?>"><?= e($row['enrollment_no']) ?></a>
                            </td>
                            <td>
                                <strong><?= e($row['full_name']) ?></strong>
                                <div class="help-text"><?= e($row['phone']) ?></div>
                            </td>
                            <td>
                                <div><?= e($row['course_name']) ?></div>
                                <div class="help-text mono"><?= e($row['course_code']) ?></div>
                            </td>
                            <td><?= e(format_date($row['admission_date'])) ?></td>
                            <td>
                                <?php if (!empty($row['last_payment_date'])): ?>
                                    <?= e(format_date($row['last_payment_date'])) ?>
                                <?php else: ?>
                                    <span class="badge badge-danger">No payment</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= e(format_currency($row['net_fee'])) ?></td>
                            <td class="num text-success"><?= e(format_currency($row['total_paid'])) ?></td>
                            <td class="num">
                                <?php if ((float) $row['balance_due'] > 0.009): ?>
                                    <strong class="text-danger"><?= e(format_currency($row['balance_due'])) ?></strong>
                                <?php else: ?>
                                    <span class="badge badge-success">Paid</span>
                                <?php endif; ?>
                            </td>
                            <td class="no-print">
                                <?php if ((float) $row['balance_due'] > 0.009): ?>
                                    <a href="fees-deposit.php?student_id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-primary">Collect Fee</a>
                                <?php else: ?>
                                    <a href="student-details.php?id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($dueRows)): ?>
                <tfoot>
                    <tr>
                        <td colspan="6">Report Totals (<?= count($dueRows) ?> Students)</td>
                        <td class="num"><?= e(format_currency($totalNet)) ?></td>
                        <td class="num text-success"><?= e(format_currency($totalPaid)) ?></td>
                        <td class="num text-danger"><?= e(format_currency($totalDue)) ?></td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
