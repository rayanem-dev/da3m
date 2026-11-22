<?php
/** Fichiers déposés par les profs (cours, devoirs, corrigés) : stockés dans le dossier data/ (hors du site), un dossier par école. Miroir de Files.gs. */
final class Files {
    const MIMES = '~^(application/pdf|image/(png|jpe?g|gif|webp)|video/mp4|text/plain|application/(msword|vnd\.openxmlformats-officedocument\.(wordprocessingml\.document|spreadsheetml\.sheet|presentationml\.presentation)|vnd\.ms-(excel|powerpoint)|zip))$~';
    private static function dossier(?string $code = null): string {
        $c = $code ?? (Store::tenantCode() ?: 'ADMIN'); $base = rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/fichiers/' . preg_replace('/[^A-Za-z0-9_-]/', '', $c);
        if (!is_dir($base)) @mkdir($base, 0775, true); return $base;
    }
    public static function purgeSchool(string $code): void {
        $d = rtrim((string)conf('data_dir', SIRAJ_ROOT . '/data'), '/') . '/fichiers/' . preg_replace('/[^A-Za-z0-9_-]/', '', $code);
        if (is_dir($d)) { foreach (glob($d . '/*') ?: [] as $f) if (is_file($f)) @unlink($f); @rmdir($d); }
    }
    private static function mayWrite(array $user, ?array $g): bool { return $g !== null && ($g['prof_id'] === $user['id'] || Users::has($user, 'groupes')); }
    public static function upload(array $user, ?array $o): array {
        $o = $o ?? []; $g = Groups::get($o['groupe_id'] ?? null); if (!self::mayWrite($user, $g)) throw httpErr('Accès refusé', 'FORBIDDEN');
        $nom = preg_replace('~[\\\\/:*?"<>|]~', '_', Format::clip($o['nom'] ?? '', 120)); $mime = (string)($o['mime'] ?? ''); if ($nom === '') throw httpErr('Nom de fichier manquant');
        if (!preg_match(self::MIMES, $mime)) throw httpErr('Type de fichier non autorisé (PDF, images, Word/Excel/PowerPoint, MP4, ZIP)');
        $b64 = (string)($o['base64'] ?? ''); if ($b64 === '') throw httpErr('Fichier vide');
        if (strlen($b64) * 0.75 > CFG()['MAX_UPLOAD_BYTES']) throw httpErr('Fichier trop volumineux (8 Mo maximum)');
        if (!empty($o['eleve_id']) && !Students::get($o['eleve_id'])) throw httpErr('Élève introuvable');
        $bin = base64_decode($b64, true); if ($bin === false) throw httpErr('Fichier illisible');
        $fid = uuid(); if (@file_put_contents(self::dossier() . '/' . $fid, $bin) === false) throw httpErr("Impossible d'enregistrer le fichier sur le serveur");
        $rows = Store::readTable('Fichiers');
        $f = ['id' => newId('F'), 'groupe_id' => $g['id'], 'eleve_id' => $o['eleve_id'] ?? '', 'titre' => Format::clip($o['titre'] ?? '', 120) ?: $nom, 'file_id' => $fid, 'nom' => $nom, 'mime' => $mime, 'auteur_id' => $user['id'], 'date' => Dates::now(), 'taille' => (string)Format::rnd(strlen($b64) * 0.75)];
        $rows[] = $f; Store::writeTable('Fichiers', $rows);
        if ($f['eleve_id'] !== '') { $e = Students::get($f['eleve_id']); if ($e && $e['parent_id'] !== '') Notify::toUsers([$e['parent_id']], 'fichier', ['g' => $g['nom'], 't' => $f['titre']], ['cle' => 'fic_' . $f['id']]); }
        else Notify::toGroup($g['id'], 'fichier', ['g' => $g['nom'], 't' => $f['titre']], ['cle' => 'fic_' . $f['id']]);
        return $f;
    }
    private static function visibleTo(array $user, array $f): bool {
        $g = Groups::get($f['groupe_id']); if (!$g) return false; if (Users::isStaff($user)) return true;
        if ($user['role'] === 'prof') return $g['prof_id'] === $user['id'];
        if ($user['role'] === 'parent') {
            $kids = array_column(Students::visible($user), 'id'); if ($f['eleve_id'] !== '') return in_array($f['eleve_id'], $kids, true);
            foreach (Store::readTable('Inscriptions') as $i) if ($i['groupe_id'] === $f['groupe_id'] && $i['statut'] === 'active' && in_array($i['eleve_id'], $kids, true)) return true;
        }
        return false;
    }
    public static function list(array $user, $groupeId = null): array {
        $groups = []; foreach (Groups::list() as $g) $groups[$g['id']] = $g['nom']; $users = []; foreach (Users::list() as $u) $users[$u['id']] = $u['nom'];
        $out = array_values(array_map(fn($f) => ['id' => $f['id'], 'groupe_id' => $f['groupe_id'], 'groupe' => $groups[$f['groupe_id']] ?? '?', 'eleve_id' => $f['eleve_id'], 'titre' => $f['titre'], 'nom' => $f['nom'], 'mime' => $f['mime'], 'taille' => (int)$f['taille'], 'date' => $f['date'], 'auteur' => $users[$f['auteur_id']] ?? '', 'auteur_id' => $f['auteur_id']],
            array_filter(Store::readTable('Fichiers'), fn($f) => (!$groupeId || $f['groupe_id'] === $groupeId) && self::visibleTo($user, $f))));
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date'])); return $out;
    }
    public static function download(array $user, $id): array {
        $f = null; foreach (Store::readTable('Fichiers') as $x) if ($x['id'] === $id) $f = $x;
        if (!$f || !self::visibleTo($user, $f)) throw httpErr('Fichier introuvable', 'FORBIDDEN');
        $p = self::dossier() . '/' . preg_replace('/[^a-f0-9]/', '', $f['file_id']); if (!is_file($p)) throw httpErr('Fichier introuvable', 'FORBIDDEN');
        return ['nom' => $f['nom'], 'mime' => $f['mime'], 'base64' => base64_encode((string)file_get_contents($p))];
    }
    public static function remove(array $user, $id): bool {
        $rows = Store::readTable('Fichiers'); $f = null; foreach ($rows as $x) if ($x['id'] === $id) $f = $x; if (!$f) throw httpErr('Fichier introuvable');
        if ($f['auteur_id'] !== $user['id'] && !Users::has($user, 'groupes')) throw httpErr('Accès refusé', 'FORBIDDEN');
        $p = self::dossier() . '/' . preg_replace('/[^a-f0-9]/', '', $f['file_id']); if (is_file($p)) @unlink($p);
        Store::writeTable('Fichiers', array_values(array_filter($rows, fn($x) => $x['id'] !== $id))); return true;
    }
}
