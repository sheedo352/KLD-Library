<?php
require_once __DIR__ . '/includes/lib.php';
ensure_verify_columns();
$email = isset($_SESSION['reset_email']) ? $_SESSION['reset_email'] : '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(post('email'));
    $code = preg_replace('/\D/', '', post('code'));
    $pw = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pw2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';
    if (strlen($code) !== 6) { $error = 'Please type the 6-digit code from the email.'; }
    elseif (strlen($pw) < 8) { $error = 'Password must be at least 8 characters.'; }
    elseif ($pw !== $pw2) { $error = 'The two passwords do not match.'; }
    else {
        $u = one('SELECT * FROM users WHERE email = ? AND is_deleted = 0', array($email));
        if (!$u || !check_code($u, 'reset', $code)) {
            $error = 'That code is wrong or has expired. After 5 wrong tries you must ask for a new code.';
        } else {
            q('UPDATE users SET password = ?, reset_token = NULL, reset_expiry = NULL, failed_logins = 0, locked_until = NULL WHERE user_id = ?',
                array(password_hash($pw, PASSWORD_DEFAULT), $u['user_id']));
            clear_code($u['user_id'], 'reset');
            unset($_SESSION['reset_email']);
            flash('ok', 'Your password was changed. You can sign in now.');
            redirect('index.php');
        }
    }
}
public_header('Enter code');
?>
<h1 class="public-title">Enter your code</h1>
<p class="public-sub">Type the 6-digit code we emailed you and choose a new password.</p>
<?php flash_render(); ?>
<?php if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; } ?>
<form method="post" autocomplete="off">
    <?php echo csrf_field(); ?>
    <div class="mb-3"><label class="form-label">Email</label>
        <input class="form-control" type="email" name="email" value="<?php echo e($email); ?>" required></div>
    <div class="mb-3"><label class="form-label">6-digit code</label>
        <input class="form-control" name="code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="123456" required></div>
    <div class="mb-3"><label class="form-label">New password (8+ characters)</label>
        <input class="form-control" type="password" name="password" required></div>
    <div class="mb-3"><label class="form-label">Confirm new password</label>
        <input class="form-control" type="password" name="password2" required></div>
    <button class="btn btn-kld w-100" type="submit">Change password</button>
</form>
<div class="public-links"><a href="forgot.php">Send a new code</a><a href="index.php">Back to sign in</a></div>
<?php public_footer();
