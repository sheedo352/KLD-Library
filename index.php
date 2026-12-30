<?php
require_once __DIR__ . '/includes/lib.php';
if (user()) { redirect('dashboard.php'); }

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(post('email'));
    $pass = isset($_POST['password']) ? (string)$_POST['password'] : '';
    $u = one('SELECT * FROM users WHERE email = ? AND is_deleted = 0', array($email));
    if ($u && !empty($u['locked_until']) && strtotime($u['locked_until']) > time()) {
        $error = 'Too many wrong passwords. Please try again in a few minutes.';
    } elseif ($u && verify_password($pass, $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['user_id'];
        $_SESSION['last'] = time();
        if (!password_is_modern($u['password'])) {   // old Java / plain-text password: upgrade it now
            q('UPDATE users SET password = ? WHERE user_id = ?', array(password_hash($pass, PASSWORD_DEFAULT), $u['user_id']));
        }
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE user_id = ?', array($u['user_id']));
        user(true);
        log_action('SIGN_IN', 'Signed in');
        redirect('dashboard.php');
    } else {
        if ($u) {
            $n = (isset($u['failed_logins']) ? (int)$u['failed_logins'] : 0) + 1;
            if ($n >= 5) {
                q('UPDATE users SET failed_logins = 0, locked_until = ? WHERE user_id = ?', array(date('Y-m-d H:i:s', time() + 600), $u['user_id']));
            } else {
                q('UPDATE users SET failed_logins = ? WHERE user_id = ?', array($n, $u['user_id']));
            }
        }
        $error = 'Incorrect email or password.';
    }
}

public_header('Sign in');
?>
<h1 class="public-title">KLD Library System</h1>
<p class="public-sub">Sign in to continue</p>
<?php flash_render(); ?>
<?php if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; } ?>
<form method="post" autocomplete="on">
    <?php echo csrf_field(); ?>
    <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input class="form-control" type="email" id="email" name="email" value="<?php echo e($email); ?>" required autofocus>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input class="form-control" type="password" id="password" name="password" required>
    </div>
    <button class="btn btn-kld w-100" type="submit">Sign in</button>
</form>
<div class="public-links">
    <a href="forgot.php">Forgot password?</a>
    <a href="register.php">Create an account</a>
    <a href="#" data-bs-toggle="modal" data-bs-target="#aboutModal">About Us</a>
    <a href="privacy.php">Data Privacy Policy</a>
</div>

<div class="modal fade" id="aboutModal" tabindex="-1" aria-labelledby="aboutTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="aboutTitle">About Us</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body about-us">
      <h6 class="about-heading">About the KLD Library System</h6>

      <h6>Who We Are</h6>
      <p>The KLD Library System is an online platform developed for the students, faculty, and staff of Kolehiyo ng Lungsod ng Dasmari&ntilde;as. It provides a convenient way to search for books, check availability, and monitor borrowed books while helping librarians manage library records and transactions efficiently.</p>

      <h6>Our Mission</h6>
      <p>To provide accessible and organized library services that support learning, encourage reading, and make library transactions more convenient through technology.</p>

      <h6>Our Vision</h6>
      <p>To create a modern and efficient digital library that makes learning resources more accessible to the KLD community.</p>

      <h6>Our Services</h6>
      <ul>
        <li><b>Book Catalog</b> &ndash; Browse and search books by title, author, and category.</li>
        <li><b>Book Availability</b> &ndash; Check whether books are available or borrowed.</li>
        <li><b>Borrowing Records</b> &ndash; View borrowed books and their return dates.</li>
        <li><b>Library Management</b> &ndash; Manage book records, members, borrowing transactions, and returns.</li>
      </ul>

      <h6>Contact Us</h6>
      <p class="mb-2">Kolehiyo ng Lungsod ng Dasmari&ntilde;as (KLD)<br>City of Dasmari&ntilde;as, Cavite, Philippines</p>
      <p class="mb-2"><b>Email Address:</b> library@kld.edu.ph<br>
         <b>Contact Number:</b> +63 9XX XXX XXXX<br>
         <b>Office Hours:</b> Monday &ndash; Friday, 8:00 AM &ndash; 5:00 PM</p>
      <p>For inquiries, concerns, or assistance regarding the KLD Library System, please contact the library personnel through the official communication channels.</p>

      <hr>
      <p class="text-center mb-0"><b>Knowledge &middot; Leadership &middot; Dedication</b><br>
         <span class="text-muted">KLD Library System<br>Kolehiyo ng Lungsod ng Dasmari&ntilde;as</span></p>
    </div>
  </div></div>
</div>
<?php public_footer();
