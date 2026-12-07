<?php
/**
 * Dedicated Course Management Page (CRUD + Enrollment & Collection Stats)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/repositories.php';

ensure_session();
$dbStatus = check_db_status();
$pdo = ($dbStatus['connected'] && $dbStatus['schema_ready']) ? get_pdo() : null;

$formValues = [
    'course_code' => '',
    'course_name' => '',
    'duration_months' => '6',
    'fee_amount' => '',
    'status' => 'active',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    if (!verify_csrf()) {
        set_flash('error', 'Security verification failed. Please refresh and try again.');
        redirect_to('courses.php');
    }

    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $formValues = array_merge($formValues, $_POST);
            create_course($pdo, $_POST);
            set_flash('success', 'Course "' . trim((string) $_POST['course_name']) . '" added successfully.');
            redirect_to('courses.php');
        } elseif ($action === 'update') {
            $id = (int) ($_POST['course_id'] ?? 0);
            update_course($pdo, $id, $_POST);
            set_flash('success', 'Course updated successfully.');
            redirect_to('courses.php');
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['course_id'] ?? 0);
            delete_course($pdo, $id);
            set_flash('success', 'Course deleted successfully.');
            redirect_to('courses.php');
        }
    } catch (Throwable $e) {
        set_flash('error', $e->getMessage());
        if ($action !== 'create') {
            redirect_to('courses.php');
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$courses = $pdo ? get_courses($pdo, ['search' => $search, 'status' => $statusFilter]) : [];

$pageTitle = 'Course Management';
$activePage = 'courses';
require __DIR__ . '/includes/header.php';
?>

<div class="grid-split">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Add New Course</h2>
                <p class="card-subtitle">Define course code, duration, and fee structure</p>
            </div>
        </div>

        <form method="POST" action="courses.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div class="form-grid">
                <div class="form-group">
                    <label for="course_code">Course Code <span class="req">*</span></label>
                    <input type="text" id="course_code" name="course_code" required maxlength="32"
                           placeholder="e.g. FSWD-101" value="<?= e($formValues['course_code']) ?>">
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="active" <?= $formValues['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $formValues['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin-top: 12px;">
                <label for="course_name">Course Name <span class="req">*</span></label>
                <input type="text" id="course_name" name="course_name" required maxlength="150"
                       placeholder="e.g. Full Stack Web Development" value="<?= e($formValues['course_name']) ?>">
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="duration_months">Duration (Months) <span class="req">*</span></label>
                    <input type="number" id="duration_months" name="duration_months" required min="1" max="120"
                           value="<?= e($formValues['duration_months']) ?>">
                </div>
                <div class="form-group">
                    <label for="fee_amount">Course Fee (<?= e(app_config()['currency_symbol']) ?>) <span class="req">*</span></label>
                    <input type="number" id="fee_amount" name="fee_amount" required min="0" step="0.01"
                           placeholder="25000.00" value="<?= e($formValues['fee_amount']) ?>">
                </div>
            </div>

            <div class="form-group" style="margin-top: 12px;">
                <label for="description">Syllabus / Description</label>
                <textarea id="description" name="description" placeholder="Core modules, tools, or batch highlights..."><?= e($formValues['description']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;" <?= $pdo ? '' : 'disabled' ?>>
                Save Course to Database
            </button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Institute Courses (<?= count($courses) ?>)</h2>
                <p class="card-subtitle">Live enrollment counts and fee collection totals per course</p>
            </div>
        </div>

        <form method="GET" action="courses.php" class="filter-bar">
            <div class="filter-item grow-2">
                <label for="filter_search">Search Course</label>
                <input type="search" id="filter_search" name="search" placeholder="Code, name, or syllabus..." value="<?= e($search) ?>">
            </div>
            <div class="filter-item">
                <label for="filter_status">Status</label>
                <select id="filter_status" name="status">
                    <option value="">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active Only</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="courses.php" class="btn btn-outline">Reset</a>
            </div>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code &amp; Course</th>
                        <th>Duration</th>
                        <th class="num">Fee</th>
                        <th class="num">Students</th>
                        <th class="num">Collected</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($courses)): ?>
                        <tr><td colspan="7" class="empty-state">No courses matched your filter.</td></tr>
                    <?php else: ?>
                        <?php foreach ($courses as $course): ?>
                            <?php
                            $editPayload = json_encode([
                                'id' => (int) $course['id'],
                                'course_code' => $course['course_code'],
                                'course_name' => $course['course_name'],
                                'duration_months' => (int) $course['duration_months'],
                                'fee_amount' => number_format((float) $course['fee_amount'], 2, '.', ''),
                                'status' => $course['status'],
                                'description' => $course['description'] ?? '',
                            ], JSON_HEX_APOS | JSON_HEX_QUOT);
                            ?>
                            <tr>
                                <td>
                                    <span class="mono badge badge-primary"><?= e($course['course_code']) ?></span>
                                    <div style="margin-top: 4px;"><strong><?= e($course['course_name']) ?></strong></div>
                                    <?php if (!empty($course['description'])): ?>
                                        <div class="help-text"><?= e($course['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int) $course['duration_months'] ?> mo</td>
                                <td class="num"><strong><?= e(format_currency($course['fee_amount'])) ?></strong></td>
                                <td class="num">
                                    <a href="students.php?course_id=<?= (int) $course['id'] ?>">
                                        <?= (int) $course['enrolled_count'] ?> total
                                    </a>
                                    <div class="help-text"><?= (int) $course['active_students'] ?> active</div>
                                </td>
                                <td class="num text-success">
                                    <strong><?= e(format_currency($course['total_collected'])) ?></strong>
                                    <div class="help-text">of <?= e(format_currency($course['total_billed'])) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $course['status'] === 'active' ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= e(ucfirst($course['status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions-cell">
                                        <button type="button" class="btn btn-sm btn-outline"
                                                data-edit-course='<?= e($editPayload) ?>'>Edit</button>

                                        <form method="POST" action="courses.php"
                                              data-confirm="Delete course <?= e($course['course_name']) ?>? This cannot be undone.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-soft-danger"
                                                    <?= (int) $course['enrolled_count'] > 0 ? 'title="Cannot delete while students are enrolled"' : '' ?>>
                                                Delete
                                            </button>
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
</div>

<!-- Edit Course Modal -->
<div class="modal-overlay" id="editCourseModal" role="dialog" aria-modal="true" aria-labelledby="editCourseTitle">
    <div class="modal-card">
        <div class="modal-head">
            <h3 id="editCourseTitle">Edit Course</h3>
            <button type="button" class="modal-close" data-modal-close aria-label="Close">&times;</button>
        </div>
        <form method="POST" action="courses.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="course_id" id="edit_course_id">

            <div class="form-grid">
                <div class="form-group">
                    <label for="edit_course_code">Course Code <span class="req">*</span></label>
                    <input type="text" id="edit_course_code" name="course_code" required maxlength="32">
                </div>
                <div class="form-group">
                    <label for="edit_status">Status</label>
                    <select id="edit_status" name="status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="form-group full">
                    <label for="edit_course_name">Course Name <span class="req">*</span></label>
                    <input type="text" id="edit_course_name" name="course_name" required maxlength="150">
                </div>
                <div class="form-group">
                    <label for="edit_duration_months">Duration (Months) <span class="req">*</span></label>
                    <input type="number" id="edit_duration_months" name="duration_months" required min="1" max="120">
                </div>
                <div class="form-group">
                    <label for="edit_fee_amount">Course Fee <span class="req">*</span></label>
                    <input type="number" id="edit_fee_amount" name="fee_amount" required min="0" step="0.01">
                </div>
                <div class="form-group full">
                    <label for="edit_description">Description</label>
                    <textarea id="edit_description" name="description"></textarea>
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
