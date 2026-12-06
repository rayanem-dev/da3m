<?php
/** Mise en forme et nettoyage des saisies. Miroir de Format.gs. */
final class Format {
    public static function group(string $s): string { return preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', $s); }
    public static function money($n): string { return self::group((string)(int)round((float)$n)) . ' DA'; }
    public static function stripAccents($s): string { $s = (string)$s; return class_exists('Normalizer') ? preg_replace('/\p{Mn}/u', '', Normalizer::normalize($s, Normalizer::FORM_D)) : $s; }
    public static function norm($s): string { return trim(preg_replace('/\s+/', ' ', mb_strtolower(self::stripAccents($s)))); }
    /** Comparaison de noms insensible à la casse et aux accents (équivalent de localeCompare « base »). */
    public static function cmp($a, $b): int { return strcmp(self::norm($a), self::norm($b)); }
    /** Limite d'envois (anti-spam) : true si l'action est encore permise. */
    public static function allow(string $key, int $max, int $seconds): bool {
        $n = (int)(Cache::get($key) ?? 0); if ($n >= $max) return false;
        Cache::put($key, (string)($n + 1), min($seconds, 86400)); return true;
    }
    public static function clip($v, int $n): string { return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]+/', ' ', (string)($v ?? ''))), 0, $n); }
    public static function validEmail($v): bool { return (bool)preg_match('/^\S+@\S+\.\S+$/', trim((string)$v)); }
    public static function email($v): string { $v = strtolower(trim((string)($v ?? ''))); return preg_match('/^\S+@\S+\.\S+$/', $v) ? $v : ''; }
    /** Téléphone : chiffres seulement, format national algérien sans zéro initial. */
    public static function phone($v): string {
        $d = preg_replace('/[^\d]/', '', (string)($v ?? ''));
        if (strpos($d, '00213') === 0) $d = substr($d, 5); elseif (strpos($d, '213') === 0 && strlen($d) > 9) $d = substr($d, 3);
        return preg_replace('/^0+/', '', $d);
    }
    public static function num($v, $def = 0): float {
        $s = str_replace([',', ' ', "\u{00a0}"], ['.', '', ''], trim((string)($v ?? '')));
        return $s !== '' && is_numeric($s) ? (float)$s : (float)$def;
    }
    /** Arrondi comme Math.round (la moitié vers le haut) et nombre « entier si entier » pour le JSON. */
    /** Montant saisi : refuse tout ce qui n'est pas un nombre fini, négatif (ou nul sauf $zero) et au-delà de 10 millions. */
    public static function montant($v, bool $zero = false): float {
        $m = self::num($v, NAN);
        if (!is_finite($m) || $m < 0 || ($m == 0 && !$zero)) throw httpErr('Montant invalide');
        if ($m > 10000000) throw httpErr('Montant trop élevé');
        return $m;
    }
    /** Nombre borné [min, max] (capacités, nombre de séances…) : hors limites = refusé, jamais corrigé en silence. */
    public static function borne($v, float $min, float $max, $def): float {
        $n = self::num($v, $def);
        if ($n < $min || $n > $max) throw httpErr('Valeur hors limites');
        return $n;
    }
    public static function rnd($x): int { return (int)floor((float)$x + 0.5); }
    public static function n($x) { $f = (float)$x; return is_finite($f) && $f == floor($f) && abs($f) < 1e15 ? (int)$f : $f; }
    /** Nombre rendu comme en JavaScript (entier sans « .0 »). */
    public static function s($n): string { $f = (float)$n; return $f == (int)$f ? (string)(int)$f : rtrim(rtrim(number_format($f, 10, '.', ''), '0'), '.'); }
}
