<?php
// Choisit le mot de passe de l'administration. En ligne de commande uniquement :
//   php api/set-password.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib.php';

echo 'Nouveau mot de passe (12 caractères minimum) : ';
$p = rtrim((string) fgets(STDIN), "\r\n");
if (mb_strlen($p) < 12) {
    fwrite(STDERR, "Trop court, rien n'a été changé.\n");
    exit(1);
}
$hash = password_hash($p, PASSWORD_DEFAULT);
file_put_contents(data_path('admin.php'), '<?php' . "\nreturn " . var_export($hash, true) . ";\n", LOCK_EX);
echo "Mot de passe enregistré. Connectez-vous sur /admin/\n";
