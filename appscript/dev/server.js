// Serveur de développement : exécute les vrais .gs sur le simulateur Google et sert l'interface (google.script.run -> /rpc).
// Usage : node dev/server.js [port]
// Comptes : owner@Siraj.dz / owner1234 (code ADMIN) ; école AMAL : directeur@amal.dz / admin1234 ; lina@amal.dz, karim@amal.dz, farid@famille.dz … / demo1234
const http = require('http');
const fs = require('fs');
const path = require('path');
const { loadApp, DIR } = require('./load');
const { seed, demoActivity } = require('./seed');

const app = loadApp();
const read = (f) => fs.readFileSync(path.join(DIR, f), 'utf8');
const SHIM = `<script>window.google={script:{url:{getLocation:function(cb){cb({parameter:{},hash:''})}},run:(function(){function mk(ok,fail){return new Proxy({},{get:function(t,name){
 if(name==='withSuccessHandler')return function(f){return mk(f,fail)};
 if(name==='withFailureHandler')return function(f){return mk(ok,f)};
 return function(){var args=Array.prototype.slice.call(arguments);fetch('/rpc',{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({args:args})}).then(function(r){return r.json()}).then(ok).catch(fail)}}})}return mk(function(){},function(){})})()}};</script>`;
const page = (code) => read('Index.html').replace('<body>', '<body><script>window.__CODE = ' + JSON.stringify(code || '') + ';</script>' + SHIM).replace(/<\?!= include\('(\w+)'\); \?>/g, (m, n) => (n === 'I18n' ? read('I18n.html') : read(`${n}.html`)));

function start(port, opts) {
  opts = opts || {};
  if (opts.seed !== false) { app.seeded = seed(app); demoActivity(app, app.seeded); }
  const server = http.createServer((req, res) => {
    if (req.method === 'POST' && req.url === '/rpc') {
      let body = ''; req.on('data', (c) => { body += c; });
      req.on('end', () => { const { args } = JSON.parse(body); res.setHeader('content-type', 'application/json'); res.end(JSON.stringify(app.ctx.rpc(...args))); });
      return;
    }
    if (req.url.startsWith('/brand/') || /\.(png|svg|webp)$/.test(req.url)) { const f = path.join(DIR, '..', req.url.split('?')[0]); if (fs.existsSync(f)) { res.setHeader('content-type', f.endsWith('.svg') ? 'image/svg+xml' : f.endsWith('.webp') ? 'image/webp' : 'image/png'); return res.end(fs.readFileSync(f)); } }
    res.setHeader('content-type', 'text/html; charset=utf-8'); res.end(page((/[?&]c=([\w-]+)/.exec(req.url) || [])[1]));
  });
  return new Promise((r) => server.listen(port, () => r(server)));
}
if (require.main === module) start(Number(process.argv[2]) || 5057).then((s) => console.log('http://localhost:' + s.address().port + '/?c=AMAL'));
module.exports = { start, app };
