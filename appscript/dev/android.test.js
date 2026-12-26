// Application Android (TWA) : configuration cohérente avec la PWA, aucune clé dans le dépôt, build manuel avec les seuls secrets du propriétaire, assetlinks.json servi.
const test = require('node:test'); const assert = require('node:assert'); const fs = require('fs'); const path = require('path'); const { execSync } = require('child_process');
const ROOT = path.join(__dirname, '..', '..'); const rd = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8');
test('twa-manifest.json : paquet com.jawladev.siraj, adresse de production, mêmes icônes et couleurs que la PWA, sans secret', () => {
  const tw = JSON.parse(rd('android/twa-manifest.json')); const pwa = JSON.parse(rd('php/public/manifest.json'));
  assert.strictEqual(tw.packageId, 'com.jawladev.siraj'); assert.strictEqual(tw.host, 'siraj.jawladev.com'); assert.strictEqual(tw.fullScopeUrl, 'https://siraj.jawladev.com/');
  assert.strictEqual(tw.webManifestUrl, 'https://siraj.jawladev.com/manifest.json'); assert.strictEqual(tw.display, pwa.display); assert.strictEqual(tw.themeColor, pwa.theme_color); assert.strictEqual(tw.backgroundColor, pwa.background_color);
  assert.ok('appVersion' in tw && !('appVersionName' in tw), 'Bubblewrap lit « appVersion » (pas appVersionName : le nom de version resterait vide)');
  assert.strictEqual(tw.enableSiteSettingsShortcut, true, 'sinon ManageDataLauncherActivity manque au manifeste et l\'application plante au lancement');
  assert.strictEqual(tw.enableNotifications, false, 'pas de notifications push web dans Siraj');
  for (const u of [tw.iconUrl, tw.maskableIconUrl]) { const f = u.replace('https://siraj.jawladev.com/', ''); assert.ok(fs.existsSync(path.join(ROOT, 'php/public', f)), 'icône publiée absente : ' + f); }
  assert.ok(pwa.icons.some((i) => i.sizes === '192x192') && pwa.icons.some((i) => i.sizes === '512x512') && pwa.icons.some((i) => i.purpose === 'maskable'));
  assert.ok(!/password|motdepasse|secret/i.test(rd('android/twa-manifest.json').replace(/"signingKey"[\s\S]*?\}/, '')), 'aucun mot de passe dans la configuration');
});
test('mode essai : clé jetable créée dans le run, jamais publiable', () => {
  const y = rd('.github/workflows/android.yml'); assert.ok(y.includes('cle_de_test') && y.includes('siraj-android-ESSAI') && y.includes('-validity 30'));
  assert.strictEqual(JSON.parse(rd('android/twa-manifest.json')).minSdkVersion, 24);
});
test('mode essai : contrôle de lancement sur émulateur', () => {
  const y = rd('.github/workflows/android.yml'); assert.ok(y.includes('android-emulator-runner') && y.includes('FATAL EXCEPTION') && y.includes('if: ${{ inputs.cle_de_test }}'));
});
test('aucune clé de signature suivie par git ; .gitignore les bloque', () => {
  const suivis = execSync('git ls-files', { cwd: ROOT }).toString().split('\n').filter((f) => /\.(keystore|jks|p12|aab|apk)$/i.test(f)); assert.deepStrictEqual(suivis, []);
  const g = rd('.gitignore'); for (const m of ['*.keystore', '*.jks', '*.aab', '*.apk']) assert.ok(g.includes(m), m);
});
test('workflow Android : lancement manuel seulement, secrets du propriétaire, aucun envoi au Play Store', () => {
  const y = rd('.github/workflows/android.yml');
  assert.ok(/^on:\s*\n\s+workflow_dispatch:\s*$/m.test(y) && !/\n\s+(push|pull_request|schedule):/.test(y), 'doit être manuel');
  for (const s of ['ANDROID_KEYSTORE_BASE64', 'ANDROID_KEYSTORE_PASSWORD', 'ANDROID_KEY_PASSWORD']) assert.ok(y.includes('secrets.' + s), s);
  assert.ok(!/play\.google|r0adkll|upload-google-play|PLAY_/i.test(y.replace(/^\s*#.*$/gm, '').replace(/Play Store/g, '')), 'ne publie rien sur le Play Store');
  assert.ok(/minifyEnabled true'? \|\| \{/.test(y) || y.includes('minifyEnabled false'), 'R8 désactivé (sinon plantage au lancement)');
  assert.ok(/rm -f android\/siraj-android\.keystore/.test(y), 'la clé est effacée en fin de run');
});
test('assetlinks.json : valide, vide ou au bon paquet ; .htaccess le sert (JSON UTF-8, sans cache) ; déploiement du site le publie', () => {
  const a = JSON.parse(rd('php/public/.well-known/assetlinks.json')); assert.ok(Array.isArray(a));
  for (const x of a) { assert.strictEqual(x.target.package_name, 'com.jawladev.siraj'); assert.ok(x.target.sha256_cert_fingerprints.every((f) => /^([0-9A-F]{2}:){31}[0-9A-F]{2}$/.test(f))); }
  const h = rd('php/public/.htaccess'); assert.ok(/\(version\|manifest\|[^)]*assetlinks\)\\\.json/.test(h), 'assetlinks.json autorisé malgré la règle qui refuse les .json');
  assert.ok(/<FilesMatch "\^assetlinks\\\.json\$">[\s\S]*?charset=utf-8[\s\S]*?no-cache/.test(h));
  const d = rd('.github/workflows/deploy-php.yml'); assert.ok(d.includes('.well-known/assetlinks.json') && d.includes('vars.ANDROID_SHA256'));
});
