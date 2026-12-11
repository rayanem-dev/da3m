<?php
/**
 * Démonstration publique « en un clic » : une école fictive (code DEMO), recréée chaque nuit avec des dates relatives au jour même.
 * Comptes : demo / demo (directeur), demo-secretaire, demo-prof, demo-parent (mot de passe « demo » pour tous).
 * Aucune donnée réelle : aucun e-mail ni SMS ne part (Mail::send l'ignore pour DEMO), pas de dépôt de fichiers, pas de changement de mot de passe.
 * Le seul point d'entrée public est l'action « demoStart » (limitée par adresse IP) ; l'école se remet à zéro au premier accès de la journée et par le cron.
 */
final class Demo {
    const CODE = 'DEMO';
    const PREFIX = 'c_demo_';
    const COMPTES = ['directeur' => 'demo', 'secretaire' => 'demo-secretaire', 'prof' => 'demo-prof', 'parent' => 'demo-parent'];
    /** Actions refusées dans la démo (elles pourraient envoyer quelque chose à l'extérieur, déposer des fichiers ou enfermer les visiteurs suivants dehors). */
    const BLOQUEES = ['passwordOwn', 'userPassword', 'commentaire', 'fileUpload', 'smsTest', 'passwordForgot', 'passwordReset', 'promoteLevels', 'rappelsRun', 'schoolBackupCreate', 'schoolBackupImport', 'schoolBackupDelete', 'schoolBackupRestore', 'schoolBackupWipe'];

    public static function actif(): bool { return Store::tenantCode() === self::CODE; }

    /** Contrôle appliqué à chaque appel fait dans l'école de démonstration : refuse ou nettoie les arguments. */
    public static function filtrer(string $name, array $args): array {
        if (!self::actif()) return $args;
        if (in_array($name, self::BLOQUEES, true)) throw httpErr('Action indisponible dans la démonstration');
        if ($name === 'profileUpdate' && is_array($args[0] ?? null)) { unset($args[0]['nom'], $args[0]['email'], $args[0]['tel']); } // les comptes de démonstration gardent leurs identifiants
        if ($name === 'userUpdate' && is_array($args[1] ?? null) && self::estCompteDemo((string)($args[0] ?? ''))) { unset($args[1]['email'], $args[1]['tel'], $args[1]['actif'], $args[1]['role'], $args[1]['droits']); }
        if ($name === 'paramsSet' && is_array($args[0] ?? null)) { foreach (array_keys($args[0]) as $k) if (strpos((string)$k, 'sms_') === 0 || strpos((string)$k, 'wa_') === 0) unset($args[0][$k]); }
        return $args;
    }
    private static function estCompteDemo(string $id): bool {
        foreach (Users::list() as $u) if ($u['id'] === $id) return in_array($u['email'], self::COMPTES, true);
        return false;
    }

    private static bool $enCours = false; // la remise à zéro se connecte elle-même : ne pas se rappeler en boucle

    private static function client(): ?array { foreach (Tenants::list() as $c) if ($c['code'] === self::CODE) return $c; return null; }

    /** À jour = créée aujourd'hui. Sinon (première fois ou nouvelle journée) : remise à zéro complète. */
    public static function ensureFresh(): void {
        if (self::$enCours || (self::client() && Props::get('DEMO_DATE') === Dates::today())) return;
        $pdo = Store::pdo(); $garde = [Store::tenantCode(), Store::prefix()];
        $ok = $pdo->query("SELECT GET_LOCK('siraj_demo', 90)")->fetchColumn();
        if (!$ok) throw httpErr('Démonstration momentanément indisponible, réessayez dans un instant');
        try {
            if (self::client() && Props::get('DEMO_DATE') === Dates::today()) return; // une autre requête vient de la refaire
            self::$enCours = true; self::reset();
        } finally { self::$enCours = false; $pdo->query("SELECT RELEASE_LOCK('siraj_demo')"); Store::setTenant($garde[0], $garde[1]); }
    }

    /** Supprime l'école de démonstration et la recrée avec des données du jour. */
    public static function reset(): void {
        Store::setTenant('', '');
        $rows = array_values(array_filter(Tenants::list(), fn($c) => $c['code'] !== self::CODE));
        if (self::client()) { Setup::dropSchool(self::PREFIX); Files::purgeSchool(self::CODE); }
        $rows[] = ['code' => self::CODE, 'nom' => 'École Al Amal (démonstration)', 'classeur_id' => self::PREFIX, 'statut' => 'actif', 'plan' => 'unique', 'prix' => '0', 'fin_licence' => '', 'contact' => '', 'ville' => 'Alger', 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => 'Démonstration publique : remise à zéro chaque nuit (ne pas modifier)', 'vitrine' => '0'];
        Tenants::save($rows);
        try { self::seed(); }
        catch (Throwable $e) { error_log('Démo : ' . $e->getMessage()); Store::setTenant('', ''); throw httpErr('Démonstration momentanément indisponible, réessayez dans un instant'); }
        Store::setTenant('', '');
        Props::set('DEMO_DATE', Dates::today());
        Cache::remove('ST_' . self::CODE);
    }

    private static function user(string $role, string $ident, string $nom, array $plus = []): array {
        $row = array_fill_keys(CFG()['TABLES']['Users'], '');
        return array_merge($row, ['id' => newId('U'), 'nom' => $nom, 'email' => $ident, 'role' => $role, 'actif' => '1', 'password_hash' => password_hash('demo', PASSWORD_DEFAULT), 'salt' => 'bcrypt',
            'cree_le' => Dates::today(), 'langue' => '', 'invite' => '0', 'cgu_version' => CFG()['CGU_VERSION'], 'cgu_date' => Dates::today()], $plus);
    }

    private static function seed(): void {
        $today = Dates::today(); $dim = Dates::weekStart($today); // la semaine commence le dimanche
        $day = fn(int $n) => Dates::addDays($dim, $n); $base = $day(-14);
        Store::setTenant(self::CODE, self::PREFIX); Setup::createTables(); Setup::seedSchool('École Al Amal (démonstration)', 'Alger');
        Store::writeTable('Users', [
            self::user('admin', self::COMPTES['directeur'], 'Mme Benali'),
            self::user('secretaire', self::COMPTES['secretaire'], 'Lina Secrétaire', ['droits' => 'eleves,groupes,planning,paiements,annonces,messages']),
            self::user('prof', self::COMPTES['prof'], 'M. Karim Bensalem', ['tel' => '661000001', 'mode_paie' => 'heure', 'taux' => '1800']),
        ]); Store::reset();
        $call = function ($tok, string $name, ...$args) { $r = Rpc::call($tok, $name, $args); if (empty($r['ok'])) throw new RuntimeException("$name : " . ($r['error'] ?? '?')); return $r['data']; };
        $admin = $call(null, 'login', 'demo', 'demo', self::CODE, false)['token'];
        $cat = $call($admin, 'boot')['catalog'];
        $by = fn(array $l, string $n) => array_values(array_filter($l, fn($x) => $x['nom'] === $n))[0]['id'];
        $niv = fn(string $n) => $by($cat['niveaux'], $n); $mat = fn(string $n) => $by($cat['matieres'], $n);
        $salle1 = $cat['salles'][0]['id']; $salle2 = $cat['salles'][1]['id'];
        $karim = Users::find(self::COMPTES['prof']);
        $profs = ['karim' => $karim];
        foreach ([['samira', 'Mme Samira Haddad', 'samira@demo.siraj', '661000002', 'pourcent', 50], ['nadia', 'Mme Nadia Cherif', 'nadia@demo.siraj', '661000003', 'fixe', 40000]] as [$k, $nom, $email, $tel, $mode, $taux])
            $profs[$k] = $call($admin, 'userCreate', ['role' => 'prof', 'nom' => $nom, 'email' => $email, 'tel' => $tel, 'password' => bin2hex(random_bytes(6)), 'mode_paie' => $mode, 'taux' => $taux])['user'];
        $slot = fn($j, $h, $f, $s) => ['j' => $j, 'h' => $h, 'f' => $f, 'salle_id' => $s];
        $G = [];
        $G['maths'] = $call($admin, 'groupeSave', ['nom' => 'Maths 3AS — A', 'matiere_id' => $mat('Mathématiques'), 'niveau_id' => $niv('3AS'), 'prof_id' => $karim['id'], 'salle_id' => $salle1, 'type' => 'normal', 'capacite' => 12, 'tarif' => 4000, 'seances_session' => 8, 'facturation' => 'session', 'debut' => $base, 'creneaux' => [$slot(0, '16:00', '17:30', $salle1), $slot(2, '16:00', '17:30', $salle1)]])['groupe'];
        $G['phys'] = $call($admin, 'groupeSave', ['nom' => 'Physique 3AS — VIP', 'matiere_id' => $mat('Physique-Chimie'), 'niveau_id' => $niv('3AS'), 'prof_id' => $profs['samira']['id'], 'salle_id' => $salle2, 'type' => 'semivip', 'capacite' => 6, 'tarif' => 6000, 'seances_session' => 8, 'facturation' => 'session', 'debut' => $day(-13), 'creneaux' => [$slot(1, '18:00', '19:30', $salle2)]])['groupe'];
        $G['anglais'] = $call($admin, 'groupeSave', ['nom' => 'Anglais 2AM', 'matiere_id' => $mat('Anglais'), 'niveau_id' => $niv('2AM'), 'prof_id' => $profs['nadia']['id'], 'salle_id' => $salle1, 'type' => 'normal', 'capacite' => 15, 'tarif' => 3000, 'seances_session' => 8, 'facturation' => 'mois', 'debut' => $day(-17), 'creneaux' => [$slot(4, '14:00', '15:30', $salle1), $slot(6, '10:00', '11:30', $salle1)]])['groupe'];
        $familles = [
            ['Mme Amina Rahmani', 'amina@demo.siraj', '770100001', [['Yacine', 'Rahmani', '3AS', ['maths', 'phys']], ['Ines', 'Rahmani', '2AM', ['anglais']]]],
            ['M. Farid Mezghiche', 'farid@demo.siraj', '770100002', [['Sofiane', 'Mezghiche', '3AS', ['maths']]]],
            ['Mme Houria Belkacem', '', '770100003', [['Meriem', 'Belkacem', '3AS', ['maths', 'phys']]]],
            ['M. Tarek Ziani', 'tarek@demo.siraj', '770100004', [['Lyes', 'Ziani', '2AM', ['anglais']], ['Anis', 'Ziani', '3AS', ['phys']]]],
        ];
        $E = []; $parentDemo = null;
        foreach ($familles as $i => [$pnom, $pemail, $ptel, $kids]) foreach ($kids as [$prenom, $nom, $nv, $gs]) {
            $r = $call($admin, 'eleveSave', ['nom' => $nom, 'prenom' => $prenom, 'niveau_id' => $niv($nv), 'etablissement' => 'Lycée Ibn Khaldoun', 'parent_nom' => $pnom, 'parent_email' => $pemail, 'parent_tel' => $ptel, 'parent_langue' => 'fr',
                'groupes' => array_map(fn($g) => $G[$g]['id'], $gs), 'debut' => $base]);
            $E[$prenom] = $r['eleve']; if ($i === 0 && !empty($r['parent']['user']['id'])) $parentDemo = $r['parent']['user']['id'];
        }
        // comptes de la démonstration : identifiants simples, conditions déjà acceptées pour tous
        $all = Users::list();
        foreach ($all as $k => $u) {
            if ($parentDemo && $u['id'] === $parentDemo) { $all[$k]['email'] = self::COMPTES['parent']; $all[$k]['tel'] = ''; $all[$k]['password_hash'] = password_hash('demo', PASSWORD_DEFAULT); $all[$k]['salt'] = 'bcrypt'; }
            $all[$k]['cgu_version'] = CFG()['CGU_VERSION']; $all[$k]['cgu_date'] = $today; $all[$k]['invite'] = '0';
        }
        Store::writeTable('Users', $all); Store::reset();
        // activité : paiements, dépenses, appels, annonces, évaluations, messages
        foreach ([['Yacine', 4000, 'baridimob'], ['Yacine', 6000, 'virement'], ['Sofiane', 2000, 'especes'], ['Meriem', 4000, 'ccp']] as [$p, $m, $mode]) $call($admin, 'pay', ['eleve_id' => $E[$p]['id'], 'montant' => $m, 'mode' => $mode, 'date' => $base]);
        $call($admin, 'depenseSave', ['libelle' => 'Loyer du local', 'categorie' => 'Loyer', 'montant' => 8000, 'date' => substr($today, 0, 8) . '02']);
        $call($admin, 'depenseSave', ['libelle' => 'Marqueurs et photocopies', 'categorie' => 'Matériel', 'montant' => 6500, 'date' => substr($today, 0, 8) . '03']);
        foreach ($call($admin, 'calendar', $base, $today)['seances'] as $x) {
            if ($x['date'] >= $today || $x['statut'] !== 'prevue' || !in_array($x['groupe_id'], [$G['maths']['id'], $G['anglais']['id']], true)) continue;
            $fiche = $call($admin, 'appel', $x['id']);
            $call($admin, 'appelMark', $x['id'], array_map(fn($e) => ['eleve_id' => $e['id'], 'statut' => ($e['id'] === $E['Sofiane']['id'] && substr($x['date'], -1) === '2') ? 'absent' : 'present'], $fiche['eleves']));
        }
        $call($admin, 'annonceCreate', ['titre' => 'Bienvenue à la nouvelle année !', 'texte' => 'Les cours ont repris. Les emplois du temps sont dans le calendrier. Bonne année scolaire à tous.', 'cible' => ['tous' => true], 'epingle' => true]);
        $call($admin, 'annonceCreate', ['titre' => 'Réunion parents-professeurs', 'texte' => 'Présence souhaitée de tous les parents de 3AS.', 'cible' => ['roles' => ['parent']], 'date_evt' => Dates::addDays($today, 5), 'debut' => '17:00', 'fin' => '18:30']);
        $tp = $call(null, 'login', self::COMPTES['prof'], 'demo', self::CODE, false)['token'];
        $call($tp, 'evalSave', ['eleve_id' => $E['Yacine']['id'], 'groupe_id' => $G['maths']['id'], 'mois' => substr($today, 0, 7), 'note20' => 16, 'appreciation' => 'Très bien', 'forts' => 'Très bonne maîtrise des suites et des limites.', 'difficultes' => 'Un peu de précipitation en probabilités.', 'objectifs' => 'Revoir les lois de probabilité avant le contrôle.', 'publie' => true]);
        $call($tp, 'notesSave', ['groupe_id' => $G['maths']['id'], 'titre' => 'Contrôle 1 — Suites', 'date' => $base, 'sur' => 20, 'coef' => 2, 'notes' => [['eleve_id' => $E['Yacine']['id'], 'note' => 15], ['eleve_id' => $E['Sofiane']['id'], 'note' => 11], ['eleve_id' => $E['Meriem']['id'], 'note' => 13.5]]]);
        $call($tp, 'notesSave', ['groupe_id' => $G['maths']['id'], 'titre' => 'Contrôle 2 — Limites', 'date' => Dates::addDays($today, -3), 'sur' => 20, 'coef' => 2, 'notes' => [['eleve_id' => $E['Yacine']['id'], 'note' => 17], ['eleve_id' => $E['Sofiane']['id'], 'note' => 12.5], ['eleve_id' => $E['Meriem']['id'], 'note' => 14]]]);
        $tf = $call(null, 'login', self::COMPTES['parent'], 'demo', self::CODE, false)['token'];
        $call($tf, 'messageSend', ['eleve_id' => $E['Yacine']['id'], 'texte' => 'Bonjour, Yacine sera absent mardi prochain (rendez-vous médical). Merci.']);
        Cache::purge(); Store::reset();
    }

    /** Ouvre une session de démonstration pour un profil (directeur, secretaire, prof, parent). */
    public static function start($role): array {
        $role = (string)$role; if (!isset(self::COMPTES[$role])) $role = 'directeur';
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
        if (!Format::allow('DEMO_' . substr(hash('sha256', $ip), 0, 16), 60, 3600)) throw httpErr('Trop de démonstrations lancées depuis cette adresse, réessayez plus tard');
        self::ensureFresh();
        return Auth::login(self::COMPTES[$role], 'demo', self::CODE, false);
    }
}
