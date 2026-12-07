<?php
/**
 * Live Student Fee Info & Payment History JSON API (GET /api/student-fee-info.php?id=...)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/repositories.php';

$studentId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($studentId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid student id is required.']);
    exit;
}

try {
    $pdo = get_pdo();
    $student = get_student_by_id($pdo, $studentId);
    if (!$student) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found.']);
        exit;
    }

    $payments = get_student_payments($pdo, $studentId);

    echo json_encode([
        'success' => true,
        'student' => [
            'id' => (int) $student['id'],
            'enrollment_no' => $student['enrollment_no'],
            'full_name' => $student['full_name'],
            'phone' => $student['phone'],
            'email' => $student['email'],
            'status' => $student['status'],
            'course_code' => $student['course_code'],
            'course_name' => $student['course_name'],
            'admission_date' => $student['admission_date'],
            'course_fee' => (float) $student['course_fee'],
            'discount_amount' => (float) $student['discount_amount'],
            'net_fee' => (float) $student['net_fee'],
            'total_paid' => (float) $student['total_paid'],
            'balance_due' => (float) $student['balance_due'],
        ],
        'payments' => array_map(function (array $p): array {
            return [
                'id' => (int) $p['id'],
                'receipt_no' => $p['receipt_no'],
                'amount_paid' => (float) $p['amount_paid'],
                'payment_date' => $p['payment_date'],
                'payment_date_formatted' => format_date($p['payment_date']),
                'payment_mode' => $p['payment_mode'],
                'transaction_ref' => $p['transaction_ref'],
                'remarks' => $p['remarks'],
            ];
        }, $payments),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch student fee information.']);
}
