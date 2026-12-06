<?php
/** Envoi des e-mails (texte brut) : fonction mail() du serveur, ou SMTP si config.php contient « smtp ». Remplace MailApp d'Apps Script. */
final class Mail {
    /** Messages envoyés pendant les tests (config « mail_capture ») au lieu d'être expédiés. */
    public static array $sent = [];
    /** Adresse publique de l'application (liens des e-mails). */
    public static function shellUrl(): string { return rtrim((string)conf('app_url', ''), '/') . '/'; }
    public static function from(): string { return (string)conf('mail_from', 'noreply@localhost'); }
    public static function send(array $o): bool {
        if (Demo::actif()) return true; // démonstration : aucun message réel
        if (conf('mail_capture')) { self::$sent[] = $o; return true; }
        $from = self::from(); $name = 'Siraj';
        $headers = ['MIME-Version: 1.0', 'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>', 'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
        if (!empty($o['replyTo']) && Format::validEmail($o['replyTo'])) $headers[] = 'Reply-To: ' . preg_replace('/[\r\n]+/', ' ', $o['replyTo']);
        $to = preg_replace('/[\r\n]+/', '', (string)$o['to']);
        $body = chunk_split(base64_encode((string)($o['body'] ?? '')));
        $subject = '=?UTF-8?B?' . base64_encode((string)($o['subject'] ?? '')) . '?=';
        $smtp = conf('smtp');
        if (is_array($smtp) && !empty($smtp['host'])) { self::smtp($smtp, $from, $to, $subject, $body, $headers); return true; }
        if (!@mail($to, $subject, $body, implode("\r\n", $headers))) throw httpErr("Envoi de l'e-mail impossible (vérifiez la configuration du serveur de messagerie)");
        return true;
    }

    /**
     * Diagnostic du réglage d'envoi : une liste de contrôles [code, ok, détail] expliquant pourquoi un e-mail ne part pas.
     * Ne renvoie JAMAIS de valeur secrète (mot de passe, identifiant SMTP) : seulement « renseigné / absent » et le serveur visé.
     * $live = true : tente aussi la connexion au serveur SMTP (sans envoyer de message).
     */
    public static function diag(bool $live = false): array {
        $out = []; $add = function (string $code, bool $ok, string $detail = '') use (&$out) { $out[] = ['code' => $code, 'ok' => $ok, 'detail' => $detail]; };
        $f = getenv('SIRAJ_CONFIG') ?: (defined('SIRAJ_ROOT') ? SIRAJ_ROOT . '/config.php' : '');
        $add('config', $f !== '' && is_file($f), $f !== '' && is_file($f) ? basename($f) . ' · ' . date('Y-m-d H:i', (int)filemtime($f)) : '');
        $from = self::from(); $adr = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from;
        $add('from', Format::validEmail($adr), Format::validEmail($adr) ? (string)substr(strrchr($adr, '@'), 1) : '');
        $smtp = conf('smtp');
        if (!is_array($smtp)) {
            $add('smtp_bloc', false, ''); $add('mail_fn', function_exists('mail'), '');
            $sm = (string)ini_get('sendmail_path'); $bin = trim(explode(' ', $sm)[0] ?? '');
            $add('sendmail', $bin !== '' && is_file($bin), $bin !== '' && is_file($bin) ? '' : ($bin === '' ? '—' : basename($bin)));
            return $out;
        }
        $host = (string)($smtp['host'] ?? ''); $secure = strtolower((string)($smtp['secure'] ?? '')); $port = (int)($smtp['port'] ?? ($secure === 'ssl' ? 465 : 587));
        $add('smtp_bloc', true, ''); $add('smtp_host', $host !== '', $host !== '' ? $host . ':' . $port . ($secure !== '' ? ' (' . $secure . ')' : '') : '');
        $add('smtp_user', !empty($smtp['user']), ''); $add('smtp_pass', !empty($smtp['pass']), '');
        $hd = strtolower((string)preg_replace('/^[^.]+\./', '', $host)); $fd = strtolower((string)substr((string)strrchr($adr, '@'), 1));
        if ($host !== '' && $fd !== '') $add('from_domaine', $hd === $fd || str_ends_with($host, $fd) || str_ends_with($fd, $hd), $fd);
        if ($live && $host !== '') {
            $r = self::sonde($smtp); $add('connexion', $r['connexion'], $r['detail']);
            if ($r['connexion']) { if ($secure === 'tls') $add('starttls', $r['starttls'], ''); if (!empty($smtp['user'])) $add('auth', $r['auth'], $r['detail_auth']); }
        }
        return $out;
    }
    /** Connexion de contrôle (sans message) : renvoie l'étape atteinte et le code de réponse du serveur. */
    private static function sonde(array $c): array {
        $r = ['connexion' => false, 'starttls' => false, 'auth' => false, 'detail' => '', 'detail_auth' => ''];
        $host = (string)$c['host']; $secure = strtolower((string)($c['secure'] ?? '')); $port = (int)($c['port'] ?? ($secure === 'ssl' ? 465 : 587));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) { $r['detail'] = (string)preg_replace('/[^A-Za-z0-9 .:_()\/-]/', '', $errstr); return $r; }
        stream_set_timeout($fp, 8);
        $lire = function () use ($fp): string { $rep = ''; while (($l = fgets($fp, 1024)) !== false) { $rep .= $l; if (strlen($l) < 4 || $l[3] !== '-') break; } return substr($rep, 0, 3); };
        try {
            if ($lire() !== '220') { $r['detail'] = 'accueil refusé'; return $r; }
            $r['connexion'] = true; $nom = preg_replace('/[^A-Za-z0-9.-]/', '', parse_url((string)conf('app_url', ''), PHP_URL_HOST) ?: 'localhost') ?: 'localhost';
            fwrite($fp, "EHLO $nom\r\n"); $lire();
            if ($secure === 'tls') {
                fwrite($fp, "STARTTLS\r\n"); if ($lire() === '220' && @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { $r['starttls'] = true; fwrite($fp, "EHLO $nom\r\n"); $lire(); }
            }
            if (!empty($c['user']) && ($secure !== 'tls' || $r['starttls'])) {
                fwrite($fp, "AUTH LOGIN\r\n"); $a = $lire();
                if ($a === '334') { fwrite($fp, base64_encode((string)$c['user']) . "\r\n"); $lire(); fwrite($fp, base64_encode((string)($c['pass'] ?? '')) . "\r\n"); $a = $lire(); $r['auth'] = $a === '235'; }
                $r['detail_auth'] = $a;
            }
            @fwrite($fp, "QUIT\r\n");
        } finally { fclose($fp); }
        return $r;
    }
    /** Envoie un message d'essai (réglage vérifié de bout en bout) ; renvoie ['ok' => bool, 'erreur' => message court]. */
    public static function essai(string $to): array {
        try { self::send(['to' => $to, 'subject' => 'Siraj — essai d\'envoi', 'body' => "Ce message confirme que l'envoi d'e-mails de Siraj fonctionne.\n\nJawlaDev — https://jawladev.com/"]); return ['ok' => true, 'erreur' => '']; }
        catch (Throwable $e) { return ['ok' => false, 'erreur' => $e->getMessage()]; }
    }

    /** Réponse SMTP (éventuellement sur plusieurs lignes « 250-… » puis « 250 … ») : renvoie le code, lève une erreur si différent de l'attendu. */
    private static function smtpLire($fp, array $attendu): string {
        $rep = '';
        while (($ligne = fgets($fp, 1024)) !== false) { $rep .= $ligne; if (strlen($ligne) < 4 || $ligne[3] !== '-') break; }
        $code = substr($rep, 0, 3);
        if (!in_array($code, $attendu, true)) { error_log('SMTP : réponse inattendue « ' . trim($rep) . ' »'); throw httpErr("Envoi de l'e-mail impossible (le serveur de messagerie a refusé le message : vérifiez le réglage SMTP)"); }
        return $rep;
    }
    private static function smtpCmd($fp, string $cmd, array $attendu): string { fwrite($fp, $cmd . "\r\n"); return self::smtpLire($fp, $attendu); }
    /**
     * Envoi par un serveur SMTP : conf('smtp') = ['host' => 'mail.votre-domaine.dz', 'port' => 465, 'secure' => 'ssl' (port 465) | 'tls' (STARTTLS, port 587) | '', 'user' => 'noreply@votre-domaine.dz', 'pass' => '…'].
     * La boîte e-mail (user) est créée dans l'espace d'hébergement ; l'expéditeur (mail_from) doit être cette adresse ou en dépendre.
     */
    private static function smtp(array $c, string $from, string $to, string $subject, string $body, array $headers): void {
        $host = (string)$c['host']; $secure = strtolower((string)($c['secure'] ?? '')); $port = (int)($c['port'] ?? ($secure === 'ssl' ? 465 : 587));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) { error_log("SMTP : connexion à $host:$port impossible ($errstr)"); throw httpErr("Envoi de l'e-mail impossible (connexion au serveur de messagerie impossible)"); }
        stream_set_timeout($fp, 20);
        try {
            self::smtpLire($fp, ['220']);
            $nomHote = preg_replace('/[^A-Za-z0-9.-]/', '', parse_url((string)conf('app_url', ''), PHP_URL_HOST) ?: 'localhost') ?: 'localhost';
            self::smtpCmd($fp, 'EHLO ' . $nomHote, ['250']);
            if ($secure === 'tls') {
                self::smtpCmd($fp, 'STARTTLS', ['220']);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw httpErr("Envoi de l'e-mail impossible (connexion sécurisée refusée par le serveur de messagerie)");
                self::smtpCmd($fp, 'EHLO ' . $nomHote, ['250']);
            }
            if (!empty($c['user'])) {
                self::smtpCmd($fp, 'AUTH LOGIN', ['334']);
                self::smtpCmd($fp, base64_encode((string)$c['user']), ['334']);
                self::smtpCmd($fp, base64_encode((string)($c['pass'] ?? '')), ['235']);
            }
            self::smtpCmd($fp, 'MAIL FROM:<' . $from . '>', ['250']);
            self::smtpCmd($fp, 'RCPT TO:<' . $to . '>', ['250', '251']);
            self::smtpCmd($fp, 'DATA', ['354']);
            $entetes = array_merge($headers, ['To: ' . $to, 'Subject: ' . $subject, 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $nomHote . '>']);
            $msg = str_replace("\n", "\r\n", str_replace("\r\n", "\n", implode("\r\n", $entetes) . "\r\n\r\n" . $body));
            $msg = preg_replace('/^\./m', '..', $msg); // transparence du point (RFC 5321)
            fwrite($fp, $msg . "\r\n.\r\n");
            self::smtpLire($fp, ['250']);
            @self::smtpCmd($fp, 'QUIT', ['221']);
        } finally { fclose($fp); }
    }
}
