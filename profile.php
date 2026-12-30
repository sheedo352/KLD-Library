<?php
require_once __DIR__ . '/includes/lib.php';
ensure_verify_columns();
require_login();
$u = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('do') === 'info') {
        q('UPDATE users SET phone_no = ?, address = ? WHERE user_id = ?', array(post('phone_no'), post('address'), $u['user_id']));
        log_action('UPDATE_PROFILE', 'Updated own contact details');
        flash('ok', 'Your details were saved.');
    } elseif (post('do') === 'verify') {
        $r = send_verification($u);
        flash($r[0] ? 'ok' : 'err', $r[1]);
    } elseif (post('do') === 'verifycode') {
        $f = one('SELECT * FROM users WHERE user_id = ?', array($u['user_id']));
        if ($f && check_code($f, 'verify', post('code'))) {
            q('UPDATE users SET email_verified = 1, verify_token = NULL, verify_expiry = NULL WHERE user_id = ?', array($u['user_id']));
            clear_code($u['user_id'], 'verify');
            log_action('VERIFY_EMAIL', 'Email verified with a code');
            flash('ok', 'Your email is now verified. Thank you!');
        } else {
            flash('err', 'That code is wrong or has expired. After 5 wrong tries, ask for a new code.');
        }
    } elseif (post('do') === 'password') {
        $cur = isset($_POST['current']) ? (string)$_POST['current'] : '';
        $new = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $new2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
        if (!verify_password($cur, $u['password'])) { flash('err', 'Your current password is incorrect.'); }
        elseif (strlen($new) < 8) { flash('err', 'The new password must be at least 8 characters.'); }
        elseif ($new !== $new2) { flash('err', 'The two new passwords do not match.'); }
        else {
            q('UPDATE users SET password = ? WHERE user_id = ?', array(password_hash($new, PASSWORD_DEFAULT), $u['user_id']));
            log_action('CHANGE_PASSWORD', 'Changed own password');
            session_regenerate_id(true);
            flash('ok', 'Your password was changed.');
        }
    }
    redirect('profile.php');
}
page_header('My Profile', 'profile');
?>
<div class="row g-3">
<div class="col-lg-6"><div class="card-box">
    <h2 class="section-title mt-0">My details</h2>
    <dl class="row mb-3">
        <dt class="col-sm-4">Name</dt><dd class="col-sm-8"><?php echo e($u['first_name'] . ' ' . $u['last_name']); ?></dd>
        <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><?php echo e($u['email']); ?></dd>
        <dt class="col-sm-4">Student ID</dt><dd class="col-sm-8"><?php echo e($u['student_id'] ?: '-'); ?></dd>
        <dt class="col-sm-4">Email status</dt>
        <dd class="col-sm-8">
        <?php if (!empty($u['email_verified'])) { ?>
            <span class="badge text-bg-success">Verified</span>
        <?php } else { ?>
            <span class="badge text-bg-warning">Not verified</span>
            <form method="post" class="d-inline ms-2"><?php echo csrf_field(); ?><input type="hidden" name="do" value="verify">
                <button class="btn btn-sm btn-outline-kld" type="submit">Send verification email</button></form>
            <form method="post" class="d-flex gap-2 mt-2"><?php echo csrf_field(); ?><input type="hidden" name="do" value="verifycode">
                <input class="form-control form-control-sm" style="max-width:150px" name="code" inputmode="numeric" maxlength="6" placeholder="6-digit code">
                <button class="btn btn-sm btn-kld" type="submit">Verify</button></form>
        <?php } ?>
        </dd>
    </dl>
    <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="do" value="info">
        <div class="mb-3"><label class="form-label">Phone</label><input class="form-control" name="phone_no" value="<?php echo e($u['phone_no']); ?>" required></div>
        <div class="mb-3"><label class="form-label">Address</label><input class="form-control" name="address" value="<?php echo e($u['address']); ?>"></div>
        <button class="btn btn-kld" type="submit">Save</button>
    </form>
</div></div>
<div class="col-lg-6"><div class="card-box">
    <h2 class="section-title mt-0">Change password</h2>
    <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="do" value="password">
        <div class="mb-3"><label class="form-label">Current password</label><input class="form-control" type="password" name="current" required></div>
        <div class="mb-3"><label class="form-label">New password (8+ characters)</label><input class="form-control" type="password" name="password" required></div>
        <div class="mb-3"><label class="form-label">Confirm new password</label><input class="form-control" type="password" name="password2" required></div>
        <button class="btn btn-kld" type="submit">Change password</button>
    </form>
</div></div>
</div>
<?php page_footer();
