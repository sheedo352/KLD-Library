<?php
require_once __DIR__ . '/includes/lib.php';
require_login();

$search = get('q');
$cat = get('category');
$avail = get('avail') === '1';
$page = max(1, (int)get('page', 1));
$per = 12;

$where = array('is_deleted = 0');
$p = array();
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(title LIKE ? OR author LIKE ? OR category LIKE ? OR isbn LIKE ? OR publisher LIKE ?)';
    for ($i = 0; $i < 5; $i++) { $p[] = $like; }
}
if ($cat !== '') { $where[] = 'category = ?'; $p[] = $cat; }
if ($avail) { $where[] = "available_copies > (SELECT COUNT(*) FROM reservations r2 WHERE r2.book_id = books.book_id AND r2.status = 'READY' AND r2.expires_at >= '" . date('Y-m-d') . "')"; }
$w = implode(' AND ', $where);

$total = (int)val("SELECT COUNT(*) FROM books WHERE $w", $p);
$pages = max(1, (int)ceil($total / $per));
if ($page > $pages) { $page = $pages; }
$off = ($page - 1) * $per;
$books = all("SELECT books.*, (SELECT COUNT(*) FROM reservations r WHERE r.book_id = books.book_id AND r.status = 'READY' AND r.expires_at >= '" . date('Y-m-d') . "') AS held
             FROM books WHERE $w ORDER BY title LIMIT $per OFFSET $off", $p);
$cats = all("SELECT DISTINCT category FROM books WHERE is_deleted = 0 AND category IS NOT NULL AND category <> '' ORDER BY category");

$filtering = ($search !== '' || $cat !== '' || $avail);
$popular = array();
if (!$filtering && $page === 1) {
    $popular = all("SELECT b.*, COUNT(bi.issue_id) AS times FROM books b JOIN book_issued bi ON bi.book_id = b.book_id
                    WHERE b.is_deleted = 0 GROUP BY b.book_id ORDER BY times DESC, b.title LIMIT 4");
}

function book_card($b) {
    $av = max(0, (int)$b['available_copies'] - (isset($b['held']) ? (int)$b['held'] : 0));
    echo '<div class="col-sm-6 col-lg-4 col-xl-3"><div class="book-card">'
        . '<a href="book.php?id=' . (int)$b['book_id'] . '" class="book-cover">' . cover_html($b) . '</a>'
        . '<div class="book-body">'
        . ($b['category'] ? '<span class="category-badge">' . e($b['category']) . '</span>' : '')
        . '<div class="book-title">' . e($b['title']) . '</div>'
        . '<div class="book-author">' . e($b['author']) . '</div>'
        . '<div class="d-flex justify-content-between align-items-center mt-2">'
        . '<span class="avail ' . ($av > 0 ? 'avail-yes' : 'avail-no') . '">' . ($av > 0 ? $av . ' of ' . (int)$b['total_copies'] . ' available' : 'All copies borrowed') . '</span>'
        . '<a class="btn btn-sm btn-outline-kld" href="book.php?id=' . (int)$b['book_id'] . '">Details</a>'
        . '</div></div></div></div>';
}

page_header('Home', 'home');
?>
<form class="card-box filters" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label">Search</label>
            <input class="form-control" type="search" name="q" value="<?php echo e($search); ?>" placeholder="Title, author, category, ISBN...">
        </div>
        <div class="col-md-3">
            <label class="form-label">Category</label>
            <select class="form-select" name="category">
                <option value="">All categories</option>
                <?php foreach ($cats as $c) { ?>
                    <option value="<?php echo e($c['category']); ?>"<?php echo $cat === $c['category'] ? ' selected' : ''; ?>><?php echo e($c['category']); ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="col-md-2">
            <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="avail" value="1" id="avail"<?php echo $avail ? ' checked' : ''; ?>>
                <label class="form-check-label" for="avail">Available only</label>
            </div>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-kld flex-fill" type="submit"><i class="bi bi-search"></i> Search</button>
            <?php if ($filtering) { ?><a class="btn btn-light border" href="home.php" title="Clear">Clear</a><?php } ?>
        </div>
    </div>
</form>

<?php if ($popular) { ?>
    <h2 class="section-title">Most borrowed</h2>
    <div class="row g-3 mb-4"><?php foreach ($popular as $b) { book_card($b); } ?></div>
<?php } ?>

<h2 class="section-title"><?php echo $filtering ? 'Search results' : 'All books'; ?> <small class="text-muted">(<?php echo $total; ?>)</small></h2>
<?php if (!$books) { ?>
    <div class="card-box text-center text-muted py-5">No books match your search.</div>
<?php } else { ?>
    <div class="row g-3"><?php foreach ($books as $b) { book_card($b); } ?></div>
    <?php echo pager($page, $pages, 'home.php?q=' . urlencode($search) . '&category=' . urlencode($cat) . ($avail ? '&avail=1' : '') . '&'); ?>
<?php } ?>
<?php page_footer();
