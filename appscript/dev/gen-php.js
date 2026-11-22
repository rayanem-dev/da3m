// Génère les fichiers de la version PHP / MySQL à partir de l'application Apps Script (à relancer après chaque évolution) :
//   php/src/Generated.php : configuration (tables, rôles, droits, version…)
//   php/public/app.html   : l'interface (la même que sur Apps Script, avec un petit adaptateur vers api.php)
// Usage : node dev/gen-php.js
const fs = require('fs'); const path = require('path'); const vm = require('vm');
const DIR = path.join(__dirname, '..'); const OUT = path.join(DIR, '..', 'php');
const read = (f) => fs.readFileSync(path.join(DIR, f), 'utf8');
const ctx = vm.createContext({ console });
vm.runInContext(read('Config.gs'), ctx, { filename: 'Config.gs' });
const CFG = JSON.parse(JSON.stringify(vm.runInContext('CFG', ctx)));
const php = (v) => 'json_decode(' + JSON.stringify(JSON.stringify(v)).replace(/\$/g, '\\$') + ', true)';
fs.mkdirSync(path.join(OUT, 'src'), { recursive: true });
fs.writeFileSync(path.join(OUT, 'src', 'Generated.php'), '<?php\n// Fichier généré par appscript/dev/gen-php.js : ne pas modifier à la main.\nreturn [\n  \'cfg\' => ' + php(CFG) + ',\n];\n');
const SHIM = `<script>window.google={script:{url:{getLocation:function(cb){cb({parameter:{},hash:location.hash.slice(1)})}},run:(function(){function mk(ok,fail){return new Proxy({},{get:function(t,name){
 if(name==='withSuccessHandler')return function(f){return mk(f,fail)};
 if(name==='withFailureHandler')return function(f){return mk(ok,f)};
 return function(token,fn,args){fetch('api.php',{method:'POST',credentials:'same-origin',headers:{'content-type':'application/json'},body:JSON.stringify({token:token,name:fn,args:args})}).then(function(r){return r.json()}).then(ok).catch(fail)}}})}return mk(function(){},function(){})})()}};</script>`;
const page = read('Index.html').replace('<body>', '<body><script>window.__CODE = ""; window.__PHP = true;</script>')
  .replace(/<\?!= include\('(\w+)'\); \?>/g, (m, n) => (n === 'App' ? SHIM : '') + read(`${n}.html`));
fs.mkdirSync(path.join(OUT, 'public'), { recursive: true });
fs.writeFileSync(path.join(OUT, 'public', 'app.html'), page);
console.log('php/ : Generated.php, public/app.html (' + Object.keys(CFG.TABLES).length + ' tables)');
