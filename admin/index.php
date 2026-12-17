<?php
declare(strict_types=1);
require dirname(__DIR__) . '/api/lib.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");

session_name('lactel_admin');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
ini_set('session.use_strict_mode', '1');
session_start();

$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$hashFile = data_path('admin.php');
$hash = is_file($hashFile) ? require $hashFile : null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'logout' && hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        $_SESSION = [];
        session_destroy();
        header('Location: ./');
        exit;
    }
    if ($action === 'login' && $hash) {
        if (too_many('login', 10, 900)) {
            $error = 'Trop d’essais. Réessayez dans 15 minutes.';
        } elseif (password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = $hash;          // Changer le mot de passe ferme les sessions ouvertes.
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: ./');
            exit;
        } else {
            hit('login');
            $error = 'Mot de passe incorrect.';
        }
    }
}
$in = $hash && hash_equals($hash, $_SESSION['admin'] ?? '');

/* ---- Filtre par dates ---- */
$day = function (string $k): string {
    $v = $_GET[$k] ?? '';
    $d = is_string($v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    return $d && $d->format('Y-m-d') === $v ? $v : '';
};
$from = $day('from');
$to = $day('to');
$where = 'WHERE 1 = 1';
$args = [];
if ($from) {
    $where .= ' AND created_at >= ?';
    $args[] = "$from 00:00:00";
}
if ($to) {
    $where .= ' AND created_at <= ?';
    $args[] = "$to 23:59:59";
}

/* ---- Photo ---- */
if ($in && isset($_GET['photo'])) {
    $q = db()->prepare('SELECT photo FROM participations WHERE id = ?');
    $q->execute([(int) $_GET['photo']]);
    $name = $q->fetchColumn();
    $path = $name ? data_path('photos/' . basename($name)) : '';
    if (!$name || !is_file($path)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)]);
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

/* ---- Export pour Excel ---- */
if ($in && isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="participations-lactel.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $row = fn(array $r) => fputcsv($out, $r, ';', '"', '');
    $row(['N°', 'Date', 'Prénom', 'Nom', 'Adresse', 'Téléphone', 'Âge', 'Wilaya', 'Photo']);
    // Une cellule qui commence par = + - @ serait exécutée comme une formule.
    $safe = fn($s) => preg_match('/^[=+\-@]/', $s) ? "'" . $s : $s;
    $q = db()->prepare("SELECT * FROM participations $where ORDER BY id");
    $q->execute($args);
    foreach ($q as $r) {
        $row([$r['id'], $r['created_at'], $safe($r['first_name']), $safe($r['last_name']), $safe($r['address']),
            '="' . $r['phone'] . '"', $r['age'], $safe($r['wilaya']), $r['photo']]);
    }
    exit;
}

$rows = [];
$total = 0;
$page = 1;
$pages = 1;
if ($in) {
    $q = db()->prepare("SELECT COUNT(*) FROM participations $where");
    $q->execute($args);
    $total = (int) $q->fetchColumn();
    $pages = max(1, (int) ceil($total / 50));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    $q = db()->prepare("SELECT p.*, (SELECT COUNT(*) FROM participations d WHERE d.phone = p.phone) AS same_phone
        FROM participations p $where ORDER BY id DESC LIMIT 50 OFFSET " . ($page - 1) * 50);
    $q->execute($args);
    $rows = $q->fetchAll();
}
$link = fn(array $more) => '?' . http_build_query(array_filter(['from' => $from, 'to' => $to]) + $more);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Participations Lactel</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:16px/1.45 system-ui,sans-serif;color:#1d2160;background:#fff}
header{background:#0089ce;color:#fff;padding:14px 20px;display:flex;align-items:center;gap:16px}
header h1{font-size:22px;margin:0 auto 0 0}
main{padding:20px;max-width:1400px;margin:auto}
button,.btn{font:600 16px/1 system-ui,sans-serif;display:inline-block;border:0;border-radius:99px;background:#4f8a0a;color:#fff;padding:13px 20px;text-decoration:none;cursor:pointer}
header button{background:#00578f}
input{font:inherit;color:inherit;padding:9px 12px;border:2px solid #2ec4ff;border-radius:12px}
:focus-visible{outline:3px solid #272a90;outline-offset:2px}
.login{max-width:360px;margin:8vh auto;display:grid;gap:14px}
.login input{width:100%}
.bar{display:flex;flex-wrap:wrap;gap:14px;align-items:end;margin-bottom:18px}
.bar label{display:grid;gap:4px}
.scroll{overflow-x:auto}
table{border-collapse:collapse;width:100%}
th,td{text-align:left;padding:10px;border-bottom:1px solid #cfe6f6;vertical-align:middle}
th{background:#e6f4fc;white-space:nowrap}
td img{display:block;width:64px;height:64px;object-fit:cover;border-radius:10px;background:#e6f4fc}
.nw{white-space:nowrap}
.dup{color:#a3200f;font-size:14px;display:block}
.err{color:#a3200f;margin:0}
.pages{display:flex;gap:16px;align-items:center;margin-top:18px}
</style>
</head>
<body>
<?php if (!$hash): ?>
<main><h1>Administration fermée</h1><p>Choisissez d’abord un mot de passe avec la commande <code>php api/set-password.php</code>, lancée depuis le dossier du site.</p></main>
<?php elseif (!$in): ?>
<main><form class="login" method="post">
  <h1>Participations Lactel</h1>
  <input type="hidden" name="action" value="login">
  <label for="p">Mot de passe</label>
  <input id="p" type="password" name="password" autocomplete="current-password" required autofocus>
  <?php if ($error): ?><p class="err" role="alert"><?= $e($error) ?></p><?php endif ?>
  <button>Se connecter</button>
</form></main>
<?php else: ?>
<header><h1>Participations Lactel</h1>
  <form method="post"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>"><button>Se déconnecter</button></form>
</header>
<main>
  <form class="bar">
    <label>Du <input type="date" name="from" value="<?= $e($from) ?>"></label>
    <label>Au <input type="date" name="to" value="<?= $e($to) ?>"></label>
    <button>Filtrer</button>
    <a class="btn" href="<?= $e($link(['csv' => 1])) ?>">Exporter pour Excel</a>
    <strong><?= $total ?> participation<?= $total > 1 ? 's' : '' ?></strong>
  </form>
  <?php if (!$rows): ?><p>Aucune participation pour ces dates.</p><?php else: ?>
  <div class="scroll"><table>
    <tr><th>N°</th><th>Photo</th><th>Date</th><th>Prénom</th><th>Nom</th><th>Téléphone</th><th>Âge</th><th>Wilaya</th><th>Adresse</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= (int) $r['id'] ?></td>
      <td><a href="?photo=<?= (int) $r['id'] ?>" target="_blank" rel="noopener"><img src="?photo=<?= (int) $r['id'] ?>" loading="lazy" alt="Photo de la participation <?= (int) $r['id'] ?>"></a></td>
      <td class="nw"><?= $e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
      <td><bdi><?= $e($r['first_name']) ?></bdi></td>
      <td><bdi><?= $e($r['last_name']) ?></bdi></td>
      <td class="nw"><?= $e($r['phone']) ?><?php if ($r['same_phone'] > 1): ?><span class="dup"><?= (int) $r['same_phone'] ?> participations</span><?php endif ?></td>
      <td><?= (int) $r['age'] ?></td>
      <td><bdi><?= $e($r['wilaya']) ?></bdi></td>
      <td><bdi><?= $e($r['address']) ?></bdi></td>
    </tr>
    <?php endforeach ?>
  </table></div>
  <div class="pages">
    <?php if ($page > 1): ?><a href="<?= $e($link(['page' => $page - 1])) ?>">Page précédente</a><?php endif ?>
    <span>Page <?= $page ?> sur <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="<?= $e($link(['page' => $page + 1])) ?>">Page suivante</a><?php endif ?>
  </div>
  <?php endif ?>
</main>
<?php endif ?>
</body>
</html>
