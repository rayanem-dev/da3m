<?php
/**
 * API d'administration en LECTURE SEULE pour la console JawlaDev (appel de serveur à serveur) :
 *   GET /jawla-admin/v1/ping     -> {"api":1,"app":"siraj","version":"…"}
 *   GET /jawla-admin/v1/clients  -> écoles (clients) et état réel de leur licence.
 * Signature HMAC-SHA256 avec la clé secrète JAWLA_ADMIN_KEY (variable d'environnement de l'hébergement, jamais dans le dépôt).
 * Aucune écriture dans la base (hors nonces à usage unique et compteur d'appels, dans la table de cache), aucun mot de passe,
 * aucun utilisateur, aucune donnée d'élève : uniquement les champs du contrat. Indépendante de l'authentification et du compte suprême.
 */
final class JawlaAdmin {
    const API = 1; const MAX_CLIENTS = 2000; const PAR_MINUTE = 30; const TOLERANCE = 120; const NONCE_TTL = 300;

    /** Clé secrète (≥ 32 caractères), ou null si non configurée. */
    public static function cle(): ?string {
        $k = getenv('JAWLA_ADMIN_KEY');
        if (!is_string($k) || $k === '') $k = (string)($_SERVER['JAWLA_ADMIN_KEY'] ?? $_SERVER['REDIRECT_JAWLA_ADMIN_KEY'] ?? '');
        if ($k === '') $k = (string)conf('jawla_admin_key', '');
        return strlen($k) >= 32 ? $k : null;
    }
    private static function https(): bool {
        $h = strtolower((string)($_SERVER['HTTPS'] ?? '')); $p = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return ($h !== '' && $h !== 'off') || $p === 'https';
    }
    /** Journal des appels : date et résultat seulement (jamais la clé, jamais d'adresse IP). */
    private static function journal(string $resultat): void {
        try {
            $d = (string)conf('data_dir', ''); if ($d === '' || !is_dir($d)) return;
            $f = rtrim($d, '/') . '/jawla-admin.log';
            if (is_file($f) && filesize($f) > 1048576) @rename($f, $f . '.1');
            @file_put_contents($f, gmdate('Y-m-d\TH:i:s\Z') . "\t" . $resultat . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable $e) { /* le journal ne doit jamais bloquer */ }
    }
    private static function fin(int $code, ?array $corps, string $resultat): void {
        self::journal($resultat . ' ' . $code);
        http_response_code($code);
        if ($corps !== null) echo json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    /** Au plus 30 appels par minute et par adresse. */
    private static function limite(): bool {
        $k = 'JDR_' . substr(sha1((string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16) . '_' . intdiv(time(), 60);
        $p = Store::pdo();
        $p->prepare('INSERT INTO ' . Store::t('cache') . ' (k,v,expire) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v=CAST(CAST(v AS UNSIGNED)+1 AS CHAR)')->execute([$k, '1', time() + 120]);
        $s = $p->prepare('SELECT v FROM ' . Store::t('cache') . ' WHERE k=?'); $s->execute([$k]);
        return (int)$s->fetchColumn() <= self::PAR_MINUTE;
    }
    /** Enregistre le nonce ; false s'il a déjà été vu dans les 5 dernières minutes (rejeu). */
    private static function nonceNeuf(string $nonce): bool {
        $p = Store::pdo(); $k = 'JDN_' . $nonce;
        $p->prepare('DELETE FROM ' . Store::t('cache') . ' WHERE k=? AND expire<=?')->execute([$k, time()]);
        try { $p->prepare('INSERT INTO ' . Store::t('cache') . ' (k,v,expire) VALUES (?,?,?)')->execute([$k, '1', time() + self::NONCE_TTL]); return true; }
        catch (PDOException $e) { if ($e->getCode() === '23000') return false; throw $e; }
    }
    /** Vérifie la signature ; true si la requête est authentique et neuve. */
    public static function signatureValide(string $cle, string $methode, string $chemin, string $corps, ?int $maintenant = null): bool {
        $t = (int)($_SERVER['HTTP_X_JD_TIME'] ?? 0); $n = (string)($_SERVER['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($_SERVER['HTTP_X_JD_SIG'] ?? '');
        if (abs(($maintenant ?? time()) - $t) > self::TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || !preg_match('/^[a-f0-9]{64}$/', $s)) return false;
        $attendu = hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $corps), $cle);
        if (!hash_equals($attendu, $s)) return false;
        return self::nonceNeuf($n);
    }
    /** Point d'entrée de public/jawla-admin.php. */
    public static function traiter(): void {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
        if (!self::https()) self::fin(403, ['ok' => false], 'http refusé'); // jamais de redirection : HTTPS seulement
        $cle = self::cle(); if ($cle === null) self::fin(503, ['ok' => false], 'clé absente');
        try {
            if (!self::limite()) self::fin(429, ['ok' => false], 'limite');
            $chemin = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            $corps = (string)file_get_contents('php://input');
            if (!self::signatureValide($cle, (string)($_SERVER['REQUEST_METHOD'] ?? ''), $chemin, $corps)) self::fin(401, ['ok' => false], 'signature refusée');
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') self::fin(405, ['ok' => false], 'méthode');
            $route = rtrim($chemin, '/');
            if (substr($route, -strlen('/jawla-admin/v1/ping')) === '/jawla-admin/v1/ping') { self::fin(200, self::ping(), 'ping'); }
            if (substr($route, -strlen('/jawla-admin/v1/clients')) === '/jawla-admin/v1/clients') { self::fin(200, self::clients(), 'clients'); }
            self::fin(404, ['ok' => false], 'route');
        } catch (Throwable $e) { error_log('jawla-admin : ' . get_class($e)); self::fin(503, ['ok' => false], 'erreur'); }
    }
    public static function ping(): array { return ['api' => self::API, 'app' => 'siraj', 'version' => (string)CFG()['VERSION']]; }

    private static function date($v): ?string { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null; }
    /** Statut RÉEL appliqué par l'application (Tenants::checkLicense) : suspendu, expiré, sinon essai / actif. */
    public static function statut(array $c, string $aujourdhui): string {
        if ($c['statut'] === 'suspendu') return 'suspendu';
        if ($c['fin_licence'] !== '' && $c['fin_licence'] < $aujourdhui) return 'expire';
        return $c['statut'] === 'essai' ? 'essai' : 'actif';
    }
    public static function licence(array $c, string $aujourdhui): array {
        $type = $c['statut'] === 'essai' ? 'essai' : ($c['plan'] === 'annuel' ? 'annuel' : ($c['plan'] === 'mensuel' ? 'mensuel' : 'autre'));
        return ['type' => $type, 'debut' => null, 'fin' => self::date($c['fin_licence']), 'statut' => self::statut($c, $aujourdhui)];
    }
    private static function client(array $c, string $aujourdhui): array {
        $n = null; $der = null;
        try {
            Tenants::inClient($c, function () use (&$n) { $n = (int)Store::pdo()->query('SELECT COUNT(*) FROM ' . Store::t('Users') . " WHERE actif='1'")->fetchColumn(); });
            foreach (Props::prefix('LC_' . $c['code'] . '_') as $v) { $j = json_decode($v, true); $l = is_array($j) ? (string)($j['last'] ?? '') : ''; if (preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.]+Z?$/', $l) && ($der === null || $l > $der)) $der = $l; }
        } catch (Throwable $e) { /* école illisible : champs à null */ }
        return ['id' => $c['code'], 'nom' => $c['nom'], 'contact_email' => Format::validEmail($c['contact']) ? Format::email($c['contact']) : null,
            'licence' => self::licence($c, $aujourdhui), 'utilisateurs' => $n, 'limite_utilisateurs' => null, 'modules' => null,
            'cree' => self::date($c['cree_le']), 'derniere_connexion' => $der];
    }
    public static function clients(): array {
        $auj = Dates::today(); $out = [];
        foreach (Tenants::list() as $c) { if ($c['code'] === Demo::CODE) continue; $out[] = self::client($c, $auj); if (count($out) >= self::MAX_CLIENTS) break; }
        return ['api' => self::API, 'app' => 'siraj', 'version' => (string)CFG()['VERSION'], 'generated' => gmdate('Y-m-d\TH:i:s\Z'), 'clients' => $out];
    }
}
