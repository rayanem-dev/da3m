/** Configuration commune : tables, rôles, droits, constantes. */
var CFG = {
  EDITEUR: 'Rayane M.', // éditeur du logiciel
  CODE_EDITEUR: 'ADMIN', // code réservé : console de l'éditeur (gestion des écoles)
  APP_SHELL_URL: 'https://rayanem-dev.github.io/da3m-site/', // page d'accueil installable (liens d'invitation ?c=CODE)
  COPYRIGHT: '© 2026 JawlaDev — Tous droits réservés',
  VERSION: '2026.10.07.16',
  CGU_VERSION: '2026-10-2', // version des conditions d'utilisation (legal/conditions.json) : changer = nouvelle acceptation demandée à tous
  TABLES: {
    Params: ['cle', 'valeur'],
    Users: ['id', 'nom', 'email', 'tel', 'role', 'droits', 'actif', 'password_hash', 'salt', 'cree_le', 'mode_paie', 'taux', 'notif_off', 'langue', 'ical', 'note', 'invite', 'cgu_version', 'cgu_date', 'canaux'],
    Niveaux: ['id', 'nom', 'ordre'],
    Matieres: ['id', 'nom', 'couleur'],
    Salles: ['id', 'nom', 'capacite'],
    Eleves: ['id', 'nom', 'prenom', 'naissance', 'niveau_id', 'etablissement', 'parent_id', 'tel', 'adresse', 'notes', 'remise', 'actif', 'cree_le', 'consentement'],
    Groupes: ['id', 'nom', 'matiere_id', 'niveau_id', 'prof_id', 'salle_id', 'type', 'capacite', 'tarif', 'seances_session', 'facturation', 'creneaux', 'debut', 'fin', 'actif', 'couleur'],
    Inscriptions: ['id', 'eleve_id', 'groupe_id', 'debut', 'fin', 'statut', 'remise', 'libre'],
    Seances: ['id', 'groupe_id', 'date', 'debut', 'fin', 'salle_id', 'prof_id', 'statut', 'motif', 'rattrapage', 'note'],
    Presences: ['id', 'seance_id', 'eleve_id', 'statut', 'note'],
    Demandes: ['id', 'prof_id', 'seance_id', 'type', 'date', 'debut', 'fin', 'motif', 'statut', 'cree_le', 'reponse'],
    Echeances: ['id', 'eleve_id', 'groupe_id', 'cycle', 'debut', 'fin', 'nb', 'nb_total', 'du', 'libre', 'fige', 'rappel', 'note'],
    Paiements: ['id', 'eleve_id', 'echeance_id', 'montant', 'mode', 'date', 'recu', 'par', 'note', 'annule'],
    Depenses: ['id', 'date', 'categorie', 'libelle', 'montant', 'par'],
    PayeProfs: ['id', 'prof_id', 'mois', 'montant', 'date_paiement', 'par', 'note'],
    Annonces: ['id', 'titre', 'texte', 'cible', 'auteur_id', 'date', 'epingle', 'date_evt', 'debut', 'fin'],
    Notifs: ['id', 'user_id', 'type', 'titre', 'corps', 'date', 'lu', 'cle'],
    Messages: ['id', 'eleve_id', 'de_id', 'de_role', 'vers', 'texte', 'date', 'lu', 'prof_voit'],
    Suivis: ['id', 'eleve_id', 'groupe_id', 'mois', 'auteur_id', 'note20', 'appreciation', 'forts', 'difficultes', 'objectifs', 'publie', 'date'],
    Notes: ['id', 'groupe_id', 'eleve_id', 'titre', 'date', 'note', 'sur', 'coef', 'auteur_id'],
    Fichiers: ['id', 'groupe_id', 'eleve_id', 'titre', 'file_id', 'nom', 'mime', 'auteur_id', 'date', 'taille'],
    Derogations: ['id', 'type', 'cible_id', 'demandeur_id', 'motif', 'statut', 'cree_le', 'decideur_id', 'reponse', 'date_decision'],
    Clotures: ['id', 'date', 'user_id', 'attendu', 'compte', 'ecart', 'note', 'cree_le'],
    // Annuaire des écoles (classeur principal uniquement)
    Clients: ['code', 'nom', 'classeur_id', 'statut', 'plan', 'prix', 'fin_licence', 'contact', 'ville', 'exec_url', 'cree_le', 'note', 'vitrine'],
    Prospects: ['id', 'date', 'ecole', 'nom', 'email', 'tel', 'message', 'statut', 'note', 'client']
  },
  HIDDEN: { Users: ['password_hash', 'salt'] },
  ROLES: ['admin', 'secretaire', 'prof', 'parent'], // « owner » existe dans le classeur principal uniquement
  // Droits accordables à une secrétaire (le directeur a tous les droits)
  DROITS: ['eleves', 'groupes', 'planning', 'paiements', 'compta', 'profs', 'annonces', 'messages', 'reglages'],
  MODES_PAIE: ['heure', 'forfait_eleve', 'fixe', 'pourcent'],
  MODES_PAIEMENT: ['especes', 'virement', 'ccp', 'baridimob', 'cheque', 'autre'],
  FACTURATIONS: ['session', 'mois', 'seance', 'libre'],
  TYPES_GROUPE: ['normal', 'semivip'],
  NOTIF_TYPES: ['rappel_veille', 'rappel_1h', 'horaire', 'annonce', 'absence', 'paiement_du', 'paiement_recu', 'fichier', 'evaluation', 'message', 'bilan_jour'],
  LANGUES: ['fr', 'ar', 'en'],
  SESSION_SECONDS: 21600,
  REMEMBER_DAYS: 30,
  WEEK_START: 0, // dimanche
  MAX_UPLOAD_BYTES: 8 * 1024 * 1024
};

function httpErr_(message, code) { var e = new Error(message); e.code = code || 'ERR'; return e; }
function newId_(prefix) { return prefix + Utilities.getUuid().replace(/-/g, '').slice(0, 8); }
