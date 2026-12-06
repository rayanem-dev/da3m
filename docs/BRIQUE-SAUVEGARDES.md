# Brique « Sauvegardes » (modèle Siraj, réutilisable)

Décidée avec le propriétaire (6 déc. 2026). Source : `php/src/Backup.php`, tests `php/tests/backup.php` (76 contrôles), écrans `appscript/ViewsOwner.html` (console éditeur) et `appscript/ViewsComm.html` (Réglages → Sauvegardes, direction).

## Principe : une seule sauvegarde automatique, celle de l'éditeur
- **Une sauvegarde par nuit, pour toutes les écoles**, faite par la tâche planifiée (`cron.php`). L'éditeur règle la durée de conservation (30 jours par défaut, de 3 à 365) ; les plus anciennes s'effacent d'elles-mêmes, les 3 plus récentes restent toujours. Une seule durée à régler, donc l'espace disque est maîtrisé.
- **L'éditeur** (console) : voir, créer à la main (toutes les écoles ou une seule), télécharger, importer, restaurer (tout ou une école), supprimer, régler la durée.
- **Le client (direction d'une école)** : il ne crée rien et ne règle rien. Dans ses Réglages → Sauvegardes il voit les nuits en lecture seule et peut :
  1. **télécharger** une nuit : le serveur en extrait uniquement les données et fichiers de SON école ;
  2. **importer** un fichier qu'il a déjà téléchargé (5 au plus) ;
  3. **restaurer** une nuit ou un fichier importé (taper `RESTAURER`) ;
  4. **effacer toutes les données de son école** (taper `EFFACER`) : élèves, groupes, paiements, messages, fichiers ; le compte de la direction, les réglages et le catalogue (niveaux, matières, salles) sont gardés pour ne pas l'enfermer dehors.
  Avant toute restauration ou tout effacement : **copie de sécurité** de l'école (visible, téléchargeable et restaurable par la direction ; effacée au bout de la même durée).
- Licence expirée (période de grâce, lecture seule) : on voit et on télécharge, on ne restaure ni n'efface ni n'importe.

## Règles de sécurité (à reprendre telles quelles)
- Nom de fichier : `siraj-<école>-AAAAMMJJ-HHMMSS-<type>.zip` (une école) ou `siraj-AAAAMMJJ-HHMMSS-<type>.zip` (toutes). Le **nom de l'école est dans le fichier et dans `manifest.json`** : on ne se perd pas.
- La restauration **valide tout avant d'écrire** (liste blanche d'instructions, valeurs lues une à une, tables de l'école seulement) : un fichier qui vise l'annuaire, les licences ou une autre école est refusé sans rien modifier.
- Un client ne peut jamais lire, télécharger, restaurer ni supprimer le fichier d'une autre école (vérifié par le manifeste, pas seulement par le nom).
- Dossier `data/sauvegardes/` interdit au web (`.htaccess`), extension PHP `zip` requise, une seule écriture à la fois (verrou).
- Journal d'activité : import, suppression, restauration, effacement sont tracés (qui, quand, jamais le contenu).

## À faire côté JawlaDev (portail, console) — pour chaque application
1. **Même contrat dans toutes les applications** : une nuit pour tous, durée réglée par l'éditeur, le client télécharge / importe / restaure / efface avec confirmation écrite et copie de sécurité. Copier la brique telle quelle (ne pas la recoder), la tester avec l'isolation entre écoles.
2. **Vérifier l'hébergement** de chaque application : tâche planifiée qui appelle `cron.php?key=…` toutes les 15 minutes, extension `zip` active, dossier de sauvegardes hors web.
3. **Copie hors serveur** : prévoir un téléchargement régulier (hebdomadaire au moins) des nuits de chaque application vers un stockage de JawlaDev, car les sauvegardes du serveur disparaissent avec le serveur.
4. **Suivi dans la vitrine / console** (proposition, non faite) : un point d'accès en lecture seule de l'API d'administration (`GET /jawla-admin/v1/sauvegardes` : date de la dernière nuit, nombre de nuits gardées, durée réglée, état OK / en retard) pour afficher une alerte si une application n'a plus de sauvegarde récente (plus de 36 h).
5. **Dire aux clients** (aide, e-mails, manuel) : « vos données sont sauvegardées chaque nuit ; vous pouvez les télécharger, les restaurer ou tout effacer vous-même ».

## À reporter dans `rayanem-dev/lib` (CLAUDE.md) quand ce dépôt sera rattaché à une session
Ajouter une rubrique **sauvegardes** : dossier source `php/src/Backup.php` de `da3m`, règles ci-dessus, tests `backup.php` (extraction d'une école, import piégé refusé, effacement qui garde la direction, durée de conservation).
