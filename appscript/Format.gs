var Format = (function () {
  function group(s) { return s.replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
  function money(n) { return group(String(Math.round(Number(n) || 0))) + ' DA'; }
  function stripAccents(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function norm(s) { return stripAccents(s).toLowerCase().replace(/\s+/g, ' ').trim(); }
  // Protège une valeur texte avant écriture dans une feuille Google : « =… », « +… », « -… », « @… » seraient interprétés comme une formule.
  function cell(v) { return typeof v === 'string' && /^[=+\-@\t\r]/.test(v) && !/^-?\d+(\.\d+)?$/.test(v) ? "'" + v : v; }
  function cells(rows) { return rows.map(function (r) { return r.map(cell); }); }
  // Limite d'envois (anti-spam) : true si l'action est encore permise ; compteur par clé, fenêtre en secondes.
  function allow(key, max, seconds) {
    var cache = CacheService.getScriptCache(); var n = Number(cache.get(key) || 0);
    if (n >= max) return false;
    cache.put(key, String(n + 1), Math.min(seconds, 21600)); return true; // CacheService : 6 heures au maximum
  }
  function clip(v, n) { return String(v == null ? '' : v).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]+/g, ' ').trim().slice(0, n); }
  function email(v) { v = String(v || '').trim().toLowerCase(); return /^\S+@\S+\.\S+$/.test(v) ? v : ''; }
  // Téléphone : chiffres seulement, format national algérien sans zéro initial (0555 12 34 56 / +213 555 12 34 56 -> 555123456)
  function phone(v) {
    var d = String(v || '').replace(/[^\d]/g, '');
    if (d.indexOf('00213') === 0) d = d.slice(5); else if (d.indexOf('213') === 0 && d.length > 9) d = d.slice(3);
    return d.replace(/^0+/, '');
  }
  function num(v, def) { var n = Number(String(v == null ? '' : v).replace(',', '.').replace(/\s/g, '')); return isFinite(n) && String(v).trim() !== '' ? n : (def === undefined ? 0 : def); }
  return { cell: cell, cells: cells, allow: allow, money: money, norm: norm, clip: clip, email: email, phone: phone, num: num };
})();
