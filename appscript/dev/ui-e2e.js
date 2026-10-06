// Parcours complet dans un vrai navigateur (Playwright) avec captures d'écran : node dev/ui-e2e.js (serveur de dev lancé : node dev/server.js 5057)
// PLAYWRIGHT_PATH : chemin du module playwright ; SHOTS : dossier des captures.
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const OUT = (process.env.SHOTS || '/tmp/da3m-shots') + '/';
require('fs').mkdirSync(OUT, { recursive: true }); const errors = [];
(async () => {
  const b = await chromium.launch();
  async function login(vp, code, id, pw, name) {
    const ctx = await b.newContext({ viewport: vp, locale: 'fr-FR' }); const p = await ctx.newPage();
    p.on('pageerror', (e) => errors.push(name + ' PAGEERROR ' + e.message)); p.on('console', (m) => { if (m.type() === 'error') errors.push(name + ' console ' + m.text()); });
    await p.goto('http://localhost:5057/?c=' + code); await p.waitForSelector('#login');
    await p.fill('#login input[placeholder*="mail"]', id); await p.fill('#login input[type=password]', pw); await p.click('#login button[type=submit]'); await p.waitForSelector('#shell'); await p.waitForTimeout(500);
    return p;
  }
  const shot = async (p, n) => { await p.waitForTimeout(500); await p.screenshot({ path: OUT + n + '.png' }); };
  const step = async (name, fn) => { try { await fn(); } catch (e) { errors.push('STEP ' + name + ': ' + e.message.split('\n')[0]); } };
  // --- admin ---
  let p = await login({ width: 1280, height: 860 }, 'AMAL', 'directeur@amal.dz', 'admin1234', 'admin');
  await step('home', async () => { await shot(p, 'a-home'); });
  await step('new-student', async () => {
    await p.evaluate(() => go('eleves')); await p.waitForSelector('text=Nouvel élève'); await p.click('text=Nouvel élève'); await p.waitForSelector('.sheet');
    const inputs = p.locator('.sheet input:not([type=checkbox])'); await shot(p, 'a-student-form');
    const ins = p.locator('.sheet .fgrid input:not([type=checkbox])'); await ins.nth(0).fill('Adam'); await ins.nth(1).fill('Bensaid');
    await p.locator('.sheet label:has-text("Nom du parent") + input').fill('M. Omar Bensaid');
    await p.locator('.sheet label:has-text("Téléphone du parent") + input').fill('0661234567');
    await p.locator('.sheet .chip').first().click();
    await p.click('.sheet .foot .btn:not(.ghost)'); await p.waitForSelector('text=Invitation à transmettre', { timeout: 6000 }); await shot(p, 'a-invite');
  });
  await step('eleve-detail', async () => { await p.keyboard.press('Escape'); await p.evaluate(() => document.querySelectorAll('.overlay').forEach((o) => o.remove())); await p.waitForTimeout(400); await shot(p, 'a-eleve'); });
  await step('pay', async () => {
    await p.evaluate(() => { ET.tab = 'paiements'; render(); }); await p.waitForSelector('text=Encaisser'); await p.locator('text=Encaisser').first().click(); await p.waitForSelector('.sheet'); await shot(p, 'a-pay');
    await p.click('.sheet .foot .btn.gold'); await p.waitForSelector('text=REÇU DE PAIEMENT', { timeout: 6000 }); await shot(p, 'a-receipt');
  });
  await step('groupe', async () => { await p.evaluate(() => document.querySelectorAll('.overlay').forEach((o) => o.remove())); await p.evaluate(() => go('groupes')); await p.waitForSelector('.card'); await shot(p, 'a-groupes'); await p.locator('.card').first().click(); await p.waitForTimeout(600); await shot(p, 'a-groupe'); });
  await step('groupe-form', async () => { await p.locator('text=Modifier').first().click(); await p.waitForSelector('.sheet'); await shot(p, 'a-groupe-form'); await p.evaluate(() => document.querySelectorAll('.overlay').forEach((o) => o.remove())); });
  await step('calendar-appel', async () => { await p.evaluate(() => { CAL.mode = 'week'; CAL.anchor = todayStr(); go('calendar'); }); await p.waitForSelector('.ev'); await p.locator('.ev').first().click(); await p.waitForSelector('.sheet'); await shot(p, 'a-seance'); await p.locator('text=Faire l\'appel').click(); await p.waitForSelector('text=Tous présents'); await shot(p, 'a-appel'); await p.evaluate(() => document.querySelectorAll('.overlay').forEach((o) => o.remove())); });
  await step('month', async () => { await p.evaluate(() => { CAL.mode = 'month'; render(); }); await shot(p, 'a-month'); });
  await step('annonce', async () => { await p.evaluate(() => go('annonces')); await p.waitForSelector('text=Nouvelle annonce'); await p.click('text=Nouvelle annonce'); await p.waitForSelector('.sheet'); await shot(p, 'a-annonce-form'); await p.evaluate(() => document.querySelectorAll('.overlay').forEach((o) => o.remove())); });
  await step('equipe', async () => { await p.evaluate(() => go('equipe')); await p.waitForSelector('.item'); await shot(p, 'a-equipe'); });
  await step('compta', async () => { await p.evaluate(() => go('compta')); await p.waitForSelector('.chart'); await shot(p, 'a-compta'); });
  await step('reglages', async () => { await p.evaluate(() => go('reglages')); await p.waitForSelector('.swatch'); await shot(p, 'a-reglages'); });
  await step('theme', async () => { await p.locator('.swatch', { hasText: 'Émeraude' }).click(); await p.waitForTimeout(700); await shot(p, 'a-theme-emeraude'); await p.locator('.swatch', { hasText: 'Nuit dorée' }).click(); await p.waitForTimeout(500); });
  await step('arabic', async () => { await p.evaluate(() => { setLang('ar'); go('home'); }); await p.waitForTimeout(900); await shot(p, 'a-ar-home'); await p.evaluate(() => go('paiements')); await shot(p, 'a-ar-paiements'); await p.evaluate(() => { setLang('fr'); }); });
  await step('dark', async () => { await p.evaluate(() => { store.set('d3-mode', 'dark'); applyMode(); go('home'); }); await shot(p, 'a-dark'); await p.evaluate(() => { store.set('d3-mode', 'light'); applyMode(); }); });
  // --- prof ---
  p = await login({ width: 390, height: 844 }, 'AMAL', 'karim@amal.dz', 'demo1234', 'prof');
  await step('prof', async () => { await shot(p, 'p-home'); await p.evaluate(() => go('groupes')); await shot(p, 'p-groupes'); await p.evaluate(() => go('revenus')); await shot(p, 'p-revenus'); });
  // --- parent ---
  p = await login({ width: 390, height: 844 }, 'AMAL', 'amina@famille.dz', 'demo1234', 'parent');
  await step('parent', async () => { await shot(p, 'f-home'); await p.evaluate(() => go('calendar')); await shot(p, 'f-calendar'); await p.evaluate(() => go('eleves')); await shot(p, 'f-enfants'); await p.locator('.card').first().click(); await p.waitForTimeout(700); await shot(p, 'f-eleve'); await p.evaluate(() => { ET.tab = 'suivi'; render(); }); await shot(p, 'f-suivi'); await p.evaluate(() => { ET.tab = 'paiements'; render(); }); await shot(p, 'f-pay'); await p.evaluate(() => go('paiements')); await shot(p, 'f-paiements'); });
  await step('notifs', async () => { await p.locator('.topbar .iconbtn').first().click(); await p.waitForSelector('.sheet'); await shot(p, 'f-notifs'); });
  // --- owner ---
  p = await login({ width: 1280, height: 860 }, 'ADMIN', 'owner@da3m.dz', 'owner1234', 'owner');
  await step('owner', async () => { await p.evaluate(() => go('ecoles')); await p.waitForSelector('.card'); await p.locator('.card').first().click(); await p.waitForSelector('.sheet'); await shot(p, 'o-ecole'); await p.locator('text=Mode gérant (voir').click(); await p.waitForSelector('text=Retour à la console'); await shot(p, 'o-support'); await p.locator('text=Retour à la console').click(); await p.waitForTimeout(800); await shot(p, 'o-back'); });
  console.log(errors.join('\n') || 'no errors'); await b.close();
})();
