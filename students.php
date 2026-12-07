<?php
/**
 * Dedicated Student Info & Directory Page
 * Search, filter, inspect full profiles, edit student details, or safely delete unbilled records.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!verify_csrf()) {
        set_flash('error', 'Security verification failed. Please try again.');
        redirect_to('students.php');
    }

    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'update') {
            $id = (int) ($_POST['student_id'] ?? 0);
            update_student($pdo, $id, $_POST);
            set_flash('success', 'Student information updated in database.');
            redirect_to('students.php');
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['student_id'] ?? 0);
            delete_student($pdo, $id);
            set_flash('success', 'Student record deleted.');
            redirect_to('students.php');
        }
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
        redirect_to('students.php');
    }
}

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'course_id' => trim((string) ($_GET['course_id'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? 'all')),
    'fee_status' => trim((string) ($_GET['fee_status'] ?? 'all')),
    'sort' => trim((string) ($_GET['sort'] ?? 'newest')),
];

$courses = $pdo ? get_courses($pdo) : [];
$students = $pdo ? get_students_with_fee_summary($pdo, $filters) : [];

$pageTitle = 'Student Info Directory';
$activePage = 'students';
require __DIR__ . '/includes/header.php';
?>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Registered Students (<?= count($students) ?>)</h2>
            <p class="card-subtitle">Complete student personal details, enrolled courses, and live fee balances</p>
        </div>
        <a href="register.php" class="btn btn-primary">+ Register New Student</a>
    </div>

    <form method="GET" action="students.php" class="filter-bar">
        <div class="filter-item grow-2">
            <label for="search">Search Student</label>
            <input type="search" id="search" name="search" placeholder="Enrollment No, Name, Phone, Email..." value="<?= e($filters['search']) ?>">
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
            <label for="status">Student Status</label>
            <select id="status" name="status">
                <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="completed" <?= $filters['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                <option value="dropped" <?= $filters['status'] === 'dropped' ? 'selected' : '' ?>>Dropped</option>
            </select>
        </div>

        <div class="filter-item">
            <label for="fee_status">Fee Status</label>
            <select id="fee_status" name="fee_status">
                <option value="all" <?= $filters['fee_status'] === 'all' ? 'selected' : '' ?>>All</option>
                <option value="pending" <?= $filters['fee_status'] === 'pending' ? 'selected' : '' ?>>Has Balance Due</option>
                <option value="paid" <?= $filters['fee_status'] === 'paid' ? 'selected' : '' ?>>Fully Paid</option>
                <option value="partial" <?= $filters['fee_status'] === 'partial' ? 'selected' : '' ?>>Partially Paid</option>
                <option value="unpaid" <?= $filters['fee_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
            </select>
        </div>

        <div class="filter-item">
            <label for="sort">Sort By</label>
            <select id="sort" name="sort">
                <option value="newest" <?= $filters['sort'] === 'newest' ? 'selected' : '' ?>>Newest First</option>
                <option value="name_asc" <?= $filters['sort'] === 'name_asc' ? 'selected' : '' ?>>Name (A–Z)</option>
                <option value="enrollment_asc" <?= $filters['sort'] === 'enrollment_asc' ? 'selected' : '' ?>>Enrollment No.</option>
                <option value="due_desc" <?= $filters['sort'] === 'due_desc' ? 'selected' : '' ?>>Highest Due First</option>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="students.php" class="btn btn-outline">Reset</a>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Enrollment</th>
                    <th>Student &amp; Guardian</th>
                    <th>Contact</th>
                    <th>Course &amp; Admission</th>
                    <th class="num">Net Fee</th>
                    <th class="num">Paid</th>
                    <th class="num">Due</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                    <tr><td colspan="9" class="empty-state">No student records matched your criteria.</td></tr>
                <?php else: ?>
                    <?php foreach ($students as $s): ?>
                        <?php
                        $editPayload = json_encode([
                            'id' => (int) $s['id'],
                            'enrollment_no' => $s['enrollment_no'],
                            'full_name' => $s['full_name'],
                            'guardian_name' => $s['guardian_name'] ?? '',
                            'phone' => $s['phone'],
                            'email' => $s['email'] ?? '',
                            'gender' => $s['gender'],
                            'dob' => $s['dob'] ?? '',
                            'address' => $s['address'] ?? '',
                            'course_id' => (int) $s['course_id'],
                            'admission_date' => $s['admission_date'],
                            'course_fee' => number_format((float) $s['course_fee'], 2, '.', ''),
                            'discount_amount' => number_format((float) $s['discount_amount'], 2, '.', ''),
                            'status' => $s['status'],
                        ], JSON_HEX_APOS | JSON_HEX_QUOT);
                        $badgeClass = $s['status'] === 'active' ? 'badge-primary' : ($s['status'] === 'completed' ? 'badge-success' : 'badge-neutral');
                        ?>
                        <tr>
                            <td class="mono">
                                <a href="student-details.php?id=<?= (int) $s['id'] ?>"><strong><?= e($s['enrollment_no']) ?></strong></a>
                            </td>
                            <td>
                                <strong><?= e($s['full_name']) ?></strong>
                                <?php if (!empty($s['guardian_name'])): ?>
                                    <div class="help-text">S/D/O: <?= e($s['guardian_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($s['phone']) ?></div>
                                <?php if (!empty($s['email'])): ?>
                                    <div class="help-text"><?= e($s['email']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><strong><?= e($s['course_name']) ?></strong></div>
                                <div class="help-text"><?= e($s['course_code']) ?> &middot; <?= e(format_date($s['admission_date'])) ?></div>
                            </td>
                            <td class="num"><?= e(format_currency($s['net_fee'])) ?></td>
                            <td class="num text-success"><?= e(format_currency($s['total_paid'])) ?></td>
                            <td class="num">
                                <?php if ((float) $s['balance_due'] <= 0.009): ?>
                                    <span class="badge badge-success">Paid</span>
                                <?php else: ?>
                                    <strong class="text-danger"><?= e(format_currency($s['balance_due'])) ?></strong>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $badgeClass ?>"><?= e(ucfirst($s['status'])) ?></span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <a href="student-details.php?id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline">View Info</a>
                                    <?php if ((float) $s['balance_due'] > 0.009): ?>
                                        <a href="fees-deposit.php?student_id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-success">Pay Fee</a>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline"
                                            data-edit-student='<?= e($editPayload) ?>'>Edit</button>
                                    <form method="POST" action="students.php"
                                          data-confirm="Delete <?= e($s['full_name']) ?>? Note: students with existing fee receipts cannot be deleted.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-soft-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Edit Student Modal -->
<div class="modal-overlay" id="editStudentModal" role="dialog" aria-modal="true" aria-labelledby="editStudentTitle">
    <div class="modal-card">
        <div class="modal-head">
            <h3 id="editStudentTitle">Update Student Information</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="students.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="student_id" id="edit_student_id">

            <div class="form-grid">
                <div class="form-group">
                    <label for="edit_enrollment_display">Enrollment No.</label>
                    <input type="text" id="edit_enrollment_display" disabled>
                </div>
                <div class="form-group">
                    <label for="edit_status">Student Status</label>
                    <select id="edit_status" name="status">
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="dropped">Dropped</option>
                    </select>
                </div>

                <div class="form-group full">
                    <label for="edit_full_name">Full Name <span class="req">*</span></label>
                    <input type="text" id="edit_full_name" name="full_name" required maxlength="150">
                </div>

                <div class="form-group">
                    <label for="edit_guardian_name">Guardian Name</label>
                    <input type="text" id="edit_guardian_name" name="guardian_name" maxlength="150">
                </div>
                <div class="form-group">
                    <label for="edit_phone">Phone <span class="req">*</span></label>
                    <input type="tel" id="edit_phone" name="phone" required maxlength="25">
                </div>

                <div class="form-group">
                    <label for="edit_email">Email</label>
                    <input type="email" id="edit_email" name="email" maxlength="190">
                </div>
                <div class="form-group">
                    <label for="edit_gender">Gender</label>
                    <select id="edit_gender" name="gender">
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_dob">Date of Birth</label>
                    <input type="date" id="edit_dob" name="dob">
                </div>
                <div class="form-group">
                    <label for="edit_admission_date">Admission Date <span class="req">*</span></label>
                    <input type="date" id="edit_admission_date" name="admission_date" required>
                </div>

                <div class="form-group full">
                    <label for="edit_course_id">Enrolled Course <span class="req">*</span></label>
                    <select id="edit_course_id" name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['course_code']) ?> — <?= e($c['course_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_course_fee">Agreed Course Fee <span class="req">*</span></label>
                    <input type="number" id="edit_course_fee" name="course_fee" required min="0" step="0.01">
                </div>
                <div class="form-group">
                    <label for="edit_discount_amount">Discount Amount</label>
                    <input type="number" id="edit_discount_amount" name="discount_amount" required min="0" step="0.01">
                </div>

                <div class="form-group full">
                    <label for="edit_address">Address</label>
                    <textarea id="edit_address" name="address"></textarea>
                </div>
            </div>

            <div class="actions-cell" style="justify-content: flex-end; margin-top: 16px;">
                <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
