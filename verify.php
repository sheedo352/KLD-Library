<?php
require_once __DIR__ . '/includes/lib.php';
ensure_verify_columns();
$token = isset($_GET['token']) ? (string)$_GET['token'] : '';
$ok = false;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $u = one('SELECT * FROM users WHERE verify_token = ? AND verify_expiry > ? AND is_deleted = 0', array(hash('sha256', $token), date('Y-m-d H:i:s')));
    if ($u) {
        q('UPDATE users SET email_verified = 1, verify_token = NULL, verify_expiry = NULL WHERE user_id = ?', array($u['user_id']));
        $ok = true;
    }
}
public_header('Verify email');
?>
<h1 class="public-title">Email verification</h1>
<?php if ($ok) { ?>
    <div class="alert alert-success mt-3">Thank you! Your email is now verified.</div>
<?php } else { ?>
    <div class="alert alert-danger mt-3">This verification link is invalid, expired or already used. Sign in and open My Profile to get a new one.</div>
<?php } ?>
<div class="public-links"><a href="index.php">Go to sign in</a></div>
<?php public_footer();
