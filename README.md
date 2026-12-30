# KLD Library System

A library management system in plain PHP, HTML, CSS and JavaScript with a MySQL database.
Runs on XAMPP or on free PHP hosting.

## Features
- Admin and student roles, sign in with lockout after 5 wrong passwords
- Books, users, borrowing, returns, renewals, reservations and fines
- Forgot password with a 6-digit emailed code (sent through the Brevo API)
- Activity log, reports and optional daily reminder emails

## Setup (XAMPP)
1. Install XAMPP and start Apache and MySQL.
2. In phpMyAdmin create a database named `library_db`.
3. Copy this folder to `C:\xampp\htdocs\kld-library`.
4. Copy `includes/config.sample.php` to `includes/config.php` and fill in your own values.
5. Open `http://localhost/kld-library/install.php` and click **Install now**.
6. Sign in with the default admin account from `START_HERE.txt`, then **change the password** in My Profile.
7. Delete `install.php` once installed.

See `START_HERE.txt` for putting it on free hosting and for email setup.

## Security notes
- `includes/config.php` holds your database password and email API key. It is listed in `.gitignore`; never commit it.
