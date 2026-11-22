<?php
/** SMS automatiques via un « téléphone passerelle » Android (HTTPS, identifiant / mot de passe de l'école). Miroir de Sms.gs. */
final class Sms {
    const TYPES = ['invitation', 'rappel_veille', 'rappel_1h', 'horaire', 'annonce', 'absence', 'paiement_du', 'paiement_recu', 'fichier', 'evaluation', 'message', 'bilan_jour'];
    const PRIVE = '/^(localhost|127\.|10\.|192\.168\.|169\.254\.|172\.(1[6-9]|2\d|3[01])\.|0\.|\[|.*\.(local|internal|lan)$)/i';
    public static function checkUrl($v): string {
        $v = trim((string)($v ?? '')); if ($v === '') return '';
        if (!preg_match('~^https://([^/:?#\s]+)(:\d{1,5})?(/[^\s]*)?$~', $v, $m) || strlen($v) > 200 || preg_match(self::PRIVE, $m[1])) throw httpErr('Passerelle SMS : adresse https publique requise');
        return $v;
    }
    public static function types(?array $p = null): array { return array_values(array_filter(explode(',', (string)(($p ?? Params::get())['sms_types'] ?? '')), fn($x) => in_array($x, self::TYPES, true))); }
    public static function configured(?array $p = null): bool { $p = $p ?? Params::get(); return $p['sms_actif'] === '1' && $p['sms_url'] !== '' && $p['sms_user'] !== '' && $p['sms_pass'] !== ''; }
    public static function typeOn($type, ?array $p = null): bool { return self::configured($p) && in_array($type, self::types($p), true); }
    public static function numero($tel, ?array $p = null): string { $d = Format::phone($tel); return $d !== '' && strlen($d) >= 8 ? '+' . preg_replace('/\D/', '', (string)(($p ?? Params::get())['wa_indicatif'] ?: '213')) . $d : ''; }
    private static function clipText($s): string { return mb_substr(preg_replace('/\s+\n/', "\n", (string)$s), 0, 480); }
    private static function note(bool $ok, string $info): void { try { Cache::put('SMSLAST_' . Store::tenantCode(), json_encode(['ok' => $ok, 'date' => Dates::now(), 'info' => mb_substr($info, 0, 120)]), 21600); } catch (Throwable $e) { /* ignore */ } }
    private static function last() { try { $v = Cache::get('SMSLAST_' . Store::tenantCode()); return $v ? json_decode($v, true) : null; } catch (Throwable $e) { return null; } }
    private static function quota(array $p): bool { $max = max(1, min(500, (int)$p['sms_plafond'] ?: 40)); $tranche = intdiv((int)substr(Dates::now(), 11, 2), 6); return Format::allow('SMSD_' . Store::tenantCode() . '_' . Dates::today() . '_' . $tranche, $max, 21600); }
    public static function post($to, $text, ?array $p = null): bool {
        $p = $p ?? Params::get(); if (!self::configured($p) || !$to) return false;
        if (!self::quota($p)) { self::note(false, 'plafond'); return false; }
        try {
            $c = Http::post($p['sms_url'], json_encode(['message' => self::clipText($text), 'phoneNumbers' => [$to]], JSON_UNESCAPED_UNICODE), ['Authorization: Basic ' . base64_encode($p['sms_user'] . ':' . $p['sms_pass'])]);
            $ok = $c >= 200 && $c < 300; self::note($ok, $ok ? 'ok' : 'HTTP ' . $c); return $ok;
        } catch (Throwable $e) { self::note(false, 'réseau'); error_log('SMS non envoyé : ' . $e->getMessage()); return false; }
    }
    public static function notify(array $u, $type, array $msg): bool {
        $p = Params::get(); if (!self::typeOn($type, $p) || !Users::canal($u, 'sms')) return false;
        $to = self::numero($u['tel'], $p); if (!$to) return false;
        return self::post($to, ($p['nom'] ?: 'Siraj') . ' — ' . $msg['t'] . (!empty($msg['b']) ? ' : ' . $msg['b'] : ''), $p);
    }
    public static function invitation(array $u, string $message): bool {
        $p = Params::get(); if (!self::typeOn('invitation', $p)) return false;
        $to = self::numero($u['tel'], $p); return $to ? self::post($to, $message, $p) : false;
    }
    public static function test(array $actor): array {
        $p = Params::get(); if (!self::configured($p)) throw httpErr('SMS non configuré');
        $to = self::numero($actor['tel'], $p); if (!$to) throw httpErr('Ajoutez votre téléphone dans votre profil pour tester');
        if (!self::post($to, ($p['nom'] ?: 'Siraj') . ' — test SMS Siraj : tout fonctionne.', $p)) throw httpErr('Envoi SMS refusé par la passerelle');
        return ['ok' => true];
    }
    public static function status(): array { $p = Params::get(); return ['configure' => self::configured($p), 'actif' => $p['sms_actif'] === '1', 'dernier' => self::last()]; }
}
