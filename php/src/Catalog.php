<?php
/** Listes libres de l'école : niveaux, matières, salles. Miroir de Catalog.gs. */
final class Catalog {
    const DEF = ['Niveaux' => ['prefix' => 'N', 'fields' => ['nom', 'ordre']], 'Matieres' => ['prefix' => 'M', 'fields' => ['nom', 'couleur']], 'Salles' => ['prefix' => 'S', 'fields' => ['nom', 'capacite']]];
    public static function all(): array {
        $n = Store::readTable('Niveaux'); usort($n, fn($a, $b) => ((int)$a['ordre']) <=> ((int)$b['ordre']));
        return ['niveaux' => $n, 'matieres' => Store::readTable('Matieres'), 'salles' => Store::readTable('Salles')];
    }
    public static function save(array $actor, $table, ?array $o): array {
        Users::require_($actor, 'reglages'); if (!isset(self::DEF[$table])) throw httpErr('Liste inconnue');
        $d = self::DEF[$table]; $o = $o ?? []; $nom = Format::clip($o['nom'] ?? '', 60); if ($nom === '') throw httpErr('Nom obligatoire');
        $rows = Store::readTable($table); $i = null;
        if (!empty($o['id'])) { foreach ($rows as $k => $x) if ($x['id'] === $o['id']) $i = $k; if ($i === null) throw httpErr('Introuvable'); }
        if ($i === null) { $r = ['id' => newId($d['prefix'])]; foreach ($d['fields'] as $f) $r[$f] = ''; $rows[] = $r; $i = count($rows) - 1; }
        $rows[$i]['nom'] = $nom;
        if ($table === 'Niveaux') $rows[$i]['ordre'] = Format::s(Format::num($o['ordre'] ?? '', count($rows)));
        if ($table === 'Matieres') $rows[$i]['couleur'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($o['couleur'] ?? '')) ? $o['couleur'] : ($rows[$i]['couleur'] ?: '#2563eb');
        if ($table === 'Salles') $rows[$i]['capacite'] = Format::s(max(0, Format::num($o['capacite'] ?? '', 0)));
        Store::writeTable($table, $rows); return $rows[$i];
    }
    public static function remove(array $actor, $table, $id): bool {
        Users::require_($actor, 'reglages');
        $used = ['Niveaux' => [['Groupes', 'niveau_id'], ['Eleves', 'niveau_id']], 'Matieres' => [['Groupes', 'matiere_id']], 'Salles' => [['Groupes', 'salle_id']]][$table] ?? null;
        if (!$used) throw httpErr('Liste inconnue');
        foreach ($used as $u) foreach (Store::readTable($u[0]) as $x) if ($x[$u[1]] === $id) throw httpErr("Utilisé par des groupes ou des élèves : modifiez-les d'abord");
        Store::writeTable($table, array_values(array_filter(Store::readTable($table), fn($x) => $x['id'] !== $id))); return true;
    }
}
