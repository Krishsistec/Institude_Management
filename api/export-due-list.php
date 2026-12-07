<?php
/**
 * Server-side CSV Export for Fee Due List Generator (GET /api/export-due-list.php)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/repositories.php';

try {
    $pdo = get_pdo();
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Database connection unavailable.';
    exit;
}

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

$rows = get_students_with_fee_summary($pdo, $filters);

$filename = 'fee-due-list-' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');
// UTF-8 BOM for clean Excel compatibility
fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    'Enrollment No',
    'Student Name',
    'Phone',
    'Email',
    'Course Code',
    'Course Name',
    'Admission Date',
    'Student Status',
    'Course Fee',
    'Discount',
    'Net Fee',
    'Total Paid',
    'Balance Due',
    'Last Payment Date',
]);

$sumNet = 0.0;
$sumPaid = 0.0;
$sumDue = 0.0;

foreach ($rows as $row) {
    $sumNet += (float) $row['net_fee'];
    $sumPaid += (float) $row['total_paid'];
    $sumDue += (float) $row['balance_due'];

    fputcsv($output, [
        sanitize_csv_cell($row['enrollment_no']),
        sanitize_csv_cell($row['full_name']),
        sanitize_csv_cell($row['phone']),
        sanitize_csv_cell($row['email'] ?? ''),
        sanitize_csv_cell($row['course_code']),
        sanitize_csv_cell($row['course_name']),
        sanitize_csv_cell($row['admission_date']),
        sanitize_csv_cell(ucfirst($row['status'])),
        number_format((float) $row['course_fee'], 2, '.', ''),
        number_format((float) $row['discount_amount'], 2, '.', ''),
        number_format((float) $row['net_fee'], 2, '.', ''),
        number_format((float) $row['total_paid'], 2, '.', ''),
        number_format((float) $row['balance_due'], 2, '.', ''),
        sanitize_csv_cell($row['last_payment_date'] ?? 'Never'),
    ]);
}

fputcsv($output, [
    'TOTAL',
    count($rows) . ' Student(s)',
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    '',
    number_format($sumNet, 2, '.', ''),
    number_format($sumPaid, 2, '.', ''),
    number_format($sumDue, 2, '.', ''),
    '',
]);

fclose($output);
exit;
