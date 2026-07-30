<?php
// reports/export.php - Export Handler for CSV & Printable Reports
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

require_login();

$format = $_GET['format'] ?? 'csv';
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');
$category = trim($_GET['category'] ?? '');
$department = trim($_GET['department'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');

$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];
$dept_id = $_SESSION['department_id'];

$db = getDB();

$where = ["1=1"];
$params = [];

if ($role === 'student') {
    $where[] = "a.student_id = ?";
    $params[] = $user_id;
} elseif ($role === 'faculty') {
    $where[] = "a.department_id = ?";
    $params[] = $dept_id;
}

if (!empty($search)) {
    $where[] = "(a.title LIKE ? OR a.event_name LIKE ? OR u.name LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if (!empty($status)) {
    $where[] = "a.status = ?";
    $params[] = $status;
}

if (!empty($category)) {
    $where[] = "a.category = ?";
    $params[] = $category;
}

if (!empty($department) && $role === 'admin') {
    $where[] = "a.department_id = ?";
    $params[] = $department;
}

if (!empty($start_date)) {
    $where[] = "a.achievement_date >= ?";
    $params[] = $start_date;
}

if (!empty($end_date)) {
    $where[] = "a.achievement_date <= ?";
    $params[] = $end_date;
}

$whereClause = implode(" AND ", $where);

$sql = "SELECT a.*, u.name as student_name, d.dept_code, d.dept_name, sp.roll_number 
        FROM achievements a 
        JOIN users u ON a.student_id = u.id 
        LEFT JOIN departments d ON a.department_id = d.id 
        LEFT JOIN student_profiles sp ON u.id = sp.user_id 
        WHERE {$whereClause} 
        ORDER BY a.achievement_date DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

if ($format === 'csv') {
    $filename = 'Student_Achievements_Report_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Student Name', 'Roll Number', 'Department', 'Title', 'Category', 'Event Name', 'Organizer', 'Event Level', 'Achievement Date', 'Status']);

    foreach ($rows as $r) {
        fputcsv($output, [
            $r['id'],
            $r['student_name'],
            $r['roll_number'] ?? 'N/A',
            $r['dept_code'],
            $r['title'],
            $r['category'],
            $r['event_name'],
            $r['organizer'],
            $r['event_level'],
            $r['achievement_date'],
            $r['status']
        ]);
    }
    fclose($output);
    exit();
} elseif ($format === 'print') {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Achievement Management Report - Printable View</title>
        <style>
            body { font-family: sans-serif; padding: 2rem; color: #1e293b; }
            h1 { font-size: 1.5rem; margin-bottom: 0.25rem; }
            p { font-size: 0.85rem; color: #64748b; margin-bottom: 1.5rem; }
            table { width: 100%; border-collapse: collapse; margin-top: 1rem; font-size: 0.85rem; }
            th, td { border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left; }
            th { background-color: #f1f5f9; }
            @media print {
                .no-print { display: none; }
            }
        </style>
    </head>
    <body onload="window.print();">
        <div class="no-print" style="margin-bottom:1rem;">
            <button onclick="window.print();" style="padding:6px 16px; background:#4f46e5; color:#fff; border:none; border-radius:4px; cursor:pointer;">Print / Save as PDF</button>
            <button onclick="window.close();" style="padding:6px 16px; background:#e2e8f0; border:none; border-radius:4px; cursor:pointer;">Close Window</button>
        </div>
        <h1>Achievement Management System Report</h1>
        <p>Generated on <?= date('F d, Y h:i A') ?> &bull; Total Records: <?= count($rows) ?></p>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Student Name</th>
                    <th>Roll No</th>
                    <th>Dept</th>
                    <th>Achievement Title</th>
                    <th>Category</th>
                    <th>Level</th>
                    <th>Date</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $index => $r): ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><strong><?= htmlspecialchars($r['student_name']) ?></strong></td>
                        <td><?= htmlspecialchars($r['roll_number'] ?? 'N/A') ?></td>
                        <td><?= htmlspecialchars($r['dept_code']) ?></td>
                        <td><?= htmlspecialchars($r['title']) ?></td>
                        <td><?= htmlspecialchars($r['category']) ?></td>
                        <td><?= htmlspecialchars($r['event_level']) ?></td>
                        <td><?= date('Y-m-d', strtotime($r['achievement_date'])) ?></td>
                        <td><?= htmlspecialchars($r['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
    exit();
}
