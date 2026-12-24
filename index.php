<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

// Taarifa za default (bado hakuna login wala malipo halisi)
$user = [
    'name' => 'Joseph paul', 'balance' => 450, 'books' => 12, 'hours' => 6.5, 'progress' => 100,
    'transactions' => [['Reading Charge', 'Apr 25, 2025', -50], ['Deposit', 'Apr 24, 2025', 500]],
];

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
    $dbError = 'Nyaraka hazipatikani kwa sasa. Hakikisha MySQL inafanya kazi.';
}

$h = 'escapeHtml';
$menu = ['home' => ['Dashboard', 'house'], 'library' => ['Library', 'book-open'], 'wallet' => ['My Wallet', 'wallet'],
    'history' => ['Reading History', 'clock'], 'notifications' => ['Notifications', 'bell'], 'profile' => ['Profile', 'user'],
    'settings' => ['Settings', 'gear']];
if (!isset($menu[$view])) $view = 'home';

function cards(array $list): void
{
    if (!$list) { echo '<p class="box p-4">Hakuna nyaraka bado. Zikipakiwa na admin zitaonekana hapa.</p>'; return; }
    echo '<div class="row g-3">';
    foreach ($list as $r) {
        echo '<div class="col-6 col-md-4 col-xl-3"><div class="box p-2 h-100 d-flex flex-column">';
        echo $r['cover_url'] ? '<img class="cover" alt="" src="' . escapeHtml($r['cover_url']) . '">' : '<div class="cover"><i class="fa-solid fa-file-lines"></i></div>';
        echo '<b class="mt-2">' . escapeHtml($r['title']) . '</b><small class="text-muted mb-2">' . escapeHtml($r['subject'] . ', ' . $r['class_name'] . ' (' . $r['type'] . ')') . '</small><div class="mt-auto d-flex gap-2">';
        echo '<a class="btn btn-sm btn-primary" href="reader.php?id=' . (int)$r['id'] . '">Soma</a></div></div></div>';
    }
    echo '</div>';
}
?>
<!doctype html>
<html lang="sw">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ElimuHub | <?= $h($user['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<link href="assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<aside class="side">
    <a class="logo" href="index.php"><i class="fa-solid fa-book-open"></i>Elimu<b>Hub</b><small>Soma • Jifunza • Fanya Vizuri</small></a>
    <nav>
    <?php foreach ($menu as $key => [$label, $icon]): ?>
        <a class="<?= $view === $key ? 'on' : '' ?>" href="?view=<?= $key ?>"><i class="fa-solid fa-<?= $icon ?>"></i><?= $label ?>
        <?php if ($key === 'notifications' && $recent): ?><span class="badge bg-danger rounded-pill"><?= count($recent) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
    </nav>
    <div class="text-center text-white border border-primary rounded-3 p-3 mt-4 mx-2"><i class="fa-solid fa-graduation-cap fa-2x text-warning"></i><b class="d-block">Elimu Bora Kwa Wote</b><span class="text-warning">Tanzania</span></div>
</aside>
<main>
    <header class="d-flex gap-3 align-items-center mb-3">
        <form class="flex-grow-1" action="index.php"><input class="form-control form-control-lg box border-0" type="search" name="q" value="<?= $h($q) ?>" placeholder="Search notes, books, past papers..." aria-label="Tafuta"></form>
        <a href="?view=notifications" class="text-dark position-relative" aria-label="Notifications"><i class="fa-regular fa-bell fa-xl"></i></a>
        <span class="rounded-circle bg-primary text-white fw-bold p-2">JP</span>
        <a class="text-dark" href="?view=profile"><?= $h($user['name']) ?></a>
    </header>
    <?php if ($dbError): ?><div class="alert alert-warning"><?= $h($dbError) ?></div><?php endif; ?>

<?php if ($view === 'home'): ?>
    <section class="hero mb-4">
        <h1>Karibu ElimuHub!</h1>
        <p>Maktaba ya Kidijitali kwa wanafunzi wa Msingi, Sekondari na Advanced Level</p>
        <a class="btn btn-y" href="?view=library">Anza Kusoma</a>
    </section>
    <div class="row g-3">
        <div class="col-xl-9">
            <div class="row g-3">
            <?php foreach ([
                ['', 'primary', 'Primary School', 'Standard I – VII', 'Primary', 'Explore Primary', ['Notes', 'Textbooks', 'Past Papers', 'Revision Materials']],
                ['b', 'olevel', 'Ordinary Secondary (O-Level)', 'Form I – IV', 'O-Level', 'Explore O-Level', ['Notes', 'Books', 'CSEE Past Papers', 'Mock Exams']],
                ['p', 'alevel', 'Advanced Secondary (A-Level)', 'Form V – VI', 'A-Level', 'Explore A-Level', ['Advanced Notes', 'Textbooks', 'ACSEE Past Papers', 'Study Guides']],
            ] as [$class, $img, $title, $range, $lv, $button, $points]): ?>
                <div class="col-md-4"><div class="box level <?= $class ?>"><img src="assets/img/<?= $img ?>.jpg" alt="">
                    <div><h2><?= $title ?></h2><span class="tag"><?= $range ?></span>
                    <ul><?php foreach ($points as $p) echo "<li>$p</li>"; ?></ul>
                    <a href="?level=<?= $lv ?>"><?= $button ?></a></div>
                </div></div>
            <?php endforeach; ?>
            </div>
            <h2 class="h4 fw-bold mt-4">Popular Resources</h2>
            <div class="row row-cols-2 row-cols-md-5 g-2">
            <?php foreach ([['Notes','file-pdf','danger','type=Notes'], ['Books','book-open','primary','type=Textbooks'], ['Past Papers','file-lines','info','type=Past+Papers'], ['Questions','list-check','success','type=Revision+Materials'], ['Study Videos','circle-play','warning','view=videos']] as [$label, $icon, $color, $link]): ?>
                <div class="col"><a class="box res" href="<?= $link === 'view=videos' ? '#" onclick="alert(\'Video zinakuja hivi karibuni\');return false' : '?' . $link ?>"><i class="fa-solid fa-<?= $icon ?> text-<?= $color ?>"></i><?= $label ?></a></div>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="col-xl-3">
            <div class="box mb-3">
                <div class="wallet"><i class="fa-solid fa-wallet"></i> My Wallet<strong>TZS <?= number_format($user['balance']) ?></strong>Remaining Balance<a class="btn btn-light rounded-pill w-100 mt-2 fw-bold" href="?view=wallet">+ Top Up Wallet</a></div>
                <div class="p-3"><b>Recent Transactions</b>
                <?php foreach ($user['transactions'] as [$name, $date, $amount]): ?>
                    <div class="d-flex justify-content-between border-top pt-2 mt-2"><span><?= $name ?><small class="d-block text-muted"><?= $date ?></small></span><b class="text-<?= $amount < 0 ? 'danger' : 'success' ?>"><?= ($amount < 0 ? '-' : '+') . ' TZS ' . abs($amount) ?></b></div>
                <?php endforeach; ?></div>
            </div>
            <div class="box p-3"><b>Your Reading Stats</b><div class="d-flex justify-content-between text-center mt-3">
                <div><b><?= $user['books'] ?></b><small class="d-block">Books Read</small></div><div><b><?= $user['hours'] ?> hrs</b><small class="d-block">Time Spent</small></div><div><b><?= $user['progress'] ?>%</b><small class="d-block">Progress</small></div>
            </div></div>
        </div>
    </div>
    <h2 class="h4 fw-bold mt-4">Nyaraka mpya</h2>
    <?php cards($recent); ?>
    <div class="cta d-flex flex-wrap justify-content-between align-items-center mt-4 gap-2"><div><b class="fs-5"><i class="fa-solid fa-trophy text-warning"></i> Piga hatua katika masomo yako na ElimuHub!</b><div>Fikia mtaala wote kwa urahisi, popote ulipo.</div></div><a class="btn btn-primary fw-bold" href="?view=profile">Jiandikishe Sasa</a></div>

<?php elseif ($view === 'library'): ?>
    <h1 class="h3 fw-bold">Library <?= $h(trim("$level $type")) ?></h1>
    <p><?= count($items) ?> nyaraka. <a href="?view=library">Onyesha zote</a></p>
    <?php cards($items); ?>

<?php elseif ($view === 'notifications'): ?>
    <h1 class="h3 fw-bold">Notifications</h1>
    <?php foreach ($recent as $r): ?><p class="box p-3">Nyaraka mpya: <b><?= $h($r['title']) ?></b> (<?= $h($r['upload_date']) ?>)</p><?php endforeach; ?>
    <?php if (!$recent): ?><p class="box p-3">Hakuna taarifa mpya.</p><?php endif; ?>

<?php else: ?>
    <h1 class="h3 fw-bold"><?= $menu[$view][0] ?></h1>
    <div class="box p-4">
    <?php if ($view === 'profile'): ?><b><?= $h($user['name']) ?></b><br>Akaunti ya mwanafunzi (default)
    <?php elseif ($view === 'wallet'): ?>Salio: <b>TZS <?= number_format($user['balance']) ?></b>. Malipo ya mtandaoni bado hayajaunganishwa.
    <?php else: ?>Sehemu hii bado haijaunganishwa.<?php endif; ?>
    </div>
<?php endif; ?>
</main>
</body>
</html>
