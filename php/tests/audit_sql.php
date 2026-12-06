<?php
declare(strict_types=1);
// Audit statique de l'isolation : aucune requête SQL de src/ ne nomme une table en dur ; toutes passent par Store::t() (qui ajoute le préfixe de l'école courante).
// Les seules exceptions sont justifiées ci-dessous. php tests/audit_sql.php
$fichiers = glob(__DIR__ . '/../src/*.php') ?: []; $mauvais = []; $n = 0;
$tablesOk = null; require_once __DIR__ . '/../src/bootstrap.php'; $permis = array_merge(array_keys(CFG()['TABLES']), Store::GLOBALES, ['activite']);
foreach ($fichiers as $f) {
    $b = basename($f); $src = (string)file_get_contents($f);
    if ($b === 'Backup.php' || $b === 'Generated.php') continue; // Backup : opère sur toutes les tables « siraj_* » par construction (éditeur seulement) ; Generated : texte de l'interface
    foreach (explode("\n", $src) as $i => $l) {
        if (preg_match('/^\s*(\/\/|\*|\/\*)/', $l) || str_contains($l, 'GET_LOCK') || str_contains($l, 'RELEASE_LOCK')) continue; // les noms de verrou ne sont pas des tables
        // table nommée en dur dans une requête
        if (preg_match('/[\'"][^\'"]*\b(FROM|INTO|UPDATE|JOIN|TABLE(?: IF (?:NOT )?EXISTS)?)\s+`?[A-Za-z_][A-Za-z0-9_]*/', $l) && !preg_match('/\b(TABLE|FROM|UPDATE|INTO|JOIN)\s+`?(?:information_schema|DUAL)\b/i', $l)) {
            // « FROM ' . Store::t() » est correct : l'identifiant est derrière la fermeture de la chaîne ; on ne retient que les noms écrits dans la chaîne
            if (preg_match('/\b(FROM|INTO|UPDATE|JOIN|TABLE(?: IF (?:NOT )?EXISTS)?)\s+`?(siraj_|[a-z]+_)[A-Za-z0-9_]*/i', $l) || preg_match('/\b(FROM|INTO|UPDATE|JOIN)\s+`?(users|eleves|groupes|paiements|seances|clients|params|props|cache)\b/i', $l)) $mauvais[] = "$b:" . ($i + 1) . '  ' . trim(mb_substr($l, 0, 110));
        }
        // Store::t('nom') : le nom doit exister
        if (preg_match_all("/Store::t\('([A-Za-z_]+)'\)/", $l, $m)) foreach ($m[1] as $t) { $n++; if (!in_array(strtolower($t), array_map('strtolower', $permis), true)) $mauvais[] = "$b:" . ($i + 1) . "  table inconnue « $t »"; }
        // préfixe de table écrit à la main
        if (preg_match('/[\'"]siraj_/', $l) && !in_array($b, ['Store.php', 'Setup.php'], true)) $mauvais[] = "$b:" . ($i + 1) . '  préfixe « siraj_ » écrit en dur';
    }
}
// Une seule requête touche l'espace commun avec une clé sans code d'école : la table de cache et les propriétés ; leurs clés portent le code (voir Auth, Props)
echo "$n accès nommés vérifiés dans " . count($fichiers) . " fichiers ; " . count($mauvais) . " anomalie(s)\n" . implode("\n", $mauvais) . ($mauvais ? "\n" : '');
exit($mauvais ? 1 : 0);
