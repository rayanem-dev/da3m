// Éléments flottants (fixed / sticky) : aucun ne doit se superposer (bouton Naïm, pastille Installer, langue / thème, barre d'onglets, etc.)
// sur tous les écrans de tous les profils. Mesure par rectangles ; ignore les couches décoratives (pointer-events:none, neige), les fenêtres modales et les messages (toast).
// Usage : (serveur : php -S localhost:8098 -t php/public php/tests/router.php, après php php/tests/mobile-prep.php)  node php/tests/flottants-e2e.js [http://localhost:8098]
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const BASE = (process.argv[2] || 'http://localhost:8098').replace(/\/$/, '');
const PROFILS = [['ADMIN', 'owner@test.dz', 'secret1', 'éditeur'], ['MOB', 'dir@mob.dz', 'Mdp-mobile-1', 'direction'], ['MOB', 'sec@mob.dz', 'Mdp-mobile-1', 'secrétaire'], ['MOB', 'prof@mob.dz', 'Mdp-mobile-1', 'prof'], ['MOB', 'parent@mob.dz', 'Mdp-mobile-1', 'parent']];
const CAS = [['fr', 'light', 390], ['ar', 'dark', 390], ['en', 'dark', 390], ['fr', 'dark', 1280], ['ar', 'light', 1280], ['en', 'light', 1280]];
const MESURE = () => {
  const W = innerWidth, H = innerHeight, els = [];
  document.querySelectorAll('body *').forEach((e) => {
    const cs = getComputedStyle(e); if (cs.position !== 'fixed' && cs.position !== 'sticky') return;
    if (cs.display === 'none' || cs.visibility === 'hidden' || +cs.opacity === 0 || cs.pointerEvents === 'none') return;
    if (e.closest('.overlay, .sheet, #toast, [hidden]')) return;
    if (e.id === 'side') return; // la barre latérale est une zone de mise en page : ce sont ses liens qui comptent (ajoutés plus bas)
    const r = e.getBoundingClientRect(); if (r.width < 4 || r.height < 4) return;
    if (r.width * r.height > 0.5 * W * H) return; // conteneurs plein écran
    if (r.bottom < 0 || r.top > H || r.right < 0 || r.left > W) return;
    if (cs.position === 'sticky' && r.top < 0.5 * H && r.bottom < 0.5 * H && !e.closest('.naim-racine')) { /* en-tête collant : gardé, il doit aussi rester libre */ }
    els.push({ e, r, n: (e.id ? '#' + e.id : '') + '.' + String(e.className && e.className.baseVal !== undefined ? e.className.baseVal : e.className).trim().split(/\s+/).slice(0, 2).join('.') });
  });
  document.querySelectorAll('#side a, #side .brand').forEach((e) => { const r = e.getBoundingClientRect(); if (r.width > 4 && r.height > 4 && getComputedStyle(e).display !== 'none') els.push({ e, r, n: '#side ' + (e.className || e.tagName) }); });
  const feuilles = els.filter((a) => !els.some((b) => b !== a && a.e.contains(b.e))); // un conteneur qui en contient un autre n'est pas comparé à son contenu
  const hits = [];
  for (let i = 0; i < feuilles.length; i++) for (let j = i + 1; j < feuilles.length; j++) {
    const a = feuilles[i].r, b = feuilles[j].r; if (feuilles[i].e.contains(feuilles[j].e) || feuilles[j].e.contains(feuilles[i].e)) continue;
    const w = Math.min(a.right, b.right) - Math.max(a.left, b.left), h = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);
    if (w > 1 && h > 1) hits.push(feuilles[i].n + ' × ' + feuilles[j].n + ' (' + Math.round(w) + '×' + Math.round(h) + ')');
  }
  return { hits, naim: feuilles.some((x) => /naim-bouton|naim-racine/.test(x.n)), n: feuilles.length };
};
(async () => {
  const b = await chromium.launch(); const errors = []; let mesures = 0, sansNaim = 0;
  for (const [lang, theme, w] of CAS) for (const [code, id, pw, nom] of PROFILS) {
    const tag = `${nom}/${lang}/${theme}/${w}`;
    const c = await b.newContext({ viewport: { width: w, height: 800 }, locale: lang === 'ar' ? 'ar-DZ' : lang }); const p = await c.newPage();
    p.on('pageerror', (e) => errors.push(tag + ' PAGEERROR ' + e.message));
    await p.addInitScript(([l, t]) => { try { localStorage.setItem('d3-lang', l); localStorage.setItem('d3-theme', t); } catch (e) { /* ignore */ } }, [lang, theme]);
    const mesurer = async (ou) => { await p.waitForTimeout(350); const m = await p.evaluate(MESURE); mesures++; if (!m.naim) sansNaim++; m.hits.forEach((h) => errors.push(`${tag} ${ou} : ${h}`)); };
    await p.goto(BASE + '/?c=' + code); await p.waitForSelector('#login'); await mesurer('connexion');
    await p.fill('#login input[autocomplete=username]', id); await p.fill('#login input[type=password]', pw); await p.click('#login button[type=submit]');
    await p.waitForSelector('#shell, .sheet', { timeout: 8000 });
    if (await p.locator('.sheet').count()) { const bt = p.locator('.sheet .foot .btn:not(.ghost)').last(); if (await bt.count()) { await bt.click().catch(() => {}); await p.waitForTimeout(500); } }
    await p.waitForSelector('#shell');
    let routes = await p.$$eval('#side a[data-r]', (a) => a.map((x) => x.getAttribute('data-r'))); routes = ['home', 'aide', ...routes];
    if (nom === 'direction') routes = routes.concat(['activitejournal', 'rapports', 'reglages:sauvegarde']); if (nom === 'secrétaire') routes = routes.concat(['rapports']);
    for (const r of [...new Set(routes)]) {
      await p.evaluate((x) => { S.stack = []; const [rt, tab] = x.split(':'); if (tab) RG.tab = tab; go(rt, {}, true); }, r); await mesurer('écran ' + r);
    }
    await p.evaluate(() => { try { document.querySelector('.naim-bouton').click(); } catch (e) { /* ignore */ } }); await p.waitForTimeout(400); // panneau Naïm ouvert : doit rester sans conflit avec les autres flottants
    await c.close();
  }
  for (const [lang, theme, w] of [['fr', 'light', 390], ['ar', 'dark', 390], ['en', 'light', 1280]]) for (const role of ['directeur', 'prof']) { // école de démonstration (barre « Voir en tant que »)
    const tag = `démo-${role}/${lang}/${theme}/${w}`; const c = await b.newContext({ viewport: { width: w, height: 800 } }); const p = await c.newPage();
    await p.addInitScript(([l, t]) => { try { localStorage.setItem('d3-lang', l); localStorage.setItem('d3-theme', t); } catch (e) { /* ignore */ } }, [lang, theme]);
    await p.goto(BASE + '/?demo=' + role); await p.waitForSelector('#shell', { timeout: 15000 });
    for (const r of ['home', 'calendar', 'paiements']) { await p.evaluate((x) => { S.stack = []; go(x, {}, true); }, r).catch(() => {}); await p.waitForTimeout(450); const m = await p.evaluate(MESURE); mesures++; if (!m.naim) sansNaim++; m.hits.forEach((h) => errors.push(`${tag} écran ${r} : ${h}`)); }
    await c.close();
  }
  await b.close(); console.log(`${mesures} mesures (${sansNaim} sans bouton Naïm visible)`); console.log(errors.length ? 'CHEVAUCHEMENTS :\n' + [...new Set(errors)].join('\n') : 'aucun chevauchement'); process.exit(errors.length ? 1 : 0);
})();
