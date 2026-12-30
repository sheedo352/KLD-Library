<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
$u = user();
$admin = is_admin();
page_header('Settings', 'settings');
?>
<div class="row g-3">
    <div class="col-lg-6"><div class="set-card">
        <h2><i class="bi bi-palette"></i> Appearance</h2>
        <p class="text-muted">Choose how the library looks. This is saved on this device.</p>
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="themePref" id="t1" value="light" onchange="kldSetTheme(this.value)">
            <label class="form-check-label" for="t1"><i class="bi bi-sun"></i> Light mode</label></div>
        <div class="form-check mb-2"><input class="form-check-input" type="radio" name="themePref" id="t2" value="dark" onchange="kldSetTheme(this.value)">
            <label class="form-check-label" for="t2"><i class="bi bi-moon-stars"></i> Dark mode</label></div>
        <div class="form-check"><input class="form-check-input" type="radio" name="themePref" id="t3" value="auto" onchange="kldSetTheme(this.value)">
            <label class="form-check-label" for="t3"><i class="bi bi-circle-half"></i> Match my device</label></div>
    </div></div>

    <div class="col-lg-6"><div class="set-card">
        <h2><i class="bi bi-person-gear"></i> My account</h2>
        <ul class="rule-list">
            <li><span>Name</span><b><?php echo e($u['first_name'] . ' ' . $u['last_name']); ?></b></li>
            <li><span>Email</span><b><?php echo e($u['email']); ?></b></li>
            <li><span>Email status</span><b><?php echo !empty($u['email_verified']) ? '<span class="text-success">Verified</span>' : '<span class="text-warning">Not verified</span>'; ?></b></li>
            <li><span>Role</span><b><?php echo $admin ? 'Admin (librarian)' : 'Member'; ?></b></li>
        </ul>
        <a class="btn btn-kld mt-3" href="profile.php"><i class="bi bi-pencil"></i> Edit profile, password and email verification</a>
    </div></div>

    <div class="col-lg-6"><div class="set-card">
        <h2><i class="bi bi-journal-check"></i> Library rules</h2>
        <ul class="rule-list">
            <li><span>Books at a time</span><b><?php echo LOAN_MAX_ACTIVE; ?></b></li>
            <li><span>Loan period</span><b><?php echo LOAN_DEFAULT_DAYS; ?> days (max <?php echo LOAN_MAX_DAYS; ?>)</b></li>
            <li><span>Renewals</span><b><?php echo LOAN_MAX_RENEWALS; ?> x <?php echo LOAN_RENEW_DAYS; ?> days</b></li>
            <li><span>Late fine</span><b><?php echo e(money(FINE_PER_DAY)); ?> per day (max <?php echo e(money(FINE_MAX)); ?>)</b></li>
            <li><span>Reservations</span><b>up to <?php echo RES_MAX_ACTIVE; ?>, held <?php echo RES_HOLD_DAYS; ?> days</b></li>
            <li><span>Due-soon warning</span><b><?php echo LOAN_DUE_SOON_DAYS; ?> days before</b></li>
        </ul>
        <small class="text-muted d-block mt-2">See also the <a href="terms.php">Terms and Conditions</a> and the <a href="privacy.php">Data Privacy Policy</a>.</small>
    </div></div>

    <?php if ($admin) { ?>
    <div class="col-lg-6"><div class="set-card">
        <h2><i class="bi bi-envelope-gear"></i> Email and reports (admin)</h2>
        <ul class="rule-list">
            <li><span>Email method</span><b><?php echo BREVO_API_KEY !== '' ? 'Brevo web service' : 'Server mail()'; ?></b></li>
            <li><span>Sender</span><b><?php echo e(MAIL_FROM); ?></b></li>
        </ul>
        <div class="d-flex gap-2 flex-wrap mt-3">
            <a class="btn btn-outline-kld" href="mailtest.php"><i class="bi bi-send"></i> Send a test email</a>
            <form method="post" action="reminders.php" data-confirm="Send reminder emails now?"><?php echo csrf_field(); ?>
                <button class="btn btn-outline-kld" type="submit"><i class="bi bi-bell"></i> Send reminders now</button></form>
            <a class="btn btn-outline-secondary" href="report.php?type=all"><i class="bi bi-download"></i> Issued books CSV</a>
            <a class="btn btn-outline-danger" href="report.php?type=overdue"><i class="bi bi-download"></i> Overdue CSV</a>
        </div>
        <small class="text-muted d-block mt-3">The numbers in Library rules are set in <code>includes/lib.php</code>.</small>
    </div></div>
    <?php } ?>
</div>
<?php page_footer();
