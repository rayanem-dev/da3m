// Charge les fichiers .gs dans un contexte unique (comme Apps Script) avec les services simulés.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { makeEnv } = require('./mock');

const DIR = path.join(__dirname, '..');
const ORDER = ['Config', 'Dates', 'Format', 'Store', 'Params', 'Tenants', 'Auth', 'Users', 'Catalog', 'Students', 'Groups', 'Seances', 'Presences', 'Billing', 'Sms', 'Notify', 'Annonces', 'Messages', 'Suivi', 'Files', 'Accounting', 'Caisse', 'Ical', 'Prospects', 'Archive', 'Setup', 'Main'];

function loadApp(order) {
  const { env, globals } = makeEnv();
  const ctx = vm.createContext({ ...globals, console, Map, Set, Date, JSON, Math, Object, Array, String, Number, Error, RegExp, isFinite, parseInt });
  for (const f of (order || ORDER)) vm.runInContext(fs.readFileSync(path.join(DIR, `${f}.gs`), 'utf8'), ctx, { filename: `${f}.gs` });
  const run = (code) => vm.runInContext(code, ctx);
  return { env, ctx, run, call: (token, name, ...args) => JSON.parse(JSON.stringify(ctx.rpc(token, name, args))) };
}
module.exports = { loadApp, DIR, ORDER };
