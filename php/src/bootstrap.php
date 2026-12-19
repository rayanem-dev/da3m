<?php
// Chargement commun : configuration, base de données, classes. Équivalent PHP des fichiers .gs d'Apps Script.
declare(strict_types=1);
const SIRAJ_ROOT = __DIR__ . '/..';
$GLOBALS['SIRAJ_CONFIG'] = (function () {
    $f = getenv('SIRAJ_CONFIG') ?: SIRAJ_ROOT . '/config.php';
    if (!is_file($f)) throw new RuntimeException('config.php introuvable : copiez config.sample.php en config.php et renseignez la base de données.');
    return require $f;
})();
ini_set('display_errors', !empty($GLOBALS['SIRAJ_CONFIG']['debug']) ? '1' : '0'); // jamais d'erreur PHP affichée aux visiteurs
ini_set('log_errors', '1');
date_default_timezone_set($GLOBALS['SIRAJ_CONFIG']['timezone'] ?? 'Africa/Algiers');
$G = require __DIR__ . '/Generated.php';
$cfg = $G['cfg'];
$cfg['APP_SHELL_URL'] = rtrim((string)($GLOBALS['SIRAJ_CONFIG']['app_url'] ?? ''), '/') . '/'; // en PHP, la page d'accueil est l'application elle-même
$GLOBALS['CFG'] = $cfg;

final class SirajError extends Exception {
    public string $errCode;
    public function __construct(string $m, string $code = 'ERR') { parent::__construct($m); $this->errCode = $code; }
}
function httpErr(string $message, string $code = 'ERR'): SirajError { return new SirajError($message, $code); }
function CFG(): array { return $GLOBALS['CFG']; }
function newId(string $prefix): string { return $prefix . substr(bin2hex(random_bytes(8)), 0, 8); }
function uuid(): string { return bin2hex(random_bytes(16)); }
function nowIso(): string { return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'); }
function conf(string $k, $def = null) { return $GLOBALS['SIRAJ_CONFIG'][$k] ?? $def; }

spl_autoload_register(function (string $c) {
    $f = __DIR__ . '/' . $c . '.php';
    if (is_file($f)) require $f;
});
require_once __DIR__ . '/AdaptateurSiraj.php';   // brique lib/sauvegardes : cœur Sauvegardes.php + adaptateur propre à Siraj
Sauvegardes::hote(new SauvegardesHoteSiraj());
