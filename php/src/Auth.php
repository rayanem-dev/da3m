<?php
/** Authentification : e-mail ou téléphone + mot de passe, sessions en base, « Rester connecté », mot de passe oublié. Miroir de Auth.gs. */
final class Auth {
    const ITER = 300; const ONLINE_SECONDS = 180;
    /** Empreinte « historique » (sel + SHA-256 répété) : celle d'Apps Script, toujours acceptée. */
    private static function legacyHash(string $password, string $salt): string { $d = $salt . $password; for ($i = 0; $i < self::ITER; $i++) $d = base64_encode(hash('sha256', $d, true)); return $d; }
    private static function newToken(): string { return uuid() . uuid(); }
    private static function tkey(string $code): string { return $code !== '' ? $code : 'MAIN'; }

    // ----- Activité : dernière connexion et présence en ligne -----
    private static function journalAdd(string $code, array $user): void {
        $list = json_decode(Props::get('LOG_ALL') ?? '[]', true) ?: [];
        array_unshift($list, [nowIso(), $code, mb_substr((string)($user['nom'] ?? ''), 0, 40), $user['role'] ?? '']);
        Props::set('LOG_ALL', json_encode(array_slice($list, 0, 60), JSON_UNESCAPED_UNICODE));
    }
    public static function journalSupport(string $code, array $user, ?array $cible): void { try { self::journalAdd($code, ['nom' => 'Support → ' . ($cible['nom'] ?? $user['nom'] ?? 'éditeur'), 'role' => 'support']); } catch (Throwable $e) { error_log('Accès support non journalisé : ' . $e->getMessage()); } }
    public static function journal(): array { return json_decode(Props::get('LOG_ALL') ?? '[]', true) ?: []; }
    private static function noteLogin(string $code, array $user): void {
        try {
            $k = 'LC_' . self::tkey($code) . '_' . $user['id']; $v = json_decode(Props::get($k) ?? '{}', true) ?: [];
            Props::set($k, json_encode(['last' => nowIso(), 'prev' => $v['last'] ?? '', 'n' => ((int)($v['n'] ?? 0)) + 1]));
            self::touch($code, $user['id'], true); self::journalAdd($code, $user);
        } catch (Throwable $e) { error_log('Connexion non notée : ' . $e->getMessage()); }
    }
    private static function touch(string $code, string $id, bool $force = false): void {
        try {
            $k = 'PRES_' . self::tkey($code); $m = json_decode(Cache::get($k) ?? '{}', true) ?: []; $now = time();
            if (!$force && isset($m[$id]) && $now - $m[$id] < 60) return;
            $m[$id] = $now; foreach ($m as $x => $t) if ($now - $t > 3600) unset($m[$x]);
            Cache::put($k, json_encode($m), 3600);
        } catch (Throwable $e) { /* présence facultative */ }
    }
    public static function activity(): array {
        $code = Store::tenantCode(); $m = json_decode(Cache::get('PRES_' . self::tkey($code)) ?? '{}', true) ?: []; $now = time(); $out = [];
        foreach (Store::readTable('Users') as $a) {
            if ($a['actif'] !== '1') continue;
            $v = json_decode(Props::get('LC_' . self::tkey($code) . '_' . $a['id']) ?? '{}', true) ?: []; $seen = $m[$a['id']] ?? 0;
            $out[] = ['id' => $a['id'], 'nom' => $a['nom'], 'role' => $a['role'], 'email' => $a['email'], 'tel' => $a['tel'], 'en_ligne' => $seen && $now - $seen < self::ONLINE_SECONDS, 'vu' => $seen ? gmdate('Y-m-d\TH:i:s.000\Z', $seen) : '', 'derniere' => $v['last'] ?? '', 'n' => (int)($v['n'] ?? 0)];
        }
        usort($out, fn($x, $y) => ((int)$y['en_ligne'] <=> (int)$x['en_ligne']) ?: (strcmp($y['derniere'], $x['derniere']) ?: strcoll((string)$x['nom'], (string)$y['nom'])));
        return $out;
    }
    public static function makeCredentials($password): array {
        if (!$password || mb_strlen((string)$password) < 6) throw httpErr('Mot de passe : 6 caractères minimum');
        return ['salt' => 'bcrypt', 'password_hash' => password_hash((string)$password, PASSWORD_DEFAULT)];
    }
    public static function check(?array $user, $password): bool {
        if (!$user || ($user['password_hash'] ?? '') === '') return false;
        $h = $user['password_hash']; $pw = (string)($password ?? '');
        if ($h[0] === '$') return password_verify($pw, $h);
        return !empty($user['salt']) && hash_equals($h, self::legacyHash($pw, $user['salt']));
    }

    public static function login($ident, $password, $code, $remember): array {
        $ident = strtolower(trim((string)($ident ?? ''))); if ($ident === '') throw httpErr('Identifiant ou mot de passe incorrect');
        if (Tenants::normCode($code) === Demo::CODE) Demo::ensureFresh();
        $tenant = Tenants::use($code);
        $tc = (string)($tenant['code'] ?? ''); Throttle::verifier($tc, $ident);
        $user = Users::find($ident);
        if (!self::check($user, $password)) { Throttle::echec($tc, $ident); throw httpErr('Identifiant ou mot de passe incorrect'); }
        Throttle::succes($tc, $ident);
        $token = self::newToken(); $c = (string)($tenant['code'] ?? '');
        Cache::put('S_' . hash('sha256', $token), $c . '|' . $user['id'], CFG()['SESSION_SECONDS']);
        self::noteLogin($c, $user);
        $out = ['token' => $token, 'user' => Users::pub($user)];
        if ($remember) $out['remember'] = self::issueRemember($c, $user['id']);
        return $out;
    }

    // ----- « Rester connecté » : jeton de reconnexion (30 jours), seule son empreinte est conservée côté serveur -----
    private static function rmKey(string $token): string { return 'RM_' . substr(preg_replace('/[^A-Za-z0-9]/', '', base64_encode(hash('sha256', $token, true))), 0, 40); }
    private static function issueRemember(string $code, string $userId): string {
        $now = time() * 1000; $mine = [];
        foreach (Props::prefix('RM_') as $k => $raw) {
            $v = json_decode($raw, true);
            if (!$v || $v['e'] < $now) { Props::delete($k); continue; }
            if ($v['a'] === $userId && $v['c'] === $code) $mine[] = ['k' => $k, 'e' => $v['e']];
        }
        usort($mine, fn($x, $y) => $x['e'] <=> $y['e']); while (count($mine) >= 3) { $o = array_shift($mine); Props::delete($o['k']); }
        $token = self::newToken();
        Props::set(self::rmKey($token), json_encode(['c' => $code, 'a' => $userId, 'e' => $now + CFG()['REMEMBER_DAYS'] * 86400000]));
        return $token;
    }
    public static function resume($rmToken): array {
        $key = self::rmKey((string)($rmToken ?: 'x')); $raw = Props::get($key); $v = $raw ? json_decode($raw, true) : null;
        if (!$v || $v['e'] < time() * 1000) { if ($raw) Props::delete($key); throw httpErr('Session expirée', 'SESSION'); }
        try { Tenants::use($v['c'] ?: CFG()['CODE_EDITEUR']); } catch (SirajError $e) { throw httpErr($e->getMessage(), 'SESSION'); }
        $user = Users::get($v['a']);
        if (!$user || $user['actif'] !== '1') { Props::delete($key); throw httpErr('Session expirée', 'SESSION'); }
        Props::delete($key);
        $token = self::newToken();
        Cache::put('S_' . hash('sha256', $token), $v['c'] . '|' . $user['id'], CFG()['SESSION_SECONDS']);
        self::noteLogin($v['c'], $user);
        return ['token' => $token, 'user' => Users::pub($user), 'remember' => self::issueRemember($v['c'], $user['id']), 'code' => $v['c']];
    }
    public static function forget($rmToken): bool { if ($rmToken) Props::delete(self::rmKey((string)$rmToken)); return true; }
    /** Jeton de la requête en cours (renseigné par Rpc::call) : la session qui change son mot de passe reste ouverte. */
    public static ?string $courant = null;
    /** Ferme les sessions ouvertes d'une personne (sauf la session $garder) ; les sessions de support de l'éditeur ne sont pas concernées. */
    public static function closeSessions(string $code, string $userId, ?string $garder = null): void {
        $p = Store::pdo(); $k = $garder !== null && $garder !== '' ? 'S_' . hash('sha256', $garder) : '';
        $p->prepare('DELETE FROM ' . Store::t('cache') . " WHERE k LIKE 'S\\_%' AND v=? AND k<>?")->execute([$code . '|' . $userId, $k]);
    }
    public static function revokeAll(string $code, string $userId): void {
        foreach (Props::prefix('RM_') as $k => $raw) { $v = json_decode($raw, true); if (!$v || ($v['a'] === $userId && $v['c'] === $code)) Props::delete($k); }
    }

    // ----- Mot de passe oublié : code à 6 chiffres par e-mail (30 min, 5 essais) -----
    private static function forgotKey(string $code, string $ident): string { return 'P_' . $code . '_' . $ident; }
    public static function forgot($ident, $code): array {
        $ident = strtolower(trim((string)($ident ?? ''))); $tenant = Tenants::use($code); $c = (string)($tenant['code'] ?? '');
        if (Format::validEmail($ident)) {
            $rl = 'F_' . $c . '_' . $ident; $n = (int)(Cache::get($rl) ?? 0);
            if ($n >= 3) throw httpErr('Trop de demandes pour cette adresse, réessayez dans une heure');
            if (!Format::allow('F_ALL_' . $c, 40, 3600)) throw httpErr('Trop de demandes en ce moment, réessayez plus tard');
            Cache::put($rl, (string)($n + 1), 3600);
            $user = Users::find($ident);
            if ($user) {
                $secret = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                Cache::put(self::forgotKey($c, $ident), json_encode(['h' => self::legacyHash($secret, $ident), 'n' => 0]), 1800);
                try { Mail::send(['to' => $ident, 'subject' => 'Siraj — code de réinitialisation', 'body' => 'Bonjour ' . $user['nom'] . ",\n\nVotre code de réinitialisation du mot de passe Siraj : " . $secret . "\n\nIl est valable 30 minutes.\n\nSi vous n'avez rien demandé, ignorez ce message."]); }
                catch (Throwable $e) { error_log('Code non envoyé : ' . $e->getMessage()); }
            }
        }
        return ['envoye' => true];
    }
    /** Lien d'invitation : secret à usage limité (7 jours, 5 essais) qui permet de choisir son mot de passe via resetPassword. */
    public static function invitationSecret(string $code, string $email): string {
        $ident = strtolower(trim($email)); $secret = bin2hex(random_bytes(10));
        Cache::put(self::forgotKey($code, $ident), json_encode(['h' => self::legacyHash($secret, $ident), 'n' => 0]), 7 * 86400);
        return $secret;
    }
    public static function resetPassword($ident, $secret, $newPassword, $code): array {
        $ident = strtolower(trim((string)($ident ?? ''))); $tenant = Tenants::use($code); $c = (string)($tenant['code'] ?? ''); $key = self::forgotKey($c, $ident);
        $raw = Cache::get($key); $st = $raw ? json_decode($raw, true) : null;
        if (!$st) throw httpErr('Code invalide ou expiré');
        if ($st['n'] >= 5) { Cache::remove($key); throw httpErr("Trop d'essais : demandez un nouveau code"); }
        if (!hash_equals($st['h'], self::legacyHash(trim((string)($secret ?? '')), $ident))) { $st['n']++; Cache::put($key, json_encode($st), 1800); throw httpErr('Code invalide ou expiré'); }
        $cred = self::makeCredentials($newPassword);
        $all = Users::list(); $i = null; foreach ($all as $k => $a) if ($a['actif'] === '1' && strtolower($a['email']) === $ident) $i = $k;
        if ($i === null) throw httpErr('Code invalide ou expiré');
        $all[$i]['password_hash'] = $cred['password_hash']; $all[$i]['salt'] = $cred['salt']; $all[$i]['invite'] = '0'; Store::writeTable('Users', $all);
        Cache::remove($key); self::revokeAll($c, $all[$i]['id']); self::closeSessions($c, $all[$i]['id']);
        return ['ok' => true];
    }
    public static function openSession(string $code, array $user): array {
        $token = self::newToken();
        Cache::put('S_' . hash('sha256', $token), $code . '|' . $user['id'] . '|S', CFG()['SESSION_SECONDS']); // « |S » : session de support
        return ['token' => $token, 'user' => Users::pub($user)];
    }
    public static function logout($token): void { if ($token) Cache::remove('S_' . hash('sha256', (string)$token)); }
    public static function userFromToken($token): array {
        if (!$token) throw httpErr('Session expirée', 'SESSION');
        $v = Cache::get('S_' . hash('sha256', (string)$token)); $i = $v !== null ? strpos($v, '|') : false;
        if ($i === false) throw httpErr('Session expirée', 'SESSION');
        $code = substr($v, 0, $i); $rest = explode('|', substr($v, $i + 1)); $id = $rest[0]; $support = ($rest[1] ?? '') === 'S';
        Tenants::use($code ?: CFG()['CODE_EDITEUR']);
        $user = Users::get($id);
        if (!$user || $user['actif'] !== '1') throw httpErr('Session expirée', 'SESSION');
        self::touch($code, $user['id']); if ($support) $user['_support'] = true;
        return $user;
    }
}
