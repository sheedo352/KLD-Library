<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$sel = array('book' => (int)get('book'), 'user' => 0, 'days' => LOAN_DEFAULT_DAYS, 'cond' => 'GOOD', 'notes' => '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $sel = array('book' => (int)post('book_id'), 'user' => (int)post('user_id'), 'days' => (int)post('days'),
                 'cond' => post('cond') === 'DAMAGED' ? 'DAMAGED' : 'GOOD', 'notes' => post('notes'));
    $res = assign_book($sel['book'], $sel['user'], $sel['days'], $sel['cond'], $sel['notes']);
    if ($res[0]) { flash('ok', $res[1]); redirect('assign.php'); }
    flash('err', $res[1]);
}
$books = all('SELECT book_id, title, author, available_copies FROM books WHERE is_deleted = 0 AND available_copies > 0 ORDER BY title');
$users = all("SELECT user_id, first_name, last_name, student_id FROM users WHERE is_deleted = 0 AND role = 'USER' ORDER BY last_name, first_name");
page_header('Assign Book', 'assign');
?>
<div class="card-box" style="max-width:760px">
<form method="post">
    <?php echo csrf_field(); ?>
    <div class="row g-3">
        <div class="col-12"><label class="form-label">Book *</label>
            <select class="form-select" name="book_id" required>
                <option value="">Choose a book...</option>
                <?php foreach ($books as $b) { ?>
                    <option value="<?php echo (int)$b['book_id']; ?>"<?php echo $sel['book'] == $b['book_id'] ? ' selected' : ''; ?>>
                        <?php echo e($b['title'] . ' - ' . $b['author'] . ' (' . $b['available_copies'] . ' available)'); ?></option>
                <?php } ?>
            </select></div>
        <div class="col-12"><label class="form-label">Member *</label>
            <select class="form-select" name="user_id" required>
                <option value="">Choose a member...</option>
                <?php foreach ($users as $x) { ?>
                    <option value="<?php echo (int)$x['user_id']; ?>"<?php echo $sel['user'] == $x['user_id'] ? ' selected' : ''; ?>>
                        <?php echo e($x['first_name'] . ' ' . $x['last_name'] . ($x['student_id'] ? ' (' . $x['student_id'] . ')' : '')); ?></option>
                <?php } ?>
            </select></div>
        <div class="col-md-6"><label class="form-label">Loan days (max <?php echo LOAN_MAX_DAYS; ?>)</label>
            <input class="form-control" type="number" name="days" min="1" max="<?php echo LOAN_MAX_DAYS; ?>" value="<?php echo (int)$sel['days']; ?>"></div>
        <div class="col-md-6"><label class="form-label">Book condition</label>
            <select class="form-select" name="cond">
                <option value="GOOD"<?php echo $sel['cond'] === 'GOOD' ? ' selected' : ''; ?>>Good</option>
                <option value="DAMAGED"<?php echo $sel['cond'] === 'DAMAGED' ? ' selected' : ''; ?>>Damaged</option>
            </select></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"><?php echo e($sel['notes']); ?></textarea></div>
    </div>
    <div class="mt-4"><button class="btn btn-kld" type="submit">Assign book</button></div>
</form>
</div>
<?php page_footer();
