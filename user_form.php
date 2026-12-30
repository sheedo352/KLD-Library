<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$me = user();
$id = (int)get('id', (int)post('id'));
$x = $id ? one('SELECT * FROM users WHERE user_id = ? AND is_deleted = 0', array($id)) : null;
if ($id && !$x) { flash('err', 'User not found.'); redirect('users.php'); }
$f = $x ? $x : array('first_name' => '', 'last_name' => '', 'student_id' => '', 'email' => '', 'phone_no' => '', 'address' => '', 'role' => 'USER');
$error = '';

function temp_password() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $p = '';
    for ($i = 0; $i < 10; $i++) { $p .= $chars[random_int(0, strlen($chars) - 1)]; }
    return $p;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array('first_name', 'last_name', 'student_id', 'email', 'phone_no', 'address') as $k) { $f[$k] = post($k); }
    $f['email'] = strtolower($f['email']);
    $f['role'] = post('role') === 'ADMIN' ? 'ADMIN' : 'USER';
    $sid = $f['student_id'] === '' ? null : $f['student_id'];
    if ($f['first_name'] === '' || $f['last_name'] === '' || $f['email'] === '' || $f['phone_no'] === '') { $error = 'Please fill in name, email and phone.'; }
    elseif (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) { $error = 'That email address is not valid.'; }
    elseif (val('SELECT COUNT(*) FROM users WHERE email = ? AND user_id <> ?', array($f['email'], $id)) > 0) { $error = 'That email is already used by another account.'; }
    elseif ($sid !== null && val('SELECT COUNT(*) FROM users WHERE student_id = ? AND user_id <> ?', array($sid, $id)) > 0) { $error = 'That Student ID is already used by another account.'; }
    elseif ($x && $x['user_id'] == $me['user_id'] && $f['role'] !== 'ADMIN') { $error = 'You cannot remove your own admin role.'; }
    else {
        if ($x) {
            q('UPDATE users SET first_name=?, last_name=?, student_id=?, email=?, phone_no=?, address=?, role=? WHERE user_id=?',
                array($f['first_name'], $f['last_name'], $sid, $f['email'], $f['phone_no'], $f['address'], $f['role'], $id));
            log_action('EDIT_USER', $f['first_name'] . ' ' . $f['last_name'] . ' updated');
            if (post('resetpw') === '1') {
                $tmp = temp_password();
                q('UPDATE users SET password = ?, failed_logins = 0, locked_until = NULL WHERE user_id = ?', array(password_hash($tmp, PASSWORD_DEFAULT), $id));
                log_action('RESET_PASSWORD', 'Temporary password set for ' . $f['email']);
                $sent = send_mail($f['email'], 'KLD Library - Your temporary password', mail_box('<p>Your temporary password is <b>' . e($tmp) . '</b>. Please sign in and change it in My Profile.</p>'));
                flash('warn', 'Temporary password for ' . $f['email'] . ': ' . $tmp . ($sent ? ' (also emailed).' : ' (email could not be sent, so give it to the member yourself; it is shown only once).'));
            } else {
                flash('ok', 'User updated.');
            }
        } else {
            $tmp = temp_password();
            q('INSERT INTO users (first_name, last_name, student_id, email, password, role, phone_no, address) VALUES (?,?,?,?,?,?,?,?)',
                array($f['first_name'], $f['last_name'], $sid, $f['email'], password_hash($tmp, PASSWORD_DEFAULT), $f['role'], $f['phone_no'], $f['address']));
            log_action('ADD_USER', $f['first_name'] . ' ' . $f['last_name'] . ' added');
            $sent = send_mail($f['email'], 'KLD Library - Your account', mail_box('<p>An account was created for you. Your temporary password is <b>' . e($tmp) . '</b>. Please sign in and change it in My Profile.</p>'));
            flash('warn', 'User added. Temporary password: ' . $tmp . ($sent ? ' (also emailed).' : ' (email could not be sent, so give it to the member yourself; it is shown only once).'));
        }
        redirect('users.php');
    }
}
page_header($x ? 'Edit User' : 'Add User', 'users');
if ($error !== '') { echo '<div class="alert alert-danger">' . e($error) . '</div>'; }
?>
<div class="card-box" style="max-width:760px">
<form method="post">
    <?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$id; ?>">
    <div class="row g-3">
        <div class="col-md-6"><label class="form-label">First name *</label><input class="form-control" name="first_name" value="<?php echo e($f['first_name']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Last name *</label><input class="form-control" name="last_name" value="<?php echo e($f['last_name']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Student ID</label><input class="form-control" name="student_id" value="<?php echo e($f['student_id']); ?>"></div>
        <div class="col-md-6"><label class="form-label">Email *</label><input class="form-control" type="email" name="email" value="<?php echo e($f['email']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Phone *</label><input class="form-control" name="phone_no" value="<?php echo e($f['phone_no']); ?>" required></div>
        <div class="col-md-6"><label class="form-label">Role</label>
            <select class="form-select" name="role">
                <option value="USER"<?php echo $f['role'] === 'USER' ? ' selected' : ''; ?>>Member</option>
                <option value="ADMIN"<?php echo $f['role'] === 'ADMIN' ? ' selected' : ''; ?>>Admin</option>
            </select></div>
        <div class="col-12"><label class="form-label">Address</label><input class="form-control" name="address" value="<?php echo e($f['address']); ?>"></div>
        <?php if ($x) { ?>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="resetpw" value="1" id="resetpw">
            <label class="form-check-label" for="resetpw">Set a new temporary password for this user</label></div>
        <?php } else { ?>
        <div class="col-12"><small class="text-muted">A temporary password is created and emailed to the member. If email is not available, it is shown to you once.</small></div>
        <?php } ?>
    </div>
    <div class="mt-4 d-flex gap-2">
        <button class="btn btn-kld" type="submit"><?php echo $x ? 'Save changes' : 'Add user'; ?></button>
        <a class="btn btn-light border" href="users.php">Cancel</a>
    </div>
</form>
</div>
<?php page_footer();
