// Scènes enregistrées de la vidéo (compte de démonstration, interface en arabe). Chaque scène : setup (coupé au montage) puis run (ce qu'on voit).
module.exports = ({ point, sleep, box }) => {
  const L = (p, k) => p.evaluate((x) => t(x), k);
  const calReady = async (p) => { await p.evaluate(() => { CAL.mode = 'week'; CAL.anchor = todayStr(); go('calendar'); }); await p.waitForSelector('.ev'); await sleep(400); };
  return [
    { name: '01-accueil', setup: async (p) => { await p.evaluate(() => window.scrollTo(0, 0)); }, run: async (p) => {
      await point(p, p.locator('.grid.g4').first(), { dwell: 900, pad: 10 });
      await point(p, p.locator('.card .badge').first(), { dwell: 1200, pad: 10 }); } },
    { name: '02-calendrier', setup: calReady, run: async (p) => {
      await point(p, p.locator('.ev').first(), { click: true, dwell: 700 }); await p.waitForSelector('.sheet'); await point(p, p.locator('.sheet').first(), { dwell: 1000, pad: 4, travel: 500 }); } },
    { name: '03-appel', setup: async (p) => { await calReady(p); await p.locator('.ev').first().click(); await p.waitForSelector('.sheet'); }, run: async (p) => {
      const lab = await L(p, "Faire l'appel"); await point(p, p.locator('.sheet .btn', { hasText: lab }).first(), { click: true, dwell: 500 }); const all = await L(p, 'Tous présents'); await p.waitForSelector('.sheet .btn'); await sleep(400);
      await point(p, p.locator('.sheet .btn', { hasText: all }).first(), { click: true, dwell: 500 }); await point(p, p.locator('.sheet .list').first(), { dwell: 1100, pad: 6 }); } },
    { name: '04-eleve', setup: async (p) => { await p.evaluate(() => go('eleves')); await p.waitForSelector('.card, .item'); await sleep(400); }, run: async (p) => {
      await point(p, p.locator('.list .item.click, .item.click, .card.click').first(), { click: true, dwell: 600 }); await sleep(600); await point(p, p.locator('.hero').first(), { dwell: 1200, pad: 6 }); } },
    { name: '05-invitation', setup: async (p) => { await p.evaluate(() => go('eleves')); await p.waitForSelector('.item, .card'); await p.evaluate(() => inviteSheet({ message: 'مرحبا السيد عمر،\nفضاؤكم في « مدرسة الأمل » جاهز على سراج.\nالرابط: https://rayanem-dev.github.io/da3m-site/?c=AMAL&go\nرمز المدرسة: AMAL\nالمعرّف: 0661234567\nكلمة السر المؤقتة: 1c94d926', email_envoye: false }, { tel: '0661234567', email: '' })); await p.waitForSelector('.sheet'); }, run: async (p) => {
      await point(p, p.locator('.sheet textarea').first(), { dwell: 900, pad: 6 }); await point(p, p.locator('.sheet a.btn.ok').first(), { dwell: 1400, pad: 6 }); } },
    { name: '06-paiement', setup: async (p) => { await p.evaluate(() => { PM.tab = 'dus'; PM.statut = 'impayes'; PM.q = ''; go('paiements'); }); await p.waitForSelector('.btn.gold.sm'); await sleep(400); }, run: async (p) => {
      await point(p, p.locator('.card .item').first(), { dwell: 700, pad: 6 }); await point(p, p.locator('.btn.gold.sm').first(), { click: true, dwell: 600 }); await p.waitForSelector('.sheet'); await point(p, p.locator('.sheet .foot .btn.gold').first(), { click: true, dwell: 300 }); await sleep(500); } },
    { name: '07-recu', setup: async (p) => { await p.evaluate(() => { PM.tab = 'dus'; PM.statut = 'impayes'; go('paiements'); }); await p.waitForSelector('.btn.gold.sm'); await p.locator('.btn.gold.sm').first().click(); await p.waitForSelector('.sheet'); await p.locator('.sheet .foot .btn.gold').first().click(); await p.waitForSelector('.receipt'); await sleep(300); }, run: async (p) => {
      await point(p, p.locator('.receipt .big').first(), { dwell: 1000, pad: 8 }); await point(p, p.locator('.sheet .foot .btn').last(), { dwell: 1300, pad: 6 }); } },
    { name: '08-journal', setup: async (p) => { await p.evaluate(() => { CP.tab = 'journal'; CP.jour = ''; go('compta'); }); await p.waitForSelector('.tabs'); await sleep(500); }, run: async (p) => {
      await point(p, p.locator('.grid.g2 .card').nth(0), { dwell: 1100, pad: 6 }); await point(p, p.locator('.grid.g2 .card').nth(1), { dwell: 900, pad: 6 }); await point(p, p.locator('.card table').first(), { dwell: 800, pad: 4 }); } },
    { name: '09-sante', setup: async (p) => { await p.evaluate(() => window.scrollTo(0, 0)); }, run: async (p) => {
      await p.evaluate(() => { const c = document.querySelector('.card .badge'); c.closest('.card').scrollIntoView({ behavior: 'smooth', block: 'start' }); }); await sleep(900);
      await point(p, p.locator('.card .badge').first(), { dwell: 700, pad: 10 }); await p.evaluate(() => window.scrollBy({ top: 420, behavior: 'smooth' })); await sleep(900); await point(p, p.locator('svg[role=img]').first(), { dwell: 1000, pad: 8 }); await point(p, p.locator('svg[role=img]').nth(1), { dwell: 900, pad: 8 }); } },
    { name: '10-derogation', setup: async (p) => { await p.evaluate(() => derogationsSheet()); await p.waitForSelector('.sheet .btn.ok'); await sleep(500); }, run: async (p) => {
      await point(p, p.locator('.sheet .item').first(), { dwell: 900, pad: 6 }); await point(p, p.locator('.sheet .btn.ok').first(), { dwell: 1500, pad: 6 }); } },
    { name: '11-parent', phone: true, user: 'amina', run: async (p) => {
      await point(p, p.locator('.card').first(), { dwell: 900, pad: 6, fx: 0.5 }); await p.evaluate(() => go('paiements')); await sleep(900); await point(p, p.locator('.kpi').first(), { dwell: 900, pad: 6 }); await p.evaluate(() => go('calendar')); await sleep(700); await point(p, p.locator('.ev, .card').first(), { dwell: 900, pad: 6 }); } },
    { name: '12-prof', phone: true, user: 'karim', setup: async (p) => { await p.evaluate(() => go('home')); }, run: async (p) => {
      await point(p, p.locator('.kpi').first(), { dwell: 800, pad: 6 }); await p.evaluate(() => go('revenus')); await sleep(900); await point(p, p.locator('.kpi').nth(0), { dwell: 800, pad: 6 }); await point(p, p.locator('.kpi').nth(3), { dwell: 800, pad: 6 }); } },
    { name: '13-langues', run: async (p) => {
      await point(p, p.locator('.bdp-prefs').first(), { dwell: 500, pad: 8 }); await p.evaluate(() => { setLang('fr'); render(); }); await sleep(1000); await p.evaluate(() => { setLang('en'); render(); }); await sleep(1000); await p.evaluate(() => { setLang('ar'); render(); BasDePage.theme('dark'); }); await sleep(1300); } }
  ];
};
