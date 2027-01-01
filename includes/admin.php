<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/sms.php';

function adminDb(): PDO
{
    $pdo = getDatabaseConnection();
    ensureSchema($pdo);
    $pdo->exec((string)file_get_contents(__DIR__ . '/../database/migrations/002_add_users.sql'));
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'is_active'")->fetch()) {
        $pdo->exec('ALTER TABLE users ADD is_active TINYINT(1) NOT NULL DEFAULT 1');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
        amount INT UNSIGNED NOT NULL, reference VARCHAR(60) NOT NULL, status ENUM('Pending','Paid','Failed') NOT NULL DEFAULT 'Pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB");
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'phone'")->fetch()) {
        $pdo->exec('ALTER TABLE users ADD full_name VARCHAR(60) NULL, ADD phone VARCHAR(15) NULL UNIQUE, ADD phone_verified TINYINT(1) NOT NULL DEFAULT 0,
            ADD otp_hash VARCHAR(255) NULL, ADD otp_expires INT NOT NULL DEFAULT 0, ADD otp_tries INT NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, message VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS reading_history (user_id INT UNSIGNED NOT NULL, resource_id INT UNSIGNED NOT NULL, last_page INT NOT NULL, max_page INT NOT NULL,
        total_pages INT NOT NULL, seconds INT NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_id, resource_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
    if (!$pdo->query("SHOW COLUMNS FROM reading_history LIKE 'finished_at'")->fetch()) {
        $pdo->exec('ALTER TABLE reading_history ADD finished_at INT NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS access_passes (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, price INT UNSIGNED NOT NULL,
        starts_at INT NOT NULL, expires_at INT NOT NULL, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(255) NOT NULL) ENGINE=InnoDB');
    return $pdo;
}

function setting(PDO $pdo, string $name, string $default = ''): string
{
    $st = $pdo->prepare('SELECT value FROM settings WHERE name = ?');
    $st->execute([$name]);
    $value = $st->fetchColumn();
    return $value === false ? $default : (string)$value;
}

function checkAdminPassword(string $password): bool
{
    try {
        $hash = setting(adminDb(), 'admin_password');
    } catch (Throwable $e) {
        error_log('ElimuHub admin: ' . $e->getMessage());
        return false;
    }
    return $hash !== '' ? password_verify($password, $hash) : $password === ADMIN_PASSWORD;
}

function adminSidebar(string $active): void
{
    $links = ['dashboard' => ['Dashboard', 'admin.php', 'gauge'], 'resources' => ['Resources', 'resources.php#library', 'book'],
        'upload' => ['Upload resource', 'resources.php#upload', 'cloud-arrow-up'], 'users' => ['Users', 'admin.php?page=users', 'users'],
        'payments' => ['Payments', 'admin.php?page=payments', 'money-bill'], 'reports' => ['Reports', 'admin.php?page=reports', 'chart-column'],
        'settings' => ['Settings', 'admin.php?page=settings', 'gear']];
    echo '<aside class="sidebar" id="sidebar"><a class="brand" href="admin.php"><span class="brand-mark"><i class="fa-solid fa-book-open"></i></span><span><strong>ElimuHub</strong><small>Administrator</small></span></a>';
    foreach ($links as $key => [$label, $url, $icon]) {
        echo '<a class="nav-link' . ($key === $active ? ' active' : '') . '" href="' . $url . '"><i class="fa-solid fa-' . $icon . '"></i> ' . $label . '</a>';
    }
    echo '<a class="btn btn-warning fw-bold m-2" href="logout.php?from=student"><i class="fa-solid fa-book-open-reader"></i> Back to library system</a>';
    echo '<div class="sidebar-bottom"><div class="profile-row"><div class="avatar">A</div><span><strong>Administrator</strong><small><a href="logout.php">Log out</a></small></span></div></div></aside>';
}

// Kikomo: inahesabu jaribio; false ikiwa yamezidi $max ndani ya $window sekunde.
function throttle(string $key, int $max, int $window): bool
{
    try {
        $pdo = adminDb();
        $pdo->exec('CREATE TABLE IF NOT EXISTS throttle (name CHAR(40) PRIMARY KEY, hits INT NOT NULL, reset_at INT NOT NULL) ENGINE=InnoDB');
        $name = sha1($key);
        $now = time();
        $pdo->prepare('INSERT INTO throttle (name, hits, reset_at) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE hits = IF(reset_at <= ?, 1, hits + 1), reset_at = IF(reset_at <= ?, ?, reset_at)')
            ->execute([$name, $now + $window, $now, $now, $now + $window]);
        $st = $pdo->prepare('SELECT hits FROM throttle WHERE name = ?');
        $st->execute([$name]);
        return (int)$st->fetchColumn() <= $max;
    } catch (Throwable $e) {
        error_log('ElimuHub throttle: ' . $e->getMessage());
        return true;
    }
}

function throttleClear(string $key): void
{
    adminDb()->prepare('DELETE FROM throttle WHERE name = ?')->execute([sha1($key)]);
}

function clientIp(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}
