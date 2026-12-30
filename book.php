<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
$b = one('SELECT * FROM books WHERE book_id = ?', array((int)get('id')));
if (!$b || ($b['is_deleted'] && !is_admin())) { flash('err', 'Book not found.'); redirect('home.php'); }
$u = user();
$mine = one("SELECT * FROM book_issued WHERE book_id = ? AND user_id = ? AND status = 'ISSUED'", array($b['book_id'], $u['user_id']));
process_reservations((int)$b['book_id']);
$av = effective_available($b);
$myRes = one("SELECT * FROM reservations WHERE book_id = ? AND user_id = ? AND status IN ('WAITING','READY')", array($b['book_id'], $u['user_id']));
$queue = (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'WAITING'", array($b['book_id']));
$myPos = $myRes ? (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'WAITING' AND res_id <= ?", array($b['book_id'], $myRes['res_id'])) : 0;

page_header('Book Details', 'home');
?>
<div class="card-box">
<div class="row g-4">
    <div class="col-md-4"><div class="book-cover details-cover"><?php echo cover_html($b); ?></div></div>
    <div class="col-md-8">
        <h2 class="details-title"><?php echo e($b['title']); ?></h2>
        <p class="text-muted fs-5">by <?php echo e($b['author']); ?></p>
        <dl class="row details-list">
            <dt class="col-sm-3">Category</dt><dd class="col-sm-9"><?php echo e($b['category'] ?: '-'); ?></dd>
            <dt class="col-sm-3">ISBN</dt><dd class="col-sm-9"><?php echo e($b['isbn'] ?: '-'); ?></dd>
            <dt class="col-sm-3">Publisher</dt><dd class="col-sm-9"><?php echo e($b['publisher'] ?: '-'); ?></dd>
            <dt class="col-sm-3">Copies</dt>
            <dd class="col-sm-9"><span class="avail <?php echo $av > 0 ? 'avail-yes' : 'avail-no'; ?>">
                <?php echo $av; ?> of <?php echo (int)$b['total_copies']; ?> available</span></dd>
        </dl>
        <?php if ($b['is_deleted']) { ?><div class="alert alert-warning">This book is archived.</div><?php } ?>
        <?php if ($mine) { ?>
            <div class="alert alert-info">You currently have this book. Due <b><?php echo e(fmt_date($mine['due_date'])); ?></b> <?php echo due_badge($mine['due_date']); ?></div>
        <?php } ?>
        <div class="rules-box">
            <b>Borrowing rules</b>
            <ul class="mb-0">
                <li>Up to <?php echo LOAN_MAX_ACTIVE; ?> books at a time, <?php echo LOAN_DEFAULT_DAYS; ?>-day loans (<?php echo LOAN_MAX_DAYS; ?> days at most)</li>
                <li>No second copy of the same title; no borrowing while a book is overdue or fines are unpaid</li>
                <li>Late books: <?php echo e(money(FINE_PER_DAY)); ?> per day (up to <?php echo e(money(FINE_MAX)); ?>)</li>
                <li>Renew up to <?php echo LOAN_MAX_RENEWALS; ?> times (<?php echo LOAN_RENEW_DAYS; ?> days each) from My Issued Books</li>
            </ul>
        </div>
        <?php if ($myRes && $myRes['status'] === 'READY') { ?>
            <div class="alert alert-success mt-3 mb-0">Your reserved copy is ready! Pick it up at the library desk on or before <b><?php echo e(fmt_date($myRes['expires_at'])); ?></b>.</div>
        <?php } elseif ($myRes) { ?>
            <div class="alert alert-warning mt-3 mb-0">You are <b>number <?php echo $myPos; ?></b> in the reservation queue for this book.
                <form method="post" action="reserve.php" class="d-inline ms-2" data-confirm="Cancel your reservation?"><?php echo csrf_field(); ?>
                <input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?php echo (int)$myRes['res_id']; ?>">
                <button class="btn btn-sm btn-outline-secondary" type="submit">Cancel reservation</button></form></div>
        <?php } elseif (!is_admin() && !$mine && !$b['is_deleted'] && $av < 1) { ?>
            <div class="alert alert-info mt-3 mb-0">All copies are borrowed<?php echo $queue ? ' (' . $queue . ' waiting)' : ''; ?>.
                <form method="post" action="reserve.php" class="d-inline ms-2"><?php echo csrf_field(); ?>
                <input type="hidden" name="book_id" value="<?php echo (int)$b['book_id']; ?>">
                <button class="btn btn-sm btn-kld" type="submit">Reserve this book</button></form></div>
        <?php } else { ?>
            <p class="text-muted mt-3 mb-0">To borrow this book, please visit the library desk.</p>
        <?php } ?>
        <div class="mt-3 d-flex gap-2 flex-wrap">
            <a class="btn btn-light border" href="home.php">Back to books</a>
            <?php if (is_admin()) { ?><a class="btn btn-outline-kld" href="book_form.php?id=<?php echo (int)$b['book_id']; ?>">Edit book</a><?php } ?>
        </div>
    </div>
</div>
</div>
<?php page_footer();
