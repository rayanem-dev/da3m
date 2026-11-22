<?php
/** Flux iCalendar personnel (abonnement dans Google Agenda / Android) : les séances de l'utilisateur, avec alarme 1 h avant. Miroir de Ical.gs. */
final class Ical {
    private static function esc($s): string { return preg_replace('/\r?\n/', '\\n', str_replace([',', ';'], ['\\,', '\;'], str_replace('\\', '\\\\', (string)($s ?? '')))); }
    private static function dt(string $date, string $hm): string { return str_replace('-', '', $date) . 'T' . str_replace(':', '', $hm) . '00'; }
    private static function fold(string $line): string { $out = []; while (mb_strlen($line) > 74) { $out[] = mb_substr($line, 0, 74); $line = ' ' . mb_substr($line, 74); } $out[] = $line; return implode("\r\n", $out); }
    public static function feed($token): string {
        $token = (string)$token; $i = strpos($token, '.'); if ($i === false || $i < 1) throw httpErr('Lien invalide');
        Store::setTenant('', ''); Tenants::use(substr($token, 0, $i)); $user = Users::byIcal(substr($token, $i + 1)); if (!$user) throw httpErr('Lien invalide');
        $today = Dates::today(); $items = Seances::between($user, Dates::addDays($today, -14), Dates::addDays($today, 90)); $ev = Annonces::events($user, Dates::addDays($today, -14), Dates::addDays($today, 90)); $school = Params::get()['nom'] ?: 'Siraj'; $stamp = str_replace('-', '', $today) . 'T000000Z';
        $L = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Siraj//' . self::esc($school) . '//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . self::esc($school), 'X-WR-TIMEZONE:Africa/Algiers', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H'];
        foreach ($items as $s) {
            array_push($L, 'BEGIN:VEVENT', 'UID:' . $s['id'] . '@Siraj', 'DTSTAMP:' . $stamp, 'DTSTART;TZID=Africa/Algiers:' . self::dt($s['date'], $s['debut']), 'DTEND;TZID=Africa/Algiers:' . self::dt($s['date'], $s['fin']),
                'SUMMARY:' . self::esc(($s['statut'] === 'annulee' ? '[Annulée] ' : '') . $s['groupe'] . ($s['matiere'] ? ' — ' . $s['matiere'] : '')), 'LOCATION:' . self::esc($s['salle']), 'DESCRIPTION:' . self::esc(($s['prof'] ? $s['prof'] . "\n" : '') . ($s['note'] ?? '')), 'STATUS:' . ($s['statut'] === 'annulee' ? 'CANCELLED' : 'CONFIRMED'));
            if ($s['statut'] !== 'annulee') array_push($L, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . self::esc($s['groupe']), 'TRIGGER:-PT60M', 'END:VALARM');
            $L[] = 'END:VEVENT';
        }
        foreach ($ev as $e) { $h = $e['debut'] ?: '09:00'; $f = $e['fin'] ?: Dates::hm(Dates::minutes($h) + 60); array_push($L, 'BEGIN:VEVENT', 'UID:' . $e['id'] . '@Siraj', 'DTSTAMP:' . $stamp, 'DTSTART;TZID=Africa/Algiers:' . self::dt($e['date'], $h), 'DTEND;TZID=Africa/Algiers:' . self::dt($e['date'], $f), 'SUMMARY:' . self::esc($e['titre']), 'DESCRIPTION:' . self::esc($e['texte']), 'END:VEVENT'); }
        $L[] = 'END:VCALENDAR'; return implode("\r\n", array_map([self::class, 'fold'], $L)) . "\r\n";
    }
}
