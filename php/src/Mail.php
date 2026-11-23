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
