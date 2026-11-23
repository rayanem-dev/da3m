// Kit commercial, étape 0 : démonstration simulée de bout en bout + captures d'écran propres (sans bulle de bienvenue).
// Usage : node dev/kit-shots.js [langue=fr]   →   ../kit/captures/<langue>/*.png   (affiche chaque erreur rencontrée : zéro bug attendu)
const path = require('path'); const fs = require('fs');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const { start, app } = require('./server');
const { ok } = require('./seed');
const LANG = process.argv[2] || 'fr';
const OUT = path.join(__dirname, '..', '..', 'kit', 'captures', LANG) + '/';
const PORT = 5058; const errors = [];
const D = { width: 1280, height: 800 }; const M = { width: 390, height: 844 };
const CLOSE = () => document.querySelectorAll('.overlay').forEach((o) => o.remove());

(async () => {
  fs.rmSync(OUT, { recursive: true, force: true }); fs.mkdirSync(OUT, { recursive: true });
  const srv = await start(PORT);
  // Activité du jour : encaissements récents pour que les chiffres du mois parlent.
  const s = app.seeded; const today = new Date().toISOString().slice(0, 10);
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Lyes.id, montant: 3000, mode: 'especes', date: today }));
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Anis.id, montant: 6000, mode: 'baridimob', date: today }));
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Ines.id, montant: 1500, mode: 'ccp', date: today }));
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Sofiane.id, montant: 2000, mode: 'especes', date: today }));
  ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Meriem.id, montant: 6000, mode: 'virement', date: today }));
  const lt = ok(app.call(null, 'login', 'lina@amal.dz', 'demo1234', 'AMAL')).token; const pl = ok(app.call(lt, 'pay', { eleve_id: s.eleves.Anis.id, montant: 2500, mode: 'especes', date: today })); ok(app.call(lt, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 4000, mode: 'baridimob', date: today }));
  ok(app.call(s.admin, 'depenseSave', { libelle: 'Papeterie', categorie: 'Matériel', montant: 1200, date: today })); ok(app.call(lt, 'payCancelRequest', { paiement_id: (pl.paiement || pl).id, motif: 'Montant saisi en double' }));
  const b = await chromium.launch();
  const ctxOpts = (vp) => ({ viewport: vp, deviceScaleFactor: vp === M ? 2 : 1, locale: LANG === 'ar' ? 'ar-DZ' : LANG === 'en' ? 'en-GB' : 'fr-FR' });
  const open = async (vp, code, id, pw, name) => {
    const ctx = await b.newContext(ctxOpts(vp)); const p = await ctx.newPage();
    p.on('pageerror', (e) => errors.push(name + ' PAGEERROR ' + e.message));
    p.on('console', (m) => { if (m.type() === 'error' && !/ERR_TUNNEL|ERR_NAME|ERR_INTERNET|Failed to load resource|version\.json/.test(m.text())) errors.push(name + ' console ' + m.text()); });
    await p.addInitScript((l) => { try { localStorage.setItem('d3-lang', l); } catch (e) { /* ignore */ } }, LANG);
    await p.addInitScript(() => { document.addEventListener('DOMContentLoaded', () => { const st = document.createElement('style'); st.textContent = '#toast{display:none!important}'; document.head.appendChild(st); }); });
    await p.goto('http://localhost:' + PORT + '/?c=' + code); await p.waitForSelector('#login'); return p;
  };
  const signin = async (p, id, pw) => { await p.fill('#login input[type=password]', pw); await p.fill('#login input:visible:not([type=password]):not([type=checkbox])', id); await p.click('#login button[type=submit]'); await p.waitForSelector('#shell'); await p.waitForTimeout(400); };
  const cap = async (p, n) => { await p.evaluate(() => { const t = document.querySelector('#toast'); if (t) t.innerHTML = ''; }); await p.waitForTimeout(450); await p.screenshot({ path: OUT + n + '.png' }); };
  const step = async (name, fn) => { try { await fn(); } catch (e) { errors.push('ÉTAPE ' + name + ' : ' + e.message.split('\n')[0]); } };
  const nav = async (p, route) => { await p.evaluate(CLOSE); await p.evaluate((r) => go(r), route); await p.waitForTimeout(500); };
  const sheetOpen = (p) => p.waitForSelector('.sheet');

  // ---------- connexion ----------
  let p = await open(D, 'AMAL', '', '', 'login');
  await step('login', async () => { await cap(p, '00-connexion'); });
  // ---------- directeur ----------
  await signin(p, 'directeur@amal.dz', 'admin1234');
  await step('accueil', async () => { await cap(p, '10-accueil'); });
  await step('sante', async () => { await p.evaluate(() => { const c = document.querySelector('.card .badge'); const card = c ? c.closest('.card') : null; if (card) card.scrollIntoView(); }); await cap(p, '15-sante-financiere'); await p.evaluate(() => window.scrollTo(0, 0)); });
  await step('calendrier', async () => { await p.evaluate(() => { CAL.mode = 'week'; CAL.anchor = todayStr(); }); await nav(p, 'calendar'); await p.waitForSelector('.ev'); await cap(p, '11-calendrier-semaine'); });
  await step('seance', async () => { await p.locator('.ev').first().click(); await sheetOpen(p); await cap(p, '12-seance'); });
  await step('appel', async () => { await p.evaluate(CLOSE); await p.evaluate(() => { CAL.mode = 'week'; CAL.anchor = todayStr(); render(); }); await p.waitForTimeout(400); await p.locator('.ev').first().click(); await sheetOpen(p); await p.locator('.sheet .btn', { hasText: /appel|attendance|الحضور|نداء/i }).first().click(); await p.waitForTimeout(600); await cap(p, '13-appel'); });
  await step('mois', async () => { await p.evaluate(CLOSE); await p.evaluate(() => { CAL.mode = 'month'; render(); }); await cap(p, '14-calendrier-mois'); });
  await step('eleves', async () => { await nav(p, 'eleves'); await p.waitForSelector('.card, .item'); await cap(p, '20-eleves'); });
  await step('nouvel-eleve', async () => {
    await p.locator('button, .btn').filter({ hasText: /Nouvel élève|New student|تلميذ جديد/ }).first().click(); await sheetOpen(p);
    const ins = p.locator('.sheet .fgrid input:not([type=checkbox])'); await ins.nth(0).fill('Adam'); await ins.nth(1).fill('Bensaid');
    await p.locator('.sheet .chip').first().click(); const [lp, lt] = await p.evaluate(() => [t('Nom du parent'), t('Téléphone du parent')]); await p.locator('.sheet label:has-text("' + lp + '") + input').first().fill('M. Omar Bensaid'); await p.locator('.sheet label:has-text("' + lt + '") + input').first().fill('0661234567'); await cap(p, '21-nouvel-eleve');
    await p.click('.sheet .foot .btn:not(.ghost)'); await p.waitForTimeout(900); await cap(p, '22-invitation');
  });
  await step('fiche-eleve', async () => { await p.evaluate(CLOSE); await nav(p, 'eleves'); await p.locator('.card, .item').first().click(); await p.waitForTimeout(700); await cap(p, '23-fiche-eleve'); });
  await step('suivi-eleve', async () => { await p.evaluate(() => { ET.tab = 'suivi'; render(); }); await cap(p, '24-suivi-eleve'); });
  await step('paiements-eleve', async () => { await p.evaluate(() => { ET.tab = 'paiements'; render(); }); await cap(p, '25-paiements-eleve'); });
  await step('encaisser', async () => { await p.locator('.btn', { hasText: /Encaisser|Collect|تحصيل/ }).first().click(); await sheetOpen(p); await cap(p, '26-encaisser'); await p.click('.sheet .foot .btn.gold'); await p.waitForSelector('text=/REÇU|RECEIPT|وصل/', { timeout: 6000 }); await cap(p, '27-recu'); });
  await step('groupes', async () => { await nav(p, 'groupes'); await p.waitForSelector('.card'); await cap(p, '30-groupes'); await p.locator('.card').first().click(); await p.waitForTimeout(700); await cap(p, '31-groupe'); });
  await step('groupe-form', async () => { await p.locator('.btn', { hasText: /Modifier|Edit|تعديل/ }).first().click(); await sheetOpen(p); await cap(p, '32-groupe-form'); });
  await step('paiements', async () => { await nav(p, 'paiements'); await cap(p, '40-paiements'); });
  await step('compta', async () => { await nav(p, 'compta'); await p.waitForSelector('.chart'); await cap(p, '41-comptabilite'); });
  await step('journal', async () => { await p.evaluate(() => { CP.tab = 'journal'; CP.jour = ''; }); await nav(p, 'compta'); await p.waitForSelector('.tabs'); await cap(p, '16-journal-caisse'); await p.evaluate(() => { CP.tab = 'vue'; }); });
  await step('derogations', async () => { await nav(p, 'home'); await p.evaluate(() => derogationsSheet()); await p.waitForSelector('.sheet'); await p.waitForTimeout(500); await cap(p, '17-derogations'); await p.evaluate(CLOSE); });
  await step('equipe', async () => { await nav(p, 'equipe'); await p.waitForSelector('.item'); await cap(p, '50-equipe'); });
  await step('annonces', async () => { await nav(p, 'annonces'); await cap(p, '60-annonces'); await p.locator('.btn', { hasText: /Nouvelle annonce|New announcement|إعلان جديد/ }).first().click(); await sheetOpen(p); await cap(p, '61-annonce-form'); });
  await step('messages', async () => { await nav(p, 'messages'); await cap(p, '62-messages'); });
  await step('reglages', async () => { await nav(p, 'reglages'); await p.waitForSelector('.swatch'); await cap(p, '70-reglages'); });
  await step('sms', async () => { await p.evaluate(() => { RG.tab = 'notifs'; }); await nav(p, 'reglages'); await p.waitForSelector('#sms_actif'); await p.evaluate(() => document.querySelector('#sms_actif').closest('.card').scrollIntoView()); await cap(p, '75-sms-reglages'); await p.evaluate(() => { RG.tab = 'ecole'; render(); window.scrollTo(0, 0); }); });
  await step('theme', async () => { const idx = await p.evaluate(() => [...document.querySelectorAll('.swatch')].findIndex((e) => e.classList.contains('on'))); await p.locator('.swatch').nth(2).click(); await p.waitForTimeout(700); await nav(p, 'home'); await cap(p, '71-theme'); await nav(p, 'reglages'); await p.waitForSelector('.swatch'); await p.locator('.swatch').nth(idx).click(); await p.waitForTimeout(700); });
  await step('sombre', async () => { await p.evaluate(() => { BasDePage.theme('dark'); }); await nav(p, 'home'); await cap(p, '72-mode-sombre'); await p.evaluate(() => { BasDePage.theme('light'); }); });
  await step('aide', async () => { await p.evaluate(() => { S.boot.shell = '/'; }); await nav(p, 'aide'); await p.locator('.aide-head').nth(2).click(); await p.waitForTimeout(900); await cap(p, '74-aide'); });
  await step('notifs', async () => { await p.locator('.topbar .iconbtn').first().click(); await sheetOpen(p); await cap(p, '73-notifications'); });
  // ---------- secrétaire ----------
  p = await open(D, 'AMAL', '', '', 'secretaire'); await signin(p, 'lina@amal.dz', 'demo1234');
  await step('secretaire', async () => { await cap(p, '18-secretaire-accueil'); });
  // ---------- professeur (mobile) ----------
  p = await open(M, 'AMAL', '', '', 'prof'); await signin(p, 'karim@amal.dz', 'demo1234');
  await step('prof', async () => { await cap(p, '80-prof-accueil'); await nav(p, 'groupes'); await cap(p, '81-prof-groupes'); await nav(p, 'revenus'); await cap(p, '82-prof-revenus'); await nav(p, 'calendar'); await cap(p, '83-prof-calendrier'); });
  await step('prof-groupe', async () => { await nav(p, 'groupes'); await p.locator('.card').first().click(); await p.waitForTimeout(700); await cap(p, '84-prof-groupe'); });
  // ---------- parent (mobile) ----------
  p = await open(M, 'AMAL', '', '', 'parent'); await signin(p, 'amina@famille.dz', 'demo1234');
  await step('parent', async () => { await cap(p, '90-parent-accueil'); await nav(p, 'calendar'); await cap(p, '91-parent-calendrier'); await nav(p, 'eleves'); await cap(p, '92-parent-enfants'); await p.locator('.card').first().click(); await p.waitForTimeout(700); await cap(p, '93-parent-fiche'); });
  await step('parent-suivi', async () => { await p.evaluate(() => { ET.tab = 'suivi'; render(); }); await cap(p, '94-parent-suivi'); await p.evaluate(() => { ET.tab = 'paiements'; render(); }); await cap(p, '95-parent-paiements'); });
  await step('parent-notifs', async () => { await p.evaluate(CLOSE); await p.locator('.topbar .iconbtn').first().click(); await sheetOpen(p); await cap(p, '96-parent-notifications'); });
  // ---------- éditeur ----------
  p = await open(D, 'ADMIN', '', '', 'owner'); await signin(p, 'owner@Siraj.dz', 'owner1234');
  await step('owner', async () => { await cap(p, 'a0-console'); await nav(p, 'ecoles'); await p.waitForSelector('.card'); await cap(p, 'a1-ecoles'); await p.locator('.card').first().click(); await sheetOpen(p); await cap(p, 'a2-ecole'); });
  await step('support', async () => { await p.locator('.sheet .btn').filter({ hasText: await p.evaluate(() => t('Mode gérant (voir comme le directeur)')) }).first().click(); await p.waitForTimeout(1200); await cap(p, 'a3-mode-gerant'); });
  await b.close(); srv.close();
  const n = fs.readdirSync(OUT).length;
  console.log(n + ' captures dans ' + OUT); console.log(errors.join('\n') || 'aucune erreur'); process.exit(errors.length ? 1 : 0);
})();
