<?php
require_once __DIR__ . '/config.php';

if (!defined('BREVO_API_KEY')) { define('BREVO_API_KEY', ''); }
if (!defined('MAIL_SSL_VERIFY')) { define('MAIL_SSL_VERIFY', true); }
date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', DEBUG ? '1' : '0');

/* ---------- loan rules (change numbers here) ---------- */
define('LOAN_MAX_ACTIVE', 3);
define('LOAN_DEFAULT_DAYS', 7);
define('LOAN_MAX_DAYS', 14);
define('LOAN_MAX_RENEWALS', 2);
define('LOAN_RENEW_DAYS', 7);
define('LOAN_DUE_SOON_DAYS', 3);

/* ---------- session ---------- */
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $secure));
    session_start();
}
if (!empty($_SESSION['uid'])) {
    if (isset($_SESSION['last']) && (time() - $_SESSION['last']) > 1800) {   // 30 minutes
        session_unset();
        session_destroy();
        session_start();
        $_SESSION['flash'] = array(array('err', 'Your session expired. Please sign in again.'));
    } else {
        $_SESSION['last'] = time();
    }
}

set_exception_handler(function ($ex) {
    error_log('LMS error: ' . $ex->getMessage());
    if (!DEBUG) { http_response_code(500); }   // with DEBUG on, keep status 200 so free hosts do not hide the message
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:Arial;padding:40px">'
        . '<h2>Something went wrong</h2><p>Please go back and try again.</p>';
    if (DEBUG) {
        echo '<pre>' . htmlspecialchars($ex->getMessage()) . '</pre>';
    }
    echo '</body>';
});

/* ---------- small helpers ---------- */
function cut_text($s, $n) { $s = (string)$s; return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); }

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function redirect($to) { header('Location: ' . $to); exit; }

function flash($type, $msg) {
    if (!isset($_SESSION['flash'])) { $_SESSION['flash'] = array(); }
    $_SESSION['flash'][] = array($type, $msg);
}

function flash_render() {
    if (empty($_SESSION['flash'])) { return; }
    foreach ($_SESSION['flash'] as $f) {
        $cls = $f[0] === 'ok' ? 'success' : ($f[0] === 'warn' ? 'warning' : 'danger');
        echo '<div class="alert alert-' . $cls . ' alert-dismissible fade show" role="alert">' . e($f[1])
            . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = isset($_POST['csrf']) ? $_POST['csrf'] : '';
        if (!hash_equals(csrf_token(), (string)$t)) {
            http_response_code(400);
            die('Security check failed. Go back, refresh the page and try again.');
        }
    }
}
function post($k, $d = '') { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : $d; }
function get($k, $d = '') { return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $d; }

/* ---------- database ---------- */
function db() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ));
        } catch (PDOException $ex) {
            error_log('LMS db: ' . $ex->getMessage());
            if (!DEBUG) { http_response_code(500); }
            die('Could not connect to the database. Check includes/config.php (DB_HOST, DB_NAME, DB_USER, DB_PASS).'
                . (DEBUG ? '<br>' . e($ex->getMessage()) : ''));
        }
    }
    return $pdo;
}
function q($sql, $params = array()) { $st = db()->prepare($sql); $st->execute($params); return $st; }
function one($sql, $params = array()) { $r = q($sql, $params)->fetch(); return $r === false ? null : $r; }
function all($sql, $params = array()) { return q($sql, $params)->fetchAll(); }
function val($sql, $params = array()) { return q($sql, $params)->fetchColumn(); }

/* ---------- passwords (also understands the old Java version's passwords) ---------- */
function password_is_modern($stored) {
    $i = password_get_info((string)$stored);
    return !empty($i['algo']);
}
function verify_password($password, $stored) {
    $stored = (string)$stored;
    $password = (string)$password;
    if ($stored === '') { return false; }
    if (strpos($stored, 'pbkdf2$') === 0) {                 // old Java format: pbkdf2$iterations$salt$hash
        $p = explode('$', $stored);
        if (count($p) !== 4) { return false; }
        $iter = (int)$p[1];
        $salt = base64_decode($p[2], true);
        $exp = base64_decode($p[3], true);
        if ($iter < 1 || $salt === false || $exp === false || $exp === '') { return false; }
        return hash_equals($exp, hash_pbkdf2('sha256', $password, $salt, $iter, strlen($exp), true));
    }
    if (password_is_modern($stored)) { return password_verify($password, $stored); }
    return hash_equals($stored, $password);                  // very old plain-text accounts
}

/* ---------- login / roles ---------- */
function user($refresh = false) {
    static $u = false;
    if ($refresh) { $u = false; }
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = one('SELECT * FROM users WHERE user_id = ? AND is_deleted = 0', array($_SESSION['uid']));
            if (!$u) { unset($_SESSION['uid']); }
        }
    }
    return $u;
}
function is_admin() { $u = user(); return $u && $u['role'] === 'ADMIN'; }
function require_login() {
    if (!user()) { flash('err', 'Please sign in first.'); redirect('index.php'); }
    if (empty($_SESSION['schema3'])) { ensure_verify_columns(); ensure_schema(); $_SESSION['schema3'] = 1; }
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
}
function require_admin() {
    require_login();
    if (!is_admin()) { http_response_code(403); flash('err', 'That page is for the librarian (admin) only.'); redirect('home.php'); }
}
function log_action($action, $details = '') {
    try {
        $u = user();
        q('INSERT INTO activity_log (actor_id, actor_name, action, details, created_at) VALUES (?,?,?,?,?)',
            array($u ? $u['user_id'] : null, $u ? ($u['first_name'] . ' ' . $u['last_name']) : 'Guest', $action, cut_text($details, 480), date('Y-m-d H:i:s')));
    } catch (Exception $ex) { error_log('LMS log: ' . $ex->getMessage()); }
}

/* ---------- mail ---------- */
function base_url() {
    if (BASE_URL !== '') { return rtrim(BASE_URL, '/'); }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . $dir;
}
function mail_error($set = null) {
    static $err = '';
    if ($set !== null) { $err = $set; }
    return $err;
}
function send_mail_real($to, $subject, $html) {
    mail_error('');
    if (!MAIL_ENABLED) { mail_error('Email is turned off (MAIL_ENABLED is false in config.php).'); return false; }
    if (BREVO_API_KEY !== '') {
        if (!function_exists('curl_init')) { mail_error('The PHP cURL extension is not enabled on this server.'); return false; }
        $payload = json_encode(array(
            'sender' => array('name' => 'KLD Library', 'email' => MAIL_FROM),
            'to' => array(array('email' => $to)),
            'subject' => $subject,
            'htmlContent' => $html,
        ));
        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => MAIL_SSL_VERIFY ? true : false,
            CURLOPT_HTTPHEADER => array('accept: application/json', 'content-type: application/json', 'api-key: ' . BREVO_API_KEY),
        ));
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($resp === false) { mail_error('Could not reach Brevo: ' . $cerr); return false; }
        if ($code < 200 || $code >= 300) {
            mail_error('Brevo answered HTTP ' . $code . ': ' . substr((string)$resp, 0, 300));
            error_log('LMS brevo mail failed: HTTP ' . $code . ' ' . $resp);
            return false;
        }
        return true;
    }
    $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=UTF-8\r\nFrom: KLD Library <" . MAIL_FROM . ">\r\n";
    $ok = (bool)@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    if (!$ok) { mail_error('PHP mail() failed. On XAMPP/your PC it is not set up, and many free hosts block it. Use Brevo (BREVO_API_KEY in config.php).'); }
    return $ok;
}
function send_mail($to, $subject, $html) {
    $ok = send_mail_real($to, $subject, $html);
    if (!$ok && defined('MAIL_LOG_FALLBACK') && MAIL_LOG_FALLBACK) {
        // testing on your own PC: keep the message (with its link) in includes/mail-log.txt
        $text = preg_replace('/<a[^>]*href="([^"]+)"[^>]*>/i', ' $1 ', $html);
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text))));
        @file_put_contents(__DIR__ . '/mail-log.txt', date('c') . "\nTO: " . $to . "\nSUBJECT: " . $subject . "\n" . $text . "\n\n", FILE_APPEND);
    }
    return $ok;
}
function mail_box($inner) {
    return '<div style="font-family:Arial,sans-serif;padding:24px;max-width:480px;border:1px solid #eee;border-radius:12px">'
        . '<h2 style="color:#1f8a3f;margin:0 0 8px">KLD Library System</h2>' . $inner . '</div>';
}

/* ---------- email verification ---------- */
function ensure_verify_columns() {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $cols = array('email_verified' => 'TINYINT(1) NOT NULL DEFAULT 0', 'verify_token' => 'VARCHAR(100) NULL',
                  'verify_expiry' => 'DATETIME NULL', 'verify_sent_at' => 'DATETIME NULL',
                  'reset_code_hash' => 'VARCHAR(100) NULL', 'reset_code_expiry' => 'DATETIME NULL', 'reset_code_tries' => 'INT NOT NULL DEFAULT 0',
                  'verify_code_hash' => 'VARCHAR(100) NULL', 'verify_code_expiry' => 'DATETIME NULL', 'verify_code_tries' => 'INT NOT NULL DEFAULT 0');
    foreach ($cols as $c => $def) {
        $n = (int)val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', array('users', $c));
        if ($n === 0) {
            try { db()->exec('ALTER TABLE users ADD COLUMN `' . $c . '` ' . $def); }
            catch (Exception $ex) { error_log('LMS verify column: ' . $ex->getMessage()); }
        }
    }
}
/* ---------- 6-digit codes (used instead of relying on links) ---------- */
function code_hash($code, $email) { return hash('sha256', strtolower($email) . '|' . $code); }
function issue_code($userId, $email, $kind) {
    $kind = ($kind === 'verify') ? 'verify' : 'reset';
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q('UPDATE users SET ' . $kind . '_code_hash = ?, ' . $kind . '_code_expiry = ?, ' . $kind . '_code_tries = 0 WHERE user_id = ?',
        array(code_hash($code, $email), date('Y-m-d H:i:s', time() + 900), $userId));
    return $code;
}
function check_code($u, $kind, $code) {
    $kind = ($kind === 'verify') ? 'verify' : 'reset';
    $h = isset($u[$kind . '_code_hash']) ? (string)$u[$kind . '_code_hash'] : '';
    $exp = isset($u[$kind . '_code_expiry']) ? (string)$u[$kind . '_code_expiry'] : '';
    $tries = isset($u[$kind . '_code_tries']) ? (int)$u[$kind . '_code_tries'] : 0;
    if ($h === '' || $exp === '' || strtotime($exp) < time() || $tries >= 5) { return false; }
    if (hash_equals($h, code_hash(preg_replace('/\D/', '', (string)$code), $u['email']))) { return true; }
    q('UPDATE users SET ' . $kind . '_code_tries = ' . $kind . '_code_tries + 1 WHERE user_id = ?', array($u['user_id']));
    return false;
}
function clear_code($userId, $kind) {
    $kind = ($kind === 'verify') ? 'verify' : 'reset';
    q('UPDATE users SET ' . $kind . '_code_hash = NULL, ' . $kind . '_code_expiry = NULL, ' . $kind . '_code_tries = 0 WHERE user_id = ?', array($userId));
}
function code_box($code) {
    return '<p style="font-size:30px;letter-spacing:8px;font-weight:bold;text-align:center;background:#f1f9f3;border:1px solid #cfe6d5;'
        . 'padding:14px;border-radius:10px;color:#0b4a24">' . e($code) . '</p><p style="text-align:center;color:#888;font-size:12px">The code works for 15 minutes.</p>';
}

function send_verification($u) {
    ensure_verify_columns();
    $f = one('SELECT * FROM users WHERE user_id = ? AND is_deleted = 0', array($u['user_id']));
    if (!$f) { return array(false, 'Account not found.'); }
    if (!empty($f['email_verified'])) { return array(true, 'Your email is already verified.'); }
    if (!empty($f['verify_sent_at']) && (time() - strtotime($f['verify_sent_at'])) < 60) {
        return array(false, 'Please wait a minute before asking for another email.');
    }
    $token = bin2hex(random_bytes(32));
    q('UPDATE users SET verify_token = ?, verify_expiry = ?, verify_sent_at = ? WHERE user_id = ?',
        array(hash('sha256', $token), date('Y-m-d H:i:s', time() + 86400), date('Y-m-d H:i:s'), $f['user_id']));
    $code = issue_code($f['user_id'], $f['email'], 'verify');
    $link = base_url() . '/verify.php?token=' . $token;
    $ok = send_mail($f['email'], 'KLD Library - Verify your email', mail_box(
        '<p>Hello ' . e($f['first_name']) . ',</p><p>Please confirm this is your email address. Type this code in <b>My Profile</b> on the library site:</p>'
        . code_box($code)
        . '<p style="text-align:center;margin:20px 0">or <a href="' . e($link) . '" style="color:#1f8a3f;font-weight:bold">click this link</a> (works for 24 hours)</p>'));
    return $ok ? array(true, 'We sent a 6-digit code to ' . $f['email'] . '. Type it in the box below (valid 15 minutes).')
               : array(false, 'The verification email could not be sent. ' . mail_error());
}

/* ---------- due dates ---------- */
function days_until($date) {
    $today = new DateTime(date('Y-m-d'));
    $due = new DateTime($date);
    $diff = $today->diff($due);
    $d = (int)$diff->format('%a');
    return $diff->invert ? -$d : $d;
}
function due_badge($due) {
    if (!$due) { return '<span class="due-badge due-none">No due date</span>'; }
    $d = days_until($due);
    if ($d < 0) { return '<span class="due-badge due-overdue">Overdue ' . (-$d) . ((-$d) == 1 ? ' day' : ' days') . '</span>'; }
    if ($d == 0) { return '<span class="due-badge due-soon">Due today</span>'; }
    if ($d <= LOAN_DUE_SOON_DAYS) { return '<span class="due-badge due-soon">Due in ' . $d . ($d == 1 ? ' day' : ' days') . '</span>'; }
    return '<span class="due-badge due-ok">On time</span>';
}
function fmt_date($d) { return $d ? date('M j, Y', strtotime($d)) : '-'; }

/* ---------- fines and reservations (change the numbers here) ---------- */
define('FINE_PER_DAY', 5);        // pesos per day, per late book
define('FINE_MAX', 300);          // the most one book can be fined
define('RES_MAX_ACTIVE', 3);      // reservations one member can have at once
define('RES_HOLD_DAYS', 3);       // days a returned copy is kept for the member who reserved it

function money($n) { return "\xE2\x82\xB1" . number_format((float)$n, 2); }
function days_late($due, $end = null) {
    if (!$due) { return 0; }
    $e = new DateTime($end ? $end : date('Y-m-d'));
    $d = new DateTime($due);
    $diff = $d->diff($e);
    return $diff->invert ? 0 : (int)$diff->format('%a');
}
function fine_for_days($days) { return $days <= 0 ? 0 : min(FINE_MAX, $days * FINE_PER_DAY); }
function unpaid_fines($userId) {
    return (float)val("SELECT COALESCE(SUM(fine_amount), 0) FROM book_issued WHERE user_id = ? AND status = 'RETURNED' AND fine_amount > 0 AND fine_paid = 0", array($userId));
}

function ensure_schema() {
    try {
        $cols = array('fine_amount' => 'DECIMAL(8,2) NOT NULL DEFAULT 0', 'fine_paid' => 'TINYINT(1) NOT NULL DEFAULT 0', 'fine_paid_date' => 'DATE NULL');
        foreach ($cols as $c => $def) {
            $n = (int)val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', array('book_issued', $c));
            if ($n === 0) { db()->exec('ALTER TABLE book_issued ADD COLUMN `' . $c . '` ' . $def); }
        }
        $t = (int)val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reservations'");
        if ($t === 0) {
            db()->exec("CREATE TABLE reservations (
                res_id INT AUTO_INCREMENT PRIMARY KEY,
                book_id INT NOT NULL,
                user_id INT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'WAITING',
                reserved_at DATETIME NOT NULL,
                notified_at DATETIME NULL,
                expires_at DATE NULL,
                INDEX idx_res_book (book_id, status),
                INDEX idx_res_user (user_id, status),
                CONSTRAINT fk_res_book FOREIGN KEY (book_id) REFERENCES books(book_id),
                CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES users(user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    } catch (Exception $ex) { error_log('LMS schema: ' . $ex->getMessage()); }
}

/* ---------- reservations ---------- */
function held_count($bookId) {
    return (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'READY' AND expires_at >= ?", array($bookId, date('Y-m-d')));
}
function effective_available($book) {
    return max(0, (int)$book['available_copies'] - held_count($book['book_id']));
}
/* expire old holds, then give free copies to the members waiting longest */
function process_reservations($bookId = null) {
    q("UPDATE reservations SET status = 'EXPIRED' WHERE status = 'READY' AND expires_at < ?", array(date('Y-m-d')));
    if ($bookId === null) {
        $ids = all("SELECT DISTINCT book_id FROM reservations WHERE status = 'WAITING'");
        foreach ($ids as $r) { process_reservations((int)$r['book_id']); }
        return;
    }
    $b = one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 0', array($bookId));
    if (!$b) { return; }
    $free = (int)$b['available_copies'] - held_count($bookId);
    while ($free > 0) {
        $r = one("SELECT r.res_id, u.email, u.first_name FROM reservations r JOIN users u ON u.user_id = r.user_id
                  WHERE r.book_id = ? AND r.status = 'WAITING' AND u.is_deleted = 0 ORDER BY r.res_id ASC LIMIT 1", array($bookId));
        if (!$r) { break; }
        $until = date('Y-m-d', strtotime('+' . RES_HOLD_DAYS . ' days'));
        q("UPDATE reservations SET status = 'READY', notified_at = ?, expires_at = ? WHERE res_id = ?", array(date('Y-m-d H:i:s'), $until, $r['res_id']));
        send_mail($r['email'], 'KLD Library - Your reserved book is ready', mail_box(
            '<p>Hello ' . e($r['first_name']) . ',</p><p>Good news! <b>' . e($b['title']) . '</b> is now available for you.</p>'
            . '<p>Please pick it up at the library desk on or before <b>' . e(fmt_date($until)) . '</b>, or the reservation will be given to the next member.</p>'));
        $free--;
    }
}
function reserve_book($bookId) {
    $u = user();
    if (!$u || $u['role'] !== 'USER') { return array(false, 'Only members can reserve books.'); }
    $b = one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 0', array($bookId));
    if (!$b) { return array(false, 'Book not found.'); }
    process_reservations((int)$bookId);
    if (effective_available($b) > 0) { return array(false, 'This book has copies available now. Please borrow it at the library desk instead of reserving it.'); }
    if ((int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND user_id = ? AND status IN ('WAITING','READY')", array($bookId, $u['user_id'])) > 0) {
        return array(false, 'You already have a reservation for this book.');
    }
    if ((int)val("SELECT COUNT(*) FROM book_issued WHERE book_id = ? AND user_id = ? AND status = 'ISSUED'", array($bookId, $u['user_id'])) > 0) {
        return array(false, 'You are already borrowing this book.');
    }
    if ((int)val("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND status IN ('WAITING','READY')", array($u['user_id'])) >= RES_MAX_ACTIVE) {
        return array(false, 'You can only have ' . RES_MAX_ACTIVE . ' reservations at a time.');
    }
    q("INSERT INTO reservations (book_id, user_id, status, reserved_at) VALUES (?, ?, 'WAITING', ?)", array($bookId, $u['user_id'], date('Y-m-d H:i:s')));
    $pos = (int)val("SELECT COUNT(*) FROM reservations WHERE book_id = ? AND status = 'WAITING'", array($bookId));
    log_action('RESERVE_BOOK', '"' . $b['title'] . '" reserved (queue position ' . $pos . ')');
    return array(true, 'Reserved! You are number ' . $pos . ' in the queue for "' . $b['title'] . '". We will email you when it is ready.');
}
function cancel_reservation($resId) {
    $u = user();
    $r = one("SELECT r.*, b.title FROM reservations r JOIN books b ON b.book_id = r.book_id WHERE r.res_id = ? AND r.status IN ('WAITING','READY')", array($resId));
    if (!$r || ($r['user_id'] != $u['user_id'] && !is_admin())) { return array(false, 'Reservation not found.'); }
    q("UPDATE reservations SET status = 'CANCELLED' WHERE res_id = ?", array($resId));
    log_action('CANCEL_RESERVATION', 'Reservation for "' . $r['title'] . '" cancelled');
    process_reservations((int)$r['book_id']);
    return array(true, 'Reservation for "' . $r['title'] . '" was cancelled.');
}

/* ---------- borrowing rules ---------- */
class LoanError extends Exception {}

function assign_book($bookId, $userId, $days, $cond, $notes) {
    $days = (int)$days;
    if ($days < 1) { $days = LOAN_DEFAULT_DAYS; }
    if ($days > LOAN_MAX_DAYS) { return array(false, 'The loan period can be at most ' . LOAN_MAX_DAYS . ' days.'); }
    process_reservations((int)$bookId);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $book = one('SELECT * FROM books WHERE book_id = ? AND is_deleted = 0 FOR UPDATE', array($bookId));
        $usr = one("SELECT * FROM users WHERE user_id = ? AND is_deleted = 0 AND role = 'USER'", array($userId));
        if (!$book || !$usr) { throw new LoanError('Please choose a book and a member.'); }
        $held = held_count($bookId);
        $myHold = one("SELECT res_id FROM reservations WHERE book_id = ? AND user_id = ? AND status = 'READY' AND expires_at >= ?", array($bookId, $userId, date('Y-m-d')));
        $free = (int)$book['available_copies'] - $held + ($myHold ? 1 : 0);
        if ($free < 1) {
            throw new LoanError($held > 0 && (int)$book['available_copies'] > 0
                ? 'The remaining copy of "' . $book['title'] . '" is being held for a member who reserved it.'
                : 'No copies of "' . $book['title'] . '" are available right now.');
        }
        $fines = unpaid_fines($userId);
        if ($fines > 0) { throw new LoanError('This member has unpaid fines of ' . money($fines) . '. They must be settled at the library desk first.'); }
        $n = (int)val("SELECT COUNT(*) FROM book_issued WHERE user_id = ? AND status = 'ISSUED'", array($userId));
        if ($n >= LOAN_MAX_ACTIVE) { throw new LoanError('Borrow limit reached (' . $n . ' of ' . LOAN_MAX_ACTIVE . ' books).'); }
        $over = (int)val("SELECT COUNT(*) FROM book_issued WHERE user_id = ? AND status = 'ISSUED' AND due_date < ?", array($userId, date('Y-m-d')));
        if ($over > 0) { throw new LoanError('This member has an overdue book. It must be returned before borrowing again.'); }
        $same = (int)val("SELECT COUNT(*) FROM book_issued bi JOIN books b ON b.book_id = bi.book_id WHERE bi.user_id = ? AND bi.status = 'ISSUED' AND LOWER(b.title) = LOWER(?)", array($userId, $book['title']));
        if ($same > 0) { throw new LoanError('This member already has a copy of "' . $book['title'] . '".'); }
        $due = date('Y-m-d', strtotime('+' . $days . ' days'));
        q("INSERT INTO book_issued (book_id, user_id, issue_date, due_date, status, renewal_count, book_condition, assignment_notes) VALUES (?,?,?,?, 'ISSUED', 0, ?, ?)",
            array($bookId, $userId, date('Y-m-d'), $due, $cond, cut_text($notes, 1000)));
        q('UPDATE books SET available_copies = available_copies - 1 WHERE book_id = ?', array($bookId));
        q("UPDATE reservations SET status = 'FULFILLED' WHERE book_id = ? AND user_id = ? AND status IN ('WAITING','READY')", array($bookId, $userId));
        $pdo->commit();
        log_action('ASSIGN_BOOK', '"' . $book['title'] . '" to ' . $usr['first_name'] . ' ' . $usr['last_name'] . ', due ' . $due);
        send_mail($usr['email'], 'KLD Library - Book borrowed', mail_box(
            '<p>Hello ' . e($usr['first_name']) . ',</p><p>You borrowed <b>' . e($book['title']) . '</b>.<br>Due date: <b>' . e(fmt_date($due)) . '</b></p>'
            . '<p style="font-size:12px;color:#888">Late books are fined ' . e(money(FINE_PER_DAY)) . ' per day.</p>'));
        return array(true, '"' . $book['title'] . '" was assigned to ' . $usr['first_name'] . ' ' . $usr['last_name'] . '. Due ' . fmt_date($due) . '.');
    } catch (LoanError $ex) {
        $pdo->rollBack();
        return array(false, $ex->getMessage());
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function return_book($issueId, $cond, $notes, $paidNow = false) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $loan = one('SELECT bi.*, b.title FROM book_issued bi JOIN books b ON b.book_id = bi.book_id WHERE bi.issue_id = ? FOR UPDATE', array($issueId));
        if (!$loan || $loan['status'] !== 'ISSUED') { throw new LoanError('That loan was not found or is already returned.'); }
        $late = days_late($loan['due_date']);
        $fine = fine_for_days($late);
        $paid = ($fine <= 0 || $paidNow) ? 1 : 0;
        q("UPDATE book_issued SET status = 'RETURNED', return_date = ?, book_condition = ?, return_notes = ?, fine_amount = ?, fine_paid = ?, fine_paid_date = ? WHERE issue_id = ?",
            array(date('Y-m-d'), $cond, cut_text($notes, 1000), $fine, $paid, ($fine > 0 && $paidNow) ? date('Y-m-d') : null, $issueId));
        q('UPDATE books SET available_copies = LEAST(total_copies, available_copies + 1) WHERE book_id = ?', array($loan['book_id']));
        $pdo->commit();
        log_action('RETURN_BOOK', '"' . $loan['title'] . '" returned (' . $cond . ')' . ($fine > 0 ? ', fine ' . money($fine) . ($paidNow ? ' paid' : ' unpaid') : ''));
        process_reservations((int)$loan['book_id']);
        $msg = '"' . $loan['title'] . '" was returned.';
        if ($fine > 0) { $msg .= ' It was ' . $late . ' day' . ($late == 1 ? '' : 's') . ' late: fine ' . money($fine) . ($paidNow ? ' (paid).' : ' (unpaid).'); }
        return array(true, $msg);
    } catch (LoanError $ex) {
        $pdo->rollBack();
        return array(false, $ex->getMessage());
    } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function renew_loan($issueId) {
    $u = user();
    $loan = one('SELECT bi.*, b.title FROM book_issued bi JOIN books b ON b.book_id = bi.book_id WHERE bi.issue_id = ?', array($issueId));
    if (!$loan || ($loan['user_id'] != $u['user_id'] && !is_admin())) { return array(false, 'Loan not found.'); }
    if ($loan['status'] !== 'ISSUED') { return array(false, 'That book is already returned.'); }
    if ($loan['due_date'] < date('Y-m-d')) { return array(false, 'Overdue books cannot be renewed. Please return the book.'); }
    if ((int)$loan['renewal_count'] >= LOAN_MAX_RENEWALS) { return array(false, 'Renewal limit reached (' . LOAN_MAX_RENEWALS . ' of ' . LOAN_MAX_RENEWALS . ').'); }
    $new = date('Y-m-d', strtotime($loan['due_date'] . ' +' . LOAN_RENEW_DAYS . ' days'));
    q('UPDATE book_issued SET due_date = ?, renewal_count = renewal_count + 1 WHERE issue_id = ?', array($new, $issueId));
    log_action('RENEW_BOOK', '"' . $loan['title'] . '" renewed to ' . $new);
    return array(true, '"' . $loan['title'] . '" renewed. New due date: ' . fmt_date($new) . '.');
}

function send_reminders() {
    $limit = date('Y-m-d', strtotime('+' . LOAN_DUE_SOON_DAYS . ' days'));
    $rows = all("SELECT bi.issue_id, bi.due_date, b.title, u.email, u.first_name FROM book_issued bi
                 JOIN books b ON b.book_id = bi.book_id JOIN users u ON u.user_id = bi.user_id
                 WHERE bi.status = 'ISSUED' AND bi.due_date <= ? AND (bi.last_reminded IS NULL OR bi.last_reminded < ?)",
                 array($limit, date('Y-m-d')));
    $sent = 0; $failed = 0;
    foreach ($rows as $r) {
        $late = days_until($r['due_date']) < 0;
        $ok = send_mail($r['email'], $late ? 'KLD Library - Book overdue' : 'KLD Library - Book due soon', mail_box(
            '<p>Hello ' . e($r['first_name']) . ',</p><p><b>' . e($r['title']) . '</b> is ' . ($late ? 'overdue' : 'due soon')
            . '. Due date: <b>' . e(fmt_date($r['due_date'])) . '</b>.</p><p>Please return or renew it.</p>'));
        if ($ok) { q('UPDATE book_issued SET last_reminded = ? WHERE issue_id = ?', array(date('Y-m-d'), $r['issue_id'])); $sent++; } else { $failed++; }
    }
    return array($sent, $failed, count($rows));
}

/* ---------- csv ---------- */
function csv_safe($v) {
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) { return "'" . $v; }
    return $v;
}

/* ---------- layout ---------- */
function html_head($title) {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' - KLD Library</title>'
        . '<script>(function(){try{var p=localStorage.getItem("kldTheme")||"light";var d=p==="dark"||(p==="auto"&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-bs-theme",d?"dark":"light");}catch(e){}})();</script>'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">'
        . '<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">'
        . '<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<link href="assets/css/style.css?v=2" rel="stylesheet"></head>';
}
function logo_img($cls = 'brand-logo') {
    return '<img class="' . $cls . '" src="assets/images/kld-logo.png" alt="KLD" onerror="this.style.display=\'none\'">';
}

function page_header($title, $active = '') {
    require_login();
    $u = user();
    $admin = is_admin();
    if ($admin) {
        $menu = array(
            array('home.php', 'house', 'Home', 'home'),
            array('dashboard.php', 'speedometer2', 'Dashboard', 'dashboard'),
            array('assign.php', 'arrow-right-circle', 'Assign Book', 'assign'),
            array('return.php', 'arrow-left-circle', 'Return Book', 'return'),
            array('books.php', 'book', 'Books', 'books'),
            array('users.php', 'people', 'Users', 'users'),
            array('reservations.php', 'bookmark-star', 'Reservations', 'reservations'),
            array('fines.php', 'cash-coin', 'Fines', 'fines'),
            array('activity.php', 'clock-history', 'Activity Log', 'activity'),
        );
    } else {
        $menu = array(
            array('home.php', 'house', 'Home', 'home'),
            array('dashboard.php', 'speedometer2', 'Dashboard', 'dashboard'),
            array('my_books.php', 'journal-bookmark', 'My Issued Books', 'mybooks'),
            array('reservations.php', 'bookmark-star', 'My Reservations', 'reservations'),
        );
    }
    html_head($title);
    echo '<body class="app"><header class="topbar">'
        . '<button class="menu-btn" type="button" id="menuBtn" aria-label="Menu"><i class="bi bi-list"></i></button>'
        . '<a class="brand" href="home.php">' . logo_img() . '<span>KLD Library</span></a>'
        . '<div class="topbar-right"><span class="who d-none d-sm-inline"><i class="bi bi-person-circle"></i> '
        . e($u['first_name']) . ($admin ? ' (Admin)' : '') . '</span>'
        . '<div class="dropdown"><button class="dots-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Settings menu"><i class="bi bi-three-dots-vertical"></i></button>'
        . '<ul class="dropdown-menu dropdown-menu-end shadow">'
        . '<li><h6 class="dropdown-header">' . e($u['first_name'] . ' ' . $u['last_name']) . '<br><small class="fw-normal text-muted">' . e($u['email']) . '</small></h6></li>'
        . '<li><a class="dropdown-item" href="settings.php"><i class="bi bi-gear"></i>Settings</a></li>'
        . '<li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle"></i>My Profile</a></li>'
        . '<li><button class="dropdown-item" type="button" id="themeToggle"><i class="bi bi-moon-stars" id="themeIcon"></i><span id="themeLabel">Dark mode</span></button></li>'
        . '<li><hr class="dropdown-divider"></li>'
        . '<li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i>Sign out</a></li>'
        . '</ul></div></div></header>';
    echo '<div class="shell"><nav class="sidebar" id="sidebar">';
    foreach ($menu as $m) {
        echo '<a class="nav-item' . ($active === $m[3] ? ' active' : '') . '" href="' . $m[0] . '"><i class="bi bi-' . $m[1] . '"></i> ' . e($m[2]) . '</a>';
    }
    echo '</nav><main class="content"><div class="page-title"><h1>' . e($title) . '</h1></div>';
    flash_render();
}
function page_footer() {
    echo '</main></div>'
        . '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>'
        . '<script src="assets/js/app.js?v=2"></script>' . (isset($GLOBALS['extra_footer']) ? $GLOBALS['extra_footer'] : '') . '</body></html>';
}
function public_header($title) {
    html_head($title);
    echo '<body class="public"><div class="public-wrap"><div class="public-card">'
        . '<div class="public-logo">' . logo_img('public-logo-img') . '<i class="bi bi-book-half fallback-icon"></i></div>';
}
function public_footer() {
    echo '</div><p class="public-foot">Kolehiyo ng Lungsod ng Dasmari&ntilde;as &middot; Library System</p></div>'
        . '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>'
        . '<script src="assets/js/app.js?v=2"></script></body></html>';
}

/* ---------- covers ---------- */
function cover_html($b) {
    $c = trim((string)$b['cover_image']);
    $src = '';
    if ($c !== '') {
        $src = (strpos($c, 'http://') === 0 || strpos($c, 'https://') === 0) ? $c : 'assets/book-covers/' . $c;
    }
    $isbn = preg_replace('/[^0-9Xx]/', '', (string)$b['isbn']);
    return '<div class="cover-content"><i class="bi bi-book cover-icon"></i><div class="cover-title">' . e($b['title']) . '</div>'
        . '<div class="cover-author">' . e($b['author']) . '</div></div>'
        . '<img class="cover-auto" alt="' . e($b['title']) . '" data-src="' . e($src) . '" data-title="' . e($b['title'])
        . '" data-author="' . e($b['author']) . '" data-isbn="' . e($isbn) . '" style="display:none">';
}
function safe_cover($v) {
    $v = trim((string)$v);
    if ($v === '') { return null; }
    if (strlen($v) <= 500 && preg_match('#^https?://[^\s"\'<>]+$#', $v)) { return $v; }
    if (preg_match('/^[A-Za-z0-9._ -]+$/', $v) && strpos($v, '..') === false) { return $v; }
    return null;
}
function pager($page, $pages, $base) {
    if ($pages <= 1) { return ''; }
    $h = '<nav class="mt-3"><ul class="pagination justify-content-center flex-wrap">';
    for ($i = 1; $i <= $pages; $i++) {
        $h .= '<li class="page-item' . ($i == $page ? ' active' : '') . '"><a class="page-link" href="' . e($base . 'page=' . $i) . '">' . $i . '</a></li>';
    }
    return $h . '</ul></nav>';
}
