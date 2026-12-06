<?php
/** Comptes de l'école : directeur (admin), secrétaire (droits à la carte), prof, parent. Miroir de Users.gs. */
final class Users {
    public static function list(): array { return Store::readTable('Users'); }
    public static function get($id): ?array { foreach (self::list() as $u) if ($u['id'] === $id) return $u; return null; }
    public static function droitsOf(array $u): array { return array_values(array_filter(array_map('trim', explode(',', (string)($u['droits'] ?? ''))))); }
    public static function has(array $u, string $droit): bool { return $u['role'] === 'admin' || $u['role'] === 'owner' || ($u['role'] === 'secretaire' && in_array($droit, self::droitsOf($u), true)); }
    public static function require_(array $u, string $droit): void { if (!self::has($u, $droit)) throw httpErr('Accès refusé', 'FORBIDDEN'); }
    public static function isStaff(array $u): bool { return in_array($u['role'], ['admin', 'secretaire', 'owner'], true); }
    public static function canaux(array $u): array {
        $v = (string)($u['canaux'] ?? ''); if ($v === '') return ['email'];
        return array_values(array_filter(explode(',', $v), fn($x) => $x === 'email' || $x === 'sms'));
    }
    public static function canal(array $u, string $c): bool { return in_array($c, self::canaux($u), true); }
    public static function pub(array $u): array {
        $tout = $u['role'] === 'admin' || $u['role'] === 'owner';
        return ['id' => $u['id'], 'nom' => $u['nom'], 'email' => $u['email'], 'tel' => $u['tel'], 'role' => $u['role'], 'droits' => $tout ? CFG()['DROITS'] : self::droitsOf($u), 'actif' => $u['actif'], 'cree_le' => $u['cree_le'],
            'cgu_ok' => $u['role'] === 'owner' || $u['cgu_version'] === CFG()['CGU_VERSION'], 'cgu_doc' => $u['role'] === 'admin' ? 'ecole' : ($u['role'] === 'parent' ? 'parent' : 'utilisateur'), 'cgu_date' => $u['cgu_date'] ?: '',
            'mode_paie' => $u['mode_paie'], 'taux' => $u['taux'], 'notif_off' => array_values(array_filter(explode(',', (string)$u['notif_off']))), 'canaux' => self::canaux($u), 'langue' => $u['langue'] ?: '', 'invite' => $u['invite'] === '1', 'note' => $u['note']];
    }
    public static function find($ident): ?array {
        $ident = strtolower(trim((string)($ident ?? ''))); if ($ident === '') return null;
        $ph = strpos($ident, '@') === false ? Format::phone($ident) : '';
        foreach (self::list() as $u) {
            if ($u['actif'] !== '1') continue;
            if (($u['email'] !== '' && strtolower($u['email']) === $ident) || ($ph !== '' && strlen($ph) >= 8 && Format::phone($u['tel']) === $ph)) return $u;
        }
        return null;
    }
    public static function tempPassword(): string { return substr(bin2hex(random_bytes(8)), 0, 8); }
    public static function lang(array $u): string { return in_array($u['langue'], CFG()['LANGUES'], true) ? $u['langue'] : (Params::get()['langue'] ?: 'fr'); }
    public static function inviteText(array $u, string $password): string {
        $p = Params::get(); $code = Store::tenantCode(); $l = self::lang($u); $link = Tenants::lien($code); $ident = $u['email'] ?: ($u['tel'] ? '0' . $u['tel'] : '');
        $T = [
            'fr' => 'Bonjour ' . $u['nom'] . ",\nVotre espace « " . $p['nom'] . " » est prêt sur Siraj.\nLien : " . $link . "\nCode école : " . $code . "\nIdentifiant : " . $ident . "\nMot de passe provisoire : " . $password . "\n(à changer à la première connexion)",
            'ar' => 'مرحبا ' . $u['nom'] . "،\nفضاؤكم في « " . $p['nom'] . " » جاهز على سراج.\nالرابط: " . $link . "\nرمز المدرسة: " . $code . "\nالمعرّف: " . $ident . "\nكلمة السر المؤقتة: " . $password . "\n(يُرجى تغييرها عند أول دخول)",
            'en' => 'Hello ' . $u['nom'] . ",\nYour \"" . $p['nom'] . "\" space is ready on Siraj.\nLink: " . $link . "\nSchool code: " . $code . "\nLogin: " . $ident . "\nTemporary password: " . $password . "\n(change it at first login)",
        ];
        return $T[$l];
    }
    public static function sendInvite(array $u, string $password): array {
        $msg = self::inviteText($u, $password); $sent = false;
        if ($u['email'] !== '' && Format::allow('INV_' . Store::tenantCode(), 60, 3600)) {
            try { Mail::send(['to' => $u['email'], 'subject' => 'Siraj — ' . (Params::get()['nom'] ?: 'École'), 'body' => $msg]); $sent = true; } catch (Throwable $e) { error_log('Invitation non envoyée : ' . $e->getMessage()); }
        }
        return ['message' => $msg, 'email_envoye' => $sent, 'sms_envoye' => Sms::invitation($u, $msg)];
    }
    private static function canCreate(array $actor, string $role): bool {
        if ($actor['role'] === 'admin') return true;
        if ($actor['role'] !== 'secretaire') return false;
        if ($role === 'prof') return self::has($actor, 'profs');
        if ($role === 'parent') return self::has($actor, 'eleves');
        return false;
    }
    private static function droitsList($v): string {
        $a = is_array($v) ? $v : explode(',', (string)($v ?? ''));
        return implode(',', array_filter($a, fn($d) => in_array($d, CFG()['DROITS'], true)));
    }
    private static function boolish($v): bool { return $v === true || $v === '1' || $v === 1; }
    public static function create(array $actor, ?array $o): array {
        $o = $o ?? []; $role = (string)($o['role'] ?? '');
        if (!in_array($role, CFG()['ROLES'], true)) throw httpErr('Rôle invalide');
        if (!self::canCreate($actor, $role)) throw httpErr('Accès refusé', 'FORBIDDEN');
        $nom = Format::clip($o['nom'] ?? '', 80); if (mb_strlen($nom) < 2) throw httpErr('Nom obligatoire');
        $email = Format::email($o['email'] ?? ''); $tel = Format::phone($o['tel'] ?? '');
        if (trim((string)($o['email'] ?? '')) !== '' && $email === '') throw httpErr('E-mail invalide');
        if ($email === '' && $tel === '') throw httpErr('Indiquez un e-mail ou un téléphone (identifiant de connexion)');
        if ($tel !== '' && (strlen($tel) < 8 || strlen($tel) > 12)) throw httpErr('Téléphone invalide');
        $all = self::list();
        foreach ($all as $u) { if ($email !== '' && $u['email'] !== '' && strtolower($u['email']) === $email) throw httpErr('Cet e-mail est déjà utilisé dans cette école'); if ($tel !== '' && Format::phone($u['tel']) === $tel) throw httpErr('Ce téléphone est déjà utilisé dans cette école'); }
        $password = (string)($o['password'] ?? '') ?: self::tempPassword(); $cred = null; $jumele = false;
        if ($role === 'prof' && $email !== '') { $other = Tenants::findProfElsewhere($email); if ($other) { $cred = ['salt' => $other['salt'], 'password_hash' => $other['password_hash']]; $jumele = true; $password = ''; } }
        if (!$cred) $cred = Auth::makeCredentials($password);
        $u = ['id' => newId('U'), 'nom' => $nom, 'email' => $email, 'tel' => $tel, 'role' => $role, 'droits' => $role === 'secretaire' ? self::droitsList($o['droits'] ?? '') : '', 'actif' => '1', 'password_hash' => $cred['password_hash'], 'salt' => $cred['salt'], 'cree_le' => Dates::today(),
            'mode_paie' => $role === 'prof' ? (in_array($o['mode_paie'] ?? '', CFG()['MODES_PAIE'], true) ? $o['mode_paie'] : 'heure') : '', 'taux' => $role === 'prof' ? Format::s(($o['taux'] ?? '') === '' ? 0 : Format::montant($o['taux'], true)) : '', 'notif_off' => '', 'langue' => in_array($o['langue'] ?? '', CFG()['LANGUES'], true) ? $o['langue'] : '', 'ical' => '', 'note' => Format::clip($o['note'] ?? '', 300), 'invite' => $jumele ? '0' : '1', 'cgu_version' => '', 'cgu_date' => '', 'canaux' => ''];
        $all[] = $u; Store::writeTable('Users', $all);
        $out = ['user' => self::pub($u), 'jumele' => $jumele, 'password' => $password];
        if (!$jumele) { $inv = self::sendInvite($u, $password); $out['message'] = $inv['message']; $out['email_envoye'] = $inv['email_envoye']; $out['sms_envoye'] = $inv['sms_envoye']; } else $out['message'] = '';
        return $out;
    }
    public static function update(array $actor, $id, ?array $patch): array {
        $patch = $patch ?? []; $all = self::list(); $i = null; foreach ($all as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Compte introuvable');
        $u = &$all[$i]; $own = $actor['id'] === $id;
        if (!$own && !self::canCreate($actor, $u['role']) && $actor['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        if (array_key_exists('nom', $patch)) { $n = Format::clip($patch['nom'], 80); if (mb_strlen($n) < 2) throw httpErr('Nom obligatoire'); $u['nom'] = $n; }
        if (array_key_exists('email', $patch)) {
            $e = Format::email($patch['email']); if (trim((string)$patch['email']) !== '' && $e === '') throw httpErr('E-mail invalide');
            if ($e !== '') foreach ($all as $x) if ($x['id'] !== $id && $x['email'] !== '' && strtolower($x['email']) === $e) throw httpErr('Cet e-mail est déjà utilisé');
            $u['email'] = $e;
        }
        if (array_key_exists('tel', $patch)) {
            $t = Format::phone($patch['tel']); if ($t !== '' && (strlen($t) < 8 || strlen($t) > 12)) throw httpErr('Téléphone invalide');
            if ($t !== '') foreach ($all as $x) if ($x['id'] !== $id && Format::phone($x['tel']) === $t) throw httpErr('Ce téléphone est déjà utilisé');
            $u['tel'] = $t;
        }
        if ($u['email'] === '' && $u['tel'] === '') throw httpErr('Indiquez un e-mail ou un téléphone');
        if (array_key_exists('langue', $patch) && (in_array($patch['langue'], CFG()['LANGUES'], true) || $patch['langue'] === '')) $u['langue'] = $patch['langue'];
        if (array_key_exists('canaux', $patch)) { $cs = array_values(array_filter(is_array($patch['canaux']) ? $patch['canaux'] : explode(',', (string)$patch['canaux']), fn($x) => $x === 'email' || $x === 'sms')); $u['canaux'] = $cs ? implode(',', $cs) : 'aucun'; }
        if (array_key_exists('notif_off', $patch)) $u['notif_off'] = implode(',', array_filter(is_array($patch['notif_off']) ? $patch['notif_off'] : explode(',', (string)$patch['notif_off']), fn($x) => in_array($x, CFG()['NOTIF_TYPES'], true)));
        if ($actor['role'] === 'admin' || (!$own && self::canCreate($actor, $u['role']))) {
            if (array_key_exists('note', $patch)) $u['note'] = Format::clip($patch['note'], 300);
            if ($u['role'] === 'prof') {
                if (array_key_exists('mode_paie', $patch) && in_array($patch['mode_paie'], CFG()['MODES_PAIE'], true)) $u['mode_paie'] = $patch['mode_paie'];
                if (array_key_exists('taux', $patch)) $u['taux'] = Format::s(($patch['taux'] ?? '') === '' ? 0 : Format::montant($patch['taux'], true));
            }
        }
        if ($actor['role'] === 'admin') {
            if (array_key_exists('droits', $patch) && $u['role'] === 'secretaire') $u['droits'] = self::droitsList($patch['droits']);
            if (array_key_exists('actif', $patch)) {
                if ($own && !self::boolish($patch['actif'])) throw httpErr('Vous ne pouvez pas désactiver votre propre compte');
                $u['actif'] = self::boolish($patch['actif']) ? '1' : '0';
                if ($u['role'] === 'admin' && $u['actif'] === '0') { $autre = false; foreach ($all as $x) if ($x['id'] !== $id && $x['role'] === 'admin' && $x['actif'] === '1') $autre = true; if (!$autre) throw httpErr('Il faut au moins un directeur actif'); }
            }
        }
        $res = $u; unset($u); Store::writeTable('Users', $all);
        return self::pub($res);
    }
    public static function setPassword(array $actor, $id, $password): array {
        $all = self::list(); $i = null; foreach ($all as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Compte introuvable');
        $u = $all[$i];
        if ($actor['id'] !== $id && !($actor['role'] === 'admin' || ($actor['role'] === 'secretaire' && self::canCreate($actor, $u['role'])))) throw httpErr('Accès refusé', 'FORBIDDEN');
        $pw = (string)($password ?? ''); $temp = false; if ($pw === '') { $pw = self::tempPassword(); $temp = true; }
        $cred = Auth::makeCredentials($pw);
        $u['password_hash'] = $cred['password_hash']; $u['salt'] = $cred['salt']; if ($temp) $u['invite'] = '1'; elseif ($actor['id'] === $id) $u['invite'] = '0';
        $all[$i] = $u; Store::writeTable('Users', $all); Auth::revokeAll(Store::tenantCode(), $id); Auth::closeSessions(Store::tenantCode(), $id, $actor['id'] === $id ? Auth::$courant : null);
        $out = ['password' => $temp ? $pw : ''];
        if ($temp) { $inv = self::sendInvite($u, $pw); $out['message'] = $inv['message']; $out['email_envoye'] = $inv['email_envoye']; $out['sms_envoye'] = $inv['sms_envoye']; }
        return $out;
    }
    public static function changeOwnPassword(array $user, $oldPw, $newPw): bool {
        if (!Auth::check($user, $oldPw)) throw httpErr('Mot de passe actuel incorrect');
        self::setPassword($user, $user['id'], $newPw); return true;
    }
    public static function setInvited($id): void { $all = self::list(); foreach ($all as $k => $u) if ($u['id'] === $id && $u['invite'] === '1') { $all[$k]['invite'] = '0'; Store::writeTable('Users', $all); return; } }
    public static function accept(array $user): array {
        $all = self::list(); foreach ($all as $k => $u) if ($u['id'] === $user['id']) { $all[$k]['cgu_version'] = CFG()['CGU_VERSION']; $all[$k]['cgu_date'] = Dates::now(); Store::writeTable('Users', $all); return self::pub($all[$k]); }
        throw httpErr('Compte introuvable');
    }
    public static function icalToken(array $user): string {
        $all = self::list(); foreach ($all as $k => $u) if ($u['id'] === $user['id']) { if ($u['ical'] === '') { $all[$k]['ical'] = substr(bin2hex(random_bytes(16)), 0, 24); Store::writeTable('Users', $all); } return Store::tenantCode() . '.' . $all[$k]['ical']; }
        throw httpErr('Compte introuvable');
    }
    public static function byIcal($token): ?array { foreach (self::list() as $u) if ($u['ical'] !== '' && $u['ical'] === $token && $u['actif'] === '1') return $u; return null; }
    private static function nouveau(string $role, string $email, array $cred, string $nom): array {
        return ['id' => newId('U'), 'nom' => $nom, 'email' => $email, 'tel' => '', 'role' => $role, 'droits' => '', 'actif' => '1', 'password_hash' => $cred['password_hash'], 'salt' => $cred['salt'], 'cree_le' => Dates::today(), 'mode_paie' => '', 'taux' => '', 'notif_off' => '', 'langue' => '', 'ical' => '', 'note' => '', 'invite' => '0', 'cgu_version' => '', 'cgu_date' => '', 'canaux' => ''];
    }
    private static function ensure(string $role, $email, $password, $nom, string $defNom): void {
        $all = self::list(); $e = Format::email($email); $cred = Auth::makeCredentials($password); $found = false;
        foreach ($all as $k => $x) if ($x['role'] === $role && $x['email'] === $e) { $all[$k]['password_hash'] = $cred['password_hash']; $all[$k]['salt'] = $cred['salt']; $all[$k]['actif'] = '1'; $found = true; }
        if (!$found) $all[] = self::nouveau($role, $e, $cred, $nom ?: $defNom);
        Store::writeTable('Users', $all);
    }
    public static function ensureAdmin($email, $password, $nom): void { self::ensure('admin', $email, $password, $nom, 'Directeur'); }
    public static function ensureOwner($email, $password, $nom): void { self::ensure('owner', $email, $password, $nom, 'Éditeur'); }
}
