<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    $f = one('SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id WHERE bi.issue_id = ? AND bi.fine_amount > 0 AND bi.fine_paid = 0', array($id));
    if ($f) {
        q('UPDATE book_issued SET fine_paid = 1, fine_paid_date = ? WHERE issue_id = ?', array(date('Y-m-d'), $id));
        log_action('FINE_PAID', money($f['fine_amount']) . ' paid by ' . $f['first_name'] . ' ' . $f['last_name'] . ' for "' . $f['title'] . '"');
        flash('ok', 'Fine of ' . money($f['fine_amount']) . ' marked as paid.');
    } else { flash('err', 'Fine not found or already paid.'); }
    redirect('fines.php');
}
$fines = all("SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi
              JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
              WHERE bi.status = 'RETURNED' AND bi.fine_amount > 0 ORDER BY bi.fine_paid ASC, bi.return_date DESC");
$late = all("SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi
             JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
             WHERE bi.status = 'ISSUED' AND bi.due_date < ? ORDER BY bi.due_date ASC", array(date('Y-m-d')));
$unpaid = 0; $collected = 0;
foreach ($fines as $f) { if ($f['fine_paid']) { $collected += $f['fine_amount']; } else { $unpaid += $f['fine_amount']; } }
$growing = 0;
foreach ($late as $l) { $growing += fine_for_days(days_late($l['due_date'])); }
page_header('Fines', 'fines');
?>
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="stat-card s-red"><div class="lbl">Unpaid fines</div><div class="num" style="font-size:2rem"><?php echo e(money($unpaid)); ?></div><i class="bi bi-cash-coin"></i></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card s-green"><div class="lbl">Collected</div><div class="num" style="font-size:2rem"><?php echo e(money($collected)); ?></div><i class="bi bi-check2-circle"></i></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card s-amber"><div class="lbl">Growing now</div><div class="num" style="font-size:2rem"><?php echo e(money($growing)); ?></div><i class="bi bi-hourglass-split"></i></div></div>
</div>
<p class="text-muted">Rule: <?php echo e(money(FINE_PER_DAY)); ?> per day for each late book, up to <?php echo e(money(FINE_MAX)); ?> per book. A member with unpaid fines cannot borrow again.</p>

<h2 class="section-title">Overdue now (fine is still growing)</h2>
<div class="card-box table-wrap mb-4">
<table class="table align-middle">
    <thead><tr><th>Book</th><th>Member</th><th>Due</th><th>Days late</th><th>Fine so far</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($late as $l) { $d = days_late($l['due_date']); ?>
        <tr><td><?php echo e($l['title']); ?></td><td><?php echo e($l['first_name'] . ' ' . $l['last_name']); ?></td>
            <td><?php echo e(fmt_date($l['due_date'])); ?></td><td><?php echo $d; ?></td><td><b><?php echo e(money(fine_for_days($d))); ?></b></td>
            <td><a class="btn btn-sm btn-kld" href="return.php?id=<?php echo (int)$l['issue_id']; ?>">Return</a></td></tr>
    <?php } ?>
    <?php if (!$late) { ?><tr><td colspan="6" class="text-center text-muted py-4">No overdue books.</td></tr><?php } ?>
    </tbody>
</table>
</div>

<h2 class="section-title">Fines from returned books</h2>
<div class="card-box table-wrap">
<table class="table js-table align-middle">
    <thead><tr><th>Book</th><th>Member</th><th>Returned</th><th>Fine</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($fines as $f) { ?>
        <tr><td><?php echo e($f['title']); ?></td><td><?php echo e($f['first_name'] . ' ' . $f['last_name']); ?></td>
            <td><?php echo e(fmt_date($f['return_date'])); ?></td><td><?php echo e(money($f['fine_amount'])); ?></td>
            <td><?php echo $f['fine_paid'] ? '<span class="due-badge due-ok">Paid ' . e(fmt_date($f['fine_paid_date'])) . '</span>' : '<span class="due-badge due-overdue">Unpaid</span>'; ?></td>
            <td><?php if (!$f['fine_paid']) { ?><form method="post" data-confirm="Mark this fine as paid?"><?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$f['issue_id']; ?>"><button class="btn btn-sm btn-kld" type="submit">Mark paid</button></form><?php } ?></td></tr>
    <?php } ?>
    <?php if (!$fines) { ?><tr><td colspan="6" class="text-center text-muted py-4">No fines yet.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php page_footer();
