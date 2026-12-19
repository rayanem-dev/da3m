<?php
/** Dispatcher d'appels de l'interface (miroir de Main.gs : HANDLERS, boot_, dashboard_). */
final class Rpc {
    const STAFF = ['admin', 'secretaire'];
    const ALL = ['admin', 'secretaire', 'prof', 'parent'];
    /** L'école de la session en cours (ligne de l'annuaire). */
    private static function ecoleCourante(): array { $c = Tenants::find(Store::tenantCode()); if (!$c || $c['classeur_id'] === '') throw httpErr('École introuvable'); return $c; }
    /** Gestes qui modifient l'école hors du verrou habituel : refusés en lecture seule (licence expirée) et pendant la démonstration. */
    /** État affiché par les écrans (éditeur : tout ; direction : son espace seulement). */
    private static function sauvEtat(?string $code): array {
        $esp = Sauvegardes::espaces(); $liste = [];
        foreach (Sauvegardes::lister($code) as $m) $liste[] = ['nom' => $m['id'], 'date' => $m['date'], 'taille' => $m['taille'], 'type' => $m['type'], 'garde' => $m['garde'], 'ecole' => $m['espace'], 'ecole_nom' => $esp[$m['espace']]['nom'] ?? $m['espace']];
        $auto = array_values(array_filter($liste, fn($b) => $b['type'] === 'auto'));
        $r = ['liste' => $liste, 'pret' => true, 'age_heures' => $auto ? max(0, (int)floor((time() - strtotime($auto[0]['date'])) / 3600)) : null, 'prochaine' => Sauvegardes::prochaine()];
        if ($code === null) $r['ecoles'] = array_values(array_map(fn($e) => ['code' => $e['code'], 'nom' => $e['nom']], $esp));
        else $r['ecole_nom'] = $esp[strtoupper($code)]['nom'] ?? $code;
        return $r;
    }
    private static function ecritureEcole(): void { if (Tenants::$lectureSeule) throw httpErr("Licence expirée : l'école est en lecture seule. Contactez l'éditeur pour la renouveler", 'LECTURE_SEULE'); }
    const CGU_LIBRES = ['boot', 'cguAccept', 'logout', 'appInfo', 'apropos', 'passwordOwn', 'profileUpdate'];

    private static function cmpDebut(array $a, array $b): int { return $a['debut'] < $b['debut'] ? -1 : 1; }

    public static function boot(array $u): array {
        $p = Params::pub(Params::get()); $own = $u['role'] === 'owner';
        $cat = $own ? ['niveaux' => [], 'matieres' => [], 'salles' => []] : Catalog::all();
        $params = $own ? (object)[] : (Users::isStaff($u) ? $p : array_intersect_key($p, array_flip(['relance_jours', 'absence_regle', 'vacances_liste', 'mode_libre', 'sms_actif', 'sms_types'])));
        return ['user' => Users::pub($u), 'owner' => Tenants::isOwner($u), 'editeur' => Tenants::isPublisher($u), 'code' => Store::tenantCode(), 'demo' => Demo::actif(),
            'ecole' => ['nom' => $p['nom'], 'theme' => $p['theme'], 'logo' => $p['logo'], 'langue' => $p['langue'], 'ville' => $p['ville']], 'params' => $params, 'catalog' => $cat,
            'php' => true, 'ecritures' => array_keys(array_filter(self::handlers(), fn($h) => !empty($h['write']))), 'version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT'], 'shell' => CFG()['APP_SHELL_URL'], 'non_lues' => $own ? 0 : Notify::unread($u), 'messages_non_lus' => $own ? 0 : Messages::unread($u),
            'licence' => Tenants::licenceAlerte(), 'droits_liste' => CFG()['DROITS']];
    }

    public static function dashboard(array $u): array {
        $today = Dates::today(); $out = ['role' => $u['role'], 'today' => $today];
        $seances = Seances::between($u, $today, Dates::addDays($today, 7));
        $out['aujourdhui'] = array_values(array_filter($seances, fn($s) => $s['date'] === $today));
        $out['semaine'] = array_slice(array_values(array_filter($seances, fn($s) => $s['date'] > $today)), 0, 8);
        $out['annonces'] = array_slice(Annonces::list($u), 0, 4);
        $out['non_lues'] = Notify::unread($u); $out['messages_non_lus'] = Messages::unread($u);
        $actifs = fn(array $l, ?string $role = null) => count(array_filter($l, fn($x) => $x['actif'] === '1' && ($role === null || $x['role'] === $role)));
        if (Users::isStaff($u)) {
            $users = Users::list();
            $out['eleves'] = $actifs(Students::list()); $out['profs'] = $actifs($users, 'prof'); $out['groupes'] = $actifs(Groups::list()); $out['parents'] = $actifs($users, 'parent');
            $out['invites_en_attente'] = count(array_filter($users, fn($x) => $x['actif'] === '1' && $x['invite'] === '1' && $x['role'] !== 'admin'));
            if (Users::has($u, 'planning')) $out['demandes_en_attente'] = count(array_filter(Store::readTable('Demandes'), fn($d) => $d['statut'] === 'attente'));
            if (Users::has($u, 'paiements')) {
                $tot = 0; $ret = 0; $nb = 0; foreach (Billing::soldes() as $s) { $tot += $s['reste']; $ret += $s['retard']; if ($s['retard'] > 0) $nb++; }
                $out['a_encaisser'] = $tot; $out['en_retard'] = $ret; $out['nb_retards'] = $nb;
            }
            if (Users::has($u, 'compta')) {
                $m = substr($today, 0, 7); $out['finance'] = Accounting::sante($u);
                $out['encaisse_mois'] = array_reduce(Store::readTable('Paiements'), fn($t, $p) => $t + ($p['annule'] !== '1' && substr($p['date'], 0, 7) === $m ? (float)$p['montant'] : 0), 0);
            }
            if (Users::has($u, 'paiements') && $u['role'] !== 'admin') $out['ma_caisse'] = Caisse::mine($u);
            $out['derogations_en_attente'] = Caisse::pending($u); $out['mes_derogations'] = $u['role'] === 'admin' ? [] : array_slice(Caisse::list($u), 0, 5);
            $min = Dates::addDays($today, -7);
            $out['sans_appel'] = count(array_filter(Seances::list(), fn($x) => $x['date'] < $today && $x['statut'] === 'prevue' && $x['date'] >= $min));
            $out['licence'] = Tenants::licenceAlerte();
        } elseif ($u['role'] === 'prof') {
            $min = Dates::addDays($today, -7);
            $out['groupes'] = Groups::summaries($u); $out['demandes'] = array_slice(Seances::demandes($u), 0, 5);
            $out['sans_appel'] = count(array_filter(Seances::list(), fn($x) => $x['prof_id'] === $u['id'] && $x['date'] < $today && $x['statut'] === 'prevue' && $x['date'] >= $min));
            $out['paie'] = Accounting::profView($u, substr($today, 0, 7));
        } elseif ($u['role'] === 'parent') {
            $sol = Billing::soldes(); $kids = Students::visible($u); $all = Billing::decorate(array_column($kids, 'id'));
            $out['enfants'] = array_map(function ($e) use ($sol, $all) {
                $d = array_values(array_filter($all, fn($x) => $x['eleve_id'] === $e['id'] && $x['reste'] > 0)); usort($d, [self::class, 'cmpDebut']);
                return ['id' => $e['id'], 'nom' => $e['prenom'] ?: $e['nom'], 'nom_complet' => Students::full($e), 'reste' => ($sol[$e['id']] ?? ['reste' => 0])['reste'], 'retard' => ($sol[$e['id']] ?? ['retard' => 0])['retard'], 'prochaine' => $d[0] ?? null];
            }, $kids);
            $out['reste_total'] = array_reduce($out['enfants'], fn($t, $k) => $t + $k['reste'], 0);
        }
        return $out;
    }

    private static function icalUrl(array $u): array {
        $tok = Users::icalToken($u); $base = rtrim((string)conf('app_url', ''), '/') . '/api.php';
        return ['token' => $tok, 'url' => $base . '?ical=' . rawurlencode($tok)];
    }

    public static function handlers(): array {
        $S = self::STAFF; $A = self::ALL; $PAS = ['prof', 'admin', 'secretaire']; $AP = ['admin', 'secretaire', 'prof']; $AM = ['admin', 'secretaire', 'prof', 'parent']; $O = ['owner']; $F = ['admin', 'secretaire', 'parent'];
        return [
            'appInfo' => ['pub' => true, 'fn' => function ($u, $a) {
                $base = ['version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT'], 'shell' => CFG()['APP_SHELL_URL'], 'themes' => Themes::LIST];
                if (empty($a[0])) return $base;
                $t = Tenants::use($a[0]);
                if (!empty($t['master'])) { $base['ecole'] = ['nom' => 'Siraj', 'theme' => 'nuit', 'logo' => '', 'langue' => 'fr']; $base['master'] = true; return $base; }
                $p = Params::get(); $base['ecole'] = ['nom' => $p['nom'], 'theme' => $p['theme'], 'logo' => $p['logo'], 'langue' => $p['langue'], 'ville' => $p['ville']]; $base['code'] = $t['code']; return $base;
            }],
            'demoStart' => ['pub' => true, 'fn' => fn($u, $a) => Demo::start($a[0] ?? null)],
            'login' => ['pub' => true, 'fn' => fn($u, $a) => Auth::login($a[0] ?? null, $a[1] ?? null, $a[2] ?? null, $a[3] ?? null)],
            'resume' => ['pub' => true, 'fn' => fn($u, $a) => Auth::resume($a[0] ?? null)],
            'forget' => ['pub' => true, 'fn' => fn($u, $a) => Auth::forget($a[0] ?? null)],
            'passwordForgot' => ['pub' => true, 'fn' => fn($u, $a) => Auth::forgot($a[0] ?? null, $a[1] ?? null)],
            'passwordReset' => ['pub' => true, 'write' => true, 'fn' => fn($u, $a) => Auth::resetPassword($a[0] ?? null, $a[1] ?? null, $a[2] ?? null, $a[3] ?? null)],
            'cguAccept' => ['roles' => $A, 'write' => true, 'fn' => function ($u) { if (!empty($u['_support'])) throw httpErr('Accès refusé', 'FORBIDDEN'); return Users::accept($u); }],
            'logout' => ['fn' => function ($u, $a, $token) { Auth::logout($token); return true; }],
            'boot' => ['fn' => fn($u) => self::boot($u)],
            'dashboard' => ['roles' => $A, 'fn' => fn($u) => self::dashboard($u)],
            'passwordOwn' => ['write' => true, 'fn' => function ($u, $a) { Users::changeOwnPassword($u, $a[0] ?? null, $a[1] ?? null); return true; }],
            'profileUpdate' => ['write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; $patch = []; foreach (['nom', 'email', 'tel', 'langue', 'notif_off', 'canaux'] as $k) if (is_array($o) && array_key_exists($k, $o)) $patch[$k] = $o[$k]; return Users::update($u, $u['id'], $patch); }],
            'icalLink' => ['roles' => $A, 'fn' => fn($u) => self::icalUrl($u)],
            'apropos' => ['fn' => fn($u) => Tenants::apropos($u)],
            'commentaire' => ['write' => true, 'fn' => fn($u, $a) => Tenants::commentaire($u, $a[0] ?? null)],
            'notifs' => ['roles' => $A, 'fn' => fn($u) => Notify::inbox($u, 80)],
            'notifsRead' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Notify::markRead($u, $a[0] ?? null)],
            'calendar' => ['roles' => $A, 'fn' => fn($u, $a) => Seances::calendar($u, $a[0] ?? null, $a[1] ?? null)],
            // ----- éditeur -----
            'ownerDashboard' => ['roles' => $O, 'fn' => fn($u) => Tenants::dashboard($u)],
            'ecoles' => ['roles' => $O, 'fn' => fn($u) => Tenants::clients($u)],
            'ecoleCreate' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Tenants::create($u, $a[0] ?? null)],
            'ecoleUpdate' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Tenants::update($u, $a[0] ?? null, $a[1] ?? null)],
            'ecoleRenew' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Tenants::renew($u, $a[0] ?? null)],
            'ecoleRemove' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Tenants::remove($u, $a[0] ?? null, $a[1] ?? null)],
            'ecoleTest' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::test($u, $a[0] ?? null)],
            'ecoleAccess' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::access($u, $a[0] ?? null, $a[1] ?? null)],
            'ecoleUsers' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::users($u, $a[0] ?? null)],
            'ecoleAdmins' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::admins($u, $a[0] ?? null)],
            'ecoleAdminUpdate' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Tenants::adminUpdate($u, $a[0] ?? null, $a[1] ?? [])],
            'activityAll' => ['roles' => $O, 'fn' => fn($u) => ['ecoles' => Tenants::activityAll($u), 'journal' => Auth::journal()]],
            'prospectsList' => ['roles' => $O, 'fn' => fn($u) => Prospects::list($u)],
            'prospectUpdate' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Prospects::update($u, $a[0] ?? null, $a[1] ?? null)],
            'prospectConvert' => ['roles' => $O, 'write' => true, 'fn' => fn($u, $a) => Prospects::convertir($u, $a[0] ?? null, $a[1] ?? [])],
            'contactGet' => ['roles' => $O, 'fn' => fn() => Tenants::contact()],
            'contactSet' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::setContact($u, $a[0] ?? null)],
            'messageEnvoyer' => ['roles' => $O, 'fn' => fn($u, $a) => Tenants::envoyerMessage($u, $a[0] ?? null, $a[1] ?? null, $a[2] ?? null)],
            // Sur l'hébergement PHP, la tâche planifiée est une tâche cron du serveur (cron.php) : pas de déclencheur à installer depuis l'interface.
            'triggersStatus' => ['roles' => $O, 'fn' => fn() => ['actif' => true, 'cron' => true]],
            'triggersInstall' => ['roles' => $O, 'fn' => fn() => ['actif' => true, 'cron' => true]],
            // ----- réglages -----
            // sauvegardes : brique commune `lib/sauvegardes` (cœur Sauvegardes.php) ; l'éditeur voit tous les espaces, la direction SON école seulement
            'backupState' => ['roles' => $O, 'fn' => fn() => self::sauvEtat(null)],
            'backupCreate' => ['roles' => $O, 'fn' => function ($u, $a) {
                $code = trim((string)($a[0] ?? ''));   // vide = tous les espaces ; sinon le code d'un espace
                foreach ($code === '' ? array_keys(Sauvegardes::espaces()) : [Tenants::normCode($code)] as $c) Sauvegardes::creer((string)$c, 'manuelle', (string)($u['nom'] ?? ''));
                Activite::trace($u, 'backupCreate', []); return self::sauvEtat(null); }],
            'backupDownload' => ['roles' => $O, 'fn' => fn($u, $a) => Sauvegardes::fichier((string)($a[0] ?? ''), Sauvegardes::trouver((string)($a[0] ?? ''))['espace'])],
            'backupDelete' => ['roles' => $O, 'fn' => function ($u, $a) { $id = (string)($a[0] ?? ''); Sauvegardes::supprimer($id, Sauvegardes::trouver($id)['espace']); Activite::trace($u, 'backupDelete', []); return self::sauvEtat(null); }],
            'backupRestore' => ['roles' => $O, 'fn' => function ($u, $a) {   // UNE entreprise à la fois, nom retapé ; le cœur refuse tout fichier d'un autre espace
                $id = (string)($a[0] ?? ''); $esp = Sauvegardes::trouver($id)['espace']; $c = Tenants::find($esp);
                $r = $c ? Tenants::inClient($c, fn() => Sauvegardes::restaurer($id, $esp, (string)($a[1] ?? ''), (string)($u['nom'] ?? ''))) : Sauvegardes::restaurer($id, $esp, (string)($a[1] ?? ''), (string)($u['nom'] ?? ''));
                if ($c) Cache::remove('ST_' . $c['code']);
                Store::setTenant('', ''); Activite::trace($u, 'backupRestore', []); return $r; }],
            // direction : SON espace uniquement (jamais celui d'une autre école ni l'éditeur)
            'schoolBackupState' => ['roles' => ['admin'], 'fn' => fn($u) => self::sauvEtat(Store::tenantCode())],
            'schoolBackupCreate' => ['roles' => ['admin'], 'fn' => function ($u) { self::ecritureEcole(); Sauvegardes::creer(Store::tenantCode(), 'manuelle', (string)($u['nom'] ?? '')); Activite::trace($u, 'backupCreate', []); return self::sauvEtat(Store::tenantCode()); }],
            'schoolBackupDownload' => ['roles' => ['admin'], 'fn' => fn($u, $a) => Sauvegardes::fichier((string)($a[0] ?? ''), Store::tenantCode())],
            'schoolBackupDelete' => ['roles' => ['admin'], 'fn' => function ($u, $a) { Sauvegardes::supprimer((string)($a[0] ?? ''), Store::tenantCode()); Activite::trace($u, 'backupDelete', []); return self::sauvEtat(Store::tenantCode()); }],
            'schoolBackupRestore' => ['roles' => ['admin'], 'fn' => function ($u, $a) { self::ecritureEcole(); $r = Sauvegardes::restaurer((string)($a[0] ?? ''), Store::tenantCode(), (string)($a[1] ?? ''), (string)($u['nom'] ?? '')); Cache::remove('ST_' . Store::tenantCode()); Activite::trace($u, 'backupRestore', []); return $r; }],
            'mailDiag' => ['roles' => $O, 'fn' => fn($u, $a) => ['controles' => Mail::diag(!empty($a[0]))]],
            'mailTest' => ['roles' => $O, 'fn' => fn($u, $a) => Mail::essai((string)Format::email($a[0] ?? ''))],
            'smsTest' => ['roles' => ['admin'], 'fn' => fn($u) => Sms::test($u)],
            'smsStatus' => ['roles' => ['admin'], 'fn' => fn() => Sms::status()],
            'paramsSet' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { Users::require_($u, 'reglages'); return Params::pub(Params::set($a[0] ?? [])); }],
            'catalogSave' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { Catalog::save($u, $a[0] ?? null, $a[1] ?? null); return Catalog::all(); }],
            'catalogRemove' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { Catalog::remove($u, $a[0] ?? null, $a[1] ?? null); return Catalog::all(); }],
            // ----- comptes -----
            'usersList' => ['roles' => $S, 'fn' => function ($u, $a) {
                if (!(Users::has($u, 'profs') || Users::has($u, 'eleves'))) throw httpErr('Accès refusé', 'FORBIDDEN'); $role = $a[0] ?? null;
                return array_values(array_map([Users::class, 'pub'], array_filter(Users::list(), fn($x) => (!$role || $x['role'] === $role) && ($u['role'] === 'admin' || $x['role'] === 'prof' || $x['role'] === 'parent'))));
            }],
            'userCreate' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Users::create($u, $a[0] ?? null)],
            'userUpdate' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Users::update($u, $a[0] ?? null, $a[1] ?? null)],
            'userPassword' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Users::setPassword($u, $a[0] ?? null, $a[1] ?? null)],
            // ----- élèves, groupes -----
            'eleves' => ['roles' => $A, 'fn' => fn($u) => Students::summaries($u)],
            'eleveDetail' => ['roles' => $A, 'fn' => fn($u, $a) => Students::detail($u, $a[0] ?? null)],
            'eleveSave' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; return !empty($o['id']) ? ['eleve' => Students::save($u, $o)] : Students::createWithParent($u, $o); }],
            'enroll' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Students::enroll($u, $a[0] ?? null)],
            'unenroll' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Students::unenroll($u, $a[0] ?? null, $a[1] ?? null)],
            'inscriptionSet' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Students::inscriptionSet($u, $a[0] ?? null, $a[1] ?? null)],
            'groupes' => ['roles' => $A, 'fn' => fn($u) => Groups::summaries($u)],
            'groupeDetail' => ['roles' => $A, 'fn' => fn($u, $a) => Groups::detail($u, $a[0] ?? null)],
            'groupeSave' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { $r = Groups::save($u, $a[0] ?? null); $r['conflits'] = Seances::conflictsOfGroup($r['groupe']['id']); return $r; }],
            // ----- séances, appel -----
            'seanceAdd' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Seances::add($u, $a[0] ?? null)],
            'seanceCancel' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Seances::cancel($u, $a[0] ?? null, $a[1] ?? null)],
            'seanceMove' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Seances::move($u, $a[0] ?? null, $a[1] ?? null)],
            'demandeCreate' => ['roles' => ['prof'], 'write' => true, 'fn' => fn($u, $a) => Seances::demandeCreate($u, $a[0] ?? null)],
            'demandes' => ['roles' => $PAS, 'fn' => fn($u) => Seances::demandes($u)],
            'demandeRepondre' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Seances::demandeRepondre($u, $a[0] ?? null, !empty($a[1]), $a[2] ?? null)],
            'appel' => ['roles' => $PAS, 'fn' => fn($u, $a) => Presences::sheet($u, $a[0] ?? null)],
            'appelMark' => ['roles' => $PAS, 'write' => true, 'fn' => fn($u, $a) => Presences::mark($u, $a[0] ?? null, $a[1] ?? null)],
            'presencesOf' => ['roles' => $A, 'fn' => fn($u, $a) => Presences::ofStudent($u, $a[0] ?? null, $a[1] ?? null)],
            // ----- paiements -----
            'echeances' => ['roles' => $F, 'fn' => fn($u, $a) => Billing::echeances($u, $a[0] ?? null)],
            'paiements' => ['roles' => $F, 'fn' => fn($u, $a) => Billing::payments($u, $a[0] ?? null)],
            'pay' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Billing::pay($u, $a[0] ?? null)],
            'payCancel' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Billing::cancelPayment($u, $a[0] ?? null, $a[1] ?? null)],
            'payCancelRequest' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Caisse::demandeAnnulation($u, $a[0] ?? null)],
            'derogations' => ['roles' => $S, 'fn' => fn($u) => Caisse::list($u)],
            'derogationRepondre' => ['roles' => ['admin'], 'write' => true, 'fn' => fn($u, $a) => Caisse::repondre($u, $a[0] ?? null, !empty($a[1]), $a[2] ?? null)],
            'maCaisse' => ['roles' => $S, 'fn' => fn($u, $a) => Caisse::mine($u, $a[0] ?? null)],
            'clotureCaisse' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Caisse::cloturer($u, $a[0] ?? null)],
            'clotures' => ['roles' => $S, 'fn' => fn($u, $a) => Caisse::clotures($u, $a[0] ?? null)],
            'echeanceSet' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Billing::setEcheance($u, $a[0] ?? null, $a[1] ?? null)],
            'receipt' => ['roles' => $F, 'fn' => fn($u, $a) => Billing::receipt($u, $a[0] ?? null)],
            'sessionsOf' => ['roles' => $A, 'fn' => fn($u, $a) => Billing::studentSessions($u, $a[0] ?? null)],
            // ----- comptabilité, paie -----
            'compta' => ['roles' => $S, 'fn' => fn($u, $a) => Accounting::overview($u, $a[0] ?? null)],
            'payProf' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Accounting::payProf($u, $a[0] ?? null)],
            'depenses' => ['roles' => $S, 'fn' => fn($u, $a) => Accounting::depenses($u, $a[0] ?? null)],
            'journal' => ['roles' => $S, 'fn' => fn($u, $a) => Accounting::journal($u, $a[0] ?? null)],
            'etatPeriode' => ['roles' => $S, 'fn' => fn($u, $a) => Accounting::etat($u, $a[0] ?? null, $a[1] ?? null)],
            'depenseSave' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Accounting::depenseSave($u, $a[0] ?? null)],
            'depenseRemove' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Accounting::depenseRemove($u, $a[0] ?? null)],
            'profView' => ['roles' => ['prof'], 'fn' => fn($u, $a) => Accounting::profView($u, $a[0] ?? null)],
            // ----- annonces, messages -----
            'annonces' => ['roles' => $A, 'fn' => fn($u) => Annonces::list($u)],
            'annonceCreate' => ['roles' => $AP, 'write' => true, 'fn' => fn($u, $a) => Annonces::create($u, $a[0] ?? null)],
            'annonceRemove' => ['roles' => $AP, 'write' => true, 'fn' => fn($u, $a) => Annonces::remove($u, $a[0] ?? null)],
            'audiencePreview' => ['roles' => $AP, 'fn' => fn($u, $a) => ['n' => count(Notify::audience($a[0] ?? null))]],
            'threads' => ['roles' => $AM, 'fn' => fn($u) => Messages::threads($u)],
            'thread' => ['roles' => $AM, 'write' => true, 'fn' => fn($u, $a) => Messages::thread($u, $a[0] ?? null)],
            'messageSend' => ['roles' => $AM, 'write' => true, 'fn' => fn($u, $a) => Messages::send($u, $a[0] ?? null)],
            'messageProfVoit' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Messages::setProfVoit($u, $a[0] ?? null, !empty($a[1]))],
            // ----- suivi, fichiers -----
            'evalSave' => ['roles' => $PAS, 'write' => true, 'fn' => fn($u, $a) => Suivi::saveEval($u, $a[0] ?? null)],
            'evalsOf' => ['roles' => $A, 'fn' => fn($u, $a) => Suivi::evalsOf($u, $a[0] ?? null)],
            'notesSave' => ['roles' => $PAS, 'write' => true, 'fn' => fn($u, $a) => Suivi::saveNotes($u, $a[0] ?? null)],
            'notesOf' => ['roles' => $A, 'fn' => fn($u, $a) => Suivi::notesOf($u, $a[0] ?? null)],
            'notesOfGroup' => ['roles' => $PAS, 'fn' => fn($u, $a) => Suivi::notesOfGroup($u, $a[0] ?? null)],
            'fileUpload' => ['roles' => $PAS, 'write' => true, 'fn' => fn($u, $a) => Files::upload($u, $a[0] ?? null)],
            'files' => ['roles' => $A, 'fn' => fn($u, $a) => Files::list($u, $a[0] ?? null)],
            'fileDownload' => ['roles' => $A, 'fn' => fn($u, $a) => Files::download($u, $a[0] ?? null)],
            'fileRemove' => ['roles' => $PAS, 'write' => true, 'fn' => fn($u, $a) => Files::remove($u, $a[0] ?? null)],
            'exportData' => ['roles' => $S, 'fn' => fn($u, $a) => Archive::exportData($u, $a[0] ?? null, is_array($a[1] ?? null) ? $a[1] : null)],
            'promoteLevels' => ['roles' => ['admin'], 'write' => true, 'fn' => fn($u) => Archive::promote($u)],
            'activiteList' => ['roles' => ['admin'], 'fn' => fn($u, $a) => Activite::liste($u, $a[0] ?? null)],
            'rappelsRun' => ['roles' => ['admin'], 'write' => true, 'fn' => fn() => Notify::tick()],
            'syncBilling' => ['roles' => $S, 'write' => true, 'fn' => function ($u) { Users::require_($u, 'paiements'); Seances::generateAll(); Billing::sync([]); return true; }],
        ];
    }

    public static function call($token, $name, $args): array {
        try {
            $h = self::handlers()[$name] ?? null;
            if (!$h) throw httpErr('Fonction inconnue : ' . $name);
            Store::setTenant('', '');
            Auth::$courant = is_string($token) ? $token : null;
            $user = !empty($h['pub']) ? null : Auth::userFromToken($token);
            if (!empty($h['roles']) && !in_array($user['role'], $h['roles'], true)) throw httpErr('Accès refusé', 'FORBIDDEN');
            if ($user && $user['role'] !== 'owner' && empty($user['_support']) && $user['cgu_version'] !== CFG()['CGU_VERSION'] && !in_array($name, self::CGU_LIBRES, true)) throw httpErr("Conditions d'utilisation à accepter", 'CGU');
            if ($user && Tenants::$lectureSeule && !empty($h['write']) && !in_array($name, self::CGU_LIBRES, true)) throw httpErr("Licence expirée : l'école est en lecture seule. Contactez l'éditeur pour la renouveler", 'LECTURE_SEULE');
            $args = Demo::filtrer($name, is_array($args) ? $args : []);
            $run = fn() => $h['fn']($user, $args, $token);
            $loc = [Store::tenantCode(), Store::prefix()];
            $data = !empty($h['write']) ? Store::withLock($run) : $run();
            if (!empty($h['write']) && $user) { $now = [Store::tenantCode(), Store::prefix()]; Store::setTenant($loc[0], $loc[1]); Activite::trace($user, $name, $args); Store::setTenant($now[0], $now[1]); }
            return ['ok' => true, 'data' => $data];
        } catch (SirajError $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errCode];
        } catch (SauvegardesErreur $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errCode ?: 'ERR'];
        } catch (TypeError $e) { // arguments mal formés (une chaîne à la place d'un objet…) : refus propre, sans trace dans les journaux du serveur
            return ['ok' => false, 'error' => 'Requête invalide', 'code' => 'ERR'];
        } catch (Throwable $e) {
            error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return ['ok' => false, 'error' => conf('debug') ? $e->getMessage() : 'Erreur interne du serveur', 'code' => 'ERR'];
        }
    }
}
