<?php
/**
 * Dedicated Student Registration Panel
 * Registers a student, assigns course + fee structure, and optionally creates an initial fee receipt atomically.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$activeCourses = $pdo ? get_courses($pdo, ['status' => 'active']) : [];

$form = [
    'enrollment_no' => '',
    'full_name' => '',
    'guardian_name' => '',
    'email' => '',
    'phone' => '',
    'gender' => 'Male',
    'dob' => '',
    'address' => '',
    'course_id' => '',
    'admission_date' => date('Y-m-d'),
    'course_fee' => '',
    'discount_amount' => '0',
    'initial_payment' => '',
    'payment_mode' => 'Cash',
    'transaction_ref' => '',
    'remarks' => 'Admission fee deposit',
];

$lastRegistered = $_SESSION['last_registration'] ?? null;
unset($_SESSION['last_registration']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!verify_csrf()) {
        set_flash('error', 'Security token mismatch. Please resubmit the registration form.');
        redirect_to('register.php');
    }

    $form = array_merge($form, $_POST);

    try {
        $result = register_student($pdo, $_POST);
        $_SESSION['last_registration'] = $result;
        $msg = 'Student registered successfully! Enrollment No: ' . $result['enrollment_no'];
        if (!empty($result['receipt_no'])) {
            $msg .= ' | Initial Receipt: ' . $result['receipt_no'];
        }
        set_flash('success', $msg);
        redirect_to('register.php');
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
    }
}

$recentAdmissions = $pdo ? get_students_with_fee_summary($pdo, ['sort' => 'newest', 'limit' => 6]) : [];

$pageTitle = 'Registration Panel';
$activePage = 'register';
require __DIR__ . '/includes/header.php';
?>

<?php if ($lastRegistered): ?>
    <div class="card" style="border-color: #6ee7b7; background: #ecfdf5;">
        <div class="card-header" style="margin-bottom: 8px;">
            <div>
                <h2 class="card-title" style="color: #065f46;">Admission Confirmed</h2>
                <p class="card-subtitle" style="color: #047857;">
                    Enrollment No: <strong class="mono"><?= e($lastRegistered['enrollment_no']) ?></strong>
                    <?php if (!empty($lastRegistered['receipt_no'])): ?>
                        &middot; Initial Fee Receipt: <strong class="mono"><?= e($lastRegistered['receipt_no']) ?></strong>
                    <?php endif; ?>
                </p>
            </div>
            <div class="actions-cell">
                <a href="student-details.php?id=<?= (int) $lastRegistered['student_id'] ?>" class="btn btn-sm btn-primary">View Student Profile</a>
                <?php if (!empty($lastRegistered['payment_id'])): ?>
                    <a href="receipt.php?id=<?= (int) $lastRegistered['payment_id'] ?>" target="_blank" class="btn btn-sm btn-success">Print Admission Receipt</a>
                <?php else: ?>
                    <a href="fees-deposit.php?student_id=<?= (int) $lastRegistered['student_id'] ?>" class="btn btn-sm btn-outline">Collect Fee Now</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="grid-split-wide">
    <section class="card" style="grid-column: 1 / -1;">
        <div class="card-header">
            <div>
                <h2 class="card-title">New Student Admission &amp; Course Registration</h2>
                <p class="card-subtitle">Creates student record and optional initial fee payment in a single MySQL transaction</p>
            </div>
            <a href="students.php" class="btn btn-sm btn-outline">View Student Directory</a>
        </div>

        <form method="POST" action="register.php">
            <?= csrf_field() ?>

            <div class="grid-2">
                <div>
                    <h3 style="margin: 0 0 12px; font-size: 14.5px; color: var(--primary-dark);">Personal &amp; Contact Information</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="enrollment_no">Enrollment No.</label>
                            <input type="text" id="enrollment_no" name="enrollment_no" maxlength="40"
                                   placeholder="Auto-generated if left blank" value="<?= e($form['enrollment_no']) ?>">
                            <span class="help-text">Leave blank to auto-assign IMS-<?= date('Y') ?>-XXXX</span>
                        </div>
                        <div class="form-group">
                            <label for="admission_date">Admission Date <span class="req">*</span></label>
                            <input type="date" id="admission_date" name="admission_date" required value="<?= e($form['admission_date']) ?>">
                        </div>

                        <div class="form-group full">
                            <label for="full_name">Student Full Name <span class="req">*</span></label>
                            <input type="text" id="full_name" name="full_name" required maxlength="150"
                                   placeholder="Enter full legal name" value="<?= e($form['full_name']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="guardian_name">Guardian / Father's Name</label>
                            <input type="text" id="guardian_name" name="guardian_name" maxlength="150"
                                   placeholder="Parent or guardian name" value="<?= e($form['guardian_name']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="phone">Phone Number <span class="req">*</span></label>
                            <input type="tel" id="phone" name="phone" required maxlength="25"
                                   placeholder="e.g. 9876543210" value="<?= e($form['phone']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" maxlength="190"
                                   placeholder="student@example.com" value="<?= e($form['email']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="gender">Gender</label>
                            <select id="gender" name="gender">
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option value="<?= e($g) ?>" <?= $form['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="dob">Date of Birth</label>
                            <input type="date" id="dob" name="dob" value="<?= e($form['dob']) ?>">
                        </div>
                        <div class="form-group full">
                            <label for="address">Residential Address</label>
                            <textarea id="address" name="address" placeholder="Street, locality, city..."><?= e($form['address']) ?></textarea>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 style="margin: 0 0 12px; font-size: 14.5px; color: var(--primary-dark);">Course &amp; Admission Fee Setup</h3>
                    <div class="form-grid">
                        <div class="form-group full">
                            <label for="reg_course_id">Select Course <span class="req">*</span></label>
                            <select id="reg_course_id" name="course_id" required>
                                <option value="" data-fee="">-- Choose an active course --</option>
                                <?php foreach ($activeCourses as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"
                                            data-fee="<?= e(number_format((float) $c['fee_amount'], 2, '.', '')) ?>"
                                            <?= (string) $form['course_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                                        <?= e($c['course_code']) ?> — <?= e($c['course_name']) ?> (<?= (int) $c['duration_months'] ?> mo · <?= e(format_currency($c['fee_amount'])) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($activeCourses) && $pdo): ?>
                                <span class="help-text text-danger">No active courses found. <a href="courses.php">Create a course first</a>.</span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="reg_course_fee">Course Fee (<?= e(app_config()['currency_symbol']) ?>) <span class="req">*</span></label>
                            <input type="number" id="reg_course_fee" name="course_fee" required min="0" step="0.01"
                                   placeholder="Auto-filled from course" value="<?= e($form['course_fee']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="reg_discount_amount">Scholarship / Discount (<?= e(app_config()['currency_symbol']) ?>)</label>
                            <input type="number" id="reg_discount_amount" name="discount_amount" min="0" step="0.01"
                                   value="<?= e($form['discount_amount']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="reg_initial_payment">Initial Fee Deposit (Optional)</label>
                            <input type="number" id="reg_initial_payment" name="initial_payment" min="0" step="0.01"
                                   placeholder="0.00" value="<?= e($form['initial_payment']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="payment_mode">Payment Mode</label>
                            <select id="payment_mode" name="payment_mode">
                                <?php foreach (['Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque'] as $mode): ?>
                                    <option value="<?= e($mode) ?>" <?= $form['payment_mode'] === $mode ? 'selected' : '' ?>><?= e($mode) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="transaction_ref">Transaction / Ref No.</label>
                            <input type="text" id="transaction_ref" name="transaction_ref" maxlength="100"
                                   placeholder="UPI / NEFT / Cheque Ref" value="<?= e($form['transaction_ref']) ?>">
                        </div>
                        <div class="form-group">
                            <label for="remarks">Receipt Remarks</label>
                            <input type="text" id="remarks" name="remarks" maxlength="255"
                                   value="<?= e($form['remarks']) ?>">
                        </div>
                    </div>

                    <div class="summary-box">
                        <div class="summary-row">
                            <span>Course Fee</span>
                            <span id="calc_course_fee"><?= e(format_currency(0)) ?></span>
                        </div>
                        <div class="summary-row">
                            <span>Discount / Scholarship</span>
                            <span id="calc_discount"><?= e(format_currency(0)) ?></span>
                        </div>
                        <div class="summary-row total">
                            <span>Net Payable Fee</span>
                            <span id="calc_net_fee"><?= e(format_currency(0)) ?></span>
                        </div>
                        <div class="summary-row">
                            <span>Initial Admission Deposit</span>
                            <span id="calc_initial_pay" class="text-success"><?= e(format_currency(0)) ?></span>
                        </div>
                        <div class="summary-row total">
                            <span>Remaining Balance After Admission</span>
                            <span id="calc_remaining_due" class="text-danger"><?= e(format_currency(0)) ?></span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%;" <?= ($pdo && !empty($activeCourses)) ? '' : 'disabled' ?>>
                        Complete Registration &amp; Save to Database
                    </button>
                </div>
            </div>
        </form>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Recently Registered Students</h2>
            <p class="card-subtitle">Most recent admissions in the system</p>
        </div>
        <a href="students.php" class="btn btn-sm btn-outline">Open Student Info Page</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Enrollment No</th>
                    <th>Student Name</th>
                    <th>Course</th>
                    <th>Admission Date</th>
                    <th class="num">Net Fee</th>
                    <th class="num">Paid</th>
                    <th class="num">Due</th>
                    <th>Quick Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentAdmissions)): ?>
                    <tr><td colspan="8" class="empty-state">No registrations recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentAdmissions as $s): ?>
                        <tr>
                            <td class="mono"><?= e($s['enrollment_no']) ?></td>
                            <td>
                                <strong><?= e($s['full_name']) ?></strong><br>
                                <span class="help-text"><?= e($s['phone']) ?></span>
                            </td>
                            <td><?= e($s['course_name']) ?></td>
                            <td><?= e(format_date($s['admission_date'])) ?></td>
                            <td class="num"><?= e(format_currency($s['net_fee'])) ?></td>
                            <td class="num text-success"><?= e(format_currency($s['total_paid'])) ?></td>
                            <td class="num <?= (float) $s['balance_due'] > 0 ? 'text-danger' : 'text-success' ?>">
                                <strong><?= e(format_currency($s['balance_due'])) ?></strong>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <a href="student-details.php?id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline">Profile</a>
                                    <?php if ((float) $s['balance_due'] > 0.009): ?>
                                        <a href="fees-deposit.php?student_id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-primary">Deposit Fee</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
