<?php
// Tâche planifiée : à lancer toutes les 15 minutes.
//   cPanel / hébergeur : */15 * * * *  php /chemin/vers/siraj/app/cron.php
//   ou par adresse : https://votre-domaine/siraj/app/cron.php?key=<cron_key de config.php> (si le dossier est accessible)
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli' && !hash_equals((string)conf('cron_key', ''), (string)($_GET['key'] ?? '')) ) { http_response_code(403); exit('Accès refusé'); }
try {
    if (Tenants::find(Demo::CODE)) Demo::ensureFresh(); // nouvelle journée : l'école de démonstration repart de zéro
    $faits = Tenants::pourChaque(fn($code) => Notify::tick());
    Store::setTenant('', ''); Cache::purge();
    $sauvegarde = null; try { $sauvegarde = Backup::automatique(); } catch (Throwable $e) { error_log('cron sauvegarde : ' . $e->getMessage()); }
    echo json_encode(['ok' => true, 'ecoles' => count($faits), 'sauvegardes' => count((array)$sauvegarde)]) . "\n";
} catch (Throwable $e) { error_log('cron : ' . $e->getMessage()); http_response_code(500); echo json_encode(['ok' => false, 'error' => $e->getMessage()]) . "\n"; }
