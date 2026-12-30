<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
$u = user();
$admin = is_admin();
process_reservations();
if ($admin) {
    $rows = all("SELECT r.*, b.title, x.first_name, x.last_name FROM reservations r
                 JOIN books b ON b.book_id = r.book_id JOIN users x ON x.user_id = r.user_id
                 WHERE r.status IN ('WAITING','READY') ORDER BY b.title, r.res_id");
} else {
    $rows = all("SELECT r.*, b.title, x.first_name, x.last_name FROM reservations r
                 JOIN books b ON b.book_id = r.book_id JOIN users x ON x.user_id = r.user_id
                 WHERE r.user_id = ? AND r.status IN ('WAITING','READY') ORDER BY r.res_id DESC", array($u['user_id']));
}
$past = $admin ? array() : all("SELECT r.*, b.title FROM reservations r JOIN books b ON b.book_id = r.book_id
                 WHERE r.user_id = ? AND r.status IN ('FULFILLED','CANCELLED','EXPIRED') ORDER BY r.res_id DESC LIMIT 15", array($u['user_id']));
page_header($admin ? 'Reservations' : 'My Reservations', 'reservations');
?>
<p class="text-muted">When every copy of a book is borrowed, members can reserve it. The first member in line gets the next returned copy and is emailed. The copy is held for <?php echo RES_HOLD_DAYS; ?> days.</p>
<div class="card-box table-wrap mb-4">
<table class="table <?php echo $admin ? 'js-table ' : ''; ?>align-middle">
    <thead><tr><th>Book</th><?php if ($admin) { echo '<th>Member</th>'; } ?><th>Reserved</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r) {
        $pos = (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'WAITING' AND res_id <= ?", array($r['book_id'], $r['res_id'])); ?>
        <tr><td><a href="book.php?id=<?php echo (int)$r['book_id']; ?>"><?php echo e($r['title']); ?></a></td>
            <?php if ($admin) { echo '<td>' . e($r['first_name'] . ' ' . $r['last_name']) . '</td>'; } ?>
            <td><?php echo e(fmt_date($r['reserved_at'])); ?></td>
            <td><?php if ($r['status'] === 'READY') { ?><span class="due-badge due-ok">Ready - pick up by <?php echo e(fmt_date($r['expires_at'])); ?></span>
                <?php } else { ?><span class="due-badge due-soon">Waiting - number <?php echo $pos; ?> in line</span><?php } ?></td>
            <td><form method="post" action="reserve.php" data-confirm="Cancel this reservation?"><?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?php echo (int)$r['res_id']; ?>">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Cancel</button></form></td></tr>
    <?php } ?>
    <?php if (!$rows) { ?><tr><td colspan="5" class="text-center text-muted py-4">No active reservations.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php if ($past) { ?>
<h2 class="section-title">History</h2>
<div class="card-box table-wrap">
<table class="table align-middle">
    <thead><tr><th>Book</th><th>Reserved</th><th>Result</th></tr></thead>
    <tbody>
    <?php foreach ($past as $r) { ?>
        <tr><td><?php echo e($r['title']); ?></td><td><?php echo e(fmt_date($r['reserved_at'])); ?></td>
            <td><?php echo e($r['status'] === 'FULFILLED' ? 'Borrowed' : ($r['status'] === 'EXPIRED' ? 'Expired (not picked up)' : 'Cancelled')); ?></td></tr>
    <?php } ?>
    </tbody>
</table>
</div>
<?php } ?>
<?php page_footer();
