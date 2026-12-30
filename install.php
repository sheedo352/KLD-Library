<?php
/* Run this page ONCE after editing includes/config.php. It creates the tables. Then delete this file. */
require_once __DIR__ . '/includes/lib.php';

function add_col($table, $col, $def) {
    $n = (int)val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', array($table, $col));
    if ($n === 0) { db()->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $col . '` ' . $def); }
}

$lock = __DIR__ . '/includes/installed.lock';
$fixedAdmin = false;
$msg = '';
$ok = false;

if (file_exists($lock)) {
    $msg = 'Already installed. For safety, please delete install.php from your hosting now. (To run the installer/repair again, delete the file includes/installed.lock first.)';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        user_id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        student_id VARCHAR(30) NULL,
        email VARCHAR(120) NOT NULL UNIQUE,
        password VARCHAR(255) NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'USER',
        phone_no VARCHAR(120) NOT NULL DEFAULT '',
        address TEXT NULL,
        reset_token VARCHAR(100) NULL,
        reset_expiry DATETIME NULL,
        failed_logins INT NOT NULL DEFAULT 0,
        locked_until DATETIME NULL,
        is_deleted TINYINT(1) NOT NULL DEFAULT 0,
        deleted_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS books (
        book_id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(250) NOT NULL,
        author VARCHAR(250) NOT NULL,
        category VARCHAR(120) NULL,
        isbn VARCHAR(30) NULL,
        publisher VARCHAR(250) NULL,
        total_copies INT NOT NULL DEFAULT 1,
        available_copies INT NOT NULL DEFAULT 1,
        cover_image VARCHAR(500) NULL,
        is_deleted TINYINT(1) NOT NULL DEFAULT 0,
        deleted_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS book_issued (
        issue_id INT AUTO_INCREMENT PRIMARY KEY,
        book_id INT NOT NULL,
        user_id INT NOT NULL,
        issue_date DATE NOT NULL,
        due_date DATE NULL,
        return_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'ISSUED',
        renewal_count INT NOT NULL DEFAULT 0,
        last_reminded DATE NULL,
        book_condition VARCHAR(50) NULL,
        assignment_notes VARCHAR(1024) NULL,
        return_notes VARCHAR(1024) NULL,
        INDEX idx_user_status (user_id, status),
        INDEX idx_due (status, due_date),
        CONSTRAINT fk_issued_book FOREIGN KEY (book_id) REFERENCES books(book_id),
        CONSTRAINT fk_issued_user FOREIGN KEY (user_id) REFERENCES users(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
        log_id INT AUTO_INCREMENT PRIMARY KEY,
        actor_id INT NULL,
        actor_name VARCHAR(150) NULL,
        action VARCHAR(80) NULL,
        details VARCHAR(500) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // ---- repair tables that already existed (for example from the old Java version) ----
    add_col('users', 'student_id', 'VARCHAR(30) NULL');
    add_col('users', 'address', 'TEXT NULL');
    add_col('users', 'reset_token', 'VARCHAR(100) NULL');
    add_col('users', 'reset_expiry', 'DATETIME NULL');
    add_col('users', 'failed_logins', 'INT NOT NULL DEFAULT 0');
    add_col('users', 'locked_until', 'DATETIME NULL');
    add_col('users', 'is_deleted', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_col('users', 'deleted_at', 'DATETIME NULL');
    add_col('books', 'isbn', 'VARCHAR(30) NULL');
    add_col('books', 'publisher', 'VARCHAR(250) NULL');
    add_col('books', 'cover_image', 'VARCHAR(500) NULL');
    add_col('books', 'is_deleted', 'TINYINT(1) NOT NULL DEFAULT 0');
    add_col('books', 'deleted_at', 'DATETIME NULL');
    add_col('book_issued', 'renewal_count', 'INT NOT NULL DEFAULT 0');
    add_col('book_issued', 'last_reminded', 'DATE NULL');
    add_col('book_issued', 'book_condition', 'VARCHAR(50) NULL');
    add_col('book_issued', 'assignment_notes', 'VARCHAR(1024) NULL');
    add_col('book_issued', 'return_notes', 'VARCHAR(1024) NULL');
    if ((int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'books' AND COLUMN_NAME = 'status'") > 0) {
        $pdo->exec("ALTER TABLE books MODIFY status VARCHAR(50) NOT NULL DEFAULT 'AVAILABLE'");   // old column, this version does not use it
    }
    // an admin with an EMPTY password could never sign in: set it to admin123
    $oldAdmin = one("SELECT user_id, password FROM users WHERE email = 'admin@library.com'");
    if ($oldAdmin && (string)$oldAdmin['password'] === '') {
        q('UPDATE users SET password = ?, failed_logins = 0, locked_until = NULL WHERE user_id = ?', array(password_hash('admin123', PASSWORD_DEFAULT), $oldAdmin['user_id']));
        $fixedAdmin = true;
    }

    if ((int)val("SELECT COUNT(*) FROM users WHERE role = 'ADMIN'") === 0) {
        q("INSERT INTO users (first_name, last_name, email, password, role, phone_no) VALUES ('Admin', 'Librarian', 'admin@library.com', ?, 'ADMIN', '0000000000')",
            array(password_hash('admin123', PASSWORD_DEFAULT)));
    }
    if (!empty($_POST['samples']) && (int)val('SELECT COUNT(*) FROM books') === 0) {
        $samples = array(
            array('Atomic Habits', 'James Clear', 'Self-Help', '9780735211292', 'Avery', 3),
            array('Clean Code', 'Robert C. Martin', 'Computer Science', '9780132350884', 'Prentice Hall', 2),
            array('The Pragmatic Programmer', 'David Thomas, Andrew Hunt', 'Computer Science', '9780135957059', 'Addison-Wesley', 2),
            array('Introduction to Algorithms', 'Thomas H. Cormen', 'Computer Science', '9780262046305', 'MIT Press', 2),
            array('Noli Me Tangere', 'Jose Rizal', 'Literature', '9780143107934', 'Penguin Classics', 4),
            array('El Filibusterismo', 'Jose Rizal', 'Literature', '9780824823498', 'University of Hawaii Press', 3),
            array('Database System Concepts', 'Abraham Silberschatz', 'Computer Science', '9780078022159', 'McGraw-Hill', 2),
            array('The Alchemist', 'Paulo Coelho', 'Fiction', '9780061122415', 'HarperOne', 3),
        );
        foreach ($samples as $s) {
            q('INSERT INTO books (title, author, category, isbn, publisher, total_copies, available_copies) VALUES (?,?,?,?,?,?,?)',
                array($s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[5]));
        }
    }
    @file_put_contents($lock, date('c'));
    $ok = true;
}

public_header('Install');
?>
<h1 class="public-title">Install</h1>
<?php if ($ok) { ?>
    <div class="alert alert-success mt-3"><b>Done!</b> The tables were created.<br>
    Sign in with <b>admin@library.com</b> / <b>admin123</b> and change the password right away (My Profile).<br>
    
    <br><b>Now delete install.php</b> from your hosting.</div>
    <a class="btn btn-kld w-100" href="index.php">Go to sign in</a>
<?php } elseif ($msg !== '') { ?>
    <div class="alert alert-warning mt-3"><?php echo e($msg); ?></div>
<?php } else { ?>
    <p class="public-sub">This creates the database tables and the first admin account. Make sure you edited <code>includes/config.php</code> first.</p>
    <form method="post">
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="samples" value="1" id="samples" checked>
            <label class="form-check-label" for="samples">Also add a few sample books</label>
        </div>
        <button class="btn btn-kld w-100" type="submit">Install now</button>
    </form>
<?php } ?>
<?php public_footer();
