<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id');
    if (post('do') === 'restore') {
        $b = one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 1', array($id));
        if ($b) {
            q('UPDATE books SET is_deleted = 0, deleted_at = NULL WHERE book_id = ?', array($id));
            log_action('RESTORE_BOOK', '"' . $b['title'] . '" restored');
            flash('ok', '"' . $b['title'] . '" was restored.');
        }
        redirect('books.php?view=archived');
    }
    $b = one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 0', array($id));
    if (!$b) { flash('err', 'Book not found.'); }
    elseif ((int)val("SELECT COUNT(*) FROM book_issued WHERE book_id = ? AND status = 'ISSUED'", array($id)) > 0) {
        flash('err', '"' . $b['title'] . '" is currently borrowed, so it cannot be archived. Return it first.');
    } elseif ((int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status IN ('WAITING','READY')", array($id)) > 0) {
        flash('err', '"' . $b['title'] . '" has active reservations. Cancel them first (Reservations page) before archiving.');
    } else {
        q('UPDATE books SET is_deleted = 1, deleted_at = ? WHERE book_id = ?', array(date('Y-m-d H:i:s'), $id));
        log_action('ARCHIVE_BOOK', '"' . $b['title'] . '" archived');
        flash('ok', '"' . $b['title'] . '" was archived. Find it under the Archived tab to restore it.');
    }
    redirect('books.php');
}
$archived = get('view') === 'archived';
$nActive = (int)val('SELECT COUNT(*) FROM books WHERE is_deleted = 0');
$nArch = (int)val('SELECT COUNT(*) FROM books WHERE is_deleted = 1');
$books = $archived ? all('SELECT * FROM books WHERE is_deleted = 1 ORDER BY deleted_at DESC')
                   : all('SELECT * FROM books WHERE is_deleted = 0 ORDER BY title');
page_header('Books', 'books');
?>
<div class="tabs-row">
    <div class="kld-tabs">
        <a href="books.php" class="<?php echo $archived ? '' : 'on'; ?>">Books (<?php echo $nActive; ?>)</a>
        <a href="books.php?view=archived" class="<?php echo $archived ? 'on' : ''; ?>">Archived (<?php echo $nArch; ?>)</a>
    </div>
    <a class="btn btn-kld" href="book_form.php"><i class="bi bi-plus-circle"></i> Add Book</a>
</div>
<div class="card-box table-wrap">
<?php if (!$archived) { ?>
<table class="table js-table align-middle">
    <thead><tr><th>#</th><th>Title</th><th>Author</th><th>Category</th><th>ISBN</th><th>Copies</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($books as $i => $b) { ?>
        <tr><td><?php echo $i + 1; ?></td>
            <td><a href="book.php?id=<?php echo (int)$b['book_id']; ?>"><?php echo e($b['title']); ?></a></td>
            <td><?php echo e($b['author']); ?></td><td><?php echo e($b['category']); ?></td><td><?php echo e($b['isbn']); ?></td>
            <td><?php echo (int)$b['available_copies']; ?> / <?php echo (int)$b['total_copies']; ?></td>
            <td class="text-nowrap">
                <a class="btn btn-sm btn-outline-kld" href="book_form.php?id=<?php echo (int)$b['book_id']; ?>">Edit</a>
                <form method="post" class="d-inline" data-confirm="Archive this book? You can restore it from the Archived tab.">
                    <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$b['book_id']; ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Archive</button></form></td></tr>
    <?php } ?>
    <?php if (!$books) { ?><tr><td colspan="7" class="text-center text-muted py-4">No books yet. Use Add Book.</td></tr><?php } ?>
    </tbody>
</table>
<?php } else { ?>
<table class="table js-table align-middle">
    <thead><tr><th>Title</th><th>Author</th><th>Archived on</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($books as $b) { ?>
        <tr><td><?php echo e($b['title']); ?></td><td><?php echo e($b['author']); ?></td><td><?php echo e(fmt_date($b['deleted_at'])); ?></td>
            <td><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="do" value="restore"><input type="hidden" name="id" value="<?php echo (int)$b['book_id']; ?>">
                <button class="btn btn-sm btn-kld" type="submit">Restore</button></form></td></tr>
    <?php } ?>
    <?php if (!$books) { ?><tr><td colspan="4" class="text-center text-muted py-4">No archived books.</td></tr><?php } ?>
    </tbody>
</table>
<?php } ?>
</div>
<?php page_footer();
