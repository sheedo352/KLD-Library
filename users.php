<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$me = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    if (post('do') === 'restore') {
        $x = one('SELECT * FROM users WHERE user_id = ? AND is_deleted = 1', array($id));
        if ($x) {
            q('UPDATE users SET is_deleted = 0, deleted_at = NULL WHERE user_id = ?', array($id));
            log_action('RESTORE_USER', $x['first_name'] . ' ' . $x['last_name'] . ' restored');
            flash('ok', $x['first_name'] . ' ' . $x['last_name'] . ' was restored.');
        }
        redirect('users.php?view=archived');
    }
    $t = one('SELECT * FROM users WHERE user_id = ? AND is_deleted = 0', array($id));
    if (!$t) { flash('err', 'User not found.'); }
    elseif ($t['user_id'] == $me['user_id']) { flash('err', 'You cannot archive your own account.'); }
    elseif ((int)val("SELECT COUNT(*) FROM book_issued WHERE user_id = ? AND status = 'ISSUED'", array($id)) > 0) {
        flash('err', $t['first_name'] . ' still has borrowed books, so the account cannot be archived.');
    } else {
        q("UPDATE reservations SET status = 'CANCELLED' WHERE user_id = ? AND status IN ('WAITING','READY')", array($id));
        q('UPDATE users SET is_deleted = 1, deleted_at = ? WHERE user_id = ?', array(date('Y-m-d H:i:s'), $id));
        log_action('ARCHIVE_USER', $t['first_name'] . ' ' . $t['last_name'] . ' archived');
        flash('ok', $t['first_name'] . ' ' . $t['last_name'] . ' was archived. Find them under the Archived tab to restore.');
    }
    redirect('users.php');
}
$archived = get('view') === 'archived';
$nActive = (int)val('SELECT COUNT(*) FROM users WHERE is_deleted = 0');
$nArch = (int)val('SELECT COUNT(*) FROM users WHERE is_deleted = 1');
$users = $archived ? all('SELECT * FROM users WHERE is_deleted = 1 ORDER BY deleted_at DESC')
                   : all('SELECT * FROM users WHERE is_deleted = 0 ORDER BY role, last_name, first_name');
page_header('Users', 'users');
?>
<div class="tabs-row">
    <div class="kld-tabs">
        <a href="users.php" class="<?php echo $archived ? '' : 'on'; ?>">Users (<?php echo $nActive; ?>)</a>
        <a href="users.php?view=archived" class="<?php echo $archived ? 'on' : ''; ?>">Archived (<?php echo $nArch; ?>)</a>
    </div>
    <a class="btn btn-kld" href="user_form.php"><i class="bi bi-person-plus"></i> Add User</a>
</div>
<div class="card-box table-wrap">
<?php if (!$archived) { ?>
<table class="table js-table align-middle">
    <thead><tr><th>#</th><th>Name</th><th>Student ID</th><th>Email</th><th>Phone</th><th>Role</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $i => $x) { ?>
        <tr><td><?php echo $i + 1; ?></td><td><?php echo e($x['first_name'] . ' ' . $x['last_name']); ?></td>
            <td><?php echo e($x['student_id']); ?></td><td><?php echo e($x['email']); ?></td><td><?php echo e($x['phone_no']); ?></td>
            <td><span class="badge <?php echo $x['role'] === 'ADMIN' ? 'text-bg-warning' : 'text-bg-success'; ?>"><?php echo e($x['role'] === 'ADMIN' ? 'Admin' : 'Member'); ?></span></td>
            <td class="text-nowrap"><a class="btn btn-sm btn-outline-kld" href="user_form.php?id=<?php echo (int)$x['user_id']; ?>">Edit</a>
                <?php if ($x['user_id'] != $me['user_id']) { ?>
                <form method="post" class="d-inline" data-confirm="Archive this user? You can restore them from the Archived tab.">
                    <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$x['user_id']; ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Archive</button></form>
                <?php } ?></td></tr>
    <?php } ?>
    </tbody>
</table>
<?php } else { ?>
<table class="table js-table align-middle">
    <thead><tr><th>Name</th><th>Email</th><th>Archived on</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $x) { ?>
        <tr><td><?php echo e($x['first_name'] . ' ' . $x['last_name']); ?></td><td><?php echo e($x['email']); ?></td><td><?php echo e(fmt_date($x['deleted_at'])); ?></td>
            <td><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="do" value="restore"><input type="hidden" name="id" value="<?php echo (int)$x['user_id']; ?>">
                <button class="btn btn-sm btn-kld" type="submit">Restore</button></form></td></tr>
    <?php } ?>
    <?php if (!$users) { ?><tr><td colspan="4" class="text-center text-muted py-4">No archived users.</td></tr><?php } ?>
    </tbody>
</table>
<?php } ?>
</div>
<?php page_footer();
