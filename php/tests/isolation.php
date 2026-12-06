<?php
// Isolation entre écoles : l'école A (directeur, prof, parent) appelle TOUTES les fonctions avec les identifiants de l'école B.
// Rien de B ne doit sortir, rien de B ne doit changer. SIRAJ_CONFIG=/tmp/siraj_test_config.php php tests/isolation.php
declare(strict_types=1);
putenv('SIRAJ_TODAY=2026-10-15');
require __DIR__ . '/../src/bootstrap.php';
$ko = 0; $n = 0;
function ok(string $l, bool $c, $d = ''): void { global $ko, $n; $n++; echo ($c ? 'ok    ' : 'ÉCHEC ') . $l . ($c ? '' : ' ' . (is_string($d) ? mb_substr($d, 0, 600) : mb_substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 600))) . "\n"; if (!$c) $ko++; }
function rpc($tok, string $name, array $args = []): array { return Rpc::call($tok, $name, $args); }
function need($r, string $l) { if (empty($r['ok'])) { echo "ÉCHEC préparation : $l " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n"; exit(1); } return $r['data']; }
$pdo = Store::pdo(); foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$rep = sys_get_temp_dir() . '/siraj_iso_' . bin2hex(random_bytes(4)); mkdir($rep, 0775, true); $GLOBALS['SIRAJ_CONFIG']['data_dir'] = $rep;
Setup::install('owner@test.dz', 'secret1', 'Éditeur');
$tk = need(rpc(null, 'login', ['owner@test.dz', 'secret1', 'ADMIN', false]), 'login éditeur')['token'];

/** Crée une école complète (directeur, prof, élève + parent, groupe, séances, paiement, annonce, dépense, message, fichier, évaluation, note) ; renvoie ses jetons. */
function peuple(string $tk, string $code, string $m): array {
    $pw = 'Mdp-' . $m . '-12345';
    need(rpc($tk, 'ecoleCreate', [['code' => $code, 'nom' => "École $m", 'admin_email' => "dir@$m.dz", 'admin_nom' => "Directeur $m", 'admin_password' => $pw, 'statut' => 'actif', 'plan' => 'mensuel', 'fin_licence' => '2027-06-30']]), "école $code");
    $ad = need(rpc(null, 'login', ["dir@$m.dz", $pw, $code, false]), "login $code")['token']; need(rpc($ad, 'cguAccept'), 'cgu');
    $prof = need(rpc($ad, 'userCreate', [['role' => 'prof', 'nom' => "Prof $m", 'email' => "prof@$m.dz", 'mode_paie' => 'seance', 'taux' => 500]]), 'prof'); $profId = $prof['user']['id'] ?? $prof['id'];
    $el = need(rpc($ad, 'eleveSave', [['prenom' => "Prenom$m", 'nom' => "Nom$m", 'parent_nom' => "Parent$m", 'parent_email' => "parent@$m.dz", 'niveau' => '3AM']]), 'élève');
    $gr = need(rpc($ad, 'groupeSave', [['nom' => "Groupe$m", 'matiere' => 'Maths', 'niveau' => '3AM', 'prof_id' => $profId, 'tarif_session' => 4000, 'seances_par_session' => 4, 'capacite' => 10, 'debut' => '2026-10-01']]), 'groupe');
    $gid = $gr['groupe']['id']; $eid = $el['eleve']['id'];
    need(rpc($ad, 'enroll', [['eleve_id' => $eid, 'groupe_id' => $gid]]), 'inscription'); need(rpc($ad, 'syncBilling'), 'facturation');
    need(rpc($ad, 'pay', [['eleve_id' => $eid, 'montant' => 2000, 'mode' => 'especes']]), 'paiement');
    need(rpc($ad, 'annonceCreate', [['titre' => "Annonce$m", 'texte' => "Texte secret $m", 'cible' => ['tous' => true]]]), 'annonce');
    need(rpc($ad, 'depenseSave', [['date' => '2026-10-10', 'libelle' => "Depense$m", 'montant' => 1500, 'categorie' => 'fournitures']]), 'dépense');
    need(rpc($ad, 'fileUpload', [['groupe_id' => $gid, 'nom' => "cours$m.txt", 'mime' => 'text/plain', 'base64' => base64_encode("contenu secret $m")]]), 'fichier');
    $cal = need(rpc($ad, 'calendar', ['2026-10-01', '2026-10-31']), 'calendrier'); $sid = $cal['seances'][0]['id'] ?? null;
    $pt = need(rpc(null, 'login', ["prof@$m.dz", $prof['password'], $code, false]), 'login prof')['token']; need(rpc($pt, 'cguAccept'), 'cgu prof');
    $par = Tenants::inClient(Tenants::find($code), function () use ($m) { foreach (Users::list() as $u) if ($u['role'] === 'parent') return $u; return null; });
    $pr = need(rpc($ad, 'userPassword', [$par['id'], 'Parent-' . $m . '-123']), 'mdp parent');
    $pa = need(rpc(null, 'login', ["parent@$m.dz", 'Parent-' . $m . '-123', $code, false]), 'login parent')['token']; need(rpc($pa, 'cguAccept'), 'cgu parent');
    if ($sid) { rpc($pt, 'appelMark', [$sid, [['eleve_id' => $eid, 'statut' => 'present']]]); rpc($pt, 'evalSave', [['groupe_id' => $gid, 'eleve_id' => $eid, 'titre' => "Contrôle$m", 'note' => 15, 'bareme' => 20]]); }
    rpc($pa, 'messageSend', [['a' => $profId, 'texte' => "Message secret $m", 'eleve_id' => $eid]]); rpc($ad, 'notesSave', [['groupe_id' => $gid, 'eleve_id' => $eid, 'texte' => "Note secrète $m"]]);
    return ['ad' => $ad, 'pt' => $pt, 'pa' => $pa, 'pw' => $pw];
}
$A = peuple($tk, 'ISOA', 'aaa'); $B = peuple($tk, 'ISOB', 'bbb');
$cB = Tenants::find('ISOB'); $cA = Tenants::find('ISOA');
// tous les identifiants de B (et noms de fichiers stockés) ; marqueurs textuels propres à B
$ids = []; Tenants::inClient($cB, function () use (&$ids) { foreach (CFG()['TABLES'] as $t => $cols) { Store::reset(); foreach (Store::readTable($t) as $r) foreach (['id', 'file_id'] as $k) if (isset($r[$k]) && $r[$k] !== '') $ids[$t . '.' . $k][] = $r[$k]; } });
$tousIds = []; foreach ($ids as $l) foreach (array_slice(array_unique($l), 0, 3) as $v) $tousIds[$v] = true; $tousIds = array_keys($tousIds);
$marq = ['bbb.dz', 'Prenombbb', 'Nombbb', 'Parentbbb', 'Groupebbb', 'secret bbb', 'secrète bbb', 'Annoncebbb', 'Depensebbb', 'Contrôlebbb', 'cours' . 'bbb', 'École bbb', 'Mdp-bbb'];
ok('préparation : ' . count($tousIds) . ' identifiants de l\'école B', count($tousIds) > 20);
$empreinteB = function () use ($pdo) { $h = ''; foreach ($pdo->query("SHOW TABLES LIKE 'siraj\\_c\\_isob\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) $h .= $t . md5(json_encode($pdo->query('SELECT * FROM `' . $t . '`')->fetchAll())); return md5($h); };
$fichiersB = function () use ($rep) { $h = ''; foreach (glob($rep . '/fichiers/ISOB/*') ?: [] as $f) $h .= basename($f) . md5((string)file_get_contents($f)); return md5($h); };
$avantB = $empreinteB(); $avantF = $fichiersB();

// 0. aucune fonction sans contrôle de rôle, hors liste justifiée
$hs = Rpc::handlers(); $sansRole = []; foreach ($hs as $nom => $h) if (empty($h['pub']) && empty($h['roles'])) $sansRole[] = $nom; sort($sansRole);
ok('seules les fonctions personnelles n\'ont pas de rôle déclaré', $sansRole === ['apropos', 'boot', 'commentaire', 'logout', 'passwordOwn', 'profileUpdate'] , $sansRole);
// 1. connexions croisées
ok('B refuse le directeur de A', empty(rpc(null, 'login', ['dir@aaa.dz', $A['pw'], 'ISOB', false])['ok']));
ok('A refuse le directeur de B', empty(rpc(null, 'login', ['dir@bbb.dz', $B['pw'], 'ISOA', false])['ok']));
ok('code d\'une école inconnue refusé', empty(rpc(null, 'login', ['dir@aaa.dz', $A['pw'], 'NOPE', false])['ok']));
$info = rpc(null, 'appInfo', ['ISOB']); ok('appInfo public : nom et thème seulement', !empty($info['ok']) && !str_contains(json_encode($info), 'bbb.dz'), $info);
// 2. fonctions de l'éditeur interdites aux écoles
$bad = []; foreach ($hs as $nom => $h) if (($h['roles'] ?? []) === ['owner']) foreach (['ad', 'pt', 'pa'] as $k) { $r = rpc($A[$k], $nom, []); if (!empty($r['ok']) || ($r['code'] ?? '') !== 'FORBIDDEN') $bad[] = "$k:$nom"; }
ok('fonctions de l\'éditeur : refusées au directeur, au prof et au parent', !$bad, $bad);
// 3. A appelle tout avec les identifiants de B
$formes = function ($x) { $o = []; foreach (['id', 'eleve_id', 'groupe_id', 'seance_id', 'prof_id', 'parent_id', 'user_id', 'file_id', 'paiement_id', 'echeance_id', 'thread_id', 'a', 'to', 'de', 'avec', 'groupe', 'eleve', 'cle', 'depense_id', 'annonce_id', 'demande_id'] as $k) $o[$k] = $x; $o['date'] = '2026-10-10'; $o['montant'] = 1; $o['texte'] = 'x'; $o['titre'] = 'x'; $o['statut'] = 'present'; return [[$x], [$x, $x], [$o], [$o, $o], [$x, $o], [$o, $x]]; };
$fuites = []; $appels = 0; $t0 = microtime(true);
foreach (['ad' => $tousIds, 'pt' => array_slice($tousIds, 0, 12), 'pa' => array_slice($tousIds, 0, 12)] as $role => $liste) {
    foreach ($hs as $nom => $h) {
        if (!empty($h['pub']) || ($h['roles'] ?? []) === ['owner'] || in_array($nom, ['logout', 'passwordOwn'], true)) continue; // logout / mot de passe : propres à la session testée
        foreach ($liste as $x) foreach ($formes($x) as $args) {
            $appels++; $r = rpc($A[$role], $nom, $args); $j = json_encode($r, JSON_UNESCAPED_UNICODE);
            foreach ($marq as $m) if (stripos($j, $m) !== false) { $fuites[] = "$role/$nom : « $m »"; break; }
            foreach ($tousIds as $id) if ($nom !== 'activiteList' && strlen($id) >= 8 && str_contains($j, $id) && !str_contains(json_encode($args), $id)) { $fuites[] = "$role/$nom : identifiant"; break; }
            if (count($fuites) > 15) break 4;
        }
    }
}
ok("$appels appels avec les identifiants de B : aucune donnée de B ne sort", !$fuites, array_slice(array_unique($fuites), 0, 8));
ok('aucune ligne de l\'école B modifiée', $empreinteB() === $avantB);
ok('aucun fichier de l\'école B modifié ou supprimé', $fichiersB() === $avantF);
ok('témoin : le détecteur voit bien les données de B quand c\'est B qui les demande', stripos(json_encode(rpc($B['ad'], 'eleves')), 'Prenombbb') !== false);
// 4. B fonctionne toujours, et A ne voit que ses propres élèves
$lst = need(rpc($B['ad'], 'eleves'), 'élèves B'); ok('l\'école B retrouve ses élèves', count($lst) === 1 && $lst[0]['prenom'] === 'Prenombbb', $lst);
$lst = need(rpc($A['ad'], 'eleves'), 'élèves A'); ok('l\'école A ne voit que les siens', count($lst) === 1 && $lst[0]['prenom'] === 'Prenomaaa', $lst);
$d = rpc($A['ad'], 'fileDownload', [$ids['Fichiers.file_id'][0] ?? 'x']); ok('télécharger un fichier de B : refusé', empty($d['ok']), $d);
$c = rpc($A['pa'], 'eleveDetail', [$ids['Eleves.id'][0] ?? 'x']); ok('un parent de A ne lit pas l\'élève de B', empty($c['ok']), $c);
// 5. les notifications et fils de discussion (stockés hors tables métier) restent cloisonnés
$inbox = json_encode(rpc($A['ad'], 'notifs')); ok('notifications de A sans trace de B', !str_contains($inbox, 'bbb'), $inbox);
$th = json_encode(rpc($A['pt'], 'threads')); ok('discussions de A sans trace de B', stripos($th, 'bbb') === false, $th);
echo "\n" . round(microtime(true) - $t0) . " s\n$n vérifications, $ko échec(s)\n"; exit($ko ? 1 : 0);
