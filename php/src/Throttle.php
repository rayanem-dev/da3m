<?php
/**
 * Délai croissant sur les échecs de connexion (aucun compte n'est jamais verrouillé : on ralentit, on ne bloque pas).
 * Trois compteurs sur 15 minutes, par empreinte (jamais d'adresse ni d'identifiant en clair dans la table de cache) :
 *   - couple adresse + identifiant : 4e échec => attente de 2 s, puis 4, 8… jusqu'à 300 s ;
 *   - adresse seule (robot) : au-delà de 20 échecs, même progression ;
 *   - identifiant seul, depuis plusieurs adresses : au-delà de 10 échecs, attente de 60 s au plus (le directeur reste joignable).
 */
final class Throttle {
    const FENETRE = 900;
    private static function cle(string $type, string $v): string { return 'TH_' . $type . '_' . substr(hash('sha256', $v), 0, 32); }
    private static function etat(string $k): array { $r = Cache::get($k); $j = $r ? json_decode($r, true) : null; return is_array($j) ? $j : ['n' => 0, 't' => 0]; }
    /** Secondes d'attente imposées pour n échecs au-delà du seuil. */
    public static function delai(int $n, int $seuil, int $max): int { return $n < $seuil ? 0 : min($max, (int)pow(2, $n - $seuil + 1)); }
    private static function cles(string $code, string $ident): array {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'); $id = $code . '|' . strtolower(preg_replace('/\s/', '', $ident));
        return ['pair' => self::cle('P', $ip . '|' . $id), 'ip' => self::cle('I', $ip), 'id' => self::cle('N', $id)];
    }
    /** Refuse (code THROTTLE) tant que l'attente n'est pas écoulée, même si le mot de passe est bon. */
    public static function verifier(string $code, string $ident): void {
        $k = self::cles($code, $ident); $now = time(); $attente = 0;
        foreach ([['pair', 4, 300], ['ip', 21, 300], ['id', 11, 60]] as [$t, $seuil, $max]) {
            $e = self::etat($k[$t]); $d = self::delai((int)$e['n'], $seuil, $max);
            if ($d > 0) $attente = max($attente, (int)$e['t'] + $d - $now);
        }
        if ($attente > 0) throw httpErr('Trop de tentatives : patientez un instant avant de réessayer', 'THROTTLE');
    }
    public static function echec(string $code, string $ident): void {
        foreach (self::cles($code, $ident) as $key) { $e = self::etat($key); Cache::put($key, json_encode(['n' => (int)$e['n'] + 1, 't' => time()]), self::FENETRE); }
    }
    public static function succes(string $code, string $ident): void { Cache::remove(self::cles($code, $ident)['pair']); }
}
