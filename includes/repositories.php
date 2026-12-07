<?php
/**
 * Data access and business logic layer (PDO + MySQL).
 * All queries use prepared statements and transactional locks where needed.
 */

function get_dashboard_stats(PDO $pdo): array
{
    $courseStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_courses,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_courses
         FROM courses"
    )->fetch();

    $studentStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_students,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_students,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_students,
            SUM(CASE WHEN status != 'dropped' THEN net_fee ELSE 0 END) AS total_net_billed
         FROM students"
    )->fetch();

    $paymentStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_receipts,
            COALESCE(SUM(amount_paid), 0.00) AS total_collected
         FROM fee_payments"
    )->fetch();

    $dueStats = $pdo->query(
        "SELECT
            COUNT(*) AS students_with_dues,
            COALESCE(SUM(balance_due), 0.00) AS total_pending_due
         FROM (
            SELECT
              s.id,
              GREATEST(s.net_fee - COALESCE(SUM(fp.amount_paid), 0.00), 0.00) AS balance_due
            FROM students s
            LEFT JOIN fee_payments fp ON fp.student_id = s.id
            WHERE s.status IN ('active', 'completed')
            GROUP BY s.id, s.net_fee
         ) t
         WHERE balance_due > 0.009"
    )->fetch();

    return [
        'total_courses' => (int) ($courseStats['total_courses'] ?? 0),
        'active_courses' => (int) ($courseStats['active_courses'] ?? 0),
        'total_students' => (int) ($studentStats['total_students'] ?? 0),
        'active_students' => (int) ($studentStats['active_students'] ?? 0),
        'completed_students' => (int) ($studentStats['completed_students'] ?? 0),
        'total_net_billed' => (float) ($studentStats['total_net_billed'] ?? 0),
        'total_receipts' => (int) ($paymentStats['total_receipts'] ?? 0),
        'total_collected' => (float) ($paymentStats['total_collected'] ?? 0),
        'students_with_dues' => (int) ($dueStats['students_with_dues'] ?? 0),
        'total_pending_due' => (float) ($dueStats['total_pending_due'] ?? 0),
    ];
}

/* ============================================================================
 * COURSES
 * ============================================================================ */

function get_courses(PDO $pdo, array $filters = []): array
{
    $where = [];
    $params = [];

    if (!empty($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true)) {
        $where[] = 'c.status = :status';
        $params[':status'] = $filters['status'];
    }

    if (!empty($filters['search'])) {
        $where[] = '(c.course_code LIKE :search OR c.course_name LIKE :search OR c.description LIKE :search)';
        $params[':search'] = '%' . trim($filters['search']) . '%';
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $sql = "
        SELECT
            c.*,
            COALESCE(sc.student_count, 0) AS enrolled_count,
            COALESCE(sc.active_count, 0) AS active_students,
            COALESCE(sc.total_net_fee, 0.00) AS total_billed,
            COALESCE(fc.total_collected, 0.00) AS total_collected
        FROM courses c
        LEFT JOIN (
            SELECT
                course_id,
                COUNT(*) AS student_count,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN status != 'dropped' THEN net_fee ELSE 0 END) AS total_net_fee
            FROM students
            GROUP BY course_id
        ) sc ON sc.course_id = c.id
        LEFT JOIN (
            SELECT s.course_id, SUM(fp.amount_paid) AS total_collected
            FROM fee_payments fp
            INNER JOIN students s ON s.id = fp.student_id
            GROUP BY s.course_id
        ) fc ON fc.course_id = c.id
        $whereSql
        ORDER BY c.status ASC, c.course_name ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_course_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM courses WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function validate_course_payload(array $data): array
{
    $code = strtoupper(trim((string) ($data['course_code'] ?? '')));
    $name = trim((string) ($data['course_name'] ?? ''));
    $duration = filter_var($data['duration_months'] ?? null, FILTER_VALIDATE_INT);
    $feeRaw = $data['fee_amount'] ?? '';
    $fee = is_numeric($feeRaw) ? round((float) $feeRaw, 2) : -1;
    $description = normalize_nullable_string($data['description'] ?? null);
    $status = in_array($data['status'] ?? 'active', ['active', 'inactive'], true)
        ? $data['status']
        : 'active';

    if ($code === '' || strlen($code) > 32) {
        throw new InvalidArgumentException('Course code is required (max 32 characters).');
    }
    if (!preg_match('/^[A-Z0-9_-]+$/', $code)) {
        throw new InvalidArgumentException('Course code may contain only letters, numbers, hyphens, and underscores.');
    }
    if ($name === '' || strlen($name) > 150) {
        throw new InvalidArgumentException('Course name is required (max 150 characters).');
    }
    if ($duration === false || $duration < 1 || $duration > 120) {
        throw new InvalidArgumentException('Duration must be between 1 and 120 months.');
    }
    if ($fee < 0) {
        throw new InvalidArgumentException('Course fee must be a valid non-negative amount.');
    }

    return [
        'course_code' => $code,
        'course_name' => $name,
        'duration_months' => $duration,
        'fee_amount' => $fee,
        'description' => $description,
        'status' => $status,
    ];
}

function create_course(PDO $pdo, array $data): int
{
    $clean = validate_course_payload($data);

    $dupStmt = $pdo->prepare('SELECT id FROM courses WHERE course_code = :code');
    $dupStmt->execute([':code' => $clean['course_code']]);
    if ($dupStmt->fetch()) {
        throw new InvalidArgumentException('A course with code "' . $clean['course_code'] . '" already exists.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO courses (course_code, course_name, duration_months, fee_amount, description, status)
         VALUES (:code, :name, :duration, :fee, :description, :status)'
    );
    $stmt->execute([
        ':code' => $clean['course_code'],
        ':name' => $clean['course_name'],
        ':duration' => $clean['duration_months'],
        ':fee' => $clean['fee_amount'],
        ':description' => $clean['description'],
        ':status' => $clean['status'],
    ]);

    return (int) $pdo->lastInsertId();
}

function update_course(PDO $pdo, int $id, array $data): void
{
    $existing = get_course_by_id($pdo, $id);
    if (!$existing) {
        throw new RuntimeException('Selected course does not exist.');
    }

    $clean = validate_course_payload($data);

    $dupStmt = $pdo->prepare('SELECT id FROM courses WHERE course_code = :code AND id != :id');
    $dupStmt->execute([':code' => $clean['course_code'], ':id' => $id]);
    if ($dupStmt->fetch()) {
        throw new InvalidArgumentException('Another course already uses code "' . $clean['course_code'] . '".');
    }

    $stmt = $pdo->prepare(
        'UPDATE courses
         SET course_code = :code,
             course_name = :name,
             duration_months = :duration,
             fee_amount = :fee,
             description = :description,
             status = :status
         WHERE id = :id'
    );
    $stmt->execute([
        ':code' => $clean['course_code'],
        ':name' => $clean['course_name'],
        ':duration' => $clean['duration_months'],
        ':fee' => $clean['fee_amount'],
        ':description' => $clean['description'],
        ':status' => $clean['status'],
        ':id' => $id,
    ]);
}

function delete_course(PDO $pdo, int $id): void
{
    $existing = get_course_by_id($pdo, $id);
    if (!$existing) {
        throw new RuntimeException('Course not found.');
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM students WHERE course_id = :id');
    $countStmt->execute([':id' => $id]);
    $enrolled = (int) $countStmt->fetchColumn();

    if ($enrolled > 0) {
        throw new RuntimeException(
            "Cannot delete \"{$existing['course_name']}\" because {$enrolled} student(s) are enrolled in it. Set the course status to Inactive instead."
        );
    }

    $stmt = $pdo->prepare('DELETE FROM courses WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/* ============================================================================
 * STUDENTS & REGISTRATION
 * ============================================================================ */

function get_students_with_fee_summary(PDO $pdo, array $filters = []): array
{
    $innerWhere = [];
    $outerWhere = [];
    $params = [];

    if (!empty($filters['search'])) {
        $innerWhere[] = '(s.enrollment_no LIKE :search OR s.full_name LIKE :search OR s.phone LIKE :search OR s.email LIKE :search)';
        $params[':search'] = '%' . trim($filters['search']) . '%';
    }

    if (!empty($filters['course_id']) && is_numeric($filters['course_id'])) {
        $innerWhere[] = 's.course_id = :course_id';
        $params[':course_id'] = (int) $filters['course_id'];
    }

    $statusFilter = $filters['status'] ?? 'all';
    if (in_array($statusFilter, ['active', 'completed', 'dropped'], true)) {
        $innerWhere[] = 's.status = :status';
        $params[':status'] = $statusFilter;
    } elseif ($statusFilter === 'active_or_completed') {
        $innerWhere[] = "s.status IN ('active', 'completed')";
    }

    if (!empty($filters['date_from']) && is_valid_date($filters['date_from'])) {
        $innerWhere[] = 's.admission_date >= :date_from';
        $params[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to']) && is_valid_date($filters['date_to'])) {
        $innerWhere[] = 's.admission_date <= :date_to';
        $params[':date_to'] = $filters['date_to'];
    }

    $feeStatus = $filters['fee_status'] ?? 'all';
    if ($feeStatus === 'pending') {
        $outerWhere[] = 'ledger.balance_due > 0.009';
    } elseif ($feeStatus === 'unpaid') {
        $outerWhere[] = 'ledger.total_paid <= 0.009 AND ledger.net_fee > 0.009';
    } elseif ($feeStatus === 'partial') {
        $outerWhere[] = 'ledger.total_paid > 0.009 AND ledger.balance_due > 0.009';
    } elseif ($feeStatus === 'paid') {
        $outerWhere[] = 'ledger.balance_due <= 0.009';
    }

    if (isset($filters['min_due']) && $filters['min_due'] !== '' && is_numeric($filters['min_due']) && (float) $filters['min_due'] > 0) {
        $outerWhere[] = 'ledger.balance_due >= :min_due';
        $params[':min_due'] = round((float) $filters['min_due'], 2);
    }

    $sortMap = [
        'newest' => 'ledger.id DESC',
        'oldest' => 'ledger.id ASC',
        'name_asc' => 'ledger.full_name ASC',
        'enrollment_asc' => 'ledger.enrollment_no ASC',
        'due_desc' => 'ledger.balance_due DESC, ledger.full_name ASC',
        'due_asc' => 'ledger.balance_due ASC, ledger.full_name ASC',
        'admission_desc' => 'ledger.admission_date DESC, ledger.id DESC',
    ];
    $sortKey = $filters['sort'] ?? 'newest';
    $orderBy = $sortMap[$sortKey] ?? $sortMap['newest'];

    $innerWhereSql = $innerWhere ? 'WHERE ' . implode(' AND ', $innerWhere) : '';
    $outerWhereSql = $outerWhere ? 'WHERE ' . implode(' AND ', $outerWhere) : '';

    $limitSql = '';
    if (!empty($filters['limit']) && (int) $filters['limit'] > 0) {
        $limitSql = 'LIMIT ' . (int) $filters['limit'];
    }

    $sql = "
        SELECT ledger.*
        FROM (
            SELECT
                s.*,
                c.course_code,
                c.course_name,
                c.duration_months,
                COALESCE(fp.total_paid, 0.00) AS total_paid,
                GREATEST(s.net_fee - COALESCE(fp.total_paid, 0.00), 0.00) AS balance_due,
                COALESCE(fp.payment_count, 0) AS payment_count,
                fp.last_payment_date
            FROM students s
            INNER JOIN courses c ON c.id = s.course_id
            LEFT JOIN (
                SELECT
                    student_id,
                    SUM(amount_paid) AS total_paid,
                    COUNT(*) AS payment_count,
                    MAX(payment_date) AS last_payment_date
                FROM fee_payments
                GROUP BY student_id
            ) fp ON fp.student_id = s.id
            $innerWhereSql
        ) ledger
        $outerWhereSql
        ORDER BY $orderBy
        $limitSql
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_student_by_id(PDO $pdo, int $id): ?array
{
    $sql = "
        SELECT
            s.*,
            c.course_code,
            c.course_name,
            c.duration_months,
            c.fee_amount AS current_course_fee,
            COALESCE(fp.total_paid, 0.00) AS total_paid,
            GREATEST(s.net_fee - COALESCE(fp.total_paid, 0.00), 0.00) AS balance_due,
            COALESCE(fp.payment_count, 0) AS payment_count,
            fp.last_payment_date
        FROM students s
        INNER JOIN courses c ON c.id = s.course_id
        LEFT JOIN (
            SELECT
                student_id,
                SUM(amount_paid) AS total_paid,
                COUNT(*) AS payment_count,
                MAX(payment_date) AS last_payment_date
            FROM fee_payments
            GROUP BY student_id
        ) fp ON fp.student_id = s.id
        WHERE s.id = :id
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function insert_payment_in_transaction(
    PDO $pdo,
    int $studentId,
    float $amount,
    string $paymentDate,
    string $paymentMode,
    ?string $transactionRef,
    ?string $remarks
): array {
    $tempReceipt = 'TMP-' . bin2hex(random_bytes(8));

    $insertStmt = $pdo->prepare(
        'INSERT INTO fee_payments (receipt_no, student_id, amount_paid, payment_date, payment_mode, transaction_ref, remarks)
         VALUES (:receipt_no, :student_id, :amount_paid, :payment_date, :payment_mode, :transaction_ref, :remarks)'
    );
    $insertStmt->execute([
        ':receipt_no' => $tempReceipt,
        ':student_id' => $studentId,
        ':amount_paid' => round($amount, 2),
        ':payment_date' => $paymentDate,
        ':payment_mode' => $paymentMode,
        ':transaction_ref' => $transactionRef,
        ':remarks' => $remarks,
    ]);

    $paymentId = (int) $pdo->lastInsertId();
    $year = date('Y', strtotime($paymentDate) ?: time());
    $seq = $paymentId;
    $checkStmt = $pdo->prepare('SELECT id FROM fee_payments WHERE receipt_no = :receipt_no AND id != :id');

    while (true) {
        $candidate = sprintf('RCP-%s-%05d', $year, $seq);
        $checkStmt->execute([':receipt_no' => $candidate, ':id' => $paymentId]);
        if (!$checkStmt->fetch()) {
            break;
        }
        $seq++;
    }

    $updateStmt = $pdo->prepare('UPDATE fee_payments SET receipt_no = :receipt_no WHERE id = :id');
    $updateStmt->execute([':receipt_no' => $candidate, ':id' => $paymentId]);

    return [
        'payment_id' => $paymentId,
        'receipt_no' => $candidate,
    ];
}

function register_student(PDO $pdo, array $data): array
{
    $enrollmentInput = strtoupper(trim((string) ($data['enrollment_no'] ?? '')));
    $fullName = trim((string) ($data['full_name'] ?? ''));
    $guardianName = normalize_nullable_string($data['guardian_name'] ?? null);
    $email = normalize_nullable_string($data['email'] ?? null);
    $phone = trim((string) ($data['phone'] ?? ''));
    $gender = in_array($data['gender'] ?? 'Male', ['Male', 'Female', 'Other'], true)
        ? $data['gender']
        : 'Male';
    $dob = normalize_nullable_string($data['dob'] ?? null);
    $address = normalize_nullable_string($data['address'] ?? null);
    $courseId = (int) ($data['course_id'] ?? 0);
    $admissionDate = trim((string) ($data['admission_date'] ?? date('Y-m-d')));

    $discountRaw = $data['discount_amount'] ?? '';
    if ($discountRaw === '') {
        $discount = 0.00;
    } elseif (is_numeric($discountRaw)) {
        $discount = round((float) $discountRaw, 2);
    } else {
        throw new InvalidArgumentException('Discount must be a valid non-negative amount.');
    }

    $initialPayment = ($data['initial_payment'] ?? '') !== '' && is_numeric($data['initial_payment'])
        ? round((float) $data['initial_payment'], 2)
        : 0.00;
    if (($data['initial_payment'] ?? '') !== '' && !is_numeric($data['initial_payment'])) {
        throw new InvalidArgumentException('Initial fee payment must be a valid number.');
    }

    $courseFeeRaw = $data['course_fee'] ?? '';
    if ($courseFeeRaw !== '' && !is_numeric($courseFeeRaw)) {
        throw new InvalidArgumentException('Course fee must be a valid non-negative number.');
    }

    $paymentMode = in_array($data['payment_mode'] ?? 'Cash', ['Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque'], true)
        ? $data['payment_mode']
        : 'Cash';
    $transactionRef = normalize_nullable_string($data['transaction_ref'] ?? null);
    $remarks = normalize_nullable_string($data['remarks'] ?? null) ?? 'Admission fee deposit';

    if ($fullName === '' || strlen($fullName) > 150) {
        throw new InvalidArgumentException('Student full name is required.');
    }
    if ($phone === '' || !preg_match('/^[0-9+\-\s()]{7,25}$/', $phone)) {
        throw new InvalidArgumentException('A valid phone number (7-25 digits/characters) is required.');
    }
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please enter a valid email address.');
    }
    if ($dob !== null && !is_valid_date($dob)) {
        throw new InvalidArgumentException('Date of birth must be a valid date.');
    }
    if (!is_valid_date($admissionDate)) {
        throw new InvalidArgumentException('Admission date must be a valid date.');
    }
    if ($courseId <= 0) {
        throw new InvalidArgumentException('Please select a course.');
    }
    if ($enrollmentInput !== '' && !preg_match('/^[A-Z0-9_-]{3,40}$/', $enrollmentInput)) {
        throw new InvalidArgumentException('Enrollment number may contain only letters, numbers, hyphens, and underscores (3-40 chars).');
    }
    if ($discount < 0) {
        throw new InvalidArgumentException('Discount cannot be negative.');
    }
    if ($initialPayment < 0) {
        throw new InvalidArgumentException('Initial payment cannot be negative.');
    }

    $pdo->beginTransaction();
    try {
        $courseStmt = $pdo->prepare("SELECT * FROM courses WHERE id = :id AND status = 'active'");
        $courseStmt->execute([':id' => $courseId]);
        $course = $courseStmt->fetch();

        if (!$course) {
            throw new RuntimeException('Selected course was not found or is inactive.');
        }

        $courseFee = ($data['course_fee'] ?? '') !== '' && is_numeric($data['course_fee'])
            ? round((float) $data['course_fee'], 2)
            : round((float) $course['fee_amount'], 2);

        if ($courseFee < 0) {
            throw new InvalidArgumentException('Course fee cannot be negative.');
        }
        if ($discount > $courseFee) {
            throw new InvalidArgumentException('Discount amount cannot exceed the course fee.');
        }

        $netFee = round($courseFee - $discount, 2);
        if ($initialPayment > $netFee + 0.001) {
            throw new InvalidArgumentException('Initial fee payment cannot exceed the net payable fee.');
        }

        if ($email !== null) {
            $emailStmt = $pdo->prepare('SELECT id FROM students WHERE email = :email');
            $emailStmt->execute([':email' => $email]);
            if ($emailStmt->fetch()) {
                throw new InvalidArgumentException('A student with this email address is already registered.');
            }
        }

        if ($enrollmentInput !== '') {
            $enrStmt = $pdo->prepare('SELECT id FROM students WHERE enrollment_no = :enrollment_no');
            $enrStmt->execute([':enrollment_no' => $enrollmentInput]);
            if ($enrStmt->fetch()) {
                throw new InvalidArgumentException("Enrollment number \"{$enrollmentInput}\" is already assigned.");
            }
        }

        $tempEnrollment = $enrollmentInput !== '' ? $enrollmentInput : 'TMP-' . bin2hex(random_bytes(8));

        $insertStmt = $pdo->prepare(
            "INSERT INTO students (
                enrollment_no, full_name, guardian_name, email, phone, gender, dob, address,
                course_id, admission_date, course_fee, discount_amount, net_fee, status
            ) VALUES (
                :enrollment_no, :full_name, :guardian_name, :email, :phone, :gender, :dob, :address,
                :course_id, :admission_date, :course_fee, :discount_amount, :net_fee, 'active'
            )"
        );
        $insertStmt->execute([
            ':enrollment_no' => $tempEnrollment,
            ':full_name' => $fullName,
            ':guardian_name' => $guardianName,
            ':email' => $email,
            ':phone' => $phone,
            ':gender' => $gender,
            ':dob' => $dob,
            ':address' => $address,
            ':course_id' => $courseId,
            ':admission_date' => $admissionDate,
            ':course_fee' => $courseFee,
            ':discount_amount' => $discount,
            ':net_fee' => $netFee,
        ]);

        $studentId = (int) $pdo->lastInsertId();
        $finalEnrollment = $enrollmentInput;

        if ($finalEnrollment === '') {
            $year = date('Y', strtotime($admissionDate) ?: time());
            $seq = $studentId;
            $checkEnr = $pdo->prepare('SELECT id FROM students WHERE enrollment_no = :enrollment_no AND id != :id');

            while (true) {
                $candidate = sprintf('IMS-%s-%04d', $year, $seq);
                $checkEnr->execute([':enrollment_no' => $candidate, ':id' => $studentId]);
                if (!$checkEnr->fetch()) {
                    break;
                }
                $seq++;
            }

            $finalEnrollment = $candidate;
            $updEnr = $pdo->prepare('UPDATE students SET enrollment_no = :enrollment_no WHERE id = :id');
            $updEnr->execute([':enrollment_no' => $finalEnrollment, ':id' => $studentId]);
        }

        $paymentResult = null;
        if ($initialPayment > 0) {
            $paymentResult = insert_payment_in_transaction(
                $pdo,
                $studentId,
                $initialPayment,
                $admissionDate,
                $paymentMode,
                $transactionRef,
                $remarks
            );
        }

        $pdo->commit();

        return [
            'student_id' => $studentId,
            'enrollment_no' => $finalEnrollment,
            'payment_id' => $paymentResult['payment_id'] ?? null,
            'receipt_no' => $paymentResult['receipt_no'] ?? null,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function update_student(PDO $pdo, int $id, array $data): void
{
    $fullName = trim((string) ($data['full_name'] ?? ''));
    $guardianName = normalize_nullable_string($data['guardian_name'] ?? null);
    $email = normalize_nullable_string($data['email'] ?? null);
    $phone = trim((string) ($data['phone'] ?? ''));
    $gender = in_array($data['gender'] ?? 'Male', ['Male', 'Female', 'Other'], true)
        ? $data['gender']
        : 'Male';
    $dob = normalize_nullable_string($data['dob'] ?? null);
    $address = normalize_nullable_string($data['address'] ?? null);
    $courseId = (int) ($data['course_id'] ?? 0);
    $admissionDate = trim((string) ($data['admission_date'] ?? ''));
    $status = in_array($data['status'] ?? 'active', ['active', 'completed', 'dropped'], true)
        ? $data['status']
        : 'active';

    $courseFee = is_numeric($data['course_fee'] ?? null) ? round((float) $data['course_fee'], 2) : -1;
    $discount = is_numeric($data['discount_amount'] ?? 0) ? round((float) $data['discount_amount'], 2) : -1;

    if ($fullName === '' || strlen($fullName) > 150) {
        throw new InvalidArgumentException('Student full name is required.');
    }
    if ($phone === '' || !preg_match('/^[0-9+\-\s()]{7,25}$/', $phone)) {
        throw new InvalidArgumentException('A valid phone number is required.');
    }
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please enter a valid email address.');
    }
    if ($dob !== null && !is_valid_date($dob)) {
        throw new InvalidArgumentException('Date of birth must be valid.');
    }
    if (!is_valid_date($admissionDate)) {
        throw new InvalidArgumentException('Admission date must be valid.');
    }
    if ($courseId <= 0) {
        throw new InvalidArgumentException('Please select a course.');
    }
    if ($courseFee < 0 || $discount < 0 || $discount > $courseFee) {
        throw new InvalidArgumentException('Course fee and discount must be valid, and discount cannot exceed course fee.');
    }

    $newNetFee = round($courseFee - $discount, 2);

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
        $lockStmt->execute([':id' => $id]);
        $existing = $lockStmt->fetch();
        if (!$existing) {
            throw new RuntimeException('Student record not found.');
        }

        $courseStmt = $pdo->prepare('SELECT id FROM courses WHERE id = :id');
        $courseStmt->execute([':id' => $courseId]);
        if (!$courseStmt->fetch()) {
            throw new RuntimeException('Selected course does not exist.');
        }

        if ($email !== null) {
            $emailStmt = $pdo->prepare('SELECT id FROM students WHERE email = :email AND id != :id');
            $emailStmt->execute([':email' => $email, ':id' => $id]);
            if ($emailStmt->fetch()) {
                throw new InvalidArgumentException('Another student already uses that email address.');
            }
        }

        $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(amount_paid), 0) FROM fee_payments WHERE student_id = :id');
        $paidStmt->execute([':id' => $id]);
        $totalPaid = round((float) $paidStmt->fetchColumn(), 2);

        if ($newNetFee + 0.001 < $totalPaid) {
            throw new InvalidArgumentException(
                'Net fee (' . format_currency($newNetFee) . ') cannot be lower than already paid amount (' . format_currency($totalPaid) . ').'
            );
        }

        $updStmt = $pdo->prepare(
            'UPDATE students
             SET full_name = :full_name,
                 guardian_name = :guardian_name,
                 email = :email,
                 phone = :phone,
                 gender = :gender,
                 dob = :dob,
                 address = :address,
                 course_id = :course_id,
                 admission_date = :admission_date,
                 course_fee = :course_fee,
                 discount_amount = :discount_amount,
                 net_fee = :net_fee,
                 status = :status
             WHERE id = :id'
        );
        $updStmt->execute([
            ':full_name' => $fullName,
            ':guardian_name' => $guardianName,
            ':email' => $email,
            ':phone' => $phone,
            ':gender' => $gender,
            ':dob' => $dob,
            ':address' => $address,
            ':course_id' => $courseId,
            ':admission_date' => $admissionDate,
            ':course_fee' => $courseFee,
            ':discount_amount' => $discount,
            ':net_fee' => $newNetFee,
            ':status' => $status,
            ':id' => $id,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function delete_student(PDO $pdo, int $id): void
{
    $student = get_student_by_id($pdo, $id);
    if (!$student) {
        throw new RuntimeException('Student record not found.');
    }

    $payCountStmt = $pdo->prepare('SELECT COUNT(*) FROM fee_payments WHERE student_id = :id');
    $payCountStmt->execute([':id' => $id]);
    $payCount = (int) $payCountStmt->fetchColumn();

    if ($payCount > 0) {
        throw new RuntimeException(
            "Cannot delete {$student['full_name']} because {$payCount} fee receipt(s) exist. Update their status to Dropped instead to preserve financial records."
        );
    }

    $stmt = $pdo->prepare('DELETE FROM students WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/* ============================================================================
 * FEE DEPOSITS & RECEIPTS
 * ============================================================================ */

function get_student_payments(PDO $pdo, int $studentId): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM fee_payments WHERE student_id = :student_id ORDER BY payment_date DESC, id DESC'
    );
    $stmt->execute([':student_id' => $studentId]);
    return $stmt->fetchAll();
}

function get_recent_payments(PDO $pdo, int $limit = 15, string $search = ''): array
{
    $where = '';
    $params = [];

    if ($search !== '') {
        $where = 'WHERE fp.receipt_no LIKE :search OR s.enrollment_no LIKE :search OR s.full_name LIKE :search OR fp.transaction_ref LIKE :search';
        $params[':search'] = '%' . trim($search) . '%';
    }

    $limitInt = max(1, min(100, $limit));
    $sql = "
        SELECT
            fp.*,
            s.enrollment_no,
            s.full_name,
            s.phone,
            c.course_name,
            c.course_code
        FROM fee_payments fp
        INNER JOIN students s ON s.id = fp.student_id
        INNER JOIN courses c ON c.id = s.course_id
        $where
        ORDER BY fp.payment_date DESC, fp.id DESC
        LIMIT $limitInt
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function get_payment_receipt(PDO $pdo, int $paymentId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT
            fp.*,
            s.enrollment_no,
            s.full_name,
            s.guardian_name,
            s.phone,
            s.email,
            s.address,
            s.admission_date,
            s.course_fee,
            s.discount_amount,
            s.net_fee,
            c.course_code,
            c.course_name,
            c.duration_months,
            (
                SELECT COALESCE(SUM(fp2.amount_paid), 0.00)
                FROM fee_payments fp2
                WHERE fp2.student_id = s.id AND fp2.id <= fp.id
            ) AS paid_up_to_receipt,
            (
                SELECT COALESCE(SUM(fp3.amount_paid), 0.00)
                FROM fee_payments fp3
                WHERE fp3.student_id = s.id
            ) AS total_paid_overall
         FROM fee_payments fp
         INNER JOIN students s ON s.id = fp.student_id
         INNER JOIN courses c ON c.id = s.course_id
         WHERE fp.id = :id"
    );
    $stmt->execute([':id' => $paymentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function deposit_fee(PDO $pdo, array $data): array
{
    $studentId = (int) ($data['student_id'] ?? 0);
    $amount = is_numeric($data['amount_paid'] ?? null) ? round((float) $data['amount_paid'], 2) : -1;
    $paymentDate = trim((string) ($data['payment_date'] ?? date('Y-m-d')));
    $paymentMode = in_array($data['payment_mode'] ?? 'Cash', ['Cash', 'UPI', 'Bank Transfer', 'Card', 'Cheque'], true)
        ? $data['payment_mode']
        : '';
    $transactionRef = normalize_nullable_string($data['transaction_ref'] ?? null);
    $remarks = normalize_nullable_string($data['remarks'] ?? null);

    if ($studentId <= 0) {
        throw new InvalidArgumentException('Please select a valid student.');
    }
    if ($amount <= 0) {
        throw new InvalidArgumentException('Deposit amount must be greater than zero.');
    }
    if (!is_valid_date($paymentDate)) {
        throw new InvalidArgumentException('Please provide a valid payment date.');
    }
    if ($paymentMode === '') {
        throw new InvalidArgumentException('Please select a valid payment mode.');
    }

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT id, full_name, net_fee, status FROM students WHERE id = :id FOR UPDATE');
        $lockStmt->execute([':id' => $studentId]);
        $student = $lockStmt->fetch();

        if (!$student) {
            throw new RuntimeException('Selected student was not found.');
        }

        $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(amount_paid), 0) FROM fee_payments WHERE student_id = :id');
        $paidStmt->execute([':id' => $studentId]);
        $totalPaid = round((float) $paidStmt->fetchColumn(), 2);

        $netFee = round((float) $student['net_fee'], 2);
        $balanceDue = round(max($netFee - $totalPaid, 0.00), 2);

        if ($balanceDue <= 0.009) {
            throw new InvalidArgumentException("{$student['full_name']} has already paid their full fee (0.00 due).");
        }
        if ($amount > $balanceDue + 0.001) {
            throw new InvalidArgumentException(
                'Deposit amount (' . format_currency($amount) . ') exceeds pending balance (' . format_currency($balanceDue) . ').'
            );
        }

        $payment = insert_payment_in_transaction(
            $pdo,
            $studentId,
            $amount,
            $paymentDate,
            $paymentMode,
            $transactionRef,
            $remarks
        );

        $pdo->commit();

        return [
            'payment_id' => $payment['payment_id'],
            'receipt_no' => $payment['receipt_no'],
            'student_id' => $studentId,
            'remaining_due' => round(max($balanceDue - $amount, 0.00), 2),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
