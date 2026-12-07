<?php
/**
 * Printable Official Fee Receipt (?id=...)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$paymentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$receipt = ($pdo && $paymentId > 0) ? get_payment_receipt($pdo, $paymentId) : null;
$config = app_config();

$pageTitle = $receipt ? ('Fee Receipt ' . $receipt['receipt_no']) : 'Fee Receipt';
$activePage = 'fees';
require __DIR__ . '/includes/header.php';
?>

<?php if (!$receipt): ?>
    <div class="card">
        <h2>Receipt Not Found</h2>
        <p class="muted">The requested fee receipt could not be found.</p>
        <a href="fees-deposit.php" class="btn btn-primary">Back to Fees Deposit Panel</a>
    </div>
<?php else: ?>
    <?php
    $balanceAfterReceipt = max((float) $receipt['net_fee'] - (float) $receipt['paid_up_to_receipt'], 0.00);
    ?>
    <div class="actions-cell no-print" style="margin-bottom: 16px; justify-content: space-between;">
        <a href="fees-deposit.php?student_id=<?= (int) $receipt['student_id'] ?>" class="btn btn-outline">&larr; Back to Fees Deposit</a>
        <div class="actions-cell">
            <a href="student-details.php?id=<?= (int) $receipt['student_id'] ?>" class="btn btn-outline">Student Ledger</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>

    <article class="receipt-sheet">
        <div class="receipt-header">
            <div>
                <h2 style="margin: 0 0 4px; font-size: 22px;"><?= e($config['institute_name']) ?></h2>
                <div class="muted"><?= e($config['institute_address']) ?></div>
                <div class="muted">Phone: <?= e($config['institute_phone']) ?> &middot; Email: <?= e($config['institute_email']) ?></div>
            </div>
            <div style="text-align: right;">
                <span class="badge badge-primary" style="font-size: 12px; margin-bottom: 6px;">OFFICIAL FEE RECEIPT</span>
                <div class="mono" style="font-size: 16px; font-weight: 700;"><?= e($receipt['receipt_no']) ?></div>
                <div class="muted">Date: <?= e(format_date($receipt['payment_date'])) ?></div>
            </div>
        </div>

        <div class="detail-grid" style="margin-bottom: 20px;">
            <div>
                <div class="detail-item-label">Student Name</div>
                <div class="detail-item-value"><?= e($receipt['full_name']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Enrollment Number</div>
                <div class="detail-item-value mono"><?= e($receipt['enrollment_no']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Guardian Name</div>
                <div class="detail-item-value"><?= e($receipt['guardian_name'] ?: '—') ?></div>
            </div>
            <div>
                <div class="detail-item-label">Phone</div>
                <div class="detail-item-value"><?= e($receipt['phone']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Enrolled Course</div>
                <div class="detail-item-value"><?= e($receipt['course_code']) ?> — <?= e($receipt['course_name']) ?></div>
            </div>
            <div>
                <div class="detail-item-label">Payment Mode</div>
                <div class="detail-item-value">
                    <?= e($receipt['payment_mode']) ?>
                    <?= !empty($receipt['transaction_ref']) ? ' (' . e($receipt['transaction_ref']) . ')' : '' ?>
                </div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Description</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>Tuition / Course Fee Installment</strong>
                        <?php if (!empty($receipt['remarks'])): ?>
                            <div class="help-text">Remarks: <?= e($receipt['remarks']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="num"><strong><?= e(format_currency($receipt['amount_paid'])) ?></strong></td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td>Total Paid in This Receipt</td>
                    <td class="num text-success" style="font-size: 16px;"><?= e(format_currency($receipt['amount_paid'])) ?></td>
                </tr>
            </tfoot>
        </table>

        <div class="summary-box" style="margin-top: 20px;">
            <div class="summary-row">
                <span>Total Net Course Fee (Course <?= e(format_currency($receipt['course_fee'])) ?> &minus; Discount <?= e(format_currency($receipt['discount_amount'])) ?>)</span>
                <span><?= e(format_currency($receipt['net_fee'])) ?></span>
            </div>
            <div class="summary-row">
                <span>Cumulative Paid Up To This Receipt</span>
                <span class="text-success"><?= e(format_currency($receipt['paid_up_to_receipt'])) ?></span>
            </div>
            <div class="summary-row total">
                <span>Balance Due After This Receipt</span>
                <span class="<?= $balanceAfterReceipt > 0.009 ? 'text-danger' : 'text-success' ?>"><?= e(format_currency($balanceAfterReceipt)) ?></span>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; margin-top: 38px; padding-top: 16px; border-top: 1px dashed var(--border-strong); font-size: 12px;" class="muted">
            <span>Generated by <?= e($config['app_name']) ?> on <?= e(date('d M Y, h:i A')) ?></span>
            <span>Authorized Signatory</span>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
