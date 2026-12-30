<?php
/*
 * EDIT THIS FILE (only this one) before uploading.
 * Get the database values from your hosting control panel (MySQL Databases).
 */
define('DB_HOST', 'localhost');      // free hosts often use something like sql123.example.com
define('DB_NAME', 'library_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// Your site address WITHOUT a slash at the end, used for links in emails.
// Example: https://kldlibrary.infinityfreeapp.com   (leave '' to detect it automatically)
define('BASE_URL', '');

// Emails (forgot password, reminders). Many free hosts block mail(); the system still works without it.
define('MAIL_ENABLED', true);
define('MAIL_FROM', 'your-verified-sender@example.com');   // with Brevo: the sender email you verified there (use your own Gmail, NOT a kld.edu.ph address)

// BEST for free hosting: send email through Brevo's web API (works even when the host blocks mail()).
// 1) make a free account at brevo.com  2) verify your sender email  3) create an API key (SMTP & API -> API Keys)
// 4) paste the key below. Leave '' to use the host's normal mail().
define('BREVO_API_KEY', '');

// Only on YOUR OWN PC (XAMPP): if the test page says "SSL certificate problem", set this to false. Keep true online.
define('MAIL_SSL_VERIFY', true);

// Testing on your own PC: when an email cannot be sent, save it (with its link) in includes/mail-log.txt
// so you can still open the reset / verify link. Set to false when your site is online.
define('MAIL_LOG_FALLBACK', false);

// Secret word for the optional daily reminder link (cron.php?key=THIS)
define('CRON_KEY', 'change-this-secret-word');

define('APP_TIMEZONE', 'Asia/Manila');
define('DEBUG', false);              // true shows real error messages (use only while testing)
