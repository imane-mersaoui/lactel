<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set(config('timezone'));

function config(string $key): mixed
{
    static $c;
    if ($c === null) {
        $c = require __DIR__ . '/config.php';
        $local = __DIR__ . '/config.local.php';   // Réglages privés, jamais publiés.
        if (is_file($local)) {
            $c = array_merge($c, require $local);
        }
    }
    return $c[$key];
}

/** Chemin dans le dossier privé, créé et fermé au public à la première utilisation. */
function data_path(string $name = ''): string
{
    $dir = config('data_dir');
    if (!is_dir($dir . '/photos') && !@mkdir($dir . '/photos', 0750, true) && !is_dir($dir . '/photos')) {
        throw new RuntimeException("Dossier non accessible en écriture : $dir");
    }
    if (!is_file($dir . '/.htaccess')) {
        file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir . '/' . $name;
}

function db(): PDO
{
    static $pdo;
    if ($pdo) {
        return $pdo;
    }
    data_path();
    $pdo = new PDO(config('db_dsn'), config('db_user'), config('db_pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if (!$mysql) {
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    $id = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS participations (
        id $id,
        created_at DATETIME NOT NULL,
        first_name VARCHAR(80) NOT NULL,
        last_name VARCHAR(80) NOT NULL,
        address VARCHAR(255) NOT NULL,
        phone VARCHAR(10) NOT NULL,
        age INT NOT NULL,
        wilaya VARCHAR(80) NOT NULL,
        photo VARCHAR(40) NOT NULL
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS hits (
        id $id,
        kind VARCHAR(10) NOT NULL,
        ip_hash CHAR(64) NOT NULL,
        at INT NOT NULL
    )$end");
    return $pdo;
}

/** L'adresse IP n'est jamais enregistrée en clair. */
function ip_hash(): string
{
    $file = data_path('secret.php');
    if (!is_file($file)) {
        file_put_contents($file, "<?php\nreturn '" . bin2hex(random_bytes(32)) . "';\n", LOCK_EX);
    }
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', require $file);
}

function too_many(string $kind, int $max, int $seconds): bool
{
    db()->prepare('DELETE FROM hits WHERE at < ?')->execute([time() - 86400]);
    $q = db()->prepare('SELECT COUNT(*) FROM hits WHERE kind = ? AND ip_hash = ? AND at > ?');
    $q->execute([$kind, ip_hash(), time() - $seconds]);
    return (int) $q->fetchColumn() >= $max;
}

function hit(string $kind): void
{
    db()->prepare('INSERT INTO hits (kind, ip_hash, at) VALUES (?, ?, ?)')->execute([$kind, ip_hash(), time()]);
}
