<?php
/** Installation : tables MySQL (préfixées), données de départ d'une école, compte suprême. Miroir de Setup.gs. */
final class Setup {
    const MASTER_ONLY = ['Clients', 'Prospects'];
    const NIVEAUX = ['1AM', '2AM', '3AM', '4AM', '1AS', '2AS', '3AS'];
    const MATIERES = [['Mathématiques', '#2563eb'], ['Physique-Chimie', '#7c3aed'], ['Sciences naturelles', '#16a34a'], ['Français', '#dc2626'], ['Anglais', '#ea580c'], ['Arabe', '#0d9488'], ['Informatique', '#475569']];
    const COURT = '/^(id|.*_id|cle|code|role|statut|actif|type|mode|mois|date|debut|fin|cycle|nb|nb_total|du|libre|fige|rappel|annule|recu|lu|epingle|ordre|capacite|couleur|tarif|facturation|plan|prix|vitrine|ical|invite|langue|salt|password_hash|cgu_version|cgu_date|cree_le|rattrapage|taux|remise|naissance|date_.*|.*_date|montant|ecart|attendu|compte|taille|cible|mime|vers|de_role|prof_voit|consentement|notif_off|canaux|droits|seances_session|sur|coef|note20|publie|tel|email|ville|classeur_id|client)$/';
    const ENGINE = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    /** Tables d'un espace : l'espace principal (annuaire, compte suprême) ou une école. */
    public static function tablesFor(bool $master): array {
        $school = array_values(array_filter(array_keys(CFG()['TABLES']), fn($t) => !in_array($t, self::MASTER_ONLY, true) && $t !== 'Users' && $t !== 'Params'));
        return $master ? array_merge(['Params', 'Users'], self::MASTER_ONLY) : array_merge(['Params', 'Users'], $school);
    }
    public static function ddl(string $name): string {
        $cols = [];
        foreach (CFG()['TABLES'][$name] as $c) $cols[] = '  `' . $c . '` ' . ($c === 'valeur' ? 'MEDIUMTEXT' : (preg_match(self::COURT, $c) ? 'VARCHAR(190)' : 'TEXT')) . ' NOT NULL';
        return 'CREATE TABLE IF NOT EXISTS ' . Store::t($name) . " (\n  `seq` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,\n" . implode(",\n", $cols) . "\n)" . self::ENGINE;
    }
    /** Tables communes (propriétés, cache) : créées une fois. */
    public static function createGlobal(): void {
        $pdo = Store::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . Store::t('props') . " (\n  `k` VARCHAR(190) NOT NULL PRIMARY KEY,\n  `v` MEDIUMTEXT NOT NULL\n)" . self::ENGINE);
        $pdo->exec('CREATE TABLE IF NOT EXISTS ' . Store::t('cache') . " (\n  `k` VARCHAR(190) NOT NULL PRIMARY KEY,\n  `v` MEDIUMTEXT NOT NULL,\n  `expire` INT UNSIGNED NOT NULL,\n  KEY `expire` (`expire`)\n)" . self::ENGINE);
    }
    /** Crée les tables manquantes de l'espace courant (principal ou école). */
    public static function createTables(): void {
        $master = Store::prefix() === '';
        foreach (self::tablesFor($master) as $t) Store::pdo()->exec(self::ddl($t));
        Store::reset();
    }
    /** Mise à niveau : ajoute les colonnes manquantes des tables existantes (sans toucher aux données). */
    public static function repairStructure(): void {
        $pdo = Store::pdo(); $master = Store::prefix() === '';
        foreach (self::tablesFor($master) as $t) {
            $pdo->exec(self::ddl($t));
            $have = array_column($pdo->query('SHOW COLUMNS FROM ' . Store::t($t))->fetchAll(), 'Field');
            foreach (CFG()['TABLES'][$t] as $c) if (!in_array($c, $have, true)) $pdo->exec('ALTER TABLE ' . Store::t($t) . ' ADD COLUMN `' . $c . '` ' . ($c === 'valeur' ? 'MEDIUMTEXT' : (preg_match(self::COURT, $c) ? 'VARCHAR(190)' : 'TEXT')) . " NOT NULL DEFAULT ''");
        }
        Store::reset();
    }
    /** Supprime toutes les tables d'une école (préfixe c_<code>_). */
    public static function dropSchool(string $prefix): void {
        if (!preg_match('/^c_[a-z0-9_-]{2,20}_$/', $prefix)) throw httpErr('Préfixe invalide');
        $garde = [Store::tenantCode(), Store::prefix()]; Store::setTenant('', $prefix);
        try { foreach (self::tablesFor(false) as $t) Store::pdo()->exec('DROP TABLE IF EXISTS ' . Store::t($t)); Store::pdo()->exec('DROP TABLE IF EXISTS ' . Store::t('activite')); Activite::oublier($prefix); } finally { Store::setTenant($garde[0], $garde[1]); }
    }
    public static function seedSchool(string $nom, string $ville = ''): void {
        Params::set(['nom' => $nom, 'ville' => $ville]);
        if (!Store::readTable('Niveaux')) Store::writeTable('Niveaux', array_map(fn($n, $i) => ['id' => newId('N'), 'nom' => $n, 'ordre' => (string)($i + 1)], self::NIVEAUX, array_keys(self::NIVEAUX)));
        if (!Store::readTable('Matieres')) Store::writeTable('Matieres', array_map(fn($m) => ['id' => newId('M'), 'nom' => $m[0], 'couleur' => $m[1]], self::MATIERES));
        if (!Store::readTable('Salles')) Store::writeTable('Salles', [['id' => newId('S'), 'nom' => 'Salle 1', 'capacite' => '20'], ['id' => newId('S'), 'nom' => 'Salle 2', 'capacite' => '12']]);
    }
    public static function hasOwner(): bool {
        try { return (bool)Store::withMaster(function () { foreach (Store::readTable('Users') as $u) if ($u['role'] === 'owner') return true; return false; }); } catch (Throwable $e) { return false; }
    }
    /** Installation de l'espace principal : tables communes, compte suprême (code ADMIN). */
    public static function install($email, $password, $nom): array {
        if (!Format::validEmail($email)) throw httpErr('E-mail invalide');
        Store::setTenant('', ''); self::createGlobal(); self::repairStructure();
        Users::ensureOwner($email, $password, $nom ?: 'Éditeur'); Store::reset();
        $mails = (string)(Props::get('OWNER_EMAILS') ?? ''); if ($mails === '') Props::set('OWNER_EMAILS', strtolower(trim((string)$email)));
        return ['ok' => true, 'owner' => Format::email($email)];
    }
}
