// Contrôle d'affichage : sur téléphone (390 px), clair / sombre, français / arabe, AUCUN écran de AUCUN profil ne doit défiler horizontalement,
// aucune erreur JavaScript, aucun appel refusé. Prérequis : php tests/mobile-prep.php puis un serveur : SIRAJ_CONFIG=… php -S localhost:8098 -t public router.php
// Usage : node php/tests/mobile-e2e.js [http://localhost:8098] [dossier-captures]
const fs = require('fs');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const BASE = (process.argv[2] || 'http://localhost:8098').replace(/\/$/, ''); const OUT = process.argv[3] || '/tmp/siraj-mobile'; fs.mkdirSync(OUT, { recursive: true });
const errors = []; let ecrans = 0; const EXTERNE = /fonts\.g|ERR_TUNNEL|ERR_NAME|ERR_INTERNET|Failed to load resource|version\.json/;
const PROFILS = [['ADMIN', 'owner@test.dz', 'secret1', 'éditeur'], ['MOB', 'dir@mob.dz', 'Mdp-mobile-1', 'direction'], ['MOB', 'sec@mob.dz', 'Mdp-mobile-1', 'secrétaire'], ['MOB', 'prof@mob.dz', 'Mdp-mobile-1', 'prof'], ['MOB', 'parent@mob.dz', 'Mdp-mobile-1', 'parent']];
// éléments qui dépassent de l'écran, hors conteneurs qui défilent volontairement
const DEBORDE = () => { const W = window.innerWidth; const out = []; document.querySelectorAll('body *').forEach((e) => { const r = e.getBoundingClientRect(); if (r.width === 0 || r.right <= W + 1 && r.left >= -1) return; let p = e.parentElement; while (p && p !== document.body) { const o = getComputedStyle(p).overflowX; if (o === 'auto' || o === 'scroll' || o === 'hidden') return; p = p.parentElement; } if (getComputedStyle(e).position === 'fixed' && r.right <= W + 1) return; out.push((e.className && e.className.baseVal === undefined ? '.' + String(e.className).split(' ')[0] : e.tagName.toLowerCase()) + ' ' + Math.round(r.left) + '→' + Math.round(r.right)); }); return { largeur: document.documentElement.scrollWidth, fenetre: W, elements: out.slice(0, 4) }; };
(async () => {
  const b = await chromium.launch();
  for (const [lang, theme] of [['fr', 'light'], ['ar', 'dark']]) for (const [code, id, pw, nom] of PROFILS) {
    const tag = `${nom}/${lang}/${theme}`;
    const c = await b.newContext({ viewport: { width: 390, height: 800 }, locale: lang === 'ar' ? 'ar-DZ' : 'fr', deviceScaleFactor: 1 }); const p = await c.newPage();
    p.on('pageerror', (e) => errors.push(tag + ' PAGEERROR ' + e.message)); p.on('console', (m) => { if (m.type() === 'error' && !EXTERNE.test(m.text())) errors.push(tag + ' console ' + m.text()); });
    p.on('response', async (r) => { if (!/api\.php/.test(r.url()) || r.request().method() !== 'POST') return; try { const j = await r.json(); if (!j.ok) errors.push(tag + ' appel refusé ' + (JSON.parse(r.request().postData() || '{}').name) + ' : ' + j.error); } catch (e) { /* ignore */ } });
    await p.addInitScript(([l, t]) => { try { localStorage.setItem('d3-lang', l); localStorage.setItem('d3-theme', t); } catch (e) { /* ignore */ } }, [lang, theme]);
    await p.goto(BASE + '/?c=' + code); await p.waitForSelector('#login'); await p.fill('#login input[autocomplete=username]', id); await p.fill('#login input[type=password]', pw); await p.click('#login button[type=submit]');
    await p.waitForSelector('#shell, .sheet', { timeout: 8000 });
    if (await p.locator('.sheet').count()) { const bt = p.locator('.sheet .foot .btn:not(.ghost)').last(); if (await bt.count()) { await bt.click({ trial: false }).catch(() => {}); await p.waitForTimeout(500); } }
    await p.waitForSelector('#shell');
    let routes = await p.$$eval('#side a[data-r]', (a) => a.map((x) => x.getAttribute('data-r'))); if (nom === 'direction') routes = routes.concat(['activitejournal']);
    for (const r of routes) {
      await p.evaluate((x) => { S.stack = []; go(x, {}, true); }, r); await p.waitForTimeout(500); ecrans++;
      const bad = await p.$$eval('#toast .bad', (n) => n.map((x) => x.textContent)); bad.forEach((m) => errors.push(`${tag} écran ${r} : ${m}`));
      const d = await p.evaluate(DEBORDE); if (d.largeur > d.fenetre + 1 || d.elements.length) errors.push(`${tag} écran ${r} défile horizontalement : page ${d.largeur} px pour ${d.fenetre} px ; ${d.elements.join(' ; ')}`);
      if (lang === 'fr' && theme === 'light') await p.screenshot({ path: `${OUT}/${nom}-${r}.png` });
    }
    await c.close();
  }
  await b.close(); console.log(ecrans + ' écrans contrôlés en 390 px (FR clair, AR sombre), 5 profils'); console.log(errors.length ? errors.join('\n') : 'aucune erreur'); process.exit(errors.length ? 1 : 0);
})();
