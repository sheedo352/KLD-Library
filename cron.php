<?php
/* Optional: call https://yoursite/cron.php?key=YOUR_CRON_KEY once a day (for example with cron-job.org) to send reminder emails. */
require_once __DIR__ . '/includes/lib.php';
$key = isset($_GET['key']) ? (string)$_GET['key'] : '';
if (CRON_KEY === 'change-this-secret-word' || !hash_equals(CRON_KEY, $key)) { http_response_code(403); die('Forbidden'); }
$r = send_reminders();
echo 'sent=' . $r[0] . ' failed=' . $r[1] . ' total=' . $r[2];
