<?php
require_once __DIR__ . '/includes/lib.php';
if (user()) { redirect('dashboard.php'); }

$f = array('first_name' => '', 'last_name' => '', 'student_id' => '', 'email' => '', 'phone_no' => '', 'address' => '');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $v) { $f[$k] = post($k); }
    $f['email'] = strtolower($f['email']);
    $pw = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $pw2 = isset($_POST['password2']) ? (string)$_POST['password2'] : '';

    if ($f['first_name'] === '' || $f['last_name'] === '' || $f['student_id'] === '' || $f['email'] === '' || $f['phone_no'] === '') {
        $error = 'Please fill in all required fields.';
    } elseif (!preg_match('/^[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+\.)*kld\.edu\.ph$/i', $f['email'])) {
        $error = 'Registration is only open to official @kld.edu.ph email addresses.';
    } elseif (!preg_match('/^[A-Za-z0-9\-]{3,30}$/', $f['student_id'])) {
        $error = 'Student ID may only contain letters, numbers and dashes (3 to 30 characters).';
    } elseif (strlen($pw) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pw !== $pw2) {
        $error = 'The two passwords do not match.';
    } elseif (empty($_POST['agree'])) {
        $error = 'Please accept the Terms and the Data Privacy Policy.';
    } elseif (val('SELECT COUNT(*) FROM users WHERE email = ?', array($f['email'])) > 0) {
        $error = 'That email is already registered.';
    } elseif (val('SELECT COUNT(*) FROM users WHERE student_id = ?', array($f['student_id'])) > 0) {
        $error = 'That Student ID is already registered.';
    } else {
        q("INSERT INTO users (first_name, last_name, student_id, email, password, role, phone_no, address) VALUES (?,?,?,?,?, 'USER', ?, ?)",
            array($f['first_name'], $f['last_name'], $f['student_id'], $f['email'], password_hash($pw, PASSWORD_DEFAULT), $f['phone_no'], $f['address']));
        ensure_verify_columns();
        $nu = one('SELECT * FROM users WHERE email = ?', array($f['email']));
        $vr = $nu ? send_verification($nu) : array(false, '');
        flash('ok', $vr[0] ? 'Registration successful! We sent a verification code to your email (enter it in My Profile). You can sign in now.'
                           : 'Registration successful! You can sign in now. (The verification email could not be sent; you can ask for it again in My Profile.)');
        redirect('index.php');
    }
}

public_header('Register');
?>
<h1 class="public-title">Create your account</h1>
<p class="public-sub">Open to KLD students and staff only (@kld.edu.ph)</p>
<?php if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; } ?>
<form method="post">
    <?php echo csrf_field(); ?>
    <div class="row g-3">
        <div class="col-sm-6"><label class="form-label">First name *</label>
            <input class="form-control" name="first_name" value="<?php echo e($f['first_name']); ?>" required></div>
        <div class="col-sm-6"><label class="form-label">Last name *</label>
            <input class="form-control" name="last_name" value="<?php echo e($f['last_name']); ?>" required></div>
        <div class="col-sm-6"><label class="form-label">Student ID *</label>
            <input class="form-control" name="student_id" value="<?php echo e($f['student_id']); ?>" required></div>
        <div class="col-sm-6"><label class="form-label">Phone *</label>
            <input class="form-control" name="phone_no" value="<?php echo e($f['phone_no']); ?>" required></div>
        <div class="col-12"><label class="form-label">KLD email *</label>
            <input class="form-control" type="email" name="email" placeholder="name@kld.edu.ph" value="<?php echo e($f['email']); ?>" required></div>
        <div class="col-12"><label class="form-label">Address</label>
            <input class="form-control" name="address" value="<?php echo e($f['address']); ?>"></div>
        <div class="col-sm-6"><label class="form-label">Password * (8+ characters)</label>
            <input class="form-control" type="password" name="password" required></div>
        <div class="col-sm-6"><label class="form-label">Confirm password *</label>
            <input class="form-control" type="password" name="password2" required></div>
        <div class="col-12 form-check ms-2">
            <input class="form-check-input" type="checkbox" id="agree" name="agree" value="1">
            <label class="form-check-label" for="agree">I agree to the <a href="terms.php" target="_blank">Terms and Conditions</a>
                and the <a href="privacy.php" target="_blank">Data Privacy Policy</a>.</label>
        </div>
    </div>
    <button class="btn btn-kld w-100 mt-3" type="submit">Register</button>
</form>
<div class="public-links"><a href="index.php">Back to sign in</a></div>
<?php public_footer();
