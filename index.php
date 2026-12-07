<?php
/**
 * Institute Overview Dashboard
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();

$stats = [
    'total_courses' => 0,
    'active_courses' => 0,
    'total_students' => 0,
    'active_students' => 0,
    'completed_students' => 0,
    'total_net_billed' => 0,
    'total_receipts' => 0,
    'total_collected' => 0,
    'students_with_dues' => 0,
    'total_pending_due' => 0,
];
$recentStudents = [];
$recentPayments = [];

if ($dbStatus['connected'] && $dbStatus['schema_ready']) {
    $pdo = get_pdo();
    $stats = get_dashboard_stats($pdo);
    $recentStudents = get_students_with_fee_summary($pdo, ['sort' => 'newest', 'limit' => 5]);
    $recentPayments = get_recent_payments($pdo, 5);
}

$pageTitle = 'Institute Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="module-grid">
    <a href="register.php" class="module-tile">
        <span class="module-tile-title">1. Registration Panel &rarr;</span>
        <span class="module-tile-desc">Admit new students, assign courses, configure discounts, and record admission deposits.</span>
    </a>
    <a href="students.php" class="module-tile">
        <span class="module-tile-title">2. Student Info &rarr;</span>
        <span class="module-tile-desc">Search student profiles, contact details, enrolled courses, and fee balance status.</span>
    </a>
    <a href="fees-deposit.php" class="module-tile">
        <span class="module-tile-title">3. Fees Deposit Panel &rarr;</span>
        <span class="module-tile-desc">Collect tuition installments, view payment history, and print official fee receipts.</span>
    </a>
    <a href="fee-due-list.php" class="module-tile">
        <span class="module-tile-title">4. Fee Due List Generator &rarr;</span>
        <span class="module-tile-desc">Filter pending dues by course/date, print reports, or export CSV spreadsheets.</span>
    </a>
    <a href="courses.php" class="module-tile">
        <span class="module-tile-title">5. Course Page &rarr;</span>
        <span class="module-tile-desc">Manage institute courses, durations, fee structures, and per-course collections.</span>
    </a>
</div>

<div class="kpi-grid">
    <div class="kpi-card accent-primary">
        <div class="kpi-label">Total Students</div>
        <div class="kpi-value"><?= (int) $stats['total_students'] ?></div>
        <div class="kpi-meta"><?= (int) $stats['active_students'] ?> active &middot; <?= (int) $stats['completed_students'] ?> completed</div>
    </div>
    <div class="kpi-card accent-primary">
        <div class="kpi-label">Courses Offered</div>
        <div class="kpi-value"><?= (int) $stats['active_courses'] ?></div>
        <div class="kpi-meta"><?= (int) $stats['total_courses'] ?> total courses configured</div>
    </div>
    <div class="kpi-card accent-success">
        <div class="kpi-label">Total Fees Collected</div>
        <div class="kpi-value text-success"><?= e(format_currency($stats['total_collected'])) ?></div>
        <div class="kpi-meta"><?= (int) $stats['total_receipts'] ?> fee receipt(s) recorded</div>
    </div>
    <div class="kpi-card accent-danger">
        <div class="kpi-label">Pending Fee Dues</div>
        <div class="kpi-value text-danger"><?= e(format_currency($stats['total_pending_due'])) ?></div>
        <div class="kpi-meta"><?= (int) $stats['students_with_dues'] ?> student(s) with balance due</div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Recent Student Registrations</h2>
                <p class="card-subtitle">Latest admissions saved in MySQL</p>
            </div>
            <a href="students.php" class="btn btn-sm btn-outline">View All Students</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Enrollment</th>
                        <th>Student</th>
                        <th>Course</th>
                        <th class="num">Due</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentStudents)): ?>
                        <tr><td colspan="4" class="empty-state">No students registered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentStudents as $s): ?>
                            <tr>
                                <td class="mono"><a href="student-details.php?id=<?= (int) $s['id'] ?>"><?= e($s['enrollment_no']) ?></a></td>
                                <td>
                                    <strong><?= e($s['full_name']) ?></strong><br>
                                    <span class="help-text"><?= e($s['phone']) ?></span>
                                </td>
                                <td><?= e($s['course_name']) ?></td>
                                <td class="num">
                                    <?php if ((float) $s['balance_due'] <= 0.009): ?>
                                        <span class="badge badge-success">Paid</span>
                                    <?php else: ?>
                                        <span class="text-danger"><strong><?= e(format_currency($s['balance_due'])) ?></strong></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Recent Fee Deposits</h2>
                <p class="card-subtitle">Latest fee receipts issued</p>
            </div>
            <a href="fees-deposit.php" class="btn btn-sm btn-outline">Collect Fee</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Receipt</th>
                        <th>Student</th>
                        <th>Date &amp; Mode</th>
                        <th class="num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentPayments)): ?>
                        <tr><td colspan="4" class="empty-state">No fee receipts recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentPayments as $p): ?>
                            <tr>
                                <td class="mono"><a href="receipt.php?id=<?= (int) $p['id'] ?>" target="_blank"><?= e($p['receipt_no']) ?></a></td>
                                <td>
                                    <strong><?= e($p['full_name']) ?></strong><br>
                                    <span class="help-text"><?= e($p['enrollment_no']) ?></span>
                                </td>
                                <td>
                                    <?= e(format_date($p['payment_date'])) ?><br>
                                    <span class="badge badge-neutral"><?= e($p['payment_mode']) ?></span>
                                </td>
                                <td class="num text-success"><strong><?= e(format_currency($p['amount_paid'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
