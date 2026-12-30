<?php
require_once __DIR__ . '/includes/lib.php';
if (user()) { log_action('SIGN_OUT', 'Signed out'); }
$_SESSION = array();
session_destroy();
session_start();
flash('ok', 'You have been signed out.');
redirect('index.php');
