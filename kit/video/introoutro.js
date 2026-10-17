// Vidéo Siraj — introduction et conclusion animées (pages HTML enregistrées en temps réel) : out/scenes/00-intro.webm, 99-outro.webm
const fs = require('fs'); const path = require('path'); const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const ROOT = path.resolve(__dirname, '..', '..'); const OUT = path.join(__dirname, 'out', 'scenes'); fs.mkdirSync(OUT, { recursive: true });
const F = (n) => 'file://' + path.join(__dirname, 'fonts', n); const IMG = (n) => 'file://' + path.join(ROOT, n); const BG = 'file://' + path.join(__dirname, 'out', 'assets', 'bg.png');
const BASE = `<!doctype html><meta charset=utf-8><style>@font-face{font-family:C;font-weight:900;src:url(${F('cairo-arabic-900-normal.woff2')})}@font-face{font-family:C;font-weight:800;src:url(${F('cairo-arabic-800-normal.woff2')})}@font-face{font-family:C;font-weight:800;unicode-range:U+0000-00FF;src:url(${F('cairo-latin-800-normal.woff2')})}
*{box-sizing:border-box}html,body{margin:0;width:1080px;height:1920px;overflow:hidden;background:#070a18 url(${BG}) center/cover;font-family:C,sans-serif;direction:rtl;color:#fff}
.c{position:absolute;left:0;right:0;text-align:center}.gold{background:linear-gradient(180deg,#FFE9A8,#E8B84A 60%,#C9962B);-webkit-background-clip:text;background-clip:text;color:transparent}
.ring{position:absolute;left:50%;border-radius:50%;border:4px solid rgba(232,184,74,.55);transform:translate(-50%,-50%);animation:rg 2.4s ease-out infinite}
@keyframes rg{0%{width:300px;height:300px;opacity:.9}100%{width:980px;height:980px;opacity:0}}
@keyframes pop{0%{transform:scale(.4);opacity:0}60%{transform:scale(1.1);opacity:1}100%{transform:scale(1)}}
@keyframes up{0%{transform:translateY(60px);opacity:0}100%{transform:translateY(0);opacity:1}}
@keyframes out{to{opacity:0;transform:scale(.9)}}
@keyframes drop{0%{transform:translateY(-500px) scale(.6);opacity:0}65%{transform:translateY(24px) scale(1.04);opacity:1}100%{transform:translateY(0) scale(1)}}
@keyframes beat{50%{transform:scale(1.06)}}</style>`;
const INTRO = BASE + `<div class=ring style="top:900px;animation-delay:0s"></div><div class=ring style="top:900px;animation-delay:1.2s"></div>
<div class=c style="top:690px;font-size:150px;font-weight:900;line-height:1.3;animation:pop .6s .15s both,out .35s 1.45s forwards">عندك<br>مدرسة دعم؟</div>
<div class=c style="top:1210px;font-size:66px;font-weight:800;color:#CADCFC;animation:up .5s .55s both,out .35s 1.45s forwards">الدفاتر · الإكسل · واتساب · الفوضى</div>
<div class=c style="top:470px;animation:drop .7s 1.7s both"><img src="${IMG('icon-512.png')}" style="width:420px;height:420px;border-radius:92px;box-shadow:0 0 90px 10px rgba(232,184,74,.55)"></div>
<div class=c style="top:960px;font-size:190px;font-weight:900;line-height:1.1;animation:pop .5s 2.1s both"><span class=gold>سراج</span></div>
<div class=c style="top:1210px;font-size:74px;font-weight:800;animation:up .5s 2.5s both">التسيير الذكي <span class=gold>لمدارس الدعم</span></div>`;
const OUTRO = BASE + `<div class=ring style="top:640px"></div><div class=ring style="top:640px;animation-delay:1.2s"></div>
<div class=c style="top:430px;animation:drop .7s 0s both"><img src="${IMG('icon-512.png')}" style="width:340px;height:340px;border-radius:76px;box-shadow:0 0 80px 8px rgba(232,184,74,.55)"></div>
<div class=c style="top:850px;font-size:132px;font-weight:900;line-height:1.2;animation:pop .55s .5s both">جرّبوا <span class=gold>سراج</span><br>مجاناً</div>
<div class=c style="top:1250px;font-size:60px;font-weight:800;color:#CADCFC;animation:up .5s 1.1s both">دون التزام · عرض مباشر في 15 دقيقة</div>
<div class=c style="top:1390px;animation:up .5s 1.7s both"><div style="display:inline-flex;align-items:center;gap:26px;background:linear-gradient(180deg,#34D058,#1DA851);border-radius:90px;padding:30px 70px;font-size:76px;font-weight:900;box-shadow:0 14px 50px rgba(37,211,102,.45);animation:beat 1.1s 2.4s infinite"><span style="font-size:84px">📲</span>راسلونا الآن</div></div>
<div class=c style="top:1580px;font-size:96px;font-weight:900;direction:ltr;letter-spacing:3px;animation:up .5s 2.1s both">0670 77 97 92</div>
<div class=c style="top:1720px;font-size:46px;font-weight:800;color:#E8B84A;direction:ltr;animation:up .5s 2.5s both">rayanem-dev.github.io/da3m-site</div>
<div class=c style="top:1800px;font-size:44px;font-weight:800;color:#CADCFC;animation:up .5s 2.9s both">شاهدوا البرنامج مباشرة · سراج — إدارة ذكية وبسيطة</div>`;
(async () => { const b = await chromium.launch();
  for (const [name, html, dur] of [['00-intro', INTRO, 3.9], ['99-outro', OUTRO, 7.0]]) {
    const f = path.join(__dirname, 'out', '_' + name + '.html'); fs.writeFileSync(f, html); const dir = path.join(OUT, '_raw_' + name); fs.rmSync(dir, { recursive: true, force: true });
    const ctx = await b.newContext({ viewport: { width: 1080, height: 1920 }, recordVideo: { dir, size: { width: 1080, height: 1920 } } }); const t0 = Date.now(); const p = await ctx.newPage(); await p.goto('file://' + f); await p.evaluate(() => document.fonts.ready);
    const trim = (Date.now() - t0) / 1000; await p.waitForTimeout(dur * 1000); const vid = p.video(); await ctx.close(); fs.copyFileSync(await vid.path(), path.join(OUT, name + '.webm')); fs.rmSync(dir, { recursive: true, force: true });
    fs.writeFileSync(path.join(OUT, name + '.json'), JSON.stringify({ trim: Math.round(trim * 100) / 100, dur, phone: false, full: true })); console.log(name, 'trim', trim.toFixed(2));
  }
  await b.close(); })();
