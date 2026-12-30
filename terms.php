<?php
require_once __DIR__ . '/includes/lib.php';
public_header('Terms and Conditions');
?>
<h1 class="public-title">Terms and Conditions</h1>
<div class="legal">
<p>By using the KLD Library System you agree to the following.</p>
<h6>Accounts</h6>
<p>Only official @kld.edu.ph addresses may register. Keep your password private. You are responsible for activity under your account.</p>
<h6>Borrowing rules</h6>
<ul>
<li>You may borrow up to <b><?php echo LOAN_MAX_ACTIVE; ?> books</b> at a time.</li>
<li>The loan period is <b><?php echo LOAN_DEFAULT_DAYS; ?> days</b> (at most <?php echo LOAN_MAX_DAYS; ?> days).</li>
<li>You may not borrow a second copy of a title you already have.</li>
<li>You cannot borrow while you have an overdue book.</li>
<li>Late books are fined <b><?php echo e(money(FINE_PER_DAY)); ?> per day</b> (up to <?php echo e(money(FINE_MAX)); ?> per book). Members with unpaid fines cannot borrow.</li>
<li>If every copy of a book is borrowed you may reserve it (up to <?php echo RES_MAX_ACTIVE; ?> reservations). A returned copy is held for you for <?php echo RES_HOLD_DAYS; ?> days.</li>
<li>You may renew a book up to <b><?php echo LOAN_MAX_RENEWALS; ?> times</b> (<?php echo LOAN_RENEW_DAYS; ?> days each), unless it is overdue.</li>
</ul>
<h6>Care of books</h6>
<p>Return books in good condition. Lost or damaged books may need to be replaced as decided by the library.</p>
<h6>Changes</h6>
<p>The library may update these terms. Continued use means you accept the changes.</p>
</div>
<div class="public-links"><a href="javascript:history.back()">Back</a></div>
<?php public_footer();
