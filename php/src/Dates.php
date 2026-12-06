<?php
/** Dates « AAAA-MM-JJ » et mois « AAAA-MM ». Miroir de Dates.gs (semaine commençant le dimanche). */
final class Dates {
    const MOIS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    public static function pad(int $n): string { return ($n < 10 ? '0' : '') . $n; }
    public static function daysInMonth(int $y, int $m): int { return (int)gmdate('t', gmmktime(0, 0, 0, $m, 1, $y)); }
    public static function monthKey(int $y, int $m): string { return $y . '-' . self::pad($m); }
    public static function parseKey(string $k): array { $p = explode('-', $k); return ['y' => (int)$p[0], 'm' => (int)$p[1]]; }
    public static function isMonthKey($k): bool { return is_string($k) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $k) === 1; }
    /** Date saisie : vide = $defaut ; présente mais invalide, avant 2000 ou (sauf $futur) au-delà de demain = refusée, jamais remplacée en silence. */
    public static function exige($s, ?string $defaut = null, bool $futur = false): string {
        if ($s === null || $s === '') return $defaut ?? self::today();
        if (!self::isDate($s) || $s < '2000-01-01' || $s > '2100-12-31') throw httpErr('Date invalide');
        if (!$futur && $s > self::addDays(self::today(), 1)) throw httpErr('Date dans le futur');
        return $s;
    }
    public static function isDate($s): bool { return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
    public static function ts(string $s): int { return gmmktime(0, 0, 0, (int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4)); }
    public static function addDays(string $s, int $n): string { return gmdate('Y-m-d', self::ts($s) + $n * 86400); }
    public static function diffDays(string $a, string $b): int { return (int)round((self::ts($b) - self::ts($a)) / 86400); }
    public static function today(): string { return (string)(getenv('SIRAJ_TODAY') ?: date('Y-m-d')); }
    public static function now(): string { $t = getenv('SIRAJ_TODAY'); return $t ? $t . ' ' . date('H:i') : date('Y-m-d H:i'); }
    public static function monthLabel(string $k): string { $p = self::parseKey($k); return self::MOIS[$p['m'] - 1] . ' ' . $p['y']; }
    public static function addMonths(string $k, int $n): string { $p = self::parseKey($k); $t = $p['y'] * 12 + ($p['m'] - 1) + $n; return self::monthKey(intdiv($t, 12), ($t % 12) + 1); }
    public static function monthDiff(string $a, string $b): int { $x = self::parseKey($a); $y = self::parseKey($b); return ($y['y'] - $x['y']) * 12 + ($y['m'] - $x['m']); }
    public static function monthEnd(string $k): string { $p = self::parseKey($k); return $k . '-' . self::pad(self::daysInMonth($p['y'], $p['m'])); }
    public static function frDate(?string $s): string { return $s ? substr($s, 8, 2) . '/' . substr($s, 5, 2) . '/' . substr($s, 0, 4) : ''; }
    public static function dow(string $s): int { return (int)gmdate('w', self::ts($s)); }
    public static function weekStart(string $s): string { return self::addDays($s, -self::dow($s)); }
    public static function minutes($hm): int { $p = explode(':', (string)($hm ?: '0:0')); return (int)$p[0] * 60 + (int)($p[1] ?? 0); }
    public static function hm(int $min): string { $min = (($min % 1440) + 1440) % 1440; return self::pad(intdiv($min, 60)) . ':' . self::pad($min % 60); }
    public static function isTime($s): bool { return is_string($s) && preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $s) === 1; }
    public static function normTime(string $s): string { $p = explode(':', $s); return self::pad((int)$p[0]) . ':' . $p[1]; }
}
