// Contrôle visuel des documents imprimables : génère un PDF par document (dossier PRINTS, défaut /tmp/prints) en français et en arabe. Usage : node dev/print-check.js
const fs = require('fs'); const path = require('path'); const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const { start, app } = require('./server'); const OUT = process.env.PRINTS || '/tmp/prints'; fs.mkdirSync(OUT, { recursive: true }); const errors = [];
(async () => {
  const srv = await start(5059); const b = await chromium.launch(); const s = app.seeded;
  for (const lang of ['fr', 'ar']) {
    const ctx = await b.newContext({ viewport: { width: 1280, height: 860 } }); const p = await ctx.newPage(); p.on('pageerror', (e) => errors.push(lang + ' PAGEERROR ' + e.message));
    await p.addInitScript((l) => { try { localStorage.setItem('d3-lang', l); } catch (e) { /* ignore */ } }, lang);
    await p.goto('http://localhost:5059/?c=AMAL'); await p.waitForSelector('#login'); await p.fill('#login input:visible:not([type=password]):not([type=checkbox])', 'directeur@amal.dz'); await p.fill('#login input[type=password]', 'admin1234'); await p.click('#login button[type=submit]'); await p.waitForSelector('#shell');
    const docs = {
      recu: async () => { const l = await call(p, 'paiements', {}); const r = await call(p, 'receipt', l[0].id); await p.evaluate((r) => printReceipt(r), r); },
      releve: async () => { await p.evaluate((id) => printStatement(id), s.eleves.Yacine.id); },
      dus: async () => { const r = await call(p, 'echeances', { statut: 'impayes' }); await p.evaluate((r) => printDues(r, t('À encaisser'), t('Impayés')), r); },
      paiements: async () => { const r = await call(p, 'paiements', {}); await p.evaluate((r) => printPayments(r, t('Historique des paiements'), ''), r); },
      presence: async () => { await p.evaluate((id) => printGroupSheet(id), s.G.maths.id); },
      planning: async () => { const r = await call(p, 'calendar', '2026-10-04', '2026-10-10'); await p.evaluate((r) => printSchedule('2026-10-04', '2026-10-10', r.seances), r); },
      compta: async () => { const c = await call(p, 'compta', '2026-10'); const d = await call(p, 'depenses', '2026-10'); await p.evaluate((a) => printCompta(a[0], '2026-10', a[1]), [c, d]); },
      paie: async () => { const c = await call(p, 'compta', '2026-10'); await p.evaluate((c) => printPayslip(c.paie_profs[0], c.paie_profs[0].nom, '2026-10'), c); }
    };
    for (const [name, run] of Object.entries(docs)) {
      try {
        await p.evaluate(() => { window.__html = null; window.__printCapture = (h) => { window.__html = h; }; }); await run(); await p.waitForFunction(() => window.__html, null, { timeout: 8000 });
        const html = await p.evaluate(() => window.__html); const q = await ctx.newPage(); await q.setContent(html); await q.pdf({ path: path.join(OUT, lang + '-' + name + '.pdf'), preferCSSPageSize: true, printBackground: true }); await q.close();
      } catch (e) { errors.push(lang + ' ' + name + ' : ' + e.message.split('\n')[0]); }
    }
  }
  await b.close(); srv.close(); console.log(errors.join('\n') || 'aucune erreur'); process.exit(errors.length ? 1 : 0);
  async function call(p, name, ...args) { return p.evaluate(([n, a]) => new Promise((res, rej) => call(n, ...a).then(res, rej)), [name, args]); }
})();
