<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
$u = user();
$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime('+' . LOAN_DUE_SOON_DAYS . ' days'));
process_reservations();

if (is_admin()) {
    $totalBooks = (int)val('SELECT COUNT(*) FROM books WHERE is_deleted = 0');
    $assigned = (int)val("SELECT COUNT(*) FROM book_issued WHERE status = 'ISSUED'");
    $returned = (int)val("SELECT COUNT(*) FROM book_issued WHERE status = 'RETURNED'");
    $members = (int)val("SELECT COUNT(*) FROM users WHERE is_deleted = 0 AND role = 'USER'");
    $overdue = (int)val("SELECT COUNT(*) FROM book_issued WHERE status = 'ISSUED' AND due_date < ?", array($today));
    $dueSoon = (int)val("SELECT COUNT(*) FROM book_issued WHERE status = 'ISSUED' AND due_date >= ? AND due_date <= ?", array($today, $soon));
    $waiting = (int)val("SELECT COUNT(*) FROM reservations WHERE status IN ('WAITING','READY')");
    $rows = all("SELECT bi.*, b.title, u.first_name, u.last_name FROM book_issued bi
                 JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
                 WHERE bi.status = 'ISSUED' ORDER BY bi.due_date ASC, bi.issue_id ASC");
    $fineOwed = (float)val("SELECT COALESCE(SUM(fine_amount), 0) FROM book_issued WHERE status = 'RETURNED' AND fine_amount > 0 AND fine_paid = 0");
    foreach ($rows as $r) { $fineOwed += fine_for_days(days_late($r['due_date'])); }

    /* ---- chart data ---- */
    $months = array(); $labels = array();
    for ($i = 5; $i >= 0; $i--) {
        $t = strtotime('first day of -' . $i . ' month');
        $months[] = date('Y-m', $t);
        $labels[] = date('M Y', $t);
    }
    $from = $months[0] . '-01';
    $issuedBy = array(); $returnedBy = array();
    foreach (all("SELECT DATE_FORMAT(issue_date, '%Y-%m') AS m, COUNT(*) AS c FROM book_issued WHERE issue_date >= ? GROUP BY m", array($from)) as $r) { $issuedBy[$r['m']] = (int)$r['c']; }
    foreach (all("SELECT DATE_FORMAT(return_date, '%Y-%m') AS m, COUNT(*) AS c FROM book_issued WHERE status = 'RETURNED' AND return_date >= ? GROUP BY m", array($from)) as $r) { $returnedBy[$r['m']] = (int)$r['c']; }
    $issuedData = array(); $returnedData = array();
    foreach ($months as $m) { $issuedData[] = isset($issuedBy[$m]) ? $issuedBy[$m] : 0; $returnedData[] = isset($returnedBy[$m]) ? $returnedBy[$m] : 0; }
    $catRows = all("SELECT COALESCE(NULLIF(category, ''), 'Uncategorized') AS cat, COUNT(*) AS n FROM books WHERE is_deleted = 0 GROUP BY cat ORDER BY n DESC LIMIT 8");
    $topRows = all("SELECT b.title, COUNT(*) AS n FROM book_issued bi JOIN books b ON b.book_id = bi.book_id GROUP BY b.book_id, b.title ORDER BY n DESC, b.title LIMIT 5");
    $chartData = array(
        'labels' => $labels, 'issued' => $issuedData, 'returned' => $returnedData,
        'catLabels' => array_map(function ($r) { return $r['cat']; }, $catRows),
        'catData' => array_map(function ($r) { return (int)$r['n']; }, $catRows),
        'topLabels' => array_map(function ($r) { return mb_strlen($r['title']) > 28 ? mb_substr($r['title'], 0, 27) . '...' : $r['title']; }, $topRows),
        'topData' => array_map(function ($r) { return (int)$r['n']; }, $topRows),
    );
    $GLOBALS['extra_footer'] = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script><script>'
        . 'var D=' . json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';'
        . <<<'JS'
(function(){
  if (typeof Chart === 'undefined') { return; }
  var dark=document.documentElement.getAttribute('data-bs-theme')==='dark';
  var green='#1f8a3f', deep=dark?'#3aae5a':'#0b4a24', gold='#f4c20d', light='#7fcf98';
  Chart.defaults.color = dark ? '#cfe3d6' : '#444';
  Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.12)' : 'rgba(0,0,0,.1)';
  function empty(id){ var c=document.getElementById(id); if(c){ c.parentNode.innerHTML='<div class="text-center text-muted py-5">No data yet</div>'; } }
  var m=document.getElementById('chMonths');
  if(m){ new Chart(m,{type:'bar',data:{labels:D.labels,datasets:[
      {label:'Borrowed',data:D.issued,backgroundColor:green,borderRadius:6},
      {label:'Returned',data:D.returned,backgroundColor:gold,borderRadius:6}]},
    options:{responsive:true,maintainAspectRatio:false,scales:{y:{beginAtZero:true,ticks:{precision:0}}}}}); }
  if(D.catData.length){ new Chart(document.getElementById('chCats'),{type:'doughnut',data:{labels:D.catLabels,datasets:[{data:D.catData,
      backgroundColor:[deep,green,'#2e9e4f',light,gold,'#e67e22','#2c7fb8','#8e8e8e']}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}}}}); } else { empty('chCats'); }
  if(D.topData.length){ new Chart(document.getElementById('chTop'),{type:'bar',data:{labels:D.topLabels,datasets:[{label:'Times borrowed',data:D.topData,backgroundColor:green,borderRadius:6}]},
    options:{indexAxis:'y',responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{precision:0}}}}}); } else { empty('chTop'); }
})();
JS
        . '</script>';
    page_header('Dashboard', 'dashboard');
    ?>
    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><a class="stat-card s-green" href="books.php"><div class="lbl">Total Books</div><div class="num"><?php echo $totalBooks; ?></div><i class="bi bi-book"></i></a></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-gold" href="return.php"><div class="lbl">Books Assigned</div><div class="num"><?php echo $assigned; ?></div><i class="bi bi-arrow-right-circle"></i></a></div>
        <div class="col-6 col-xl-3"><div class="stat-card s-deep"><div class="lbl">Books Returned</div><div class="num"><?php echo $returned; ?></div><i class="bi bi-arrow-left-circle"></i></div></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-blue" href="users.php"><div class="lbl">Members</div><div class="num"><?php echo $members; ?></div><i class="bi bi-people"></i></a></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-red" href="return.php"><div class="lbl">Overdue</div><div class="num"><?php echo $overdue; ?></div><i class="bi bi-exclamation-triangle"></i></a></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-amber" href="return.php"><div class="lbl">Due in <?php echo LOAN_DUE_SOON_DAYS; ?> days</div><div class="num"><?php echo $dueSoon; ?></div><i class="bi bi-hourglass-split"></i></a></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-red" href="fines.php"><div class="lbl">Fines owed</div><div class="num" style="font-size:2rem"><?php echo e(money($fineOwed)); ?></div><i class="bi bi-cash-coin"></i></a></div>
        <div class="col-6 col-xl-3"><a class="stat-card s-blue" href="reservations.php"><div class="lbl">Reservations</div><div class="num"><?php echo $waiting; ?></div><i class="bi bi-bookmark-star"></i></a></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-7"><div class="card-box"><h2 class="section-title mt-0">Borrowed vs returned (last 6 months)</h2>
            <div class="chart-box"><canvas id="chMonths"></canvas></div></div></div>
        <div class="col-lg-5"><div class="card-box"><h2 class="section-title mt-0">Books by category</h2>
            <div class="chart-box"><canvas id="chCats"></canvas></div></div></div>
        <div class="col-12"><div class="card-box"><h2 class="section-title mt-0">Most borrowed books</h2>
            <div class="chart-box" style="height:240px"><canvas id="chTop"></canvas></div></div></div>
    </div>

    <div class="card-box mb-3">
        <h2 class="section-title mt-0">Reports and reminders</h2>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <a class="btn btn-outline-secondary" href="report.php?type=all"><i class="bi bi-download"></i> All issued books (CSV)</a>
            <a class="btn btn-outline-danger" href="report.php?type=overdue"><i class="bi bi-download"></i> Overdue books (CSV)</a>
            <form method="post" action="reminders.php" class="d-inline" data-confirm="Send reminder emails now?">
                <?php echo csrf_field(); ?>
                <button class="btn btn-outline-kld" type="submit"><i class="bi bi-envelope"></i> Send reminders now</button>
            </form>
        </div>
        <small class="text-muted d-block mt-2">Reminders go to members whose book is overdue or due within <?php echo LOAN_DUE_SOON_DAYS; ?> days.</small>
    </div>

    <h2 class="section-title">Currently issued books <small class="text-muted">(most urgent first)</small></h2>
    <div class="card-box table-wrap">
    <table class="table js-table align-middle">
        <thead><tr><th>#</th><th>Book</th><th>Member</th><th>Issued</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $r) { ?>
            <tr><td><?php echo $i + 1; ?></td><td><?php echo e($r['title']); ?></td>
                <td><?php echo e($r['first_name'] . ' ' . $r['last_name']); ?></td>
                <td><?php echo e(fmt_date($r['issue_date'])); ?></td><td><?php echo e(fmt_date($r['due_date'])); ?></td>
                <td><?php echo due_badge($r['due_date']); ?></td></tr>
        <?php } ?>
        <?php if (!$rows) { ?><tr><td colspan="6" class="text-center text-muted py-4">No books are currently issued.</td></tr><?php } ?>
        </tbody>
    </table>
    </div>
    <?php
    page_footer();
    exit;
}

/* ---------- student dashboard ---------- */
$loans = all("SELECT bi.*, b.title, b.author FROM book_issued bi JOIN books b ON b.book_id = bi.book_id
              WHERE bi.user_id = ? AND bi.status = 'ISSUED' ORDER BY bi.due_date ASC", array($u['user_id']));
$active = count($loans);
$overdue = 0; $dueSoon = 0; $accrued = 0;
foreach ($loans as $l) {
    $d = days_until($l['due_date']);
    if ($d < 0) { $overdue++; } elseif ($d <= LOAN_DUE_SOON_DAYS) { $dueSoon++; }
    $accrued += fine_for_days(days_late($l['due_date']));
}
$history = (int)val("SELECT COUNT(*) FROM book_issued WHERE user_id = ? AND status = 'RETURNED'", array($u['user_id']));
$owed = unpaid_fines($u['user_id']) + $accrued;
$myRes = (int)val("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND status IN ('WAITING','READY')", array($u['user_id']));
$ready = (int)val("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND status = 'READY'", array($u['user_id']));
page_header('Dashboard', 'dashboard');
?>
<p class="lead">Hello, <?php echo e($u['first_name']); ?>!</p>
<?php if ($ready > 0) { ?><div class="alert alert-success">A book you reserved is ready for pickup. <a href="reservations.php">See My Reservations</a>.</div><?php } ?>
<?php if ($owed > 0) { ?><div class="alert alert-danger">You owe <b><?php echo e(money($owed)); ?></b> in late fines. Please settle it at the library desk to keep borrowing.</div><?php } ?>
<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><a class="stat-card s-green" href="my_books.php"><div class="lbl">Borrowed now</div><div class="num"><?php echo $active; ?> / <?php echo LOAN_MAX_ACTIVE; ?></div><i class="bi bi-book"></i></a></div>
    <div class="col-6 col-xl-3"><div class="stat-card s-red"><div class="lbl">Overdue</div><div class="num"><?php echo $overdue; ?></div><i class="bi bi-exclamation-triangle"></i></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card s-amber"><div class="lbl">Due in <?php echo LOAN_DUE_SOON_DAYS; ?> days</div><div class="num"><?php echo $dueSoon; ?></div><i class="bi bi-hourglass-split"></i></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card s-deep"><div class="lbl">Returned so far</div><div class="num"><?php echo $history; ?></div><i class="bi bi-check2-circle"></i></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card s-red"><div class="lbl">Fines owed</div><div class="num" style="font-size:2rem"><?php echo e(money($owed)); ?></div><i class="bi bi-cash-coin"></i></div></div>
    <div class="col-6 col-xl-3"><a class="stat-card s-blue" href="reservations.php"><div class="lbl">My reservations</div><div class="num"><?php echo $myRes; ?></div><i class="bi bi-bookmark-star"></i></a></div>
</div>
<h2 class="section-title">My issued books</h2>
<div class="card-box table-wrap">
<table class="table align-middle">
    <thead><tr><th>Book</th><th>Due</th><th>Status</th><th>Renewals</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($loans as $l) { ?>
        <tr><td><b><?php echo e($l['title']); ?></b><br><small class="text-muted"><?php echo e($l['author']); ?></small></td>
            <td><?php echo e(fmt_date($l['due_date'])); ?></td><td><?php echo due_badge($l['due_date']); ?></td>
            <td><?php echo (int)$l['renewal_count']; ?> / <?php echo LOAN_MAX_RENEWALS; ?></td>
            <td><form method="post" action="renew.php"><?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$l['issue_id']; ?>"><input type="hidden" name="back" value="dashboard.php">
                <button class="btn btn-sm btn-outline-kld" type="submit">Renew</button></form></td></tr>
    <?php } ?>
    <?php if (!$loans) { ?><tr><td colspan="5" class="text-center text-muted py-4">You have no borrowed books right now.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php page_footer();
