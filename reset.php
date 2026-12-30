<?php
require_once __DIR__ . '/includes/lib.php';
$token = isset($_REQUEST['token']) ? (string)$_REQUEST['token'] : '';
$u = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $u = one('SELECT * FROM users WHERE reset_token = ? AND reset_expiry > ? AND is_deleted = 0', array(hash('sha256', $token), date('Y-m-d H:i:s')));
}
$error = '';
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $pw = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pw2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    if (strlen($pw) < 8) { $error = 'Password must be at least 8 characters.'; }
    elseif ($pw !== $pw2) { $error = 'The two passwords do not match.'; }
    else {
        q('UPDATE users SET password = ?, reset_token = NULL, reset_expiry = NULL, failed_logins = 0, locked_until = NULL WHERE user_id = ?',
            array(password_hash($pw, PASSWORD_DEFAULT), $u['user_id']));
        flash('ok', 'Your password was changed. You can sign in now.');
        redirect('index.php');
    }
}
public_header('Set new password');
?>
<h1 class="public-title">Set a new password</h1>
<?php if (!$u) { ?>
    <div class="alert alert-danger mt-3">This reset link is invalid or has expired. Please request a new one.</div>
    <div class="public-links"><a href="forgot.php">Request a new link</a></div>
<?php } else { ?>
    <?php if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; } ?>
    <form method="post">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo e($token); ?>">
        <div class="mb-3"><label class="form-label">New password (8+ characters)</label>
            <input class="form-control" type="password" name="password" required></div>
        <div class="mb-3"><label class="form-label">Confirm new password</label>
            <input class="form-control" type="password" name="password2" required></div>
        <button class="btn btn-kld w-100" type="submit">Change password</button>
    </form>
<?php } ?>
<?php public_footer();
