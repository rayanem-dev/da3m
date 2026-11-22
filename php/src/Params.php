<?php
/** Réglages de l'école (table params : clé / valeur) avec valeurs par défaut. Miroir de Params.gs. */
final class Params {
    const DEFAULTS = [
        'nom' => '', 'ville' => '', 'tel' => '', 'email' => '', 'adresse' => '', 'logo' => '',
        'theme' => 'nuit', 'langue' => 'fr',
        'absence_regle' => 'compte', 'prorata' => '1', 'relance_jours' => '-3,0,3,7',
        'rappel_veille' => '1', 'rappel_1h' => '1',
        'notif_rappel_veille' => '1', 'notif_rappel_1h' => '1', 'notif_horaire' => '1', 'notif_annonce' => '1', 'notif_absence' => '1', 'notif_paiement_du' => '1', 'notif_paiement_recu' => '1', 'notif_fichier' => '1', 'notif_evaluation' => '1', 'notif_message' => '1', 'notif_bilan_jour' => '1',
        'email_notifs' => '1', 'vacances' => '[]', 'recu_compteur' => '0', 'recu_prefixe' => 'R', 'horizon_semaines' => '8',
        'prof_voit_messages' => '1', 'prof_voit_compta' => '0', 'wa_indicatif' => '213',
        'sms_actif' => '0', 'sms_types' => 'invitation', 'sms_url' => '', 'sms_user' => '', 'sms_pass' => '', 'sms_plafond' => '40',
        'mode_libre' => '1',
    ];
    public static function get(): array {
        $o = self::DEFAULTS;
        foreach (Store::readTable('Params') as $r) if ($r['cle'] !== '') $o[$r['cle']] = $r['valeur'];
        return $o;
    }
    public static function set(?array $patch): array {
        $rows = Store::readTable('Params'); $by = [];
        foreach ($rows as $i => $r) $by[$r['cle']] = $i;
        foreach (($patch ?? []) as $k => $v) {
            if (!array_key_exists($k, self::DEFAULTS)) continue;
            $v = $v === null ? '' : (is_bool($v) ? ($v ? '1' : '0') : (string)$v);
            if ($k === 'logo') { if (strlen($v) > 45000) throw httpErr('Logo trop volumineux'); if ($v !== '' && !preg_match('~^data:image/(png|jpeg|webp|gif);base64,[A-Za-z0-9+/=]+$~', $v)) throw httpErr('Logo invalide'); }
            if ($k === 'theme' && !Themes::has($v)) throw httpErr('Thème inconnu');
            if ($k === 'langue' && !in_array($v, CFG()['LANGUES'], true)) throw httpErr('Langue inconnue');
            if ($k === 'absence_regle' && !in_array($v, ['compte', 'justifiee_credit', 'jamais'], true)) throw httpErr("Règle d'absence inconnue");
            if ($k === 'relance_jours' && !preg_match('/^\s*-?\d{1,3}(\s*,\s*-?\d{1,3})*\s*$|^\s*$/', $v)) throw httpErr('Relances : jours séparés par des virgules (ex. -3,0,3,7)');
            if ($k === 'vacances') {
                $a = json_decode($v, true); if (!is_array($a)) throw httpErr('Vacances invalides');
                $v = json_encode(array_values(array_map(fn($x) => ['du' => $x['du'], 'au' => $x['au'], 'nom' => Format::clip($x['nom'] ?? '', 60)], array_filter($a, fn($x) => is_array($x) && Dates::isDate($x['du'] ?? null) && Dates::isDate($x['au'] ?? null)))), JSON_UNESCAPED_UNICODE);
            }
            if ($k === 'sms_url') $v = Sms::checkUrl($v);
            if ($k === 'sms_types') $v = implode(',', array_filter(explode(',', $v), fn($x) => in_array($x, Sms::TYPES, true)));
            if ($k === 'sms_user') $v = Format::clip($v, 80);
            if ($k === 'sms_pass') { if ($v === '') continue; $v = Format::clip($v, 120); }
            if ($k === 'sms_plafond') $v = (string)max(1, min(500, (int)round(Format::num($v, 40))));
            if (preg_match('/^(rappel_|notif_|email_notifs|prorata|prof_voit|mode_libre|sms_actif)/', $k)) $v = ($v === '1' || $v === 'true') ? '1' : '0';
            if (in_array($k, ['nom', 'ville', 'tel', 'email', 'adresse'], true)) $v = Format::clip($v, 120);
            if (isset($by[$k])) $rows[$by[$k]]['valeur'] = $v; else { $rows[] = ['cle' => $k, 'valeur' => $v]; $by[$k] = count($rows) - 1; }
        }
        Store::writeTable('Params', $rows);
        return self::get();
    }
    public static function pub(?array $p = null): array {
        $p = $p ?? self::get(); $o = $p;
        $o['sms_pass_defini'] = !empty($p['sms_pass']) ? '1' : '0'; unset($o['sms_pass']); // le secret de la passerelle ne quitte jamais le serveur
        $v = json_decode((string)($p['vacances'] ?? '[]'), true); $o['vacances_liste'] = is_array($v) ? $v : [];
        return $o;
    }
    public static function relanceJours(?array $p = null): array {
        $out = [];
        foreach (explode(',', (string)(($p ?? self::get())['relance_jours'] ?? '')) as $x) { $x = trim($x); if ($x !== '' && is_numeric($x)) $out[] = (int)$x; }
        return $out;
    }
    public static function nextReceipt(): string {
        $p = self::get(); $n = (int)$p['recu_compteur'] + 1; self::set(['recu_compteur' => (string)$n]);
        return ($p['recu_prefixe'] ?: 'R') . '-' . substr(Dates::today(), 0, 4) . '-' . substr('0000' . $n, -4);
    }
}
