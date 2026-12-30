<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$result = null;
$to = user()['email'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $to = post('to');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $result = array(false, 'That email address is not valid.'); }
    else {
        $ok = send_mail($to, 'KLD Library - test email', mail_box('<p>If you can read this, email sending works.</p>'));
        $result = array($ok, $ok ? 'The email was accepted for delivery. Now check the inbox AND the spam/junk folder.' : mail_error());
    }
}
page_header('Email test', 'dashboard');
?>
<div class="card-box" style="max-width:720px">
    <h2 class="section-title mt-0">Current email settings</h2>
    <ul>
        <li>Method: <b><?php echo BREVO_API_KEY !== '' ? 'Brevo web API' : 'PHP mail() of this server'; ?></b></li>
        <li>Sender (MAIL_FROM): <b><?php echo e(MAIL_FROM); ?></b></li>
        <li>cURL available: <b><?php echo function_exists('curl_init') ? 'yes' : 'NO'; ?></b></li>
        <li>Email turned on: <b><?php echo MAIL_ENABLED ? 'yes' : 'NO'; ?></b></li>
    </ul>
    <?php if ($result) { ?>
        <div class="alert alert-<?php echo $result[0] ? 'success' : 'danger'; ?>"><?php echo e($result[1]); ?></div>
    <?php } ?>
    <form method="post" class="d-flex gap-2 flex-wrap">
        <?php echo csrf_field(); ?>
        <input class="form-control" style="max-width:340px" type="email" name="to" value="<?php echo e($to); ?>" required>
        <button class="btn btn-kld" type="submit">Send test email</button>
    </form>
</div>
<?php page_footer();
