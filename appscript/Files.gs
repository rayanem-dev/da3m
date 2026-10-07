/** Fichiers déposés par les profs (cours, devoirs, corrigés) : stockés sur le Drive de l'école, un dossier par groupe. */
var Files = (function () {
  var MIMES = /^(application\/pdf|image\/(png|jpe?g|gif|webp)|video\/mp4|text\/plain|application\/(msword|vnd\.openxmlformats-officedocument\.(wordprocessingml\.document|spreadsheetml\.sheet|presentationml\.presentation)|vnd\.ms-(excel|powerpoint)|zip))$/;
  function root() {
    var props = PropertiesService.getScriptProperties(); var key = Store.propKey('FILES_FOLDER'); var id = props.getProperty(key);
    if (id) { try { return DriveApp.getFolderById(id); } catch (e) { /* recréé */ } }
    var f = DriveApp.createFolder('Siraj ' + (Store.tenantCode() || 'ADMIN') + ' — fichiers'); props.setProperty(key, f.getId()); return f;
  }
  function groupFolder(g) {
    var r = root(); var name = g.nom + ' (' + g.id + ')'; var it = r.getFoldersByName(name);
    return it.hasNext() ? it.next() : r.createFolder(name);
  }
  function mayWrite(user, g) { return !!g && (g.prof_id === user.id || Users.has(user, 'groupes')); }
  function upload(user, o) {
    o = o || {}; var g = Groups.get(o.groupe_id); if (!mayWrite(user, g)) throw httpErr_('Accès refusé', 'FORBIDDEN');
    var nom = Format.clip(o.nom, 120).replace(/[\\/:*?"<>|]/g, '_'); var mime = String(o.mime || '');
    if (!nom) throw httpErr_('Nom de fichier manquant');
    if (!MIMES.test(mime)) throw httpErr_('Type de fichier non autorisé (PDF, images, Word/Excel/PowerPoint, MP4, ZIP)');
    var b64 = String(o.base64 || ''); if (!b64) throw httpErr_('Fichier vide');
    if (b64.length * 0.75 > CFG.MAX_UPLOAD_BYTES) throw httpErr_('Fichier trop volumineux (8 Mo maximum)');
    if (o.eleve_id && !Students.get(o.eleve_id)) throw httpErr_('Élève introuvable');
    var blob = Utilities.newBlob(Utilities.base64Decode(b64), mime, nom);
    var file = groupFolder(g).createFile(blob);
    var rows = Store.readTable('Fichiers');
    var f = { id: newId_('F'), groupe_id: g.id, eleve_id: o.eleve_id || '', titre: Format.clip(o.titre, 120) || nom, file_id: file.getId(), nom: nom, mime: mime, auteur_id: user.id, date: Dates.now(), taille: String(Math.round(b64.length * 0.75)) };
    rows.push(f); Store.writeTable('Fichiers', rows);
    if (f.eleve_id) { var e = Students.get(f.eleve_id); if (e && e.parent_id) Notify.toUsers([e.parent_id], 'fichier', { g: g.nom, t: f.titre }, { cle: 'fic_' + f.id }); }
    else Notify.toGroup(g.id, 'fichier', { g: g.nom, t: f.titre }, { cle: 'fic_' + f.id });
    return f;
  }
  function visibleTo(user, f) {
    var g = Groups.get(f.groupe_id); if (!g) return false;
    if (Users.isStaff(user)) return true;
    if (user.role === 'prof') return g.prof_id === user.id;
    if (user.role === 'parent') {
      var kids = Students.visible(user).map(function (e) { return e.id; });
      if (f.eleve_id) return kids.indexOf(f.eleve_id) >= 0;
      return Store.readTable('Inscriptions').some(function (i) { return i.groupe_id === f.groupe_id && i.statut === 'active' && kids.indexOf(i.eleve_id) >= 0; });
    }
    return false;
  }
  function list(user, groupeId) {
    var groups = Groups.list().reduce(function (m, g) { m[g.id] = g.nom; return m; }, {}); var users = Users.list().reduce(function (m, u) { m[u.id] = u.nom; return m; }, {});
    return Store.readTable('Fichiers').filter(function (f) { return (!groupeId || f.groupe_id === groupeId) && visibleTo(user, f); }).map(function (f) { return { id: f.id, groupe_id: f.groupe_id, groupe: groups[f.groupe_id] || '?', eleve_id: f.eleve_id, titre: f.titre, nom: f.nom, mime: f.mime, taille: Number(f.taille) || 0, date: f.date, auteur: users[f.auteur_id] || '', auteur_id: f.auteur_id }; }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
  }
  function download(user, id) {
    var f = Store.readTable('Fichiers').filter(function (x) { return x.id === id; })[0];
    if (!f || !visibleTo(user, f)) throw httpErr_('Fichier introuvable', 'FORBIDDEN');
    var blob = DriveApp.getFileById(f.file_id).getBlob();
    return { nom: f.nom, mime: f.mime, base64: Utilities.base64Encode(blob.getBytes()) };
  }
  function remove(user, id) {
    var rows = Store.readTable('Fichiers'); var f = rows.filter(function (x) { return x.id === id; })[0]; if (!f) throw httpErr_('Fichier introuvable');
    if (f.auteur_id !== user.id && !Users.has(user, 'groupes')) throw httpErr_('Accès refusé', 'FORBIDDEN');
    try { DriveApp.getFileById(f.file_id).setTrashed(true); } catch (e) { Logger.log('Fichier non supprimé du Drive : ' + e.message); }
    Store.writeTable('Fichiers', rows.filter(function (x) { return x.id !== id; })); return true;
  }
  return { upload: upload, list: list, download: download, remove: remove };
})();
