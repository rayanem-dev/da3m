<?php
/**
 * API d'administration en LECTURE SEULE pour la console JawlaDev (appel de serveur à serveur) :
 *   GET /jawla-admin/v1/ping     -> {"api":1,"app":"siraj","version":"…"}
 *   GET /jawla-admin/v1/clients  -> écoles (clients) et état réel de leur licence.
 * Signature HMAC-SHA256 avec la clé secrète JAWLA_ADMIN_KEY (variable d'environnement de l'hébergement, jamais dans le dépôt).
 * Contrat v2 (actions) : POST /evaluation et POST /licence (prolonger, fin, suspendre, reactiver, convertir), signés de la même façon,
 * avec l'en-tête X-JD-Idem (une action déjà vue renvoie le même résultat sans rien refaire). Un seul client par action, aucune suppression.
 * Contrat v3 (sauvegardes, règle commune des applications multisites) : GET /sauvegardes, POST /sauvegarde {espace|"tous"}, GET /sauvegardes/<id>/fichier
 * (lien signé à usage unique, 5 minutes, servi par GET /telechargement/<jeton>), POST /restauration {id, espace, confirme} (un seul espace, nom retapé, copie « avant »).
 * Lecture : aucune écriture dans la base (hors nonces à usage unique et compteur d'appels, dans la table de cache), aucun mot de passe,
 * aucun utilisateur, aucune donnée d'élève : uniquement les champs du contrat. Indépendante de l'authentification et du compte suprême.
 */
/** Refus métier d'une action (code HTTP + code d'erreur du contrat). */
final class AdminRefus extends Exception { public function __construct(public int $http, public string $err) { parent::__construct($err); } }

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
    private static $detail = '';
    private static function fin(int $code, ?array $corps, string $resultat): void {
        self::journal($resultat . ' ' . $code . (self::$detail !== '' ? ' ' . self::$detail : ''));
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
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && preg_match('#/jawla-admin/v1/(?:telechargement|fichier)/([a-f0-9]{32}|[a-f0-9]{48})/?$#', $chemin, $fm)) self::servir($fm[1]);   // jeton à usage unique : pas de signature
            if (!self::signatureValide($cle, (string)($_SERVER['REQUEST_METHOD'] ?? ''), $chemin, $corps)) self::fin(401, ['ok' => false], 'signature refusée');
            $route = rtrim($chemin, '/'); $methode = (string)($_SERVER['REQUEST_METHOD'] ?? '');
            $rel = preg_match('#/jawla-admin/v1/(.+)$#', $route, $rm) ? $rm[1] : '';
            if ($methode === 'POST') {
                if (in_array($rel, ['evaluation', 'licence', 'sauvegarde', 'restauration'], true)) self::action($rel, $corps);
                self::fin(404, ['ok' => false, 'err' => 'absent'], 'route');
            }
            if ($methode !== 'GET') self::fin(405, ['ok' => false], 'méthode');
            if ($rel === 'ping') { self::fin(200, self::ping(), 'ping'); }
            if ($rel === 'clients') { self::fin(200, self::clients(), 'clients'); }
            if ($rel === 'sauvegardes') { self::fin(200, self::sauvegardes(), 'sauvegardes'); }
            if (preg_match('#^sauvegardes/([A-Za-z0-9.-]{1,80})/fichier$#', $rel, $m)) self::lien($m[1], substr($route, 0, (int)strpos($route, '/jawla-admin/v1/')));
            self::fin(404, ['ok' => false], 'route');
        } catch (Throwable $e) { error_log('jawla-admin : ' . get_class($e)); self::fin(503, ['ok' => false], 'erreur'); }
    }
    /** Réponse d'échec (le résultat d'un échec n'est pas mémorisé : l'action pourra être rejouée corrigée). */
    private static function refus(int $http, string $err): void { self::fin($http, ['ok' => false, 'err' => $err], 'refus ' . $err); }
    private static function action(string $route, string $corps): void {
        $idem = (string)($_SERVER['HTTP_X_JD_IDEM'] ?? '');
        if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) self::refus(400, 'idem');
        self::$detail = 'idem=' . $idem . ' action=' . $route;
        $b = json_decode($corps, true); if (!is_array($b) || array_is_list($b)) self::refus(400, 'corps');
        // Idempotence : la clé est réservée AVANT d'agir (deux envois simultanés ne font qu'une action).
        $p = Store::pdo(); $k = 'JDI_' . $idem; $t = Store::t('cache');
        $p->prepare('DELETE FROM ' . $t . ' WHERE k=? AND expire<=?')->execute([$k, time()]);
        try { $p->prepare('INSERT INTO ' . $t . ' (k,v,expire) VALUES (?,?,?)')->execute([$k, '', time() + 400 * 86400]); }
        catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $s = $p->prepare('SELECT v FROM ' . $t . ' WHERE k=?'); $s->execute([$k]); $v = (string)$s->fetchColumn();
            if ($v === '') self::refus(409, 'en_cours');
            self::$detail .= ' rejeu'; http_response_code(200); self::journal('rejeu 200 ' . self::$detail); echo $v; exit;
        }
        try { [$cle, $val] = $route === 'evaluation' ? ['client', self::evaluation($b)] : ($route === 'licence' ? ['client', self::licenceAction($b)] : ($route === 'sauvegarde' ? ['sauvegarde', self::sauvegarde($b)] : ['restauration', self::restauration($b)])); }
        catch (AdminRefus $r) { $p->prepare('DELETE FROM ' . $t . ' WHERE k=?')->execute([$k]); self::refus($r->http, $r->err); }
        catch (Throwable $e) { $p->prepare('DELETE FROM ' . $t . ' WHERE k=?')->execute([$k]); throw $e; }
        $rep = json_encode(['ok' => true] + (is_array($val) && isset($val['_haut']) ? $val['_haut'] : [$cle => $val]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $p->prepare('UPDATE ' . $t . ' SET v=? WHERE k=?')->execute([$rep, $k]);
        http_response_code(200); self::journal('ok 200 ' . self::$detail); echo $rep; exit;
    }
    // ----- sauvegardes (contrat v3) -----
    /** École (espace) existante, hors démonstration ; sinon refus 404. */
    private static function espace($v): array {
        $c = is_string($v) && $v !== '' ? Tenants::find(Tenants::normCode($v)) : null;
        if (!$c || $c['code'] === Demo::CODE || $c['classeur_id'] === '') throw new AdminRefus(404, 'espace');
        return $c;
    }
    /** Dernière sauvegarde « auto » réussie la plus ancienne parmi les écoles ; null si une école n'en a aucune. */
    private static function derniereOk(): ?string {
        $min = null;
        foreach (Backup::ecolesSauvegardables() as $c) {
            $d = null; foreach (Backup::liste($c['code']) as $b) if ($b['type'] === 'auto') { $d = $b['date']; break; }
            if ($d === null) return null; if ($min === null || $d < $min) $min = $d;
        }
        return $min;
    }
    /** Prochaine sauvegarde programmée par la console : minuit, heure d'Alger (UTC+1, sans heure d'été). */
    public static function prochaine(?int $now = null): string {
        $now = $now ?? time(); $d = (intdiv($now + 3600, 86400) + 1) * 86400 - 3600; return gmdate('Y-m-d\TH:i:s', $d + 3600) . '+01:00';
    }
    public static function sauvegardes(): array {
        return ['api' => self::API, 'app' => 'siraj', 'version' => (string)CFG()['VERSION'], 'generated' => gmdate('Y-m-d\TH:i:s\Z'), 'sauvegardes' => Backup::entrees(), 'derniere_ok' => self::derniereOk(), 'prochaine' => self::prochaine(),
            'rotation' => ['quotidiennes' => Backup::QUOTIDIENNES, 'mensuelles_jours' => Backup::MENSUELLES_JOURS, 'manuelles' => Backup::MANUELLES_ECOLE, 'avant_restauration_jours' => Backup::AVANT_JOURS, 'chiffrement' => 'aes-256-gcm']];
    }
    /** POST /sauvegarde {espace: code | "tous", type?: auto | manuelle} : « tous » = un fichier par école (portée espace) ; sinon une seule école. */
    public static function sauvegarde(array $b): array {
        $esp = $b['espace'] ?? null; $type = $b['type'] ?? 'auto';
        if (!is_string($esp) || trim($esp) === '' || !in_array($type, ['auto', 'manuelle'], true)) throw new AdminRefus(400, 'corps');
        if (Backup::pret() !== null) throw new AdminRefus(503, 'indisponible');
        $tous = strtolower(trim($esp)) === 'tous'; $cibles = $tous ? Backup::ecolesSauvegardables() : [self::espace($esp)];
        $faites = []; $echecs = [];
        foreach ($cibles as $c) {
            try { $nom = Backup::creer($type === 'auto' ? 'auto' : 'manuel', $c); foreach (Backup::entrees() as $x) if ($x['id'] === $nom) $faites[] = $x; }
            catch (Throwable $e) { error_log('jawla-admin sauvegarde ' . $c['code'] . ' : ' . $e->getMessage()); $echecs[] = ['espace' => $c['code'], 'err' => 'echec']; }
        }
        self::$detail .= ' espace=' . ($tous ? 'tous' : $cibles[0]['code']) . ' faites=' . count($faites) . ' echecs=' . count($echecs); Backup::purger();
        if (!$faites && $cibles) throw new AdminRefus(500, 'echec');
        return ['_haut' => ['sauvegardes' => $faites, 'echecs' => $echecs] + (!$tous && $faites ? ['sauvegarde' => $faites[0]] : [])];
    }
    /** POST /restauration {id, espace, confirme} : un seul espace, nom de l'espace retapé, refus si le fichier ne correspond pas, copie « avant restauration » faite par Backup. */
    public static function restauration(array $b): array {
        $id = $b['id'] ?? null; $esp = $b['espace'] ?? null; $conf = $b['confirme'] ?? null;
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9.-]{1,80}$/', $id) || !is_string($esp) || $esp === '' || !is_string($conf) || trim($conf) === '' || strtolower(trim($esp)) === 'tous') throw new AdminRefus(400, 'corps');
        $c = self::espace($esp); self::$detail .= ' espace=' . $c['code'] . ' fichier=' . $id;
        $p = Backup::cheminFichier($id); if (!$p) throw new AdminRefus(404, 'introuvable');
        $m = Backup::inspecter($p); if (!$m) throw new AdminRefus(409, 'alteree');
        if (($m['app'] ?? '') !== 'siraj' || ($m['scope'] ?? 'tout') !== 'ecole' || ($m['ecole']['code'] ?? '') !== $c['code']) throw new AdminRefus(409, 'espace');   // jamais une autre école, jamais une nuit « toutes écoles » ni l'éditeur
        $norm = fn(string $x): string => preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($x), ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe']));
        $ok = $norm($conf) !== '' && in_array($norm($conf), [$norm((string)$c['nom']), $norm((string)$c['code'])], true);
        if (!$ok) throw new AdminRefus(400, 'confirmation');
        if ((int)($m['schema'] ?? 1) > Backup::SCHEMA) throw new AdminRefus(422, 'schema');
        try { $r = Tenants::inClient($c, fn() => Backup::restaurerPour($id, $c)); }
        catch (SirajError $e) { throw new AdminRefus(409, 'alteree'); }
        Cache::remove('ST_' . $c['code']);
        return ['id' => $id, 'espace' => $c['code'], 'avant' => (string)($r['secours'] ?? ''), 'date' => gmdate('Y-m-d\TH:i:s\Z')];
    }
    /** GET /sauvegardes/<id>/fichier : renvoie un lien signé à usage unique (5 minutes), jamais public. */
    private static function lien(string $id, string $base): void {
        try { $l = Backup::creerLien($id); } catch (SirajError $e) { self::fin(404, ['ok' => false, 'err' => 'introuvable'], 'lien refusé'); }
        self::$detail = 'fichier=' . $id;
        self::fin(200, ['ok' => true, 'url' => 'https://' . (string)($_SERVER['HTTP_HOST'] ?? '') . $base . '/jawla-admin/v1/telechargement/' . $l['jeton'], 'expire_le' => $l['expire'], 'expire' => $l['expire'], 'sha256' => $l['sha256'], 'taille' => $l['taille']], 'lien');
    }
    /** GET /fichier/<jeton> : sert le zip (en clair, empreinte vérifiée) une seule fois. */
    private static function servir(string $jeton): void {
        try { $f = Backup::consommerLien($jeton); } catch (SirajError $e) { $f = null; }
        if (!$f) self::fin(404, ['ok' => false, 'err' => 'lien'], 'téléchargement refusé');
        self::$detail = 'fichier=' . $f['nom']; self::journal('téléchargement 200 ' . self::$detail);
        header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . $f['nom'] . '"'); header('X-JD-Sha256: ' . hash('sha256', $f['octets'])); header('Content-Length: ' . strlen($f['octets']));
        http_response_code(200); echo $f['octets']; exit;
    }
    public static function evaluation(array $b): array {
        $nom = Format::clip($b['nom'] ?? '', 120); $email = Format::email($b['contact_email'] ?? ''); $j = $b['jours'] ?? null;
        if ($nom === '' || mb_strlen($nom) < 2 || $email === '' || !is_int($j) || $j < 1 || $j > 60) throw new AdminRefus(422, 'valeurs');
        $r = Tenants::createEvaluation($nom, $email, $j); $c = $r['ecole']; self::$detail .= ' client=' . $c['code'];
        $corps = self::inviteMail($c, $email, $r['secret']);
        try { Mail::send(['to' => $email, 'subject' => $corps[0], 'body' => $corps[1]]); } catch (Throwable $e) { error_log('jawla-admin : invitation non envoyée'); self::$detail .= ' mail=non'; }
        return self::client($c, Dates::today());
    }
    /** E-mail d'invitation : lien pour choisir le mot de passe, jamais de mot de passe. */
    private static function inviteMail(array $c, string $email, string $secret): array {
        $lien = Tenants::lien($c['code']) . '&reset=' . rawurlencode($email) . '&k=' . $secret; $nom = $c['nom']; $code = $c['code']; $fin = $c['fin_licence'];
        return ['Siraj — ' . $nom, "Bonjour,\n\nVotre espace d'essai « " . $nom . " » est prêt sur Siraj (jusqu'au " . $fin . ").\n\nChoisissez votre mot de passe avec ce lien (valable 7 jours) :\n" . $lien .
            "\n\nCode école : " . $code . "\nIdentifiant : " . $email . "\n\nمرحبا،\nفضاؤكم التجريبي « " . $nom . " » جاهز على سراج. اختاروا كلمة السر عبر الرابط أعلاه (صالح 7 أيام).\n\nHello,\nYour trial space \"" . $nom . "\" is ready on Siraj. Choose your password with the link above (valid for 7 days).\n\nJawlaDev — https://jawladev.com/"];
    }
    public static function licenceAction(array $b): array {
        $id = Tenants::normCode($b['id'] ?? ''); $c = $id !== '' && $id !== Demo::CODE && is_string($b['id'] ?? null) ? Tenants::find($id) : null;
        if (!$c) throw new AdminRefus(404, 'client');
        self::$detail .= ' client=' . $c['code']; $auj = Dates::today(); $act = (string)($b['action'] ?? '');
        $fin = function ($v): string { if (!is_string($v) || !Dates::isDate($v)) throw new AdminRefus(422, 'valeurs'); return $v; };
        if ($act === 'prolonger') {
            $j = $b['jours'] ?? null; if (!is_int($j) || $j < 1 || $j > 3660) throw new AdminRefus(422, 'valeurs');
            if ($c['fin_licence'] === '') throw new AdminRefus(409, 'sans_fin');
            $c['fin_licence'] = Dates::addDays(max($c['fin_licence'], $auj), $j);
        } elseif ($act === 'fin') { $c['fin_licence'] = $fin($b['date'] ?? null);
        } elseif ($act === 'suspendre') {
            if ($c['statut'] === 'suspendu') throw new AdminRefus(409, 'deja_suspendu');
            Props::set('JDPRE_' . $c['code'], $c['statut']); $c['statut'] = 'suspendu';
        } elseif ($act === 'reactiver') {
            if ($c['statut'] !== 'suspendu') throw new AdminRefus(409, 'pas_suspendu');
            $av = (string)Props::get('JDPRE_' . $c['code']); $c['statut'] = $av === 'essai' ? 'essai' : 'actif';
        } elseif ($act === 'convertir') {
            $type = $b['type'] ?? null; if (!in_array($type, ['mensuel', 'annuel'], true)) throw new AdminRefus(422, 'valeurs');
            $f = $fin($b['fin'] ?? null); if ($f < $auj) throw new AdminRefus(422, 'valeurs');
            $lim = $b['limite_utilisateurs'] ?? null; if ($lim !== null && (!is_int($lim) || $lim < 0 || $lim > 100000)) throw new AdminRefus(422, 'valeurs');
            if ($c['statut'] !== 'essai') throw new AdminRefus(409, 'deja_payant');
            $c['statut'] = 'actif'; $c['plan'] = $type; $c['fin_licence'] = $f; // la limite d'utilisateurs est validée mais pas appliquée : Siraj n'en a pas
        } else throw new AdminRefus(422, 'action');
        $rows = Tenants::list(); foreach ($rows as $k => $x) if ($x['code'] === $c['code']) $rows[$k] = $c; Tenants::save($rows); Cache::remove('ST_' . $c['code']);
        return self::client($c, $auj);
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
        $essai = $c['statut'] === 'essai' || ($c['statut'] === 'suspendu' && (string)Props::get('JDPRE_' . $c['code']) === 'essai');
        $type = $essai ? 'essai' : ($c['plan'] === 'annuel' ? 'annuel' : ($c['plan'] === 'mensuel' ? 'mensuel' : 'autre'));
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
