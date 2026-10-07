/** Flux iCalendar personnel (abonnement dans Google Agenda / Android) : les séances de l'utilisateur, avec alarme 1 h avant. */
var Ical = (function () {
  function esc(s) { return String(s || '').replace(/\\/g, '\\\\').replace(/;/g, '\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n'); }
  function dt(date, hm) { return date.replace(/-/g, '') + 'T' + hm.replace(':', '') + '00'; }
  function fold(line) { var out = []; while (line.length > 74) { out.push(line.slice(0, 74)); line = ' ' + line.slice(74); } out.push(line); return out.join('\r\n'); }
  function feed(token) {
    var i = String(token || '').indexOf('.'); if (i < 1) throw httpErr_('Lien invalide');
    Store.setTenant('', ''); Tenants.use(token.slice(0, i));
    var user = Users.byIcal(token.slice(i + 1)); if (!user) throw httpErr_('Lien invalide');
    var today = Dates.today(); var items = Seances.between(user, Dates.addDays(today, -14), Dates.addDays(today, 90));
    var ev = Annonces.events(user, Dates.addDays(today, -14), Dates.addDays(today, 90)); var school = Params.get().nom || 'Siraj';
    var L = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Siraj//' + esc(school) + '//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' + esc(school), 'X-WR-TIMEZONE:Africa/Algiers', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H'];
    items.forEach(function (s) {
      L.push('BEGIN:VEVENT', 'UID:' + s.id + '@Siraj', 'DTSTAMP:' + today.replace(/-/g, '') + 'T000000Z', 'DTSTART;TZID=Africa/Algiers:' + dt(s.date, s.debut), 'DTEND;TZID=Africa/Algiers:' + dt(s.date, s.fin),
        'SUMMARY:' + esc((s.statut === 'annulee' ? '[Annulée] ' : '') + s.groupe + (s.matiere ? ' — ' + s.matiere : '')), 'LOCATION:' + esc(s.salle), 'DESCRIPTION:' + esc((s.prof ? s.prof + '\n' : '') + (s.note || '')), 'STATUS:' + (s.statut === 'annulee' ? 'CANCELLED' : 'CONFIRMED'));
      if (s.statut !== 'annulee') L.push('BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' + esc(s.groupe), 'TRIGGER:-PT60M', 'END:VALARM');
      L.push('END:VEVENT');
    });
    ev.forEach(function (e) {
      var h = e.debut || '09:00'; var f = e.fin || Dates.hm(Dates.minutes(h) + 60);
      L.push('BEGIN:VEVENT', 'UID:' + e.id + '@Siraj', 'DTSTAMP:' + today.replace(/-/g, '') + 'T000000Z', 'DTSTART;TZID=Africa/Algiers:' + dt(e.date, h), 'DTEND;TZID=Africa/Algiers:' + dt(e.date, f), 'SUMMARY:' + esc(e.titre), 'DESCRIPTION:' + esc(e.texte), 'END:VEVENT');
    });
    L.push('END:VCALENDAR');
    return L.map(fold).join('\r\n') + '\r\n';
  }
  return { feed: feed };
})();
