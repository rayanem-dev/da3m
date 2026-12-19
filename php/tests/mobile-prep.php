<?php
// Prépare une base d'essai pour tests/mobile-e2e.js : un éditeur et une école garnie (directeur, secrétaire, prof, parent). SIRAJ_CONFIG=… php tests/mobile-prep.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=' . (getenv('SIRAJ_TODAY') ?: '2026-10-15'));
require __DIR__ . '/../src/bootstrap.php';
function rpc($t, string $n, array $a = []): array { return Rpc::call($t, $n, $a); }
function need($r, string $l) { if (empty($r['ok'])) { fwrite(STDERR, "préparation : $l " . json_encode($r) . "\n"); exit(1); } return $r['data']; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('owner@test.dz', 'secret1', 'Éditeur'); $tk = need(rpc(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false]), 'owner')['token'];
need(rpc($tk, 'ecoleCreate', [['code' => 'MOB', 'nom' => 'École Mobile', 'admin_email' => 'dir@mob.dz', 'admin_nom' => 'Directrice Mobile', 'admin_password' => 'Mdp-mobile-1', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-06-30']]), 'école');
$ad = need(rpc(null, 'login', ['dir@mob.dz', 'Mdp-mobile-1', 'MOB', false]), 'dir')['token']; need(rpc($ad, 'cguAccept'), 'cgu');
$pw = fn($r) => $r['password']; $mk = fn($role, $nom, $email) => need(rpc($ad, 'userCreate', [['role' => $role, 'nom' => $nom, 'email' => $email, 'mode_paie' => 'seance', 'taux' => 500, 'droits' => ['eleves', 'paiements', 'groupes', 'planning']]]), $role);
$prof = $mk('prof', 'Prof Mobile', 'prof@mob.dz'); $sec = $mk('secretaire', 'Secrétaire Mobile', 'sec@mob.dz'); $profId = $prof['user']['id'] ?? $prof['id'];
need(rpc($ad, 'userPassword', [$prof['user']['id'] ?? $prof['id'], 'Mdp-mobile-1']), 'mdp prof'); need(rpc($ad, 'userPassword', [$sec['user']['id'] ?? $sec['id'], 'Mdp-mobile-1']), 'mdp sec');
$el = need(rpc($ad, 'eleveSave', [['prenom' => 'Amine', 'nom' => 'Benali', 'parent_nom' => 'Parent Benali', 'parent_email' => 'parent@mob.dz', 'niveau' => '3AM']]), 'élève');
$gr = need(rpc($ad, 'groupeSave', [['nom' => 'Maths 3AM', 'matiere' => 'Maths', 'niveau' => '3AM', 'prof_id' => $profId, 'tarif_session' => 4000, 'seances_par_session' => 4, 'capacite' => 10, 'debut' => '2026-10-01']]), 'groupe');
need(rpc($ad, 'enroll', [['eleve_id' => $el['eleve']['id'], 'groupe_id' => $gr['groupe']['id']]]), 'inscription'); need(rpc($ad, 'syncBilling'), 'facturation');
need(rpc($ad, 'pay', [['eleve_id' => $el['eleve']['id'], 'montant' => 2000, 'mode' => 'especes']]), 'paiement');
need(rpc($ad, 'annonceCreate', [['titre' => 'Rentrée', 'texte' => 'Bienvenue à tous', 'cible' => ['tous' => true]]]), 'annonce');
$par = Tenants::inClient(Tenants::find('MOB'), function () { foreach (Users::list() as $u) if ($u['role'] === 'parent') return $u; }); need(rpc($ad, 'userPassword', [$par['id'], 'Mdp-mobile-1']), 'mdp parent');
foreach (['sec@mob.dz', 'prof@mob.dz', 'parent@mob.dz'] as $e) { $t = need(rpc(null, 'login', [$e, 'Mdp-mobile-1', 'MOB', false]), "login $e")['token']; need(rpc($t, 'cguAccept'), "cgu $e"); }
rpc($ad, 'paramsSet', [['nom' => 'École Mobile']]); Sauvegardes::creer('MOB', 'manuelle'); Sauvegardes::creer('MOB', 'auto'); echo "prêt\n";
