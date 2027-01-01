<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$guest = !isStudent();

// Taarifa za default (bado hakuna login wala malipo halisi)
$user = [
    'name' => (string)($_SESSION['username'] ?? ''), 'balance' => 450, 'books' => 12, 'hours' => 6.5, 'progress' => 100,
    'transactions' => [['Reading Charge', 'Apr 25, 2025', -50], ['Deposit', 'Apr 24, 2025', 500]],
];

// Wallet halisi: inatoka kwenye table ya payments
$user['balance'] = 0;
$user['transactions'] = [];
$history = [];
$user['books'] = $user['hours'] = $user['progress'] = 0;
if (!$guest) {
    require_once __DIR__ . '/includes/admin.php';
    try {
        $db = adminDb();
        $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 1000000]]);
        require_once __DIR__ . '/includes/azampay.php';
        // namba inatoka kwenye database tu, haiwezi kubadilishwa na mtumiaji
        $st = $db->prepare('SELECT phone FROM users WHERE id = ? AND phone_verified = 1');
        $st->execute([$_SESSION['user_id']]);
        $myPhone = (string)$st->fetchColumn();
        if ($amount && $myPhone !== '' && verifyCsrfToken($_POST['csrf_token'] ?? null) && throttle('pay|' . $_SESSION['user_id'], 3, 600)) {
            $auto = azampayEnabled();
            $ref = $auto ? 'EH' . bin2hex(random_bytes(10)) : trim((string)($_POST['reference'] ?? ''));
            $provider = (string)($_POST['provider'] ?? '');
            if (preg_match('/^[A-Za-z0-9 ]{4,60}$/', $ref) && (!$auto || in_array($provider, ['Mpesa', 'Tigo', 'Airtel', 'Halopesa'], true))) {
                $db->prepare('INSERT INTO payments (user_id, amount, reference) VALUES (?, ?, ?)')->execute([$_SESSION['user_id'], $amount, $ref]);
                if ($auto && !azampayCheckout($myPhone, $amount, $provider, $ref)) {
                    $db->prepare("UPDATE payments SET status = 'Failed' WHERE reference = ?")->execute([$ref]);
                }
                header('Location: index.php?view=wallet');
                exit;
            }
        }
        $st = $db->prepare('SELECT h.*, r.title FROM reading_history h JOIN educational_resources r ON r.id = h.resource_id WHERE h.user_id = ? ORDER BY h.updated_at DESC');
        $st->execute([$_SESSION['user_id']]);
        $history = $st->fetchAll();
        $user['books'] = count($history);
        $user['hours'] = round(array_sum(array_column($history, 'seconds')) / 3600, 1);
        $user['progress'] = $history ? (int)round(array_sum(array_map(fn($r) => $r['max_page'] / max(1, $r['total_pages']), $history)) / count($history) * 100) : 0;
        require_once __DIR__ . '/includes/access.php';
        $st = $db->prepare('SELECT * FROM access_passes WHERE user_id = ? ORDER BY id DESC');
        $st->execute([$_SESSION['user_id']]);
        foreach ($st->fetchAll() as $pass) {
            $user['balance'] -= (int)$pass['price'];
            $user['transactions'][] = ['Reading (1 day)', date('M j, Y', (int)$pass['starts_at']), -(int)$pass['price']];
        }
        $st = $db->prepare('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC');
        $st->execute([$_SESSION['user_id']]);
        foreach ($st->fetchAll() as $p) {
            if ($p['status'] === 'Paid') $user['balance'] += (int)$p['amount'];
            $user['transactions'][] = [escapeHtml('Deposit (' . $p['status'] . ')'), date('M j, Y', strtotime($p['created_at'])), (int)$p['amount']];
        }
    } catch (Throwable $e) {
        error_log('ElimuHub wallet: ' . $e->getMessage());
    }
}

$view  = is_string($_GET['view'] ?? null) ? $_GET['view'] : 'home';
$q     = cleanLine($_GET['q'] ?? '');
$level = (string)($_GET['level'] ?? '');
$type  = (string)($_GET['type'] ?? '');
if ($q !== '' || $level !== '' || $type !== '') $view = 'library';

// Nyaraka alizopakia admin
$items = [];
$recent = [];
$dbError = '';
try {
    $pdo = getDatabaseConnection();
    ensureSchema($pdo);
    $recent = array_map('presentResource', $pdo->query('SELECT * FROM educational_resources WHERE file_extension = \'pdf\' ORDER BY created_at DESC, id DESC LIMIT 3')->fetchAll());
    $where = ["file_extension = 'pdf'"];
    $params = [];
    if ($q !== '') {
        $where[] = '(title LIKE :a OR author LIKE :b OR subject LIKE :c)';
        $params['a'] = $params['b'] = $params['c'] = '%' . addcslashes($q, '\\%_') . '%';
    }
    if (isset(EDUCATION_LEVELS[$level])) { $where[] = 'educational_level = :level'; $params['level'] = $level; }
    if (in_array($type, RESOURCE_TYPES, true)) { $where[] = 'resource_type = :type'; $params['type'] = $type; }
    $st = $pdo->prepare('SELECT * FROM educational_resources' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY created_at DESC, id DESC');
    $st->execute($params);
    $items = array_map('presentResource', $st->fetchAll());
} catch (Throwable $e) {
    error_log('ElimuHub dashboard: ' . $e->getMessage());
    $dbError = t('Documents are unavailable. Check that MySQL is running.', 'Nyaraka hazipatikani kwa sasa. Hakikisha MySQL inafanya kazi.');
}

if (!$guest && in_array($view, ['profile', 'settings'], true)) {
    require_once __DIR__ . '/includes/account.php';
    if ($view === 'settings') handleSettings(adminDb());
}

$h = 'escapeHtml';
$menu = ['home' => [t('Dashboard', 'Dashibodi'), 'house'], 'library' => [t('Library', 'Maktaba'), 'book-open'], 'wallet' => [t('My Wallet', 'Pochi Yangu'), 'wallet'],
    'history' => [t('Reading History', 'Historia ya Kusoma'), 'clock'], 'notifications' => [t('Notifications', 'Taarifa'), 'bell'], 'profile' => [t('Profile', 'Wasifu'), 'user'],
    'settings' => [t('Settings', 'Mipangilio'), 'gear'], 'logout' => [t('Logout', 'Toka'), 'right-from-bracket']];
if (!isset($menu[$view])) $view = 'home';
if ($guest) {
    $recent = []; // news update ni kwa waliojisajili tu
    unset($menu['logout']);
    if (!in_array($view, ['home', 'library'], true)) {
        header('Location: login.php');
        exit;
    }
}

function cards(array $list): void
{
    if (!$list) { echo '<p class="box p-4">' . t('No documents yet. Admin uploads will appear here.', 'Hakuna nyaraka bado. Zikipakiwa na admin zitaonekana hapa.') . '</p>'; return; }
    echo '<div class="row g-3">';
    foreach ($list as $r) {
        echo '<div class="col-6 col-md-4 col-xl-3"><div class="box p-2 h-100 d-flex flex-column">';
        echo $r['cover_url'] ? '<img class="cover" alt="" src="' . escapeHtml($r['cover_url']) . '">' : '<div class="cover"><i class="fa-solid fa-file-lines"></i></div>';
        echo '<b class="mt-2">' . escapeHtml($r['title']) . '</b><small class="text-muted mb-2">' . escapeHtml($r['subject'] . ', ' . $r['class_name'] . ' (' . (LANG === 'sw' ? (['Notes' => 'Notisi', 'Textbooks' => 'Vitabu', 'Past Papers' => 'Mitihani iliyopita', 'Revision Materials' => 'Marudio'][$r['type']] ?? $r['type']) : $r['type']) . ')') . '</small><div class="mt-auto d-flex gap-2">';
        echo '<a class="btn btn-sm btn-primary" href="reader.php?id=' . (int)$r['id'] . '">' . t('Read', 'Soma') . '</a></div></div></div>';
    }
    echo '</div>';
}
?>
<!doctype html>
<html lang="<?= LANG ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub<?= $guest ? '' : ' | ' . $h($user['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<aside class="side">
    <a class="logo" href="index.php"><i class="fa-solid fa-book-open"></i>Elimu<b>Hub</b><small><?= t('Read • Learn • Excel', 'Soma • Jifunza • Fanya Vizuri') ?></small></a>
    <nav>
    <?php foreach ($menu as $key => [$label, $icon]): ?>
        <a class="<?= $view === $key ? 'on' : '' ?>" href="<?= $key === 'logout' ? 'logout.php?from=student' : '?view=' . $key ?>"><i class="fa-solid fa-<?= $icon ?>"></i><?= $label ?>
        <?php if ($key === 'notifications' && $recent): ?><span class="badge bg-danger rounded-pill"><?= count($recent) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
    </nav>
    <div class="text-center text-white border border-primary rounded-3 p-3 mt-4 mx-2"><i class="fa-solid fa-graduation-cap fa-2x text-warning"></i><b class="d-block"><?= t('Quality Education For All', 'Elimu Bora Kwa Wote') ?></b><span class="text-warning">Tanzania</span></div>
</aside>
<main>
    <header class="d-flex gap-3 align-items-center mb-3">
        <form class="flex-grow-1" action="index.php"><input class="form-control form-control-lg box border-0" type="search" name="q" value="<?= $h($q) ?>" placeholder="Search notes, books, past papers..." aria-label="Tafuta"></form>
        
        <?php if ($guest): ?>
        <div class="text-nowrap"><a class="btn btn-outline-primary" href="login.php"><?= t('Log in', 'Ingia') ?></a> <a class="btn btn-primary" href="register.php"><?= t('Register', 'Jisajili') ?></a></div>
        <?php else: ?>
        <a href="?view=notifications" class="text-dark position-relative" aria-label="Notifications"><i class="fa-regular fa-bell fa-xl"></i></a>
        <span class="rounded-circle bg-primary text-white fw-bold p-2"><?= $h(strtoupper(substr($user['name'], 0, 2))) ?></span>
        <a class="text-dark" href="?view=profile"><?= $h($user['name']) ?></a>
        <?php endif; ?>
        <div class="ms-auto border rounded-pill bg-white px-2 py-1"><?= langSwitch() ?></div>
    </header>
    <?php if ($dbError): ?><div class="alert alert-warning"><?= $h($dbError) ?></div><?php endif; ?>

<?php if ($view === 'home'): ?>
    <section class="hero mb-4">
        <h1><?= t('Welcome to ElimuHub!', 'Karibu ElimuHub!') ?></h1>
        <p><?= t('A digital library for Primary, Secondary and Advanced Level students', 'Maktaba ya Kidijitali kwa wanafunzi wa Msingi, Sekondari na Advanced Level') ?></p>
        <a class="btn btn-y" href="?view=library"><?= t('Start Reading', 'Anza Kusoma') ?></a>
    </section>
    <div class="row g-3">
        <div class="col-xl-9">
            <div class="row g-3">
            <?php foreach ([
                ['', 'primary', t('Primary School', 'Shule ya Msingi'), 'Standard I – VI', 'Primary', t('Explore Primary', 'Fungua Msingi'), [t('Notes', 'Notisi'), t('Textbooks', 'Vitabu vya kiada'), t('Past Papers', 'Mitihani iliyopita'), t('Revision Materials', 'Marudio')]],
                ['b', 'olevel', t('Ordinary Secondary (O-Level)', 'Sekondari (O-Level)'), 'Form I – IV', 'O-Level', t('Explore O-Level', 'Fungua O-Level'), [t('Notes', 'Notisi'), t('Books', 'Vitabu'), t('CSEE Past Papers', 'Mitihani ya CSEE'), t('Mock Exams', 'Mitihani ya majaribio')]],
                ['p', 'alevel', t('Advanced Secondary (A-Level)', 'Sekondari ya Juu (A-Level)'), 'Form V – VI', 'A-Level', t('Explore A-Level', 'Fungua A-Level'), [t('Advanced Notes', 'Notisi za juu'), t('Textbooks', 'Vitabu vya kiada'), t('ACSEE Past Papers', 'Mitihani ya ACSEE'), t('Study Guides', 'Miongozo ya kusoma')]],
            ] as [$class, $img, $title, $range, $lv, $button, $points]): ?>
                <div class="col-md-4"><div class="box level <?= $class ?>"><img src="assets/img/<?= $img ?>.jpg" alt="">
                    <div><h2><?= $title ?></h2><span class="tag"><?= $range ?></span>
                    <ul><?php foreach ($points as $p) echo "<li>$p</li>"; ?></ul>
                    <a href="?level=<?= $lv ?>"><?= $button ?></a></div>
                </div></div>
            <?php endforeach; ?>
            </div>
            <h2 class="h4 fw-bold mt-4"><?= t('Popular Resources', 'Rasilimali Maarufu') ?></h2>
            <div class="row row-cols-2 row-cols-md-5 g-2">
            <?php foreach ([[t('Notes', 'Notisi'),'file-pdf','danger','type=Notes'], [t('Books', 'Vitabu'),'book-open','primary','type=Textbooks'], [t('Past Papers', 'Mitihani'),'file-lines','info','type=Past+Papers'], [t('Questions', 'Maswali'),'list-check','success','type=Revision+Materials'], [t('Study Videos', 'Video za masomo'),'circle-play','warning','view=videos']] as [$label, $icon, $color, $link]): ?>
                <div class="col"><a class="box res" href="<?= $link === 'view=videos' ? '#" onclick="alert(' . escapeHtml((string)json_encode(t('Videos are coming soon', 'Video zinakuja hivi karibuni'))) . ');return false' : '?' . $link ?>"><i class="fa-solid fa-<?= $icon ?> text-<?= $color ?>"></i><?= $label ?></a></div>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="col-xl-3">
            <?php if ($guest): ?>
            <div class="box p-4 text-center">
                <i class="fa-solid fa-lock fa-2x text-primary mb-2"></i>
                <p><?= t('Register or log in to read books and see news updates.', 'Jisajili au ingia ili kusoma vitabu na kuona news update.') ?></p>
                <a class="btn btn-outline-primary" href="login.php"><?= t('Log in', 'Ingia') ?></a> <a class="btn btn-primary" href="register.php"><?= t('Register', 'Jisajili') ?></a>
            </div>
            <?php else: ?>
            <div class="box mb-3">
                <div class="wallet"><i class="fa-solid fa-wallet"></i> <?= t('My Wallet', 'Pochi Yangu') ?><strong>TZS <?= number_format($user['balance']) ?></strong><?= t('Remaining Balance', 'Salio Lililobaki') ?><a class="btn btn-light rounded-pill w-100 mt-2 fw-bold" href="?view=wallet"><?= t('+ Top Up Wallet', '+ Ongeza Salio') ?></a></div>
                <div class="p-3"><b><?= t('Recent Transactions', 'Miamala ya Karibuni') ?></b>
                <?php foreach ($user['transactions'] as [$name, $date, $amount]): ?>
                    <div class="d-flex justify-content-between border-top pt-2 mt-2"><span><?= $name ?><small class="d-block text-muted"><?= $date ?></small></span><b class="text-<?= $amount < 0 ? 'danger' : 'success' ?>"><?= ($amount < 0 ? '-' : '+') . ' TZS ' . abs($amount) ?></b></div>
                <?php endforeach; ?></div>
            </div>
            <div class="box p-3"><b><?= t('Your Reading Stats', 'Takwimu za Kusoma') ?></b><div class="d-flex justify-content-between text-center mt-3">
                <div><b><?= $user['books'] ?></b><small class="d-block"><?= t('Books Read', 'Vitabu Vilivyosomwa') ?></small></div><div><b><?= $user['hours'] ?> hrs</b><small class="d-block"><?= t('Time Spent', 'Muda Uliotumika') ?></small></div><div><b><?= $user['progress'] ?>%</b><small class="d-block"><?= t('Progress', 'Maendeleo') ?></small></div>
            </div></div>
            <?php endif; ?>
        </div>
    </div>
    <?php if (!$guest): ?>
    <h2 class="h4 fw-bold mt-4"><?= t('New documents', 'Nyaraka mpya') ?></h2>
    <?php cards($recent); ?>
    <?php endif; ?>
    <div class="cta d-flex flex-wrap justify-content-between align-items-center mt-4 gap-2"><div><b class="fs-5"><i class="fa-solid fa-trophy text-warning"></i> <?= t('Move your studies forward with ElimuHub!', 'Piga hatua katika masomo yako na ElimuHub!') ?></b><div><?= t('Reach the whole curriculum easily, wherever you are.', 'Fikia mtaala wote kwa urahisi, popote ulipo.') ?></div></div><a class="btn btn-primary fw-bold" href="<?= $guest ? 'register.php' : '?view=library' ?>"><?= $guest ? t('Register now', 'Jiandikishe Sasa') : t('Open Library', 'Fungua Maktaba') ?></a></div>

<?php elseif ($view === 'library'): ?>
    <h1 class="h3 fw-bold"><?= t('Library', 'Maktaba') ?> <?= $h(trim("$level $type")) ?></h1>
    <p><?= count($items) ?> <?= t('documents', 'nyaraka') ?>. <a href="?view=library"><?= t('Show all', 'Onyesha zote') ?></a></p>
    <?php cards($items); ?>

<?php elseif ($view === 'notifications'): ?>
    <h1 class="h3 fw-bold"><?= t('Notifications', 'Taarifa') ?></h1>
    <?php if (!$guest) {
        $st = adminDb()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 20');
        $st->execute([$_SESSION['user_id']]);
        foreach ($st->fetchAll() as $n) echo '<p class="box p-3">' . $h($n['message']) . ' <small class="text-muted">' . $h($n['created_at']) . '</small></p>';
    } ?>
    <?php foreach ($recent as $r): ?><p class="box p-3"><?= t('New document', 'Nyaraka mpya') ?>: <b><?= $h($r['title']) ?></b> (<?= $h($r['upload_date']) ?>)</p><?php endforeach; ?>
    <?php if (!$recent): ?><p class="box p-3"><?= t('No new notifications.', 'Hakuna taarifa mpya.') ?></p><?php endif; ?>

<?php elseif ($view === 'history'): ?>
    <h1 class="h3 fw-bold"><?= t('Reading History', 'Historia ya Kusoma') ?></h1>
    <?php foreach ($history as $r): $done = (int)round($r['max_page'] / max(1, $r['total_pages']) * 100); ?>
        <div class="box p-3 mb-2 d-flex flex-wrap gap-3 align-items-center">
            <div class="flex-grow-1"><b><?= $h($r['title']) ?></b>
                <small class="d-block text-muted"><?= $r['finished_at'] ? t('Finished', 'Umemaliza') . ', ' : '' ?><?= t('Page', 'Ukurasa') ?> <?= (int)$r['last_page'] ?> / <?= (int)$r['total_pages'] ?>, <?= (int)ceil($r['seconds'] / 60) ?> <?= t('min', 'dakika') ?>, <?= $h($r['updated_at']) ?></small>
                <div class="progress mt-1"><div class="progress-bar" style="width:<?= $done ?>%"><?= $done ?>%</div></div></div>
            <a class="btn btn-primary btn-sm" href="reader.php?id=<?= (int)$r['resource_id'] ?>"><?= t('Continue', 'Endelea') ?></a>
        </div>
    <?php endforeach; ?>
    <?php if (!$history): ?><p class="box p-3"><?= t('You have not read any book yet.', 'Bado hujasoma kitabu chochote.') ?></p><?php endif; ?>

<?php elseif ($view === 'profile' || $view === 'settings'): ?>
    <?php renderAccount(adminDb(), $view, (int)$user['balance'], (int)$user['books']); ?>

<?php elseif ($view === 'wallet'): ?>
    <h1 class="h3 fw-bold"><?= t('My Wallet', 'Pochi Yangu') ?></h1>
    <form method="post" class="box p-4 mb-3" style="max-width:480px">
        <p><?= t('Balance', 'Salio') ?>: <b>TZS <?= number_format($user['balance']) ?></b></p>
        <input type="hidden" name="csrf_token" value="<?= $h(createCsrfToken()) ?>">
        <input class="form-control mb-2" type="number" name="amount" min="100" max="1000000" placeholder="TZS" required>
        <?php require_once __DIR__ . '/includes/azampay.php'; ?>
        <label class="form-label"><?= t('Paying number (your registered number)', 'Namba ya kulipia (uliyojisajili nayo)') ?></label>
        <input class="form-control mb-2" value="<?= $h($myPhone ?? '') ?>" readonly>
        <?php if (empty($myPhone)): ?>
            <p class="text-danger"><?= t('This account has no verified phone number.', 'Akaunti hii haina namba iliyothibitishwa.') ?></p>
        <?php else: ?>
            <?php if (azampayEnabled()): ?>
                <select class="form-select mb-2" name="provider" required><option value="Mpesa">M-Pesa</option><option value="Tigo">Mixx by Yas (Tigo)</option><option value="Airtel">Airtel Money</option><option value="Halopesa">HaloPesa</option></select>
                <button class="btn btn-success"><?= t('Pay by phone', 'Lipa kwa simu') ?></button>
                <small class="d-block mt-2"><?= t('Enter your PIN on your phone when asked, then refresh this page.', 'Weka PIN kwenye simu ukiombwa, kisha refresh ukurasa huu.') ?></small>
            <?php else: ?>
                <input class="form-control mb-2" name="reference" minlength="4" maxlength="60" pattern="[A-Za-z0-9 ]+" placeholder="<?= t('Payment reference number', 'Namba ya muamala') ?>" required>
                <button class="btn btn-success"><?= t('Submit payment', 'Wasilisha malipo') ?></button>
                <small class="d-block mt-2"><?= t('Pay from the number above only. The balance updates after the administrator confirms.', 'Lipa kutoka namba iliyo juu tu. Salio litaongezeka baada ya admin kuthibitisha.') ?></small>
            <?php endif; ?>
        <?php endif; ?>
    </form>
    <?php foreach ($user['transactions'] as [$name, $date, $amount]): ?><p class="box p-2 mb-1"><?= $name ?>, TZS <?= number_format($amount) ?>, <?= $date ?></p><?php endforeach; ?>

<?php else: ?>
    <h1 class="h3 fw-bold"><?= $menu[$view][0] ?></h1>
    <div class="box p-4">
    <?php if ($view === 'profile'): ?><b><?= $h($user['name']) ?></b><br><?= t('Student account', 'Akaunti ya mwanafunzi') ?>
    <?php elseif ($view === 'wallet'): ?><?= t('Balance', 'Salio') ?>: <b>TZS <?= number_format($user['balance']) ?></b>. <?= t('Online payments are not connected yet.', 'Malipo ya mtandaoni bado hayajaunganishwa.') ?>
    <?php else: ?><?= t('This section is not available yet.', 'Sehemu hii bado haijaunganishwa.') ?><?php endif; ?>
    </div>
<?php endif; ?>
</main>
</body>
</html>
