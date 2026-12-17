<?php
// Réglages du backend. Ce fichier n'affiche rien s'il est ouvert dans un navigateur.

$data = dirname(__DIR__) . '/data';   // Idéalement, un dossier hors du site public.

return [
    'data_dir' => $data,

    // SQLite : aucun réglage à faire, le fichier est créé tout seul.
    'db_dsn'  => 'sqlite:' . $data . '/participations.sqlite',
    'db_user' => null,
    'db_pass' => null,

    // MySQL : n'écrivez pas le mot de passe ici, ce fichier est publié avec le code.
    // Créez api/config.local.php (ignoré par Git) avec :
    // <?php
    // return [
    // 'db_dsn'  => 'mysql:host=localhost;dbname=NOM_DE_LA_BASE;charset=utf8mb4',
    // 'db_user' => 'UTILISATEUR',
    // 'db_pass' => 'MOT_DE_PASSE',
    // ];

    'timezone'       => 'Africa/Algiers',
    'max_photo_mb'   => 8,
    // Par adresse IP et par heure. Assez haut, car les opérateurs mobiles
    // partagent une même adresse entre beaucoup d'abonnés.
    'max_per_hour'   => 60,
];
