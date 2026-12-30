<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('my_books.php'); }
csrf_check();
$res = renew_loan((int)post('id'));
flash($res[0] ? 'ok' : 'err', $res[1]);
$back = post('back');
$allowed = array('my_books.php', 'dashboard.php', 'return.php');
redirect(in_array($back, $allowed, true) ? $back : 'my_books.php');
