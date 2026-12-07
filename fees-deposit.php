<?php
/**
 * Dedicated Fees Deposit Panel
 * Live student fee lookup, transaction-safe fee collection, and recent deposit receipts.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$selectedStudentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : 0;
$lastReceipt = $_SESSION['last_fee_receipt'] ?? null;
unset($_SESSION['last_fee_receipt']);

$form = [
    'student_id' => $selectedStudentId > 0 ? (string) $selectedStudentId : '',
    'amount_paid' => '',
    'payment_date' => date('Y-m-d'),
    'payment_mode' => 'Cash',
    'transaction_ref' => '',
    'remarks' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!verify_csrf()) {
        set_flash('error', 'Security verification failed. Please submit again.');
        redirect_to('fees-deposit.php');
    }

    $form = array_merge($form, $_POST);
    try {
        $result = deposit_fee($pdo, $_POST);
        $_SESSION['last_fee_receipt'] = $result;
        set_flash(
            'success',
            'Fee deposit saved! Receipt No: ' . $result['receipt_no'] .
            ' | Remaining Balance: ' . format_currency($result['remaining_due'])
        );
        redirect_to('fees-deposit.php?student_id=' . (int) $result['student_id']);
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
    }
}

$allStudents = $pdo ? get_students_with_fee_summary($pdo, ['sort' => 'name_asc']) : [];
$paymentSearch = trim((string) ($_GET['payment_search'] ?? ''));
$recentPayments = $pdo ? get_recent_payments($pdo, 15, $paymentSearch) : [];

$pageTitle = 'Fees Deposit Panel';
$activePage = 'fees';
require __DIR__ . '/includes/header.php';
?>

<?php if ($lastReceipt): ?>
    <div class="card" style="border-color: #6ee7b7; background: #ecfdf5;">
        <div class="card-header" style="margin-bottom: 0;">
            <div>
                <h2 class="card-title" style="color: #065f46;">Fee Receipt Issued: <span class="mono"><?= e($lastReceipt['receipt_no']) ?></span></h2>
                <p class="card-subtitle" style="color: #047857;">
                    Remaining Balance Due: <strong><?= e(format_currency($lastReceipt['remaining_due'])) ?></strong>
                </p>
            </div>
            <div class="actions-cell">
                <a href="receipt.php?id=<?= (int) $lastReceipt['payment_id'] ?>" target="_blank" class="btn btn-success">Print Official Receipt</a>
                <a href="student-details.php?id=<?= (int) $lastReceipt['student_id'] ?>" class="btn btn-outline">View Student Ledger</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="grid-split">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Collect Student Fee</h2>
                <p class="card-subtitle">Validates against balance due inside a database transaction</p>
            </div>
        </div>

        <form method="POST" action="fees-deposit.php">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="fee_student_search">Quick Filter Student Dropdown</label>
                <input type="search" id="fee_student_search" placeholder="Type name, enrollment no, or phone...">
            </div>

            <div class="form-group">
                <label for="fee_student_id">Select Student <span class="req">*</span></label>
                <select id="fee_student_id" name="student_id" required>
                    <option value="">-- Choose a student --</option>
                    <?php foreach ($allStudents as $s): ?>
                        <?php
                        $dueLabel = (float) $s['balance_due'] > 0.009
                            ? 'Due: ' . format_currency($s['balance_due'])
                            : 'Paid';
                        ?>
                        <option value="<?= (int) $s['id'] ?>"
                                <?= (string) $form['student_id'] === (string) $s['id'] ? 'selected' : '' ?>>
                            <?= e($s['enrollment_no']) ?> — <?= e($s['full_name']) ?> (<?= e($s['course_code']) ?> · <?= e($dueLabel) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="fee_amount_paid">Deposit Amount (<?= e(app_config()['currency_symbol']) ?>) <span class="req">*</span></label>
                    <input type="number" id="fee_amount_paid" name="amount_paid" required min="0.01" step="0.01"
                           placeholder="e.g. 5000.00" value="<?= e($form['amount_paid']) ?>">
                </div>
                <div class="form-group" style="justify-content: flex-end;">
                    <label>&nbsp;</label>
                    <button type="button" id="fillFullDueBtn" class="btn btn-outline" disabled>Fill Full Due</button>
                </div>
            </div>

            <div class="form-grid" style="margin-top: 12px;">
                <div class="form-group">
                    <label for="payment_date">Payment Date <span class="req">*</span></label>
                    <input type="date" id="payment_date" name="payment_date" required value="<?= e($form['payment_date']) ?>">
                </div>
                <div class="form-group">
                    <label for="payment_mode">Payment Mode <span class="req">*</span></label>
                    <select id="payment_mode" name="payment_mode" required>
                        <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque'] as $mode): ?>
                            <option value="<?= e($mode) ?>" <?= $form['payment_mode'] === $mode ? 'selected' : '' ?>><?= e($mode) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin-top: 12px;">
                <label for="transaction_ref">Transaction / Cheque Reference</label>
                <input type="text" id="transaction_ref" name="transaction_ref" maxlength="100"
                       placeholder="UPI Ref, NEFT ID, Card Slip, or Cheque No." value="<?= e($form['transaction_ref']) ?>">
            </div>

            <div class="form-group">
                <label for="remarks">Remarks / Installment Note</label>
                <input type="text" id="remarks" name="remarks" maxlength="255"
                       placeholder="e.g. Second installment" value="<?= e($form['remarks']) ?>">
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;" <?= $pdo ? '' : 'disabled' ?>>
                Submit Fee Deposit &amp; Generate Receipt
            </button>
        </form>
    </section>

    <section class="card" id="studentFeePreview">
        <div class="empty-state">
            Select a student from the dropdown to load their live fee ledger and payment history from MySQL.
        </div>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Recent Fee Deposit Transactions</h2>
            <p class="card-subtitle">All fee payments logged in MySQL</p>
        </div>
        <form method="GET" action="fees-deposit.php" class="actions-cell">
            <?php if ($selectedStudentId > 0): ?>
                <input type="hidden" name="student_id" value="<?= $selectedStudentId ?>">
            <?php endif; ?>
            <input type="search" name="payment_search" placeholder="Receipt, student, ref..." value="<?= e($paymentSearch) ?>" style="width: 220px;">
            <button type="submit" class="btn btn-sm btn-primary">Search</button>
            <?php if ($paymentSearch !== ''): ?>
                <a href="fees-deposit.php" class="btn btn-sm btn-outline">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Receipt No</th>
                    <th>Payment Date</th>
                    <th>Student</th>
                    <th>Course</th>
                    <th>Mode &amp; Ref</th>
                    <th>Remarks</th>
                    <th class="num">Amount</th>
                    <th>Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentPayments)): ?>
                    <tr><td colspan="8" class="empty-state">No fee deposits found.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentPayments as $p): ?>
                        <tr>
                            <td class="mono"><strong><?= e($p['receipt_no']) ?></strong></td>
                            <td><?= e(format_date($p['payment_date'])) ?></td>
                            <td>
                                <a href="student-details.php?id=<?= (int) $p['student_id'] ?>"><strong><?= e($p['full_name']) ?></strong></a>
                                <div class="help-text mono"><?= e($p['enrollment_no']) ?></div>
                            </td>
                            <td><?= e($p['course_name']) ?></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($p['payment_mode']) ?></span>
                                <?php if (!empty($p['transaction_ref'])): ?>
                                    <div class="help-text mono"><?= e($p['transaction_ref']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($p['remarks'] ?: '—') ?></td>
                            <td class="num text-success"><strong><?= e(format_currency($p['amount_paid'])) ?></strong></td>
                            <td>
                                <a href="receipt.php?id=<?= (int) $p['id'] ?>" target="_blank" class="btn btn-sm btn-outline">Print Receipt</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
