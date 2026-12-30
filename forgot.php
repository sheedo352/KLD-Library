<?php
require_once __DIR__ . '/includes/lib.php';
ensure_verify_columns();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(post('email'));
    $u = one('SELECT * FROM users WHERE email = ? AND is_deleted = 0', array($email));
    if ($u) {
        // do not send again if a code was sent less than a minute ago
        $recent = !empty($u['reset_code_expiry']) && (time() - (strtotime($u['reset_code_expiry']) - 900)) < 60;
        if (!$recent) {
            $token = bin2hex(random_bytes(32));
            q('UPDATE users SET reset_token = ?, reset_expiry = ? WHERE user_id = ?',
                array(hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), $u['user_id']));
            $code = issue_code($u['user_id'], $u['email'], 'reset');
            $link = base_url() . '/reset.php?token=' . $token;
            send_mail($u['email'], 'KLD Library - Your password reset code', mail_box(
                '<p>Hello ' . e($u['first_name']) . ',</p><p>Use this code on the <b>Forgot password</b> page of the library site to choose a new password:</p>'
                . code_box($code)
                . '<p style="text-align:center;margin:20px 0">or <a href="' . e($link) . '" style="color:#1f8a3f;font-weight:bold">click this link</a> (works for 1 hour)</p>'
                . '<p style="font-size:12px;color:#888">If you did not ask for this, ignore this email.</p>'));
        }
    }
    $_SESSION['reset_email'] = $email;   // same answer whether or not the email exists
    flash('ok', 'If that email is registered, we sent a 6-digit code to it (valid 15 minutes). Enter it below.');
    redirect('reset_code.php');
}
public_header('Forgot password');
?>
<h1 class="public-title">Forgot password</h1>
<p class="public-sub">Enter your email and we will send you a 6-digit code.</p>
<?php flash_render(); ?>
<form method="post">
    <?php echo csrf_field(); ?>
    <div class="mb-3"><label class="form-label">Email</label>
        <input class="form-control" type="email" name="email" required autofocus></div>
    <button class="btn btn-kld w-100" type="submit">Send code</button>
</form>
<div class="public-links"><a href="reset_code.php">I already have a code</a><a href="index.php">Back to sign in</a></div>
<?php public_footer();
