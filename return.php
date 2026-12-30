<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('do') === 'renew') {
        $res = renew_loan((int)post('id'));
    } else {
        $res = return_book((int)post('id'), post('cond') === 'DAMAGED' ? 'DAMAGED' : 'GOOD', post('notes'), post('paid') === '1');
    }
    flash($res[0] ? 'ok' : 'err', $res[1]);
    redirect('return.php');
}
$one = null;
if (get('id') !== '') {
    $one = one("SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi JOIN books b ON b.book_id = bi.book_id
                JOIN users u ON u.user_id = bi.user_id WHERE bi.issue_id = ? AND bi.status = 'ISSUED'", array((int)get('id')));
}
page_header('Return Book', 'return');
if ($one) { ?>
<div class="card-box" style="max-width:640px">
    <h2 class="section-title mt-0">Return "<?php echo e($one['title']); ?>"</h2>
    <p class="text-muted">Borrowed by <?php echo e($one['first_name'] . ' ' . $one['last_name']); ?> &middot; due <?php echo e(fmt_date($one['due_date'])); ?> <?php echo due_badge($one['due_date']); ?></p>
    <form method="post">
        <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$one['issue_id']; ?>">
        <?php $lateDays = days_late($one['due_date']); $fineNow = fine_for_days($lateDays); if ($fineNow > 0) { ?>
        <div class="alert alert-danger">This book is <b><?php echo $lateDays; ?> day<?php echo $lateDays == 1 ? '' : 's'; ?></b> late. Fine: <b><?php echo e(money($fineNow)); ?></b>.
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="paid" value="1" id="paid"><label class="form-check-label" for="paid">Fine collected now (mark as paid)</label></div></div>
        <?php } ?>
        <div class="mb-3"><label class="form-label">Book condition</label>
            <select class="form-select" name="cond"><option value="GOOD">Good</option><option value="DAMAGED">Damaged</option></select></div>
        <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
        <button class="btn btn-kld" type="submit">Confirm return</button>
        <a class="btn btn-light border" href="return.php">Cancel</a>
    </form>
</div>
<?php
    page_footer();
    exit;
}
$rows = all("SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi
             JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
             WHERE bi.status = 'ISSUED' ORDER BY bi.due_date ASC, bi.issue_id ASC");
?>
<div class="card-box table-wrap">
<table class="table js-table align-middle">
    <thead><tr><th>#</th><th>Book</th><th>Member</th><th>Issued</th><th>Due</th><th>Status</th><th>Fine so far</th><th>Renewals</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r) { ?>
        <tr><td><?php echo $i + 1; ?></td><td><?php echo e($r['title']); ?></td><td><?php echo e($r['first_name'] . ' ' . $r['last_name']); ?></td>
            <td><?php echo e(fmt_date($r['issue_date'])); ?></td><td><?php echo e(fmt_date($r['due_date'])); ?></td>
            <td><?php echo due_badge($r['due_date']); ?></td><td><?php $fx = fine_for_days(days_late($r['due_date'])); echo $fx > 0 ? '<b class="text-danger">' . e(money($fx)) . '</b>' : '-'; ?></td><td><?php echo (int)$r['renewal_count']; ?> / <?php echo LOAN_MAX_RENEWALS; ?></td>
            <td class="text-nowrap"><a class="btn btn-sm btn-kld" href="return.php?id=<?php echo (int)$r['issue_id']; ?>">Return</a>
                <form method="post" class="d-inline"><?php echo csrf_field(); ?>
                    <input type="hidden" name="do" value="renew"><input type="hidden" name="id" value="<?php echo (int)$r['issue_id']; ?>">
                    <button class="btn btn-sm btn-outline-kld" type="submit">Renew</button></form></td></tr>
    <?php } ?>
    <?php if (!$rows) { ?><tr><td colspan="9" class="text-center text-muted py-4">No books are currently issued.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php page_footer();
