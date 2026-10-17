// Vidéo de présentation « reel » de Siraj — étape 1 : enregistrement de l'application (démo) scène par scène, avec curseur et cadre lumineux.
// Usage : node kit/video/record.js [scène ...]   →   kit/video/out/scenes/<nn-nom>.webm + .json (coupe de début à retirer)
const fs = require('fs'); const path = require('path');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const { start, app } = require('../../appscript/dev/server'); const { ok } = require('../../appscript/dev/seed');
const OUT = path.join(__dirname, 'out', 'scenes'); fs.mkdirSync(OUT, { recursive: true }); const PORT = 5096;
const FX_CSS = `
#fx-cursor{position:fixed;z-index:99999;left:-60px;top:-60px;width:34px;height:34px;pointer-events:none;transition:left .75s cubic-bezier(.22,.9,.25,1),top .75s cubic-bezier(.22,.9,.25,1);filter:drop-shadow(0 3px 6px rgba(0,0,0,.45))}
#fx-cursor svg{width:34px;height:34px;display:block}
.fx-ring{position:fixed;z-index:99998;pointer-events:none;border:3px solid #E8B84A;border-radius:14px;box-shadow:0 0 0 4px rgba(232,184,74,.25),0 0 28px 6px rgba(232,184,74,.55);animation:fxp 1.1s ease-in-out infinite;opacity:0;transition:opacity .25s}
.fx-ring.on{opacity:1}@keyframes fxp{50%{box-shadow:0 0 0 8px rgba(232,184,74,.18),0 0 40px 12px rgba(232,184,74,.7)}}
.fx-rip{position:fixed;z-index:99999;width:18px;height:18px;margin:-9px 0 0 -9px;border-radius:50%;border:3px solid #E8B84A;pointer-events:none;animation:fxr .6s ease-out forwards}@keyframes fxr{to{transform:scale(4.5);opacity:0}}
#toast{display:none!important}`;
const FX_JS = `(function(){ if (window.__fx) return; var c=document.createElement('div'); c.id='fx-cursor'; c.innerHTML='<svg viewBox="0 0 24 24"><path d="M4 2l15 9-6.5 1.6L9.8 19z" fill="#fff" stroke="#0E1B40" stroke-width="1.6" stroke-linejoin="round"/></svg>'; document.body.appendChild(c);
 var Z=function(){return window.__z||1;};
 window.__fx={ cur:function(x,y){c.style.left=(x/Z())+'px';c.style.top=(y/Z())+'px';}, ring:function(r,pad){ document.querySelectorAll('.fx-ring').forEach(function(e){e.remove();}); if(!r) return; pad=(pad==null?8:pad)/Z(); var z=Z(); var d=document.createElement('div'); d.className='fx-ring'; d.style.cssText='left:'+(r.x/z-pad)+'px;top:'+(r.y/z-pad)+'px;width:'+(r.w/z+2*pad)+'px;height:'+(r.h/z+2*pad)+'px'; document.body.appendChild(d); requestAnimationFrame(function(){d.classList.add('on');}); },
 rip:function(x,y){ var d=document.createElement('div'); d.className='fx-rip'; d.style.left=(x/Z())+'px'; d.style.top=(y/Z())+'px'; document.body.appendChild(d); setTimeout(function(){d.remove();},700);} }; })();`;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function box(page, loc) { const b = await loc.first().boundingBox(); if (!b) throw new Error('élément introuvable'); return { x: b.x, y: b.y, w: b.width, h: b.height }; }
// pointe un élément : curseur + cadre lumineux (+ clic réel facultatif)
async function point(page, loc, o) { o = o || {}; await loc.first().waitFor({ state: 'visible', timeout: 8000 }); await loc.first().scrollIntoViewIfNeeded().catch(() => {}); const r = await box(page, loc);
  await page.evaluate(([x, y]) => window.__fx.cur(x, y), [r.x + r.w * (o.fx || 0.55), r.y + r.h * (o.fy || 0.6)]); await sleep(o.travel || 750);
  if (o.ring !== false) await page.evaluate(([r, p]) => window.__fx.ring(r, p), [r, o.pad]);
  if (o.click) { await sleep(o.before || 450); await page.evaluate(([x, y]) => window.__fx.rip(x, y), [r.x + r.w * 0.55, r.y + r.h * 0.6]); await loc.first().click(); }
  await sleep(o.dwell || 600); return r; }
const heads = { dir: ['directeur@amal.dz', 'admin1234'], lina: ['lina@amal.dz', 'demo1234'], karim: ['karim@amal.dz', 'demo1234'], amina: ['amina@famille.dz', 'demo1234'] };
(async () => {
  const want = process.argv.slice(2); const srv = await start(PORT); const s = app.seeded; const today = new Date().toISOString().slice(0, 10);
  // activité du jour (même démo que le kit commercial)
  const lt = ok(app.call(null, 'login', 'lina@amal.dz', 'demo1234', 'AMAL')).token; const pl = ok(app.call(lt, 'pay', { eleve_id: s.eleves.Anis.id, montant: 2500, mode: 'especes', date: today }));
  ok(app.call(lt, 'pay', { eleve_id: s.eleves.Yacine.id, montant: 4000, mode: 'baridimob', date: today })); ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Ines.id, montant: 1500, mode: 'ccp', date: today })); ok(app.call(s.admin, 'pay', { eleve_id: s.eleves.Lyes.id, montant: 3000, mode: 'especes', date: today }));
  ok(app.call(s.admin, 'depenseSave', { libelle: 'Papeterie', categorie: 'Matériel', montant: 1200, date: today })); ok(app.call(lt, 'payCancelRequest', { paiement_id: (pl.paiement || pl).id, motif: 'Montant saisi en double' }));
  // une école en bonne santé pour la vidéo : la plupart des échéances sont réglées (encaissé élevé, résultat positif)
  const ech = ok(app.call(s.admin, 'echeances', {})).filter((x) => x.reste > 0); const modes = ['especes', 'baridimob', 'ccp', 'virement'];
  const laisses = ech.filter((x) => x.statut !== 'a_venir').sort((a, b) => (a.statut === 'retard') - (b.statut === 'retard') || a.reste - b.reste).slice(0, 3).map((x) => x.id); // 3 échéances restent à encaisser (scènes « paiement » et « reçu »)
  ech.forEach((x, i) => { if (!laisses.includes(x.id)) ok(app.call(i % 3 === 0 ? lt : s.admin, 'pay', { eleve_id: x.eleve_id, echeance_id: x.id, montant: x.reste, mode: modes[i % 4], date: today })); });
  const b = await chromium.launch();
  const SCENES = require('./scenes')({ point, sleep, box, heads, s });
  for (const sc of SCENES) {
    if (want.length && !want.includes(sc.name)) continue; const dir = path.join(OUT, '_raw_' + sc.name); fs.rmSync(dir, { recursive: true, force: true });
    const vp = sc.phone ? { width: 585, height: 1266 } : { width: 1000, height: 1180 }; const size = vp;
    const ctx = await b.newContext({ viewport: vp, deviceScaleFactor: 1, locale: 'ar-DZ', recordVideo: { dir, size } }); const t0 = Date.now(); const p = await ctx.newPage(); p.on('pageerror', (e) => console.log('PAGEERROR', sc.name, e.message));
    await p.addInitScript((l) => { try { localStorage.setItem('d3-lang', l); } catch (e) { /* ignore */ } }, sc.lang || 'ar');
    await p.goto('http://localhost:' + PORT + '/?c=AMAL'); await p.waitForSelector('#login'); const [u, pw] = heads[sc.user || 'dir'];
    await p.fill('#login input:visible:not([type=password]):not([type=checkbox])', u); await p.fill('#login input[type=password]', pw); await p.click('#login button[type=submit]'); await p.waitForSelector('#shell'); await sleep(500);
    if (sc.phone) { await p.evaluate(() => { document.documentElement.style.zoom = 1.5; window.__z = 1.5; window.dispatchEvent(new Event('resize')); }); await sleep(400); } await p.addStyleTag({ content: FX_CSS }); await p.evaluate(FX_JS); await p.evaluate(() => { const t = document.querySelector('#toast'); if (t) t.innerHTML = ''; });
    if (sc.setup) await sc.setup(p); await sleep(300); const trim = (Date.now() - t0) / 1000; const tStart = Date.now();
    await sc.run(p); const body = (Date.now() - tStart) / 1000; await sleep(250);
    const vid = p.video(); await ctx.close(); const file = await vid.path(); const dest = path.join(OUT, sc.name + '.webm'); fs.copyFileSync(file, dest); fs.rmSync(dir, { recursive: true, force: true });
    fs.writeFileSync(path.join(OUT, sc.name + '.json'), JSON.stringify({ trim: Math.round(trim * 100) / 100, dur: Math.round(body * 100) / 100, phone: !!sc.phone })); console.log(sc.name, 'trim', trim.toFixed(2), 'durée', body.toFixed(2));
  }
  await b.close(); srv.close(); process.exit(0);
})();
