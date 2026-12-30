<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('dashboard.php'); }
csrf_check();
$r = send_reminders();
log_action('SEND_REMINDERS', $r[0] . ' sent, ' . $r[1] . ' failed');
if ($r[2] === 0) { flash('ok', 'No reminders needed right now.'); }
elseif ($r[1] > 0 && $r[0] === 0) { flash('err', 'Emails could not be sent (' . $r[1] . ' pending). Your host may block email.'); }
else { flash('ok', 'Reminders sent: ' . $r[0] . ($r[1] ? ', failed: ' . $r[1] : '') . '.'); }
redirect('dashboard.php');
