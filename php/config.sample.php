<?php
// Copiez ce fichier en config.php (dossier privé de l'application) et renseignez-le. Ne jamais le publier.
return [
    'db' => ['host' => 'localhost', 'name' => 'base', 'user' => 'utilisateur', 'pass' => 'motdepasse'], // même base MySQL que Sijil possible
    'table_prefix' => 'siraj_',          // préfixe des tables (distinct de celui de Sijil)
    'timezone' => 'Africa/Algiers',
    'app_url' => 'https://siraj.jawladev.com', // adresse publique (sans / final)
    'mail_from' => 'Siraj <noreply@jawladev.com>',
    // 'smtp' => ['host' => '', 'port' => 587, 'user' => '', 'pass' => '', 'secure' => 'tls'],
    'data_dir' => __DIR__ . '/data',      // fichiers déposés (hors du site)
    'editeur' => ['nom' => 'Rayane M.', 'email' => '', 'tel' => ''],
    'cron_key' => 'changez-moi',
    'debug' => false,
];
