// Vidéo Siraj — légendes arabes (commentaire à l'écran) en PNG transparents : out/caps/<id>.png ; échelle automatique si une ligne est trop large.
const fs = require('fs'); const path = require('path'); const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const CAPS = require('./captions.json'); const OUT = path.join(__dirname, 'out', 'caps'); fs.mkdirSync(OUT, { recursive: true });
const F = (n) => 'file://' + path.join(__dirname, 'fonts', n);
const html = (a, b) => `<!doctype html><meta charset=utf-8><style>@font-face{font-family:C;font-weight:900;src:url(${F('cairo-arabic-900-normal.woff2')})}@font-face{font-family:C;font-weight:800;src:url(${F('cairo-arabic-800-normal.woff2')})}@font-face{font-family:C;font-weight:800;unicode-range:U+0000-00FF;src:url(${F('cairo-latin-800-normal.woff2')})}
html,body{margin:0;background:transparent}#b{width:1080px;height:430px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;direction:rtl;font-family:C,sans-serif;text-align:center}
.l1{font-weight:900;color:#fff;font-size:92px;line-height:1.25;text-shadow:0 4px 24px rgba(0,0,0,.55),0 0 40px rgba(31,52,112,.8);white-space:nowrap}
.l2{font-weight:900;font-size:84px;line-height:1.25;white-space:nowrap;background:linear-gradient(180deg,#FFE9A8,#E8B84A 60%,#C9962B);-webkit-background-clip:text;background-clip:text;color:transparent;filter:drop-shadow(0 4px 18px rgba(232,184,74,.35))}</style>
<div id=b><div class=l1>${a}</div><div class=l2>${b}</div></div><script>document.fonts.ready.then(function(){document.querySelectorAll('.l1,.l2').forEach(function(e){var s=parseFloat(getComputedStyle(e).fontSize);while(e.scrollWidth>1000&&s>40){s-=2;e.style.fontSize=s+'px';}});document.title='ok';});</script>`;
(async () => { const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1080, height: 430 } });
  for (const [id, [a, c]] of Object.entries(CAPS)) { const f = path.join(OUT, '_c.html'); fs.writeFileSync(f, html(a, c)); await p.goto('file://' + f); await p.waitForFunction(() => document.title === 'ok'); await p.waitForTimeout(200); await p.screenshot({ path: path.join(OUT, id + '.png'), omitBackground: true }); }
  await b.close(); console.log(Object.keys(CAPS).length, 'légendes'); })();
