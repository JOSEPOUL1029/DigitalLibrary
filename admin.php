<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/admin.php';
if (!isAdmin()) {
    header('Location: index.php');
    exit;
}
$pdo = adminDb();
$h = fn($v) => escapeHtml((string)$v);
$page = $_GET['page'] ?? 'dashboard';
if (!in_array($page, ['dashboard', 'users', 'payments', 'reports', 'settings'], true)) $page = 'dashboard';
$q = cleanLine($_GET['q'] ?? '');

function rows(PDO $pdo, string $sql, array $args = []): array
{
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) exit('Session expired. Go back and refresh.');
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $msg = 'Saved.';
    if ($action === 'add_user') {
        if (!preg_match('/^[A-Za-z0-9_ .]{3,30}$/', $name) || strlen($pass) < 6) $msg = 'Username needs 3-30 characters and password at least 6.';
        elseif (rows($pdo, 'SELECT id FROM users WHERE username = ?', [$name])) $msg = 'Username already exists.';
        else rows($pdo, 'INSERT INTO users (username, password_hash) VALUES (?, ?)', [$name, password_hash($pass, PASSWORD_DEFAULT)]);
    } elseif ($action === 'toggle') {
        rows($pdo, 'UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]);
    } elseif ($action === 'delete_user') {
        rows($pdo, 'DELETE FROM users WHERE id = ?', [$id]);
    } elseif ($action === 'reset') {
        if (strlen($pass) < 6) $msg = 'Password needs at least 6 characters.';
        else rows($pdo, 'UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
    } elseif (in_array($action, ['Paid', 'Failed'], true)) {
        $st = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ? AND status = 'Pending'");
        $st->execute([$action, $id]);
        if ($st->rowCount()) {
            $p = rows($pdo, 'SELECT * FROM payments WHERE id = ?', [$id])[0];
            $result = $action === 'Paid' ? 'has been confirmed. Thank you!' : 'was rejected. Contact the administrator.';
            notify($pdo, (int)$p['user_id'], "ElimuHub: your payment of TZS {$p['amount']} (ref {$p['reference']}) $result");
        }
    } elseif ($action === 'settings') {
        $gb = max(1, (int)($_POST['storage_gb'] ?? 5));
        rows($pdo, 'REPLACE INTO settings VALUES (?, ?)', ['storage_gb', $gb]);
        rows($pdo, 'REPLACE INTO settings VALUES (?, ?)', ['day_price', max(1, (int)($_POST['day_price'] ?? 200))]);
        if ($pass !== '') {
            if (strlen($pass) < 8) $msg = 'New admin password needs at least 8 characters.';
            else rows($pdo, 'REPLACE INTO settings VALUES (?, ?)', ['admin_password', password_hash($pass, PASSWORD_DEFAULT)]);
        }
    }
    $_SESSION['flash'] = $msg;
    header('Location: admin.php?page=' . $page);
    exit;
}

$like = '%' . addcslashes($q, '\\%_') . '%';
$users = rows($pdo, 'SELECT * FROM users WHERE username LIKE ? OR full_name LIKE ? OR phone LIKE ? ORDER BY id DESC', [$like, $like, $like]);
$payments = rows($pdo, 'SELECT p.*, COALESCE(u.full_name, u.username) username, u.phone FROM payments p JOIN users u ON u.id = p.user_id WHERE u.username LIKE ? OR p.reference LIKE ? ORDER BY p.id DESC', [$like, $like]);

if ($page === 'reports' && in_array($_GET['export'] ?? '', ['users', 'payments'], true)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $_GET['export'] . '.csv"');
    $out = fopen('php://output', 'w');
    foreach ($_GET['export'] === 'users' ? $users : $payments as $r) {
        unset($r['password_hash'], $r['otp_hash'], $r['otp_expires'], $r['otp_tries']);
        fputcsv($out, $r, ',', '"', '\\');
    }
    exit;
}

function form(string $action, int $id, string $label, string $class, string $extra = ''): string
{
    return '<form method="post" class="d-inline-flex gap-1 me-1" onsubmit="return confirm(\'Continue?\')"><input type="hidden" name="csrf_token" value="' . escapeHtml(createCsrfToken())
        . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">' . $extra . '<button class="btn btn-sm btn-' . $class . '">' . $label . '</button></form>';
}

function paymentTable(array $list, bool $actions): void
{
    echo '<div class="table-responsive"><table class="table align-middle"><tr><th>User</th><th>Reference</th><th>Amount (TZS)</th><th>Date</th><th>Status</th><th></th></tr>';
    foreach ($list as $p) {
        $color = ['Paid' => 'success', 'Pending' => 'warning', 'Failed' => 'danger'][$p['status']];
        echo '<tr><td>' . escapeHtml($p['username']) . '<small class="d-block text-muted">' . escapeHtml((string)$p['phone']) . '</small></td><td>' . escapeHtml($p['reference']) . '</td><td>' . number_format((int)$p['amount']) . '</td><td>' . escapeHtml($p['created_at'])
            . '</td><td><span class="badge text-bg-' . $color . '">' . $p['status'] . '</span></td><td>';
        if ($actions && $p['status'] === 'Pending') echo form('Paid', (int)$p['id'], 'Approve', 'success') . form('Failed', (int)$p['id'], 'Reject', 'outline-danger');
        echo '</td></tr>';
    }
    echo $list ? '</table></div>' : '<tr><td colspan="6">No payments yet.</td></tr></table></div>';
}

$pageTitle = 'Admin | ' . APP_NAME;
require __DIR__ . '/includes/header.php';
?>
<div class="app-shell">
<?php adminSidebar($page); ?>
<main class="main-content"><div class="p-3 p-lg-4">
    <button type="button" class="mobile-menu mb-2" aria-label="Open navigation" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fa-solid fa-bars"></i></button>
    <form class="d-flex gap-2 mb-3">
        <input type="hidden" name="page" value="<?= $h($page) ?>">
        <input class="form-control" type="search" name="q" value="<?= $h($q) ?>" placeholder="Search resources, users, payments">
        <a class="btn btn-dark text-nowrap" href="resources.php#upload">Upload resource</a>
    </form>
    <h1 class="h3 fw-bold"><?= ucfirst($page) ?></h1>
    <?php if (!empty($_SESSION['flash'])): ?><div class="alert alert-info"><?= $h($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>

<?php if ($page === 'dashboard'):
    $month = date('Y-m-01');
    $res = rows($pdo, 'SELECT COUNT(*) total, COALESCE(SUM(created_at >= ?), 0) fresh, COALESCE(SUM(file_size), 0) bytes FROM educational_resources', [$month])[0];
    $usr = rows($pdo, 'SELECT COUNT(*) total, COALESCE(SUM(created_at >= ?), 0) fresh FROM users', [$month])[0];
    $months = [];
    for ($i = 5; $i >= 0; $i--) {
        $start = date('Y-m-01', strtotime("$month -$i months"));
        $end = date('Y-m-01', strtotime("$start +1 month"));
        $months[date('M', strtotime($start))] = [
            (int)rows($pdo, "SELECT COALESCE(SUM(amount), 0) v FROM payments WHERE status = 'Paid' AND created_at >= ? AND created_at < ?", [$start, $end])[0]['v'],
            (int)rows($pdo, 'SELECT COUNT(*) v FROM users WHERE created_at >= ? AND created_at < ?', [$start, $end])[0]['v'],
        ];
    }
    $max = max(1, ...array_column($months, 0));
    $cards = [['Total resources', number_format((int)$res['total']), '+' . (int)$res['fresh'] . ' this month'],
        ['Registered users', number_format((int)$usr['total']), '+' . (int)$usr['fresh'] . ' this month'],
        ['Revenue', 'TZS ' . number_format($months[date('M')][0]), 'This month'],
        ['Storage used', formatBytes((int)$res['bytes']), 'Of ' . (int)setting($pdo, 'storage_gb', '5') . ' GB']];
    $recent = rows($pdo, 'SELECT * FROM educational_resources WHERE title LIKE ? OR author LIKE ? OR subject LIKE ? ORDER BY id DESC LIMIT 4', [$like, $like, $like]);
?>
    <div class="row g-3 mb-3"><?php foreach ($cards as [$a, $b, $c]): ?><div class="col-sm-6 col-xl-3"><div class="card card-body"><small><?= $a ?></small><b class="fs-3"><?= $b ?></b><small class="text-muted"><?= $c ?></small></div></div><?php endforeach; ?></div>
    <div class="card card-body mb-3"><b>Revenue and new users (last 6 months)</b>
        <div class="d-flex gap-3 align-items-end text-center mt-3" style="height:190px">
        <?php foreach ($months as $label => [$money, $new]): ?><div class="flex-fill"><small><?= number_format($money) ?></small><div class="bg-primary rounded-top" style="height:<?= (int)round($money / $max * 120) ?>px"></div><b><?= $label ?></b><small class="d-block"><?= $new ?> new users</small></div><?php endforeach; ?>
        </div></div>
    <div class="card card-body mb-3"><b>Quick actions</b><div class="d-flex flex-wrap gap-2 mt-2">
        <?php foreach (['resources.php#upload' => 'Upload resource', '?page=users' => 'Add user', '?page=payments' => 'Review payments', '?page=reports' => 'View reports'] as $url => $label): ?><a class="btn btn-outline-dark" href="<?= $url ?>"><?= $label ?></a><?php endforeach; ?>
    </div></div>
    <div class="card card-body mb-3"><div class="d-flex justify-content-between"><b>Recent uploads</b><a href="resources.php#library">View all</a></div>
    <?php foreach ($recent as $r): ?>
        <div class="d-flex flex-wrap gap-2 border-top py-2 mt-2 align-items-center"><div class="me-auto"><b><?= $h($r['title']) ?></b><small class="d-block"><?= $h($r['author'] . ' · ' . $r['subject']) ?></small></div>
        <span class="badge text-bg-light"><?= $h($r['educational_level']) ?></span><span class="badge text-bg-light"><?= $h($r['resource_type']) ?></span>
        <a target="_blank" href="api/download.php?id=<?= (int)$r['id'] ?>&mode=view">View</a><button class="btn btn-link p-0 text-danger del" data-id="<?= (int)$r['id'] ?>">Delete</button></div>
    <?php endforeach; ?></div>
    <div class="card card-body"><div class="d-flex justify-content-between"><b>Recent payments</b><a href="?page=payments">View all</a></div><?php paymentTable(array_slice($payments, 0, 4), false); ?></div>
    <script>
    document.querySelectorAll('.del').forEach((b) => b.onclick = async () => {
        if (!confirm('Delete this resource?')) return;
        const body = new FormData();
        body.append('id', b.dataset.id);
        const res = await fetch('api/delete.php', { method: 'POST', headers: { 'X-CSRF-Token': <?= json_encode(createCsrfToken()) ?> }, body });
        res.ok ? location.reload() : alert('Delete failed.');
    });
    </script>

<?php elseif ($page === 'users'): ?>
    <form method="post" class="card card-body mb-3"><b>Add user</b><div class="d-flex flex-wrap gap-2 mt-2">
        <input type="hidden" name="csrf_token" value="<?= $h(createCsrfToken()) ?>"><input type="hidden" name="action" value="add_user">
        <input class="form-control w-auto" name="username" placeholder="Username" required><input class="form-control w-auto" type="password" name="password" placeholder="Password" autocomplete="new-password" required><button class="btn btn-primary">Add</button>
    </div></form>
    <div class="table-responsive card card-body"><table class="table align-middle"><tr><th>Username</th><th>Registered</th><th>Status</th><th>Actions</th></tr>
    <?php foreach ($users as $u): $id = (int)$u['id']; ?>
        <tr><td><?= $h($u['full_name'] ?: $u['username']) ?><small class="d-block text-muted"><?= $h($u['phone'] ? $u['phone'] . ($u['phone_verified'] ? ' (verified)' : ' (not verified)') : 'No phone') ?></small></td><td><?= $h($u['created_at']) ?></td><td><?= $u['is_active'] ? 'Active' : 'Blocked' ?></td><td>
        <?= form('toggle', $id, $u['is_active'] ? 'Block' : 'Unblock', 'outline-secondary') . form('reset', $id, 'Reset', 'outline-primary', '<input class="form-control form-control-sm" type="password" name="password" placeholder="New password" required>') . form('delete_user', $id, 'Delete', 'outline-danger') ?></td></tr>
    <?php endforeach; ?></table></div>

<?php elseif ($page === 'payments'): ?>
    <div class="card card-body"><?php paymentTable($payments, true); ?></div>

<?php elseif ($page === 'reports'): ?>
    <?php foreach (['educational_level' => 'Resources by level', 'resource_type' => 'Resources by type'] as $col => $label): ?>
        <div class="card card-body mb-3"><b><?= $label ?></b><table class="table">
        <?php foreach (rows($pdo, "SELECT $col name, COUNT(*) total FROM educational_resources GROUP BY $col") as $r): ?><tr><td><?= $h($r['name']) ?></td><td><?= (int)$r['total'] ?></td></tr><?php endforeach; ?>
        </table></div>
    <?php endforeach; ?>
    <a class="btn btn-outline-dark" href="?page=reports&export=users">Export users (CSV)</a> <a class="btn btn-outline-dark" href="?page=reports&export=payments">Export payments (CSV)</a>

<?php else: ?>
    <form method="post" class="card card-body" style="max-width:460px">
        <input type="hidden" name="csrf_token" value="<?= $h(createCsrfToken()) ?>"><input type="hidden" name="action" value="settings">
        <label class="form-label">Storage limit shown on dashboard (GB)</label><input class="form-control mb-3" type="number" min="1" name="storage_gb" value="<?= (int)setting($pdo, 'storage_gb', '5') ?>">
        <label class="form-label">Daily reading price, valid until midnight (TZS)</label><input class="form-control mb-3" type="number" min="1" name="day_price" value="<?= (int)setting($pdo, 'day_price', '200') ?>">
        <label class="form-label">New admin password (leave blank to keep)</label><input class="form-control mb-3" type="password" name="password" minlength="8" autocomplete="new-password">
        <button class="btn btn-primary">Save</button>
    </form>
<?php endif; ?>
</div></main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
