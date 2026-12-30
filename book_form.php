<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$id = (int)get('id', (int)post('id'));
$b = $id ? one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 0', array($id)) : null;
if ($id && !$b) { flash('err', 'Book not found.'); redirect('books.php'); }

$f = $b ? $b : array('title' => '', 'author' => '', 'category' => '', 'isbn' => '', 'publisher' => '', 'total_copies' => 1, 'cover_image' => '');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array('title', 'author', 'category', 'isbn', 'publisher', 'cover_image') as $k) { $f[$k] = post($k); }
    $f['total_copies'] = (int)post('total_copies');
    $cover = safe_cover($f['cover_image']);
    if ($f['title'] === '' || $f['author'] === '') { $error = 'Title and author are required.'; }
    elseif ($f['total_copies'] < 1 || $f['total_copies'] > 999) { $error = 'Copies must be between 1 and 999.'; }
    elseif ($f['cover_image'] !== '' && $cover === null) { $error = 'Cover must be a file name from assets/book-covers or an https:// image link.'; }
    else {
        if ($b) {
            $out = (int)val("SELECT COUNT(*) FROM book_issued WHERE book_id = ? AND status = 'ISSUED'", array($id));
            if ($f['total_copies'] < $out) { $error = 'Total copies cannot be less than the ' . $out . ' copies currently borrowed.'; }
            else {
                q('UPDATE books SET title=?, author=?, category=?, isbn=?, publisher=?, total_copies=?, available_copies=?, cover_image=? WHERE book_id=?',
                    array($f['title'], $f['author'], $f['category'], $f['isbn'], $f['publisher'], $f['total_copies'], $f['total_copies'] - $out, $cover, $id));
                log_action('EDIT_BOOK', '"' . $f['title'] . '" updated');
                flash('ok', 'Book updated.');
                redirect('books.php');
            }
        } else {
            q('INSERT INTO books (title, author, category, isbn, publisher, total_copies, available_copies, cover_image) VALUES (?,?,?,?,?,?,?,?)',
                array($f['title'], $f['author'], $f['category'], $f['isbn'], $f['publisher'], $f['total_copies'], $f['total_copies'], $cover));
            log_action('ADD_BOOK', '"' . $f['title'] . '" added');
            flash('ok', 'Book added.');
            redirect('books.php');
        }
    }
}
$cats = all("SELECT DISTINCT category FROM books WHERE category IS NOT NULL AND category <> '' ORDER BY category");
page_header($b ? 'Edit Book' : 'Add Book', 'books');
if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; }
?>
<div class="card-box" style="max-width:760px">
<form method="post">
    <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$id; ?>">
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Title *</label><input class="form-control" name="title" value="<?php echo e($f['title']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Author *</label><input class="form-control" name="author" value="<?php echo e($f['author']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Category</label>
            <input class="form-control" name="category" list="catlist" value="<?php echo e($f['category']); ?>">
            <datalist id="catlist"><?php foreach ($cats as $c) { echo '<option value="' . e($c['category']) . '">'; } ?></datalist></div>
        <div class="col-md-6"><label class="form-label">ISBN</label><input class="form-control" name="isbn" value="<?php echo e($f['isbn']); ?>"></div>
        <div class="col-md-6"><label class="form-label">Publisher</label><input class="form-control" name="publisher" value="<?php echo e($f['publisher']); ?>"></div>
        <div class="col-md-6"><label class="form-label">Total copies *</label><input class="form-control" type="number" min="1" max="999" name="total_copies" value="<?php echo (int)$f['total_copies']; ?>" required></div>
        <div class="col-12"><label class="form-label">Cover image (optional)</label>
            <input class="form-control" name="cover_image" value="<?php echo e($f['cover_image']); ?>" placeholder="Leave empty to find the real cover automatically">
            <small class="text-muted">Or type a file name from <code>assets/book-covers</code>, or paste an image link (https://...).</small></div>
    </div>
    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-kld" type="submit"><?php echo $b ? 'Save changes' : 'Add book'; ?></button>
        <a class="btn btn-light border" href="books.php">Cancel</a>
    </div>
</form>
</div>
<?php page_footer();
