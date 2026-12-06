<?php
// Validation des montants et des dates : refus net (jamais de correction silencieuse). SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/validation.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? mb_substr($d, 0, 400) : mb_substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 400))) . "\n"; if (!$c) $ko++; }
function rpc($tok, string $name, array $args = []): array { return Rpc::call($tok, $name, $args); }
function need($r, string $l) { if (empty($r['ok'])) { echo "ÉCHEC préparation : $l " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; exit(1); } return $r['data']; }
function msg(array $r): string { return $r['ok'] ?? false ? '' : (string)($r['error'] ?? ''); }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$rep = sys_get_temp_dir() . '/siraj_val_' . bin2hex(random_bytes(4)); mkdir($rep, 0775, true); $GLOBALS['SIRAJ_CONFIG']['data_dir'] = $rep;
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = need(rpc(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false]), 'login')['token'];
need(rpc($tk, 'ecoleCreate', [['code' => 'VAL', 'nom' => 'École Val', 'admin_email' => 'dir@val.dz', 'admin_password' => 'Mdp-val-12345', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-06-30']]), 'école');
$ad = need(rpc(null, 'login', ['dir@val.dz', 'Mdp-val-12345', 'VAL', false]), 'login dir')['token']; need(rpc($ad, 'cguAccept'), 'cgu');
$el = need(rpc($ad, 'eleveSave', [['prenom' => 'Alice', 'nom' => 'Benali', 'parent_nom' => 'Parent Val', 'parent_email' => 'p@val.dz', 'niveau' => '3AM']]), 'élève'); $eid = $el['eleve']['id'];
$boot = need(rpc($ad, 'boot'), 'boot');
ok('boot : liste des écritures (garde anti double-clic)', in_array('pay', $boot['ecritures'], true) && in_array('eleveSave', $boot['ecritures'], true) && !in_array('boot', $boot['ecritures'], true) && !in_array('eleves', $boot['ecritures'], true));
// paiements
$p = fn(array $o) => rpc($ad, 'pay', [['eleve_id' => $eid] + $o]);
foreach ([['-5', 'négatif'], ['abc', 'texte'], ['1e999', 'infini'], ['0', 'zéro'], ['', 'vide'], ['99999999', 'au-delà de 10 millions']] as [$v, $l]) ok("paiement refusé : $l", ($p(['montant' => $v, 'mode' => 'especes'])['ok'] ?? true) === false);
ok('date invalide refusée (au lieu d\'être remplacée par aujourd\'hui)', msg($p(['montant' => '1000', 'date' => '2026-02-30'])) === 'Date invalide' && msg($p(['montant' => '1000', 'date' => 'hier'])) === 'Date invalide');
ok('date absurde refusée', msg($p(['montant' => '1000', 'date' => '1900-01-01'])) === 'Date invalide' && msg($p(['montant' => '1000', 'date' => '2999-01-01'])) === 'Date invalide');
ok('date dans le futur refusée', msg($p(['montant' => '1000', 'date' => '2026-12-01'])) === 'Date dans le futur');
ok('paiement correct accepté (date vide = aujourd\'hui)', !empty($p(['montant' => '1 500,50', 'mode' => 'especes'])['ok']) && !empty($p(['montant' => '2000', 'date' => '2026-10-14'])['ok']));
$paiements = $pdo->query('SELECT COUNT(*) FROM `siraj_c_val_paiements`')->fetchColumn(); ok('seuls les 2 bons paiements sont écrits', (int)$paiements === 2, $paiements);
// dépenses
$d = fn(array $o) => rpc($ad, 'depenseSave', [$o + ['libelle' => 'Papier', 'categorie' => 'Divers']]);
ok('dépense : montant négatif / nul / énorme / texte refusés', ($d(['montant' => '-1'])['ok'] ?? true) === false && ($d(['montant' => '0'])['ok'] ?? true) === false && ($d(['montant' => '1e12'])['ok'] ?? true) === false && ($d(['montant' => 'x'])['ok'] ?? true) === false);
ok('dépense : date invalide refusée', msg($d(['montant' => '100', 'date' => '31/12/2026'])) === 'Date invalide');
ok('dépense correcte acceptée', !empty($d(['montant' => '1200', 'date' => '2026-10-10'])['ok']));
// groupes, professeurs
$g = fn(array $o) => rpc($ad, 'groupeSave', [$o + ['nom' => 'G', 'matiere' => 'Maths', 'niveau' => '3AM', 'capacite' => 10, 'debut' => '2026-10-01']]);
ok('groupe : tarif négatif ou énorme refusé', ($g(['tarif_session' => -1, 'tarif' => -1])['ok'] ?? true) === false && ($g(['tarif_session' => 4000, 'tarif' => 99999999999])['ok'] ?? true) === false);
ok('groupe : capacité et nombre de séances hors limites refusés', ($g(['tarif' => 4000, 'capacite' => 100000])['ok'] ?? true) === false && ($g(['tarif' => 4000, 'seances_session' => 0])['ok'] ?? true) === false && ($g(['tarif' => 4000, 'seances_session' => 5000])['ok'] ?? true) === false);
ok('groupe correct accepté', !empty($g(['tarif_session' => 4000, 'tarif' => 4000])['ok']), $g(['tarif_session' => 4000, 'tarif' => 4000]));
ok('professeur : taux négatif refusé', ($ad && (rpc($ad, 'userCreate', [['role' => 'prof', 'nom' => 'Prof', 'email' => 'p1@val.dz', 'mode_paie' => 'seance', 'taux' => -50]])['ok'] ?? true) === false));
ok('professeur : taux correct accepté', !empty(rpc($ad, 'userCreate', [['role' => 'prof', 'nom' => 'Prof', 'email' => 'p2@val.dz', 'mode_paie' => 'seance', 'taux' => 600]])['ok']));
// caisse
ok('caisse : montant compté négatif refusé', (rpc($ad, 'clotureCaisse', [['date' => '2026-10-15', 'compte' => -3]])['ok'] ?? false) === false);
echo "\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
