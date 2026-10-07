// Rend les logos SVG en icônes PNG (PWA, favicon, Apple) avec Chromium (Playwright). Usage : PLAYWRIGHT_PATH=… node render_icons.js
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
  await b.close();
})();
