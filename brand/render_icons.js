// Rend les logos SVG en icônes PNG (PWA, favicon, Apple) avec Chromium (Playwright).
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const fs = require('fs'); const path = require('path');
const dir = __dirname; const root = path.join(dir, '..');
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined });
  const render = async (svgFile, size, out, bg) => {
    const svg = fs.readFileSync(path.join(dir, svgFile), 'utf8').replace(/width="\d+" height="\d+"/, `width="${size}" height="${size}"`);
    const p = await b.newPage({ viewport: { width: size, height: size } });
    await p.setContent(`<body style="margin:0;background:${bg || 'transparent'}">${svg}</body>`);
    await p.screenshot({ path: path.join(root, out), omitBackground: !bg, clip: { x: 0, y: 0, width: size, height: size } }); await p.close();
  };
  await render('mark.svg', 192, 'icon-192.png'); await render('mark.svg', 512, 'icon-512.png');
  await render('mark-maskable.svg', 512, 'icon-maskable-512.png', '#070E26');
  await render('mark.svg', 180, 'apple-touch-icon.png', '#070E26'); await render('mark.svg', 32, 'favicon-32.png');
  const p = await b.newPage({ viewport: { width: 900, height: 330 } });
  await p.setContent(`<body style="margin:0;display:flex"><div style="flex:1;background:#0b1530;padding:40px;display:grid;place-items:center">${fs.readFileSync(path.join(dir, 'logo-dark.svg'), 'utf8').replace('height="120"', 'height="120" width="420"')}</div><div style="flex:1;background:#f6f1e6;padding:40px;display:grid;place-items:center">${fs.readFileSync(path.join(dir, 'logo-light.svg'), 'utf8').replace('height="120"', 'height="120" width="420"')}</div></body>`);
  await p.screenshot({ path: path.join(process.env.TMP_DIR || '/tmp', 'logos-preview.png') });
  await b.close();
})();
