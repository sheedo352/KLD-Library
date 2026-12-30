<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
$u = user();
$loans = all("SELECT bi.*, b.title, b.author FROM book_issued bi JOIN books b ON b.book_id = bi.book_id
              WHERE bi.user_id = ? AND bi.status = 'ISSUED' ORDER BY bi.due_date ASC", array($u['user_id']));
$past = all("SELECT bi.*, b.title, b.author FROM book_issued bi JOIN books b ON b.book_id = bi.book_id
             WHERE bi.user_id = ? AND bi.status = 'RETURNED' ORDER BY bi.return_date DESC, bi.issue_id DESC", array($u['user_id']));
page_header('My Issued Books', 'mybooks');
?>
<h2 class="section-title mt-0">Borrowed now</h2>
<div class="card-box table-wrap mb-4">
<table class="table align-middle">
    <thead><tr><th>Book</th><th>Issued</th><th>Due</th><th>Status</th><th>Fine so far</th><th>Renewals</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($loans as $l) { ?>
        <tr><td><b><?php echo e($l['title']); ?></b><br><small class="text-muted"><?php echo e($l['author']); ?></small></td>
            <td><?php echo e(fmt_date($l['issue_date'])); ?></td><td><?php echo e(fmt_date($l['due_date'])); ?></td>
            <td><?php echo due_badge($l['due_date']); ?></td>
            <td><?php $fx = fine_for_days(days_late($l['due_date'])); echo $fx > 0 ? '<b class="text-danger">' . e(money($fx)) . '</b>' : '-'; ?></td>
            <td><?php echo (int)$l['renewal_count']; ?> / <?php echo LOAN_MAX_RENEWALS; ?></td>
            <td><form method="post" action="renew.php"><?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$l['issue_id']; ?>"><input type="hidden" name="back" value="my_books.php">
                <button class="btn btn-sm btn-outline-kld" type="submit">Renew +<?php echo LOAN_RENEW_DAYS; ?> days</button></form></td></tr>
    <?php } ?>
    <?php if (!$loans) { ?><tr><td colspan="7" class="text-center text-muted py-4">You have no borrowed books right now.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<h2 class="section-title">History</h2>
<div class="card-box table-wrap">
<table class="table js-table align-middle">
    <thead><tr><th>Book</th><th>Issued</th><th>Returned</th><th>Fine</th></tr></thead>
    <tbody>
    <?php foreach ($past as $l) { ?>
        <tr><td><?php echo e($l['title']); ?></td><td><?php echo e(fmt_date($l['issue_date'])); ?></td><td><?php echo e(fmt_date($l['return_date'])); ?></td><td><?php echo $l['fine_amount'] > 0 ? e(money($l['fine_amount'])) . ($l['fine_paid'] ? ' (paid)' : ' (unpaid)') : '-'; ?></td></tr>
    <?php } ?>
    <?php if (!$past) { ?><tr><td colspan="4" class="text-center text-muted py-4">No returned books yet.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php page_footer();
