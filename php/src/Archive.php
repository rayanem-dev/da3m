<?php
/** Exports (CSV côté interface) et passage de fin d'année. Miroir de Archive.gs. */
final class Archive {
    private static function mois($o, $def = null): string { return Dates::isMonthKey($o['mois'] ?? null) ? $o['mois'] : ($def ?? ''); }
    public static function exportData(array $user, $kind, ?array $o): array {
        $o = $o ?? []; $head = []; $rows = []; $nm = fn($m) => (array)$m;
        if ($kind === 'eleves') {
            Users::require_($user, 'eleves'); $niv = []; foreach (Store::readTable('Niveaux') as $n) $niv[$n['id']] = $n['nom']; $par = []; foreach (Users::list() as $u) $par[$u['id']] = $u;
            $ins = array_filter(Store::readTable('Inscriptions'), fn($i) => $i['statut'] === 'active'); $gr = []; foreach (Groups::list() as $g) $gr[$g['id']] = $g['nom'];
            $head = ['Nom', 'Prénom', 'Naissance', 'Niveau', 'Établissement', 'Parent', 'Téléphone parent', 'E-mail parent', 'Téléphone élève', 'Groupes', 'Remise %', 'Consentement parental', 'Actif'];
            foreach (Students::list() as $e) { $p = $par[$e['parent_id']] ?? []; $rows[] = [$e['nom'], $e['prenom'], $e['naissance'], $niv[$e['niveau_id']] ?? '', $e['etablissement'], $p['nom'] ?? '', $p['tel'] ?? '', $p['email'] ?? '', $e['tel'], implode(' + ', array_map(fn($i) => $gr[$i['groupe_id']] ?? '', array_filter($ins, fn($i) => $i['eleve_id'] === $e['id']))), $e['remise'], $e['consentement'], $e['actif'] === '1' ? 'oui' : 'non']; }
        } elseif ($kind === 'paiements') {
            Users::require_($user, 'paiements'); $head = ['Reçu', 'Date', 'Élève', 'Montant', 'Mode', 'Annulé', 'Note'];
            foreach (Billing::payments($user, ['mois' => self::mois($o)]) as $p) $rows[] = [$p['recu'], $p['date'], $p['eleve'], $p['montant'], $p['mode'], $p['annule'] === '1' ? 'oui' : '', $p['note']];
        } elseif ($kind === 'echeances') {
            Users::require_($user, 'paiements'); $head = ['Élève', 'Groupe', 'Début', 'Fin', 'Séances', 'Dû', 'Payé', 'Reste', 'Statut'];
            foreach (Billing::echeances($user, ['statut' => (string)($o['statut'] ?? ''), 'groupe_id' => (string)($o['groupe_id'] ?? ''), 'mois' => self::mois($o)]) as $d) $rows[] = [$d['eleve'], $d['groupe'], $d['debut'], $d['fin'], $d['nb'] . '/' . $d['nb_total'], $d['du'], $d['paye'], $d['reste'], $d['statut']];
        } elseif ($kind === 'presences') {
            Users::require_($user, 'eleves'); $el = []; foreach (Students::list() as $e) $el[$e['id']] = Students::full($e); $se = []; foreach (Seances::list() as $s) $se[$s['id']] = $s; $g2 = []; foreach (Groups::list() as $g) $g2[$g['id']] = $g['nom'];
            $head = ['Date', 'Heure', 'Groupe', 'Élève', 'Statut', 'Note'];
            foreach (Store::readTable('Presences') as $p) { if (!isset($se[$p['seance_id']])) continue; $s = $se[$p['seance_id']]; $rows[] = [$s['date'], $s['debut'], $g2[$s['groupe_id']] ?? '', $el[$p['eleve_id']] ?? '', $p['statut'], $p['note']]; }
            usort($rows, fn($a, $b) => strcmp($b[0], $a[0]));
        } elseif ($kind === 'depenses') {
            Users::require_($user, 'compta'); $m1 = self::mois($o, substr(Dates::today(), 0, 7)); $head = ['Date', 'Catégorie', 'Libellé', 'Montant'];
            foreach (Accounting::depenses($user, $m1) as $d) $rows[] = [$d['date'], $d['categorie'], $d['libelle'], $d['montant']];
        } elseif ($kind === 'paie') {
            Users::require_($user, 'compta'); $m2 = self::mois($o, substr(Dates::today(), 0, 7)); $head = ['Professeur', 'Mode', 'Taux', 'Séances', 'Heures', 'Élèves', 'Dû', 'Payé', 'Reste'];
            foreach (Accounting::overview($user, $m2)['paie_profs'] as $p) $rows[] = [$p['nom'], $p['mode'], $p['taux'], $p['seances'], $p['heures'], $p['eleves'], $p['montant'], $p['paye'], $p['reste']];
        } elseif ($kind === 'compta') {
            Users::require_($user, 'compta'); $m3 = self::mois($o, substr(Dates::today(), 0, 7)); $c = Accounting::overview($user, $m3); $head = ['Rubrique', 'Détail', 'Montant (DA)'];
            $rows = [['Mois', $m3, ''], ['Encaissé', '', $c['encaisse']], ['Dépenses', '', $c['depenses']], ['Paie des professeurs (due)', '', $c['paie_profs_due']], ['Paie des professeurs (payée)', '', $c['paie_profs_payee']], ['Résultat', '', $c['benefice']], ['À encaisser (exigible)', '', $c['a_encaisser']], ['En retard', $c['nb_retards'] . ' échéance(s)', $c['en_retard']]];
            foreach ($nm($c['par_mode']) as $k => $v) $rows[] = ['Encaissé par mode', (string)$k, $v];
            foreach ($c['par_groupe'] as $g) $rows[] = ['Échéances du mois par groupe', $g['groupe'] . ' (payé ' . $g['paye'] . ' / dû ' . $g['du'] . ')', $g['paye']];
            foreach ($c['paie_profs'] as $p) $rows[] = ['Paie professeur', $p['nom'], $p['montant']];
            foreach (Accounting::depenses($user, $m3) as $d) $rows[] = ['Dépense', $d['date'] . ' — ' . $d['categorie'] . ' — ' . $d['libelle'], $d['montant']];
        } elseif ($kind === 'seances') {
            $du = Dates::isDate($o['du'] ?? null) ? $o['du'] : Dates::today(); $au = Dates::isDate($o['au'] ?? null) ? $o['au'] : Dates::addDays($du, 6); $head = ['Date', 'Début', 'Fin', 'Groupe', 'Salle', 'Professeur', 'Statut'];
            foreach (Seances::calendar($user, $du, $au)['seances'] as $s) { if (!empty($o['groupe_id']) && $s['groupe_id'] !== $o['groupe_id']) continue; $rows[] = [$s['date'], $s['debut'], $s['fin'], $s['groupe'], $s['salle'] ?: '', $s['prof'] ?: '', $s['statut']]; }
        } elseif ($kind === 'groupe') {
            $gd = Groups::detail($user, (string)($o['groupe_id'] ?? '')); Users::require_($user, 'groupes'); $head = ['Nom', 'Téléphone', 'Depuis', 'Statut'];
            foreach ($gd['eleves'] as $e) $rows[] = [$e['nom_complet'], $e['tel'] ?: '', $e['debut'] ?: '', $e['statut']];
        } elseif ($kind === 'notes') {
            Users::require_($user, 'eleves'); $gid = (string)($o['groupe_id'] ?? ''); $gr = Groups::detail($user, $gid); $ctr = Suivi::notesOfGroup($user, $gid);
            $head = array_merge(['Élève'], array_map(fn($x) => $x['titre'] . ' (' . $x['date'] . ', /' . $x['sur'] . ')', $ctr));
            foreach ($gr['eleves'] as $e) $rows[] = array_merge([$e['nom_complet']], array_map(fn($x) => ((array)$x['notes'])[$e['id']] ?? '', $ctr));
        } elseif ($kind === 'journal') {
            $j = Accounting::journal($user, $o['date'] ?? null); $head = ['Type', 'Reçu / Catégorie', 'Libellé', 'Mode', 'Montant', 'Saisi par', 'Statut'];
            foreach ($j['operations'] as $p) $rows[] = ['Encaissement', $p['recu'], $p['eleve'], $p['mode'], $p['montant'], $p['par_nom'], $p['annule'] ? 'annulé' : ''];
            foreach ($j['depenses'] as $d) $rows[] = ['Dépense', $d['categorie'], $d['libelle'], '', -$d['montant'], $d['par_nom'], ''];
            foreach ($j['paies_profs'] as $d) $rows[] = ['Paie professeur', '', $d['prof'], '', -$d['montant'], $d['par_nom'], ''];
            $rows[] = ['Total encaissé', '', '', '', $j['encaisse'], '', '']; $rows[] = ['Total sorties', '', '', '', -$j['sorties'], '', '']; $rows[] = ['Solde du jour', '', '', '', $j['solde'], '', ''];
        } elseif ($kind === 'etat') {
            $e2 = Accounting::etat($user, $o['du'] ?? null, $o['au'] ?? null); $head = ['Rubrique', 'Détail', 'Montant (DA)', 'Nombre'];
            $rows = [['Période', $e2['du'] . ' → ' . $e2['au'], '', ''], ['Encaissé', '', $e2['encaisse'], $e2['nb_paiements']], ['Dépenses', '', $e2['depenses'], ''], ['Paie des professeurs', '', $e2['paie_profs'], ''], ['Résultat', '', $e2['resultat'], '']];
            foreach ($e2['par_encaisseur'] as $p) $rows[] = ['Encaissé par', $p['nom'], $p['total'], $p['nb']]; foreach ($e2['par_depenseur'] as $p) $rows[] = ['Dépensé par', $p['nom'], $p['total'], $p['nb']];
            foreach ($nm($e2['par_mode']) as $k => $v) $rows[] = ['Encaissé par mode', (string)$k, $v, '']; foreach ($e2['depenses_par_categorie'] as $c) $rows[] = ['Dépenses par catégorie', $c['categorie'], $c['montant'], ''];
            foreach ($e2['jours'] as $d) $rows[] = ['Jour', $d['date'] . ' (encaissé / sorties)', Format::n($d['encaisse'] - $d['sorties']), ''];
        } else throw httpErr('Export inconnu');
        return ['nom' => 'Siraj-' . $kind . '-' . Dates::today(), 'rows' => array_merge([$head], $rows)];
    }
    /** Fin d'année : chaque élève actif passe au niveau suivant ; ceux du dernier niveau sont archivés. */
    public static function promote(array $user): array {
        if ($user['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        $niv = Store::readTable('Niveaux'); usort($niv, fn($a, $b) => ((int)$a['ordre']) <=> ((int)$b['ordre'])); if (count($niv) < 2) throw httpErr('Définissez au moins deux niveaux');
        $idx = []; foreach ($niv as $i => $n) $idx[$n['id']] = $i; $eleves = Students::list(); $moved = 0; $archived = 0; $today = Dates::today(); $done = [];
        foreach ($eleves as $k => $e) {
            if ($e['actif'] !== '1' || !isset($idx[$e['niveau_id']])) continue;
            if ($idx[$e['niveau_id']] + 1 < count($niv)) { $eleves[$k]['niveau_id'] = $niv[$idx[$e['niveau_id']] + 1]['id']; $moved++; } else { $eleves[$k]['actif'] = '0'; $archived++; $done[$e['id']] = 1; }
        }
        Store::writeTable('Eleves', $eleves);
        if ($archived) { $ins = Store::readTable('Inscriptions'); foreach ($ins as $k => $i) if (isset($done[$i['eleve_id']]) && $i['statut'] !== 'terminee') { $ins[$k]['statut'] = 'terminee'; $ins[$k]['fin'] = $today; } Store::writeTable('Inscriptions', $ins); Billing::sync([]); }
        return ['passes' => $moved, 'archives' => $archived];
    }
}
