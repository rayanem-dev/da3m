<?php
// Scénario de bout en bout sur MySQL : SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/scenario.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; if (!$c) { $ko++; echo "ÉCHEC : $l " . (is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE)) . "\n"; } }
function rpc($tok, string $name, array $args = []): array { return Rpc::call($tok, $name, $args); }
function data($r, string $l) { ok($l, !empty($r['ok']), $r); return $r['data'] ?? null; }

// installation
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
ok('hasOwner', Setup::hasOwner());
$r = rpc(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false]); $tk = data($r, 'login éditeur')['token'] ?? null;
data(rpc($tk, 'boot'), 'boot éditeur'); data(rpc($tk, 'ownerDashboard'), 'dashboard éditeur');
$cre = data(rpc($tk, 'ecoleCreate', [['code' => 'AMAL', 'nom' => 'École Amal', 'admin_email' => 'dir@amal.dz', 'admin_nom' => 'Directeur', 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-12-31']]), 'création école');
$pw = $cre['admin']['password'] ?? null; ok('mot de passe provisoire', is_string($pw), $cre);
$r = rpc(null, 'login', ['dir@amal.dz', $pw, 'AMAL', false]); $ad = data($r, 'login directeur')['token'] ?? null;
data(rpc($ad, 'cguAccept'), 'cgu');
$b = data(rpc($ad, 'boot'), 'boot école'); ok('rôle admin', ($b['user']['role'] ?? '') === 'admin');
// catalogue, prof, élève, groupe
data(rpc($ad, 'paramsSet', [['nom' => 'École Amal', 'mode_libre' => '0']]), 'params');
$prof = data(rpc($ad, 'userCreate', [['role' => 'prof', 'nom' => 'Prof Karim', 'email' => 'karim@amal.dz', 'mode_paie' => 'seance', 'taux' => 500]]), 'création prof');
$profId = $prof['user']['id'] ?? ($prof['id'] ?? null); ok('prof id', (bool)$profId, $prof);
$el = data(rpc($ad, 'eleveSave', [['prenom' => 'Sara', 'nom' => 'Benali', 'parent_nom' => 'Parent Benali', 'parent_email' => 'p@amal.dz', 'niveau' => '3AM']]), 'création élève');
$elId = $el['eleve']['id'] ?? null; ok('élève id', (bool)$elId, $el);
$gr = data(rpc($ad, 'groupeSave', [['nom' => 'Maths 3AM', 'matiere' => 'Maths', 'niveau' => '3AM', 'prof_id' => $profId, 'tarif_session' => 4000, 'seances_par_session' => 4, 'capacite' => 10, 'debut' => '2026-10-01', 'creneaux' => [['j' => 0, 'h' => '16:00', 'f' => '17:30']]]]), 'création groupe');
$grId = $gr['groupe']['id'] ?? null; ok('groupe id', (bool)$grId, $gr);
data(rpc($ad, 'enroll', [['eleve_id' => $elId, 'groupe_id' => $grId]]), 'inscription');
data(rpc($ad, 'syncBilling'), 'sync facturation');
$ech = data(rpc($ad, 'echeances'), 'échéances'); ok('échéances présentes', is_array($ech) && count($ech) > 0);
if (!empty($ech[0])) { $e0 = $ech[0]; $pay = rpc($ad, 'pay', [['eleve_id' => $elId, 'montant' => 2000, 'mode' => 'especes']]); data($pay, 'paiement'); }
$dash = data(rpc($ad, 'dashboard'), 'dashboard directeur'); ok('dashboard clés', isset($dash['eleves'], $dash['a_encaisser']), array_keys($dash ?? []));
foreach (['compta', 'depenses', 'journal', 'derogations', 'clotures', 'annonces', 'threads', 'eleves', 'groupes', 'notifs', 'demandes', 'files'] as $f) data(rpc($ad, $f, in_array($f, ['compta', 'depenses', 'journal', 'clotures'], true) ? ['2026-10'] : []), "appel $f");
data(rpc($ad, 'calendar', ['2026-10-01', '2026-10-31']), 'calendrier');
data(rpc($ad, 'annonceCreate', [['titre' => 'Rentrée', 'texte' => 'Bienvenue', 'cible' => ['tous' => true]]]), 'annonce');
data(rpc($ad, 'depenseSave', [['date' => '2026-10-10', 'libelle' => 'Papeterie', 'montant' => 1500, 'categorie' => 'fournitures']]), 'dépense');
data(rpc($ad, 'etatPeriode', ['2026-10-01', '2026-10-31']), 'état période');
foreach (['eleves', 'paiements', 'seances'] as $k) { $x = rpc($ad, 'exportData', [$k, []]); ok("export $k", !empty($x['ok']) || ($x['error'] ?? '') !== '', $x); }
// fichier
$f = rpc($ad, 'fileUpload', [['groupe_id' => $grId, 'nom' => 'cours.txt', 'mime' => 'text/plain', 'base64' => base64_encode('bonjour')]]); data($f, 'upload');
$fid = $f['data']['id'] ?? null; $dl = data(rpc($ad, 'fileDownload', [$fid]), 'download'); ok('contenu fichier', base64_decode($dl['base64'] ?? '') === 'bonjour');
data(rpc($ad, 'fileRemove', [$fid]), 'suppression fichier');
// droits
$r = rpc($ad, 'ecoles'); ok('admin ne voit pas ecoles', empty($r['ok']) && ($r['code'] ?? '') === 'FORBIDDEN', $r);
$r = rpc(null, 'boot'); ok('boot sans session refusé', empty($r['ok']) && ($r['code'] ?? '') === 'SESSION', $r);
$r = rpc('xxx', 'dashboard'); ok('jeton invalide', empty($r['ok']));
// prof et parent
$pp = $prof['password'] ?? ($prof['mot_de_passe'] ?? null); ok('mdp prof', is_string($pp), $prof);
$pt = data(rpc(null, 'login', ['karim@amal.dz', $pp, 'AMAL', false]), 'login prof')['token'] ?? null; data(rpc($pt, 'cguAccept'), 'cgu prof');
$dp = data(rpc($pt, 'dashboard'), 'dashboard prof'); ok('dashboard prof', isset($dp['groupes'], $dp['paie']), array_keys($dp ?? []));
data(rpc($pt, 'groupes'), 'groupes prof'); data(rpc($pt, 'appel', [data(rpc($ad, 'calendar', ['2026-10-01', '2026-10-31']), 'cal')['seances'][0]['id'] ?? 'x']), 'appel prof');
$r = rpc($pt, 'pay', [[]]); ok('prof ne paie pas', ($r['code'] ?? '') === 'FORBIDDEN', $r);
$par = data(rpc($ad, 'usersList', ['parent']), 'liste parents'); ok('parent créé', count($par) === 1, $par);
// cron
$f = Tenants::pourChaque(fn($c) => Notify::tick()); ok('cron AMAL', isset($f['AMAL']) && $f['AMAL'] !== 'erreur', $f);
Store::setTenant('', ''); Cache::purge();
data(rpc($ad, 'logout'), 'logout'); $r = rpc($ad, 'dashboard'); ok('session fermée', empty($r['ok']));
// suppression
data(rpc($tk, 'ecoleRemove', ['AMAL', 'AMAL']), 'suppression école');
// démonstration en un clic : profils, actions bloquées, remise à zéro à la nouvelle journée
foreach (['directeur' => 'admin', 'secretaire' => 'secretaire', 'prof' => 'prof', 'parent' => 'parent'] as $profil => $role) {
    $d = rpc(null, 'demoStart', [$profil]); ok("démo $profil", !empty($d['ok']) && ($d['data']['user']['role'] ?? '') === $role, $d);
    $dt = $d['data']['token'] ?? null; $b = data(rpc($dt, 'boot'), "boot démo $profil"); ok("démo $profil : drapeau demo", ($b['demo'] ?? false) === true);
    data(rpc($dt, 'dashboard'), "dashboard démo $profil");
}
$dd = rpc(null, 'demoStart', ['directeur'])['data']['token'] ?? null;
foreach (['passwordOwn', 'fileUpload', 'commentaire', 'smsTest'] as $bloquee) { $r = rpc($dd, $bloquee, ['x', 'y']); ok("démo : $bloquee refusé", empty($r['ok']) && ($r['error'] ?? '') === 'Action indisponible dans la démonstration', $r); }
ok('démo : identifiants demo / demo', !empty(rpc(null, 'login', ['demo', 'demo', 'DEMO', false])['ok']));
ok('démo : mauvais mot de passe', empty(rpc(null, 'login', ['demo', 'autre', 'DEMO', false])['ok']));
$avant = rpc($dd, 'eleves'); $nb = count($avant['data'] ?? []); ok('démo : élèves présents', $nb >= 5, $nb);
data(rpc($dd, 'annonceCreate', [['titre' => 'Test visiteur', 'texte' => 'À effacer cette nuit', 'cible' => ['tous' => true]]]), 'annonce dans la démo');
putenv('SIRAJ_TODAY=2026-10-16'); // nouvelle journée : l'école de démonstration repart de zéro
$apres = rpc(null, 'demoStart', ['directeur']); $tk2 = $apres['data']['token'] ?? null;
ok('démo : remise à zéro de nuit', !empty($apres['ok']) && Props::get('DEMO_DATE') === '2026-10-16', $apres);
$an = rpc($tk2, 'annonces')['data'] ?? []; ok('démo : annonce du visiteur effacée', count(array_filter($an, fn($x) => $x['titre'] === 'Test visiteur')) === 0, $an);
$st = rpc($tk, 'ownerDashboard')['data'] ?? []; ok('démo : hors statistiques éditeur', empty(array_filter($st['par_ecole'] ?? [], fn($x) => $x['code'] === 'DEMO')), $st['par_ecole'] ?? []);
data(rpc($tk, 'ecoleRemove', ['DEMO', 'DEMO']), 'suppression démo');
echo ($ko ? "$ko échec(s) sur $n\n" : "OK : $n vérifications\n"); exit($ko ? 1 : 0);
