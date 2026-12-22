// Parcours de la démonstration en ligne (PHP / MySQL) dans un vrai navigateur : écran de connexion, démo en un clic pour les 4 profils,
// tous les écrans de chaque profil, FR / AR / EN, clair / sombre, ordinateur et mobile, page « essai gratuit ». Zéro erreur attendue.
// Usage : (serveur lancé : SIRAJ_CONFIG=… php -S localhost:8099 -t php/public)  node php/tests/demo-e2e.js [http://localhost:8099] [dossier-captures]
const fs = require('fs'); const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const BASE = (process.argv[2] || 'http://localhost:8099').replace(/\/$/, ''); const OUT = process.argv[3] || '/tmp/siraj-demo-shots'; fs.mkdirSync(OUT, { recursive: true });
const errors = []; let rpcCount = 0; const seen = {};
const EXTERNE = /fonts\.g|ERR_TUNNEL|ERR_NAME|ERR_INTERNET|Failed to load resource|version\.json/;
async function ctx(b, o) {
  const c = await b.newContext(o); const p = await c.newPage(); const tag = o.tag;
  p.on('pageerror', (e) => errors.push(tag + ' PAGEERROR ' + e.message));
  p.on('console', (m) => { if (m.type() === 'error' && !EXTERNE.test(m.text())) errors.push(tag + ' console ' + m.text()); });
  p.on('response', async (r) => { if (!/api\.php/.test(r.url()) || r.request().method() !== 'POST') return; rpcCount += 1; try { const j = await r.json(); if (!j.ok) { const n = (JSON.parse(r.request().postData() || '{}').name) || '?'; const ro = await p.evaluate(() => (typeof S !== 'undefined' && S.user && S.user.role + '@' + S.route) || '-').catch(() => '?'); errors.push(`${tag} [${ro}] RPC refusé : ${n} → ${j.error}`); } } catch (e) { errors.push(tag + ' réponse illisible'); } });
  return p;
}
async function routes(p, tag) {
  const rs = await p.$$eval('#side a[data-r]', (a) => a.map((x) => x.getAttribute('data-r')));
  for (const r of rs) {
    await p.evaluate((x) => { S.stack = []; go(x, {}, true); }, r); await p.waitForTimeout(450);
    const bad = await p.$$eval('#toast .bad', (n) => n.map((x) => x.textContent)); bad.forEach((m) => errors.push(`${tag} écran ${r} : ${m}`));
    seen[tag] = (seen[tag] || 0) + 1;
  }
  return rs;
}
(async () => {
  const b = await chromium.launch();
  const cas = [['fr', 'light', { width: 1280, height: 860 }], ['ar', 'dark', { width: 1280, height: 860 }], ['en', 'light', { width: 390, height: 800 }], ['fr', 'dark', { width: 390, height: 800 }]];
  for (const [lang, theme, vp] of cas) {
    const tag = `${lang}/${theme}/${vp.width}`;
    const p = await ctx(b, { viewport: vp, locale: lang === 'ar' ? 'ar-DZ' : lang, tag });
    await p.addInitScript(([l, t]) => { try { localStorage.setItem('d3-lang', l); localStorage.setItem('d3-theme', t); } catch (e) { /* ignore */ } }, [lang, theme]);
    await p.goto(BASE + '/'); await p.waitForSelector('#login'); await p.waitForSelector('.demo-box, #login a[href*="jawladev.com"]');
    if ((await p.locator('#login button:has-text("démo"), #login a[href*="essai.html"]').count()) > 0) errors.push(`${tag} la connexion propose encore une démo ou une demande d'essai`);
    if ((await p.locator('#login a[href="https://jawladev.com/#siraj/essai"]').count()) !== 1) errors.push(`${tag} lien « Essayer gratuitement » absent`);
    await p.screenshot({ path: `${OUT}/${lang}-${theme}-${vp.width}-login.png` });
    // démo en un clic (directeur) puis changement de profil par le bandeau
    await p.goto(BASE + '/?demo=directeur'); await p.waitForSelector('#shell'); await p.waitForSelector('.install >> text=/./');
    await p.waitForTimeout(600); await p.screenshot({ path: `${OUT}/${lang}-${theme}-${vp.width}-directeur.png` });
    if (vp.width > 600) await routes(p, tag + '/directeur');
    else { for (const r of ['home', 'calendar', 'eleves', 'groupes', 'paiements']) { await p.evaluate((x) => { S.stack = []; go(x, {}, true); }, r); await p.waitForTimeout(400); } }
    for (const [i, role] of [[1, 'secretaire'], [2, 'prof'], [3, 'parent']]) {
      await p.locator('.install .btn.ghost').nth(i).click(); await p.waitForSelector('#shell'); await p.waitForTimeout(700);
      const r = await p.evaluate(() => S.user && S.user.role); if (!r) errors.push(`${tag} ${role} : pas de session`);
      await p.screenshot({ path: `${OUT}/${lang}-${theme}-${vp.width}-${role}.png` });
      if (vp.width > 600) await routes(p, `${tag}/${role}`);
    }
    await p.context().close();
  }
  // lien direct ?demo=parent, identifiants saisis à la main, essai gratuit
  let p = await ctx(b, { viewport: { width: 1000, height: 800 }, tag: 'direct' });
  await p.goto(BASE + '/?demo=parent'); await p.waitForSelector('#shell', { timeout: 15000 }); if ((await p.evaluate(() => S.user.role)) !== 'parent') errors.push('?demo=parent : mauvais profil');
  await p.context().close();
  p = await ctx(b, { viewport: { width: 1000, height: 800 }, tag: 'manuel' });
  await p.goto(BASE + '/?c=DEMO'); await p.waitForSelector('#login');
  await p.fill('#login input[placeholder*="mail"], #login input[placeholder*="@"]', 'demo').catch(async () => { await p.locator('#login input').nth(1).fill('demo'); });
  await p.fill('#login input[type=password]', 'demo'); await p.click('#login button[type=submit]'); await p.waitForSelector('#shell', { timeout: 15000 });
  await p.context().close();
  p = await ctx(b, { viewport: { width: 1000, height: 900 }, tag: 'essai' });
  await p.goto(BASE + '/essai.html'); await p.waitForSelector('#demo');
  if ((await p.locator('form, #f').count()) > 0) errors.push('essai : le formulaire de demande devrait être retiré');
  const dep = await p.evaluate(() => fetch('api.php?prospect=e30', { cache: 'no-store' }).then((r) => r.status)); if (dep !== 400) errors.push('essai : api.php?prospect doit être refusé (400), reçu ' + dep);
  await p.screenshot({ path: `${OUT}/essai.png`, fullPage: true });
  await p.click('#lang button:nth-child(2)'); if ((await p.evaluate(() => document.documentElement.dir)) !== 'rtl') errors.push('essai : arabe non RTL');
  await b.close();
  console.log(`${rpcCount} appels serveur, écrans parcourus : ${JSON.stringify(seen)}`);
  console.log(errors.length ? 'ERREURS :\n' + [...new Set(errors)].join('\n') : 'aucune erreur');
  process.exit(errors.length ? 1 : 0);
})();
