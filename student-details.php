<?php
/**
 * Dedicated Individual Student Profile & Fee Ledger Page (?id=...)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$studentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$student = ($pdo && $studentId > 0) ? get_student_by_id($pdo, $studentId) : null;
$payments = ($pdo && $student) ? get_student_payments($pdo, $studentId) : [];

$pageTitle = $student ? ('Student Profile: ' . $student['full_name']) : 'Student Profile';
$activePage = 'students';
require __DIR__ . '/includes/header.php';
?>

<?php if (!$student): ?>
    <div class="card">
        <h2>Student Record Not Found</h2>
        <p class="muted">The requested student record does not exist or could not be loaded.</p>
        <a href="students.php" class="btn btn-primary">Back to Student Info</a>
    </div>
<?php else: ?>
    <?php
    $badgeClass = $student['status'] === 'active' ? 'badge-primary' : ($student['status'] === 'completed' ? 'badge-success' : 'badge-neutral');
    ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">
                    <?= e($student['full_name']) ?>
                    <span class="mono badge badge-neutral" style="margin-left: 6px;"><?= e($student['enrollment_no']) ?></span>
                    <span class="badge <?= $badgeClass ?>" style="margin-left: 4px;"><?= e(ucfirst($student['status'])) ?></span>
                </h2>
                <p class="card-subtitle"><?= e($student['course_code']) ?> — <?= e($student['course_name']) ?> (<?= (int) $student['duration_months'] ?> months)</p>
            </div>
            <div class="actions-cell no-print">
                <a href="students.php" class="btn btn-outline">&larr; All Students</a>
                <?php if ((float) $student['balance_due'] > 0.009): ?>
                    <a href="fees-deposit.php?student_id=<?= (int) $student['id'] ?>" class="btn btn-success">Deposit Fee</a>
                <?php endif; ?>
                <button type="button" class="btn btn-outline" onclick="window.print()">Print Profile</button>
            </div>
        </div>

        <div class="detail-grid" style="margin-top: 8px;">
            <div>
                <div class="detail-item-label">Guardian Name</div>
                <div class="detail-item-value"><?= e($student['guardian_name'] ?: '—') ?></div>
            </div>
            <div>
                <div class="detail-item-label">Phone Number</div>
                <div class="detail-item-value"><?= e($student['phone']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Email Address</div>
                <div class="detail-item-value"><?= e($student['email'] ?: '—') ?></div>
            </div>
            <div>
                <div class="detail-item-label">Gender / Date of Birth</div>
                <div class="detail-item-value"><?= e($student['gender']) ?> &middot; <?= e(format_date($student['dob'])) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Admission Date</div>
                <div class="detail-item-value"><?= e(format_date($student['admission_date'])) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Address</div>
                <div class="detail-item-value"><?= e($student['address'] ?: '—') ?></div>
            </div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card accent-primary">
            <div class="kpi-label">Agreed Course Fee</div>
            <div class="kpi-value"><?= e(format_currency($student['course_fee'])) ?></div>
            <div class="kpi-meta">Discount: <?= e(format_currency($student['discount_amount'])) ?></div>
        </div>
        <div class="kpi-card accent-primary">
            <div class="kpi-label">Net Payable Fee</div>
            <div class="kpi-value"><?= e(format_currency($student['net_fee'])) ?></div>
            <div class="kpi-meta">Total contractual fee</div>
        </div>
        <div class="kpi-card accent-success">
            <div class="kpi-label">Total Deposited</div>
            <div class="kpi-value text-success"><?= e(format_currency($student['total_paid'])) ?></div>
            <div class="kpi-meta"><?= (int) $student['payment_count'] ?> receipt(s)</div>
        </div>
        <div class="kpi-card <?= (float) $student['balance_due'] > 0.009 ? 'accent-danger' : 'accent-success' ?>">
            <div class="kpi-label">Pending Due</div>
            <div class="kpi-value <?= (float) $student['balance_due'] > 0.009 ? 'text-danger' : 'text-success' ?>">
                <?= e(format_currency($student['balance_due'])) ?>
            </div>
            <div class="kpi-meta">Last paid: <?= e(format_date($student['last_payment_date'])) ?></div>
        </div>
    </div>

    <section class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Fee Deposit Ledger</h3>
                <p class="card-subtitle">Complete chronological payment receipts</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Receipt No</th>
                        <th>Payment Date</th>
                        <th>Mode</th>
                        <th>Reference</th>
                        <th>Remarks</th>
                        <th class="num">Amount Paid</th>
                        <th class="no-print">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="7" class="empty-state">No fee deposits recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td class="mono"><?= e($p['receipt_no']) ?></td>
                                <td><?= e(format_date($p['payment_date'])) ?></td>
                                <td><span class="badge badge-neutral"><?= e($p['payment_mode']) ?></span></td>
                                <td class="mono"><?= e($p['transaction_ref'] ?: '—') ?></td>
                                <td><?= e($p['remarks'] ?: '—') ?></td>
                                <td class="num text-success"><strong><?= e(format_currency($p['amount_paid'])) ?></strong></td>
                                <td class="no-print">
                                    <a href="receipt.php?id=<?= (int) $p['id'] ?>" target="_blank" class="btn btn-sm btn-outline">Print Receipt</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
