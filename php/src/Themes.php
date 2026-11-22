<?php
/** Thèmes proposés aux écoles (couleurs appliquées côté interface ; ici seulement la liste des identifiants). */
final class Themes {
    const LIST = ['nuit', 'emeraude', 'sahara', 'lagon', 'rubis', 'ardoise', 'lavande', 'clair'];
    public static function has($t): bool { return in_array($t, self::LIST, true); }
}
