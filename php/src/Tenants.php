<?php
/**
 * Plusieurs écoles sur un même déploiement : chaque école a ses tables (siraj_c_<code>_…) ; l'annuaire (table « clients » de l'espace principal)
 * donne pour un code école le préfixe (colonne classeur_id), le statut, le plan et la fin de licence. Miroir de Tenants.gs.
 * Le compte suprême (« owner ») vit dans l'espace principal ; il se connecte avec le code réservé ADMIN.
 */
final class Tenants {
    const STATUTS = ['essai', 'actif', 'suspendu']; const PLANS = ['mensuel', 'annuel', 'unique'];
    public static function normCode($c): string { return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($c ?? ''))); }
    private static function validCode(string $c): bool { return (bool)preg_match('/^[A-Z0-9][A-Z0-9_-]{1,19}$/', $c) && $c !== CFG()['CODE_EDITEUR']; }
    public static function list(): array { return Store::withMaster(fn() => Store::readTable('Clients')); }
    public static function save(array $rows): void { Store::withMaster(fn() => Store::writeTable('Clients', array_values($rows))); }
    public static function find($code): ?array { foreach (self::list() as $c) if ($c['code'] === $code) return $c; return null; }
    public static function lien(string $code = ''): string { return Mail::shellUrl() . ($code !== '' ? '?c=' . $code : ''); }
    private static function failedCode(): void {
        $n = (int)(Cache::get('CODE_FAILS') ?? 0); if ($n >= 60) throw httpErr('Trop de codes incorrects, réessayez dans 10 minutes');
        Cache::put('CODE_FAILS', (string)($n + 1), 600); throw httpErr('Code école inconnu');
    }
    const GRACE_JOURS = 7;
    /** Vrai pendant la période de grâce (licence expirée depuis 7 jours au plus) : l'école se connecte et consulte, mais n'écrit plus. */
    public static bool $lectureSeule = false;
    public static function checkLicense(array $c, bool $grace = true): void {
        self::$lectureSeule = false;
        if ($c['statut'] === 'suspendu') throw httpErr("Accès suspendu : contactez l'éditeur ou votre direction", 'SUSPENDU');
        if ($c['fin_licence'] !== '' && $c['fin_licence'] < Dates::today()) {
            if ($grace && Dates::diffDays($c['fin_licence'], Dates::today()) <= self::GRACE_JOURS) { self::$lectureSeule = true; return; }
            throw httpErr('Licence expirée le ' . Dates::frDate($c['fin_licence']) . " : contactez l'éditeur", 'SUSPENDU');
        }
    }
    /** Positionne l'école courante. Code ADMIN (ou vide) : espace principal (compte suprême). */
    public static function use($code): array {
        $code = self::normCode($code); Store::setTenant('', ''); self::$lectureSeule = false;
        if ($code === '' || $code === CFG()['CODE_EDITEUR']) return ['code' => '', 'nom' => 'Siraj', 'master' => true];
        $c = self::find($code); if (!$c) self::failedCode();
        self::checkLicense($c); Store::setTenant($c['code'], $c['classeur_id']); return $c;
    }
    public static function isOwner(?array $u): bool { return $u && $u['role'] === 'owner' && Store::prefix() === ''; }
    public static function ownerEmails(): array { return array_values(array_filter(preg_split('/[\s,;]+/', strtolower((string)(Props::get('OWNER_EMAILS') ?? ''))))); }
    /** Éditeur du logiciel, même connecté dans une école (compte portant son adresse) : voit l'état de la version. */
    public static function isPublisher(?array $u): bool {
        if (!$u) return false; if (self::isOwner($u)) return true;
        $e = strtolower((string)($u['email'] ?? '')); if ($e === '') return false; if (in_array($e, self::ownerEmails(), true)) return true;
        try { return Store::withMaster(function () use ($e) { foreach (Users::list() as $x) if ($x['role'] === 'owner' && strtolower($x['email']) === $e) return true; return false; }); } catch (Throwable $x) { return false; }
    }
    public static function requireOwner(?array $u): void { if (!self::isOwner($u)) throw httpErr("Réservé à l'éditeur", 'FORBIDDEN'); }
    private static function jours(array $c): ?int { return $c['fin_licence'] !== '' ? Dates::diffDays(Dates::today(), $c['fin_licence']) : null; }
    public static function view(array $c): array {
        return ['code' => $c['code'], 'nom' => $c['nom'], 'statut' => $c['statut'], 'plan' => $c['plan'] ?: 'mensuel', 'prix' => (float)$c['prix'] ?: 0, 'fin_licence' => $c['fin_licence'], 'jours' => self::jours($c), 'contact' => $c['contact'], 'ville' => $c['ville'], 'exec_url' => $c['exec_url'], 'note' => $c['note'],
            'cree_le' => $c['cree_le'], 'vitrine' => $c['vitrine'] === '1', 'lien' => self::lien($c['code']), 'classeur' => ''];
    }
    public static function inClient(array $c, callable $fn) {
        $k = [Store::tenantCode(), Store::prefix()];
        try { Store::setTenant($c['code'], $c['classeur_id']); return $fn(); } finally { Store::setTenant($k[0], $k[1]); }
    }
    private static function mustFind($code): array { $c = self::find(self::normCode($code)); if (!$c) throw httpErr('École introuvable'); return $c; }
    private static function statsOf(array $c): array {
        $k = 'ST_' . $c['code']; $hit = Cache::get($k); if ($hit) { $s = json_decode($hit, true); if (is_array($s)) return $s; }
        $s = ['eleves' => 0, 'profs' => 0, 'parents' => 0, 'groupes' => 0, 'encaisse_mois' => 0, 'impayes' => 0, 'erreur' => ''];
        try {
            self::inClient($c, function () use (&$s) {
                $s['eleves'] = count(array_filter(Store::readTable('Eleves'), fn($e) => $e['actif'] === '1'));
                $us = array_filter(Store::readTable('Users'), fn($u) => $u['actif'] === '1');
                $s['profs'] = count(array_filter($us, fn($u) => $u['role'] === 'prof')); $s['parents'] = count(array_filter($us, fn($u) => $u['role'] === 'parent'));
                $s['groupes'] = count(array_filter(Store::readTable('Groupes'), fn($g) => $g['actif'] === '1'));
                $m = substr(Dates::today(), 0, 7); $t = 0;
                foreach (Store::readTable('Paiements') as $p) if ($p['annule'] !== '1' && substr($p['date'], 0, 7) === $m) $t += (float)$p['montant'];
                $s['encaisse_mois'] = Format::s($t) === (string)(int)$t ? (int)$t : $t;
            });
        } catch (Throwable $e) { $s['erreur'] = $e->getMessage(); }
        Cache::put($k, json_encode($s), 600); return $s;
    }
    public static function dashboard(array $u): array {
        self::requireOwner($u); $rows = self::list();
        $out = ['ecoles' => count($rows), 'actives' => 0, 'essais' => 0, 'suspendues' => 0, 'expirent_bientot' => [], 'eleves' => 0, 'profs' => 0, 'parents' => 0, 'revenu_mensuel' => 0, 'revenu_unique' => 0, 'par_ecole' => [], 'prospects_nouveaux' => 0];
        foreach ($rows as $c) {
            if ($c['code'] === Demo::CODE) continue; // démonstration publique : hors statistiques
            if ($c['statut'] === 'actif') $out['actives']++; elseif ($c['statut'] === 'essai') $out['essais']++; else $out['suspendues']++;
            $j = self::jours($c); if ($c['statut'] !== 'suspendu' && $j !== null && $j <= 15) $out['expirent_bientot'][] = ['code' => $c['code'], 'nom' => $c['nom'], 'jours' => $j];
            $prix = (float)$c['prix'];
            if ($c['statut'] === 'actif') { if ($c['plan'] === 'annuel') $out['revenu_mensuel'] += (int)round($prix / 12); elseif ($c['plan'] === 'unique') $out['revenu_unique'] += $prix; else $out['revenu_mensuel'] += $prix; }
            $s = self::statsOf($c); $out['eleves'] += $s['eleves']; $out['profs'] += $s['profs']; $out['parents'] += $s['parents'];
            $out['par_ecole'][] = ['code' => $c['code'], 'nom' => $c['nom'], 'statut' => $c['statut'], 'eleves' => $s['eleves'], 'profs' => $s['profs'], 'groupes' => $s['groupes'], 'encaisse_mois' => $s['encaisse_mois'], 'erreur' => $s['erreur']];
        }
        usort($out['expirent_bientot'], fn($a, $b) => $a['jours'] <=> $b['jours']);
        $out['prospects_nouveaux'] = count(array_filter(Store::withMaster(fn() => Store::readTable('Prospects')), fn($p) => $p['statut'] === 'nouveau'));
        return $out;
    }
    public static function clients(array $u): array { self::requireOwner($u); return ['ecoles' => array_map([self::class, 'view'], self::list()), 'base' => Mail::shellUrl()]; }
    public static function create(array $u, ?array $o): array {
        self::requireOwner($u); $o = $o ?? [];
        $code = self::normCode($o['code'] ?? ''); $nom = Format::clip($o['nom'] ?? '', 80); $email = Format::email($o['admin_email'] ?? '');
        if (!self::validCode($code)) throw httpErr('Code : 2 à 20 caractères (lettres, chiffres, - ou _)');
        if ($nom === '') throw httpErr("Nom de l'école obligatoire");
        if ($email === '') throw httpErr('E-mail du directeur invalide');
        if (!empty($o['fin_licence']) && !Dates::isDate($o['fin_licence'])) throw httpErr('Fin de licence : AAAA-MM-JJ');
        $plan = in_array($o['plan'] ?? '', self::PLANS, true) ? $o['plan'] : 'mensuel';
        $rows = self::list(); foreach ($rows as $c) if ($c['code'] === $code) throw httpErr('Ce code existe déjà');
        $prefixe = 'c_' . strtolower($code) . '_'; $password = (string)($o['admin_password'] ?? '') ?: substr(bin2hex(random_bytes(8)), 0, 8);
        $keep = [Store::tenantCode(), Store::prefix()]; $invite = ['message' => '', 'email_envoye' => false];
        try {
            Store::setTenant($code, $prefixe); Setup::createTables();
            Setup::seedSchool($nom, (string)($o['ville'] ?? ''));
            Users::ensureAdmin($email, $password, Format::clip($o['admin_nom'] ?? '', 80) ?: 'Directeur ' . $nom);
            $adm = Users::find($email); $all = Users::list();
            foreach ($all as $k => $x) if ($x['id'] === $adm['id']) { $all[$k]['invite'] = '1'; $all[$k]['tel'] = Format::phone($o['admin_tel'] ?? ''); }
            Store::writeTable('Users', $all);
            $invite = Users::sendInvite(Users::find($email), $password); Store::reset();
        } finally { Store::setTenant($keep[0], $keep[1]); }
        $statut = ($o['statut'] ?? '') === 'essai' ? 'essai' : 'actif';
        $fin = $o['fin_licence'] ?? '' ?: ($statut === 'essai' ? Dates::addDays(Dates::today(), 30) : ($plan === 'mensuel' ? Dates::addDays(Dates::today(), 31) : ($plan === 'annuel' ? Dates::addDays(Dates::today(), 365) : '')));
        $row = ['code' => $code, 'nom' => $nom, 'classeur_id' => $prefixe, 'statut' => $statut, 'plan' => $plan, 'prix' => Format::s(Format::num($o['prix'] ?? '', 0)), 'fin_licence' => $fin, 'contact' => Format::clip($o['contact'] ?? '', 80), 'ville' => Format::clip($o['ville'] ?? '', 60), 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => '', 'vitrine' => '0'];
        $rows[] = $row; self::save($rows);
        return ['ecole' => self::view($row), 'admin' => ['email' => $email, 'password' => $password], 'message' => $invite['message'], 'email_envoye' => $invite['email_envoye']];
    }
    /** Appel de serveur à serveur (API d'administration) : crée une école d'essai et son directeur ; aucun mot de passe n'en sort, le directeur reçoit un lien pour le choisir. */
    public static function createEvaluation(string $nom, string $email, int $jours): array {
        $base = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom))); $base = substr($base !== '' ? $base : 'ECOLE', 0, 12);
        $codes = array_column(self::list(), 'code'); $code = '';
        for ($i = 0; $i < 20; $i++) { $c = $base . random_int(100, 999); if (self::validCode($c) && !in_array($c, $codes, true)) { $code = $c; break; } }
        if ($code === '') throw httpErr('Code école indisponible');
        $prefixe = 'c_' . strtolower($code) . '_'; $keep = [Store::tenantCode(), Store::prefix()]; $secret = '';
        try {
            Store::setTenant($code, $prefixe); Setup::createTables(); Setup::seedSchool($nom, '');
            Users::ensureAdmin($email, bin2hex(random_bytes(12)), 'Directeur ' . $nom);
            $all = Users::list(); foreach ($all as $k => $x) if (strtolower($x['email']) === $email) $all[$k]['invite'] = '1';
            Store::writeTable('Users', $all); Store::reset();
        } finally { Store::setTenant($keep[0], $keep[1]); }
        $row = ['code' => $code, 'nom' => $nom, 'classeur_id' => $prefixe, 'statut' => 'essai', 'plan' => 'mensuel', 'prix' => '0', 'fin_licence' => Dates::addDays(Dates::today(), $jours), 'contact' => $email, 'ville' => '', 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => 'Créée par la console JawlaDev', 'vitrine' => '0'];
        $rows = self::list(); $rows[] = $row; self::save($rows);
        $secret = self::inClient($row, function () use ($code, $email) { return Auth::invitationSecret($code, $email); });
        return ['ecole' => $row, 'secret' => $secret];
    }
    public static function update(array $u, $code, ?array $patch): array {
        self::requireOwner($u); $patch = $patch ?? []; $rows = self::list(); $i = null;
        foreach ($rows as $k => $x) if ($x['code'] === self::normCode($code)) $i = $k;
        if ($i === null) throw httpErr('École introuvable');
        $c = &$rows[$i];
        if (array_key_exists('statut', $patch)) { if (!in_array($patch['statut'], self::STATUTS, true)) throw httpErr('Statut invalide'); $c['statut'] = $patch['statut']; }
        if (array_key_exists('plan', $patch)) { if (!in_array($patch['plan'], self::PLANS, true)) throw httpErr('Plan invalide'); $c['plan'] = $patch['plan']; }
        if (array_key_exists('prix', $patch)) $c['prix'] = Format::s(max(0, Format::num($patch['prix'], 0)));
        if (array_key_exists('fin_licence', $patch)) { if (!empty($patch['fin_licence']) && !Dates::isDate($patch['fin_licence'])) throw httpErr('Fin de licence : AAAA-MM-JJ'); $c['fin_licence'] = (string)$patch['fin_licence']; }
        if (array_key_exists('vitrine', $patch)) $c['vitrine'] = ($patch['vitrine'] === true || $patch['vitrine'] === '1' || $patch['vitrine'] === 1) ? '1' : '0';
        foreach (['nom', 'contact', 'note', 'exec_url', 'ville'] as $k) if (array_key_exists($k, $patch)) $c[$k] = Format::clip($patch[$k], 200);
        $res = $c; unset($c); self::save($rows); Cache::remove('ST_' . $res['code']);
        return self::view($res);
    }
    public static function renew(array $u, $code): array {
        self::requireOwner($u); $rows = self::list(); $i = null;
        foreach ($rows as $k => $x) if ($x['code'] === self::normCode($code)) $i = $k;
        if ($i === null) throw httpErr('École introuvable');
        if ($rows[$i]['plan'] === 'unique') throw httpErr('Plan à paiement unique : pas de renouvellement');
        $base = $rows[$i]['fin_licence'] !== '' && $rows[$i]['fin_licence'] > Dates::today() ? $rows[$i]['fin_licence'] : Dates::today();
        $rows[$i]['fin_licence'] = $rows[$i]['plan'] === 'annuel' ? Dates::addDays($base, 365) : Dates::addDays($base, 31);
        if ($rows[$i]['statut'] !== 'actif') $rows[$i]['statut'] = 'actif';
        self::save($rows); return self::view($rows[$i]);
    }
    public static function remove(array $u, $code, $confirm): array {
        self::requireOwner($u); $c = self::mustFind($code);
        if (self::normCode($confirm) !== $c['code']) throw httpErr("Confirmation incorrecte : tapez le code de l'école (" . $c['code'] . ')');
        Setup::dropSchool($c['classeur_id']); Files::purgeSchool($c['code']);
        self::save(array_filter(self::list(), fn($x) => $x['code'] !== $c['code']));
        return ['supprime' => $c['code']];
    }
    public static function test(array $u, $code): array {
        self::requireOwner($u); $c = self::mustFind($code);
        try { return self::inClient($c, fn() => ['ok' => true, 'classeur' => $c['classeur_id'], 'onglets' => count(Setup::tablesFor(false)), 'directeurs' => count(array_filter(Store::readTable('Users'), fn($a) => $a['role'] === 'admin'))]); }
        catch (Throwable $e) { return ['ok' => false, 'detail' => 'Les tables de cette école sont illisibles : ' . $e->getMessage()]; }
    }
    public static function activityAll(array $u): array {
        self::requireOwner($u); $out = [];
        foreach (self::list() as $c) {
            $item = ['code' => $c['code'], 'nom' => $c['nom'], 'statut' => $c['statut'], 'gens' => [], 'erreur' => ''];
            try { $item['gens'] = self::inClient($c, fn() => Auth::activity()); } catch (Throwable $e) { $item['erreur'] = $e->getMessage(); }
            $out[] = $item;
        }
        return $out;
    }
    public static function admins(array $u, $code): array {
        self::requireOwner($u);
        return self::inClient(self::mustFind($code), fn() => array_values(array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'email' => $a['email'], 'tel' => $a['tel'], 'actif' => $a['actif'], 'cgu_version' => $a['cgu_version'], 'cgu_date' => $a['cgu_date']], array_filter(Store::readTable('Users'), fn($a) => $a['role'] === 'admin'))));
    }
    public static function adminUpdate(array $u, $code, ?array $o): array {
        self::requireOwner($u); $o = $o ?? [];
        return self::inClient(self::mustFind($code), function () use ($o) {
            $a = null; foreach (Store::readTable('Users') as $x) if ($x['role'] === 'admin' && $x['id'] === ($o['id'] ?? null)) $a = $x;
            if (!$a) throw httpErr('Directeur introuvable');
            $pseudo = ['role' => 'admin', 'id' => '']; $data = [];
            if (isset($o['email']) && strtolower(trim((string)$o['email'])) !== $a['email']) $data['email'] = $o['email'];
            if (isset($o['nom']) && trim((string)$o['nom']) !== '' && trim((string)$o['nom']) !== $a['nom']) $data['nom'] = $o['nom'];
            if ($data) Users::update($pseudo, $a['id'], $data);
            $out = ['id' => $a['id'], 'password' => '', 'message' => ''];
            if (!empty($o['reinit']) || (string)($o['password'] ?? '') !== '') { $r = Users::setPassword($pseudo, $a['id'], (string)($o['password'] ?? '')); $out['password'] = $r['password']; $out['message'] = $r['message'] ?? ''; }
            $b = Users::get($a['id']); $out['nom'] = $b['nom']; $out['email'] = $b['email']; return $out;
        });
    }
    /** Mode gérant : session du directeur (ou d'un autre compte) de l'école, sans mot de passe. */
    public static function access(array $u, $code, $userId): array {
        self::requireOwner($u); $c = self::mustFind($code); self::checkLicense($c);
        $cible = self::inClient($c, function () use ($userId) {
            foreach (Store::readTable('Users') as $a) { if ($a['actif'] !== '1') continue; if ($userId ? $a['id'] === $userId : $a['role'] === 'admin') return $a; } return null;
        });
        if (!$cible) throw httpErr($userId ? 'Utilisateur introuvable' : 'Aucun directeur actif dans cette école');
        Auth::journalSupport($c['code'], $u, $cible);
        return ['code' => $c['code'], 'ecole' => $c['nom'], 'statut' => $c['statut']] + Auth::openSession($c['code'], $cible);
    }
    public static function users(array $u, $code): array {
        self::requireOwner($u); $ordre = ['admin' => 1, 'secretaire' => 2, 'prof' => 3, 'parent' => 4];
        return self::inClient(self::mustFind($code), function () use ($ordre) {
            $l = array_values(array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'role' => $a['role'], 'email' => $a['email'], 'tel' => $a['tel']], array_filter(Store::readTable('Users'), fn($a) => $a['actif'] === '1')));
            usort($l, fn($x, $y) => (($ordre[$x['role']] ?? 9) <=> ($ordre[$y['role']] ?? 9)) ?: strcoll(Format::norm($x['nom']), Format::norm($y['nom']))); return $l;
        });
    }
    public static function contact(): array {
        $e = conf('editeur', []);
        return ['nom' => Props::get('EDITEUR_NOM') ?: ($e['nom'] ?? CFG()['EDITEUR']), 'email' => Props::get('EDITEUR_EMAIL') ?: ($e['email'] ?? ''), 'tel' => Props::get('EDITEUR_TEL') ?: ($e['tel'] ?? '')];
    }
    public static function setContact(array $u, ?array $o): array {
        self::requireOwner($u); $o = $o ?? []; $email = trim((string)($o['email'] ?? ''));
        if ($email !== '' && Format::email($email) === '') throw httpErr('E-mail invalide');
        Props::set('EDITEUR_NOM', Format::clip($o['nom'] ?? '', 80)); Props::set('EDITEUR_EMAIL', $email); Props::set('EDITEUR_TEL', Format::clip($o['tel'] ?? '', 30));
        return self::contact();
    }
    public static function apropos(?array $user): array {
        $code = Store::tenantCode(); $c = $code !== '' ? self::find($code) : null; $lic = ['statut' => 'actif', 'fin' => '', 'jours' => null, 'illimitee' => true, 'plan' => ''];
        if ($c) $lic = ['statut' => $c['statut'], 'fin' => $c['fin_licence'], 'jours' => self::jours($c), 'illimitee' => $c['fin_licence'] === '', 'plan' => $c['plan']];
        return ['ecole' => $c ? $c['nom'] : '', 'code' => $code, 'licence' => $lic, 'editeur' => self::contact(), 'version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT']];
    }
    public static function licenceAlerte(): ?array {
        $code = Store::tenantCode(); $c = $code !== '' ? self::find($code) : null; if (!$c || $c['fin_licence'] === '') return null;
        $j = self::jours($c); return $j <= 10 ? ['jours' => $j, 'fin' => $c['fin_licence'], 'lecture_seule' => $j < 0, 'fin_grace' => Dates::addDays($c['fin_licence'], self::GRACE_JOURS)] : null;
    }
    public static function commentaire(array $user, ?array $o): array {
        $o = $o ?? []; $sujet = Format::clip($o['sujet'] ?? '', 120); $message = Format::clip($o['message'] ?? '', 4000);
        if (mb_strlen($message) < 5) throw httpErr('Écrivez votre commentaire');
        if (!Format::allow('CMT_' . Store::tenantCode() . '_' . $user['id'], 5, 3600)) throw httpErr('Trop de messages : réessayez dans une heure');
        $to = self::contact()['email'] ?: (self::ownerEmails()[0] ?? ''); if ($to === '') throw httpErr("L'éditeur n'a pas encore indiqué son adresse e-mail : contactez-le directement");
        $c = Store::tenantCode() !== '' ? self::find(Store::tenantCode()) : null;
        Mail::send(['to' => $to, 'replyTo' => $user['email'] ?: null, 'subject' => '[Siraj] ' . ($c ? $c['nom'] : 'École') . ' — ' . ($sujet ?: 'Commentaire'), 'body' => $message . "\n\n— " . $user['nom'] . ' <' . ($user['email'] ?: $user['tel']) . ">\nÉcole : " . ($c ? $c['nom'] . ' (' . $c['code'] . ')' : '') . "\nVersion : " . CFG()['VERSION']]);
        return ['envoye' => true];
    }
    public static function envoyerMessage(array $u, $to, $message, $nom): array {
        self::requireOwner($u); $to = Format::email($to); if ($to === '') throw httpErr('Adresse e-mail invalide');
        $message = trim((string)($message ?? '')); if (mb_strlen($message) < 10 || mb_strlen($message) > 3000) throw httpErr('Message vide ou trop long');
        Mail::send(['to' => $to, 'replyTo' => self::contact()['email'] ?: null, 'subject' => 'Votre espace Siraj' . ($nom ? ' — ' . mb_substr((string)$nom, 0, 80) : ''), 'body' => $message]);
        return ['envoye' => true, 'to' => $to];
    }
    public static function vitrine(): array {
        $l = array_values(array_map(fn($c) => ['code' => $c['code'], 'nom' => $c['nom'], 'ville' => $c['ville']], array_filter(self::list(), fn($c) => $c['vitrine'] === '1' && $c['statut'] !== 'suspendu')));
        usort($l, fn($a, $b) => strcmp($a['nom'], $b['nom'])); return $l;
    }
    public static function resolve($code): array {
        $code = self::normCode($code); if ($code === '') throw httpErr('Code école requis');
        if ($code === CFG()['CODE_EDITEUR']) return ['nom' => 'Siraj', 'exec_url' => ''];
        $c = self::find($code); if (!$c) self::failedCode(); self::checkLicense($c); return ['nom' => $c['nom'], 'exec_url' => ''];
    }
    /** Jumelage des profs : un prof déjà enregistré dans une autre école garde son mot de passe. */
    public static function findProfElsewhere($email): ?array {
        $email = strtolower((string)($email ?? '')); if ($email === '') return null; $here = Store::tenantCode();
        $rows = array_slice(array_values(array_filter(self::list(), fn($c) => $c['code'] !== $here && $c['statut'] !== 'suspendu')), 0, 60);
        foreach ($rows as $c) {
            try { $f = self::inClient($c, function () use ($email) { foreach (Store::readTable('Users') as $u) if ($u['actif'] === '1' && $u['role'] === 'prof' && $u['email'] !== '' && strtolower($u['email']) === $email) return $u; return null; }); } catch (Throwable $e) { $f = null; }
            if ($f) return $f;
        }
        return null;
    }
    /** Écoles où le même prof (même e-mail) a un compte : sert au tableau de bord « cumul ». */
    public static function jumelles($email): array {
        $email = strtolower((string)($email ?? '')); if ($email === '') return []; $here = Store::tenantCode(); $out = [];
        foreach (array_slice(array_values(array_filter(self::list(), fn($c) => $c['code'] !== $here && $c['statut'] !== 'suspendu')), 0, 60) as $c) {
            try { $u = self::inClient($c, function () use ($email) { foreach (Store::readTable('Users') as $x) if ($x['actif'] === '1' && $x['role'] === 'prof' && $x['email'] !== '' && strtolower($x['email']) === $email) return $x; return null; }); if ($u) $out[] = ['c' => $c, 'uid' => $u['id']]; } catch (Throwable $e) { /* école inaccessible : ignorée */ }
        }
        return $out;
    }
    /** Exécute fn pour chaque école active (tâche planifiée). */
    public static function pourChaque(callable $fn): array {
        $out = [];
        foreach (self::list() as $c) {
            if ($c['statut'] === 'suspendu') continue;
            try { self::checkLicense($c, false); } catch (SirajError $e) { continue; }
            try { $out[$c['code']] = self::inClient($c, fn() => $fn($c)); } catch (Throwable $e) { error_log('Siraj cron ' . $c['code'] . ' : ' . $e->getMessage()); $out[$c['code']] = 'erreur'; }
        }
        return $out;
    }
}
