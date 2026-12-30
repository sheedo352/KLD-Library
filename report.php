<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$overdueOnly = get('type') === 'overdue';
$sql = "SELECT bi.issue_id, b.title, u.first_name, u.last_name, u.email, bi.issue_date, bi.due_date, bi.renewal_count
        FROM book_issued bi JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
        WHERE bi.status = 'ISSUED'" . ($overdueOnly ? ' AND bi.due_date < ?' : '') . ' ORDER BY bi.due_date ASC';
$rows = all($sql, $overdueOnly ? array(date('Y-m-d')) : array());
log_action('REPORT', ($overdueOnly ? 'Overdue' : 'All issued') . ' books CSV downloaded');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . ($overdueOnly ? 'overdue-books-' : 'issued-books-') . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // so Excel shows letters correctly
fputcsv($out, array('Issue #', 'Book', 'Member', 'Email', 'Issued', 'Due', 'Days late', 'Fine so far (PHP)', 'Renewals'));
foreach ($rows as $r) {
    $d = days_until($r['due_date']);
    fputcsv($out, array($r['issue_id'], csv_safe($r['title']), csv_safe($r['first_name'] . ' ' . $r['last_name']), csv_safe($r['email']),
        $r['issue_date'], $r['due_date'], $d < 0 ? -$d : 0, fine_for_days($d < 0 ? -$d : 0), $r['renewal_count']));
}
fclose($out);
