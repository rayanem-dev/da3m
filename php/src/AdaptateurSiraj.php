<?php
/**
 * Adaptateur Siraj (PHP + MySQL) : tout ce qui est PROPRE À L'APPLICATION, branché sur le cœur Sauvegardes.php (identique à Sijil). Modèle à adapter pour Mahd, Boutika, Pompa, Horeca :
 * nom de l'application, liste des espaces (annuaire des entreprises), contenu d'un espace (Backup.php), verrou, adresse publique, clé. Ne rien programmer ici qui touche au format.
 * Branchement (bootstrap de l'application) : require Sauvegardes.php, Backup.php, AdaptateurSiraj.php ; Sauvegardes::hote(new SauvegardesHoteSiraj());
 */
require_once __DIR__ . '/Sauvegardes.php';
require_once __DIR__ . '/Backup.php';

final class SauvegardesHoteSiraj implements SauvegardesHote {
    /* --- POINTS D'APPUI propres à l'application : seuls endroits à adapter (Siraj : valeurs ci-dessous ; une autre application en change deux ou trois lignes). --- */
    /** Clé de configuration de l'adresse publique (Siraj : base_url ; certaines applications : app_url). */
    const CLE_URL = 'app_url';
    /** Annuaire des entreprises : liste de lignes [code, nom, classeur_id]. */
    protected function annuaire(): array { return Tenants::list(); }
    /** Nom de l'établissement affiché à l'écran pour un code, dans le contexte de cet espace (Siraj : Tenants::dans + Props ecole_nom ; autre application : Tenants::inClient, etc.). Illisible : null. */
    protected function nomAffiche(string $code): ?string { $c = Tenants::find($code); return $c ? (string)Tenants::inClient($c, fn() => Props::get('ecole_nom')) : null; }
    /* --- fin des points d'appui --- */
    public function application(): string { return 'siraj'; }
    public function version(): string { return (string)CFG()['VERSION']; }
    public function schema(): int { return (int)(CFG()['SCHEMA'] ?? 1); }
    /** L'éditeur (ADMIN, portée editeur) + les entreprises de l'annuaire (jamais la démonstration publique). L'annuaire des clients n'est jamais dans une sauvegarde. */
    public function espaces(): array {
        $o = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur']];
        foreach ($this->annuaire() as $c) {
            if (($c['classeur_id'] ?? '') === '' || ($c['code'] ?? '') === '' || $c['code'] === Demo::CODE) continue;
            $o[(string)$c['code']] = ['code' => (string)$c['code'], 'nom' => (string)$c['nom'], 'prefixe' => (string)$c['classeur_id'], 'portee' => 'espace'];
        }
        return $o;
    }
    public function exporter(array $espace): array { return Backup::exporter($espace); }
    public function importer(array $espace, array $contenu): array { return Backup::importer($espace, $contenu); }
    public function exclusif(callable $f) { return Backup::exclusif($f); }
    /** Nom de l'établissement affiché à l'écran, accepté en plus du code et du nom d'annuaire (Sijil : prestataire_nom). Clé « ecole_nom » à adapter à l'application ; illisible : seuls code et nom d'annuaire. */
    public function nomsConfirmation(array $espace): array {
        if ($espace['portee'] !== 'espace') return [];
        try { $n = $this->nomAffiche($espace['code']); return ($n === null || $n === '') ? [] : [$n]; } catch (Throwable $e) { return []; }
    }
    public function dossierDonnees(): string { return (string)conf('data_dir', SIRAJ_ROOT . '/data'); }
    /** Adresse publique de l'application : `base_url` (obligatoire en production). Sans elle : https + hôte de la requête ; sinon refus clair (un lien relatif est inutilisable par la console, qui exige le même hôte). */
    public function urlBase(): string {
        $b = rtrim((string)conf(self::CLE_URL, ''), '/'); if ($b !== '') return $b;
        $h = (string)($_SERVER['HTTP_HOST'] ?? ''); if ($h !== '' && preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $h)) return 'https://' . $h;
        throw new SauvegardesErreur("Adresse publique inconnue : renseignez " . self::CLE_URL . " dans la configuration");
    }
    public function cleConfiguree(): string { return (string)conf('backup_key', '') ?: (string)getenv('SIRAJ_BACKUP_KEY'); }
}
