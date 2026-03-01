# Booking — guide d’utilisation (ZwiiCMS)  
Version : 3.0.8

## 1) À quoi sert le module ?
**Booking** est un module de réservation “tout-terrain” pour ZwiiCMS, basé sur des **ressources** (gîte, chambre, table, vélo, outil, salle, etc.).  
Chaque ressource fonctionne selon un **mode de calcul** :

- **Créneau horaire (slot)** : restaurant, rendez-vous, consultation…  
- **Nuitée (night)** : gîte, chambre d’hôte, caravane, lodge…  
- **Flexible (flex)** : location d’objets, vélos, outils, salle… (1/2 journée, journée, X heures, créneau, plusieurs jours)

Le module gère :
- demandes publiques (statut **En attente** par défaut) ;
- validation côté admin (confirmer / annuler / supprimer) ;
- **téléphone obligatoire** (public + employé) ; email optionnel ;
- affichage calendrier **mensuel** (visiteurs uniquement pour l’hébergement).

---

## 2) Installation
1) Dans l’admin Zwii : **Modules → Installer / Importer**.  
2) Importe le fichier ZIP du module Booking.  
3) Va dans **Pages** et crée une page (ex. `reservation`) en lui associant le module **Booking** et choisi les permissions utilisateurs.  
4) Affiche la page : le module initialise une première ressource par défaut.

> Astuce : si tu vois « Contenu de votre nouvelle page. » sous le module, ce n’est pas un bug du module : c’est le contenu par défaut de la page Zwii. Désactive-le dans la config du module (voir plus bas).

---

## 3) Accès rapides (URL utiles)
En remplaçant `reservation` par le nom de ta page :

- **Calendrier mensuel** : `/reservation`  
- **Formulaire public** : `/reservation/book`  
- **Vue jour (employés / éditeurs)** : `/reservation/day?date=YYYY-MM-DD&r=ID`  
- **Vue semaine (employés / éditeurs)** : `/reservation/week?date=YYYY-MM-DD&r=ID`  
- **Configuration (admin)** : `/reservation/config`

---

## 4) Rôles : qui voit quoi ?
### Visiteur
- **Hébergement (night)** : voit le **calendrier mensuel** + peut cliquer un jour pour réserver.  
- **Restaurant / rendez-vous (slot)** et **location (flex)** : pas de calendrier visiteur ; le visiteur est redirigé vers **le formulaire** `/book`.

### Employé (rôle Éditeur)
- Accès à **Jour** et **Semaine** + formulaire “Nouvelle réservation” (ajout rapide).  
- Peut **confirmer / annuler / supprimer** une réservation.

### Administrateur
- Tout ce que l’éditeur voit, plus : **Configuration** du module.

---

## 5) Configuration — paramètres généraux
Ouvre : `/reservation/config`

### 5.1 Email de notification admin
**Email de notification admin** : reçoit une notification lorsqu’un visiteur envoie une demande.

### 5.2 Délai minimum de réservation
**Délai minimum de réservation (jours)** :
- `0` : aucune contrainte ;
- `2` : interdit de réserver dans les 48 h à venir, etc.

### 5.3 Ressource affichée par défaut
Détermine la ressource affichée au chargement (utile si tu as plusieurs activités sur la même page).

### 5.4 Front-end
Option présente : **Agenda / Hébergement**.  
En v3.0.8, le comportement visiteur est surtout dicté par le **mode de la ressource** :
- `night` → calendrier mensuel visiteur ;
- `slot/flex` → formulaire visiteur.

### 5.5 Afficher le contenu de page
**À laisser décoché** dans 95 % des cas.  
Si tu l’actives, le texte de la page Zwii s’affiche au-dessus ou au-dessous du module, et tu peux te retrouver avec le placeholder « Contenu de votre nouvelle page. ».

### 5.6 “Nouvelle réservation” sous le mois (admin)
Option utile si tu ajoutes souvent des réservations depuis la vue mensuelle.  
Sinon : laisse décoché pour garder un mois très propre.

---

## 6) Les ressources : la logique du module
Une **ressource** = ce qu’on réserve.

Exemples :
- gîte “Le Chêne” ;
- chambre “Suite 1” ;
- restaurant “Salle principale” ;
- “Vélos électriques” ;
- “Perceuse” ;
- “Salle de réunion”.

### 6.1 Champs importants
- **Nom** : libellé affiché.
- **Mode de calcul** : slot / night / flex.
- **Activée** : sinon invisible.
- **Publique** : visible aux visiteurs.
- **Nombre d’unités** : tables / chambres / exemplaires d’un objet.
- **Préfixe unité** : “Table”, “Chambre”, “Vélo”, “Outil”…
- **Libellé invités** : “Personnes”, “Participants”… (slot surtout)
- **Durée créneau (min)** : utilisé en **slot** (et en flex “créneau heure”).
- **Ouverture / Fermeture** : borne horaire des réservations (slot + flex range).
- **Matin début/fin**, **Après-midi début/fin** : servent aux périodes flex (1/2 journée, journée).

### 6.2 Ressource liée (optionnel)
Tu peux relier une ressource à une autre (ex. “option vélo” pour un gîte).  
Sur le formulaire hébergement, le visiteur peut alors choisir un vélo (unité) en plus du séjour si la ressource liée est **publique**.

---

## 7) Recettes : trois cas concrets

### 7.1 Hébergement : gîte, chambre, caravane (mode “Nuitée”)
**Objectif** : arrivée / départ + calcul automatique **nuits / jours** + option ménage.

Réglages conseillés :
- Mode : **Nuitée (night)**
- Unités :
  - 1 si tu réserves le gîte entier ;
  - N si tu as plusieurs chambres, ou plusieurs emplacements.
- Public : oui.

Ce que voit le visiteur :
- calendrier **mensuel** ;
- clic sur un jour → formulaire avec **date d’arrivée** préremplie ;
- saisie :
  - arrivée + départ ;
  - téléphone obligatoire ;
  - option ménage (case à cocher) ;
  - message libre.

Affichage nuits / jours :
- Le module affiche : `🌙 X nuits — 📅 Y jours` (Y = X + 1).

---

### 7.2 Restaurant / rendez-vous (mode “Créneau horaire”)
**Objectif** : réservation horaire, planning Jour/Semaine pour le personnel.

Réglages conseillés :
- Mode : **Créneau horaire (slot)**
- Unités :
  - tables : 10, 20… selon ta salle ;
  - rendez-vous : 1 (ou nombre de praticiens).
- Durée : 30 / 45 / 60 min selon ton activité.
- Ouverture / Fermeture : tes horaires réels.

Ce que voit le visiteur :
- pas de calendrier (pour éviter d’exposer des infos et garder un parcours simple) ;
- directement le **formulaire** :
  - date + heure ;
  - téléphone obligatoire ;
  - email optionnel.

Ce que voit l’employé :
- **Jour** : grille par demi-heures **06 h 00 → 24 h 00** (pas de 30 min).  
- navigation flèches : jour -1 / +1 ;
- ajout rapide “Nouvelle réservation” à droite.

---

### 7.3 Location : vélos, outils, objets (mode “Flexible”)
**Objectif** : réserver selon une période adaptée à la location : 1/2 journée, journée, X heures, créneau, plusieurs jours.

Réglages conseillés :
- Mode : **Flexible (flex)**
- Unités : nombre d’exemplaires (ex. 6 vélos).
- Matin / Après-midi : définis tes plages (ex. 08–13 / 13–18).
- Durée créneau : sert au mode “Créneau (heure)” si tu veux un pas standard.

Ce que voit le visiteur (formulaire flex) :
- **Date**
- **Période** :
  - **1/2 journée (5 h)** + choix **Matin / Après-midi**
  - **Journée complète**
  - **Nombre d’heures** (heure de début + nombre d’heures)
  - **Créneau (heure)** (début + fin)
  - **Plusieurs jours** (date de fin, heures optionnelles)

Détails de calcul :
- 1/2 journée : démarre à `Matin début` ou `Après-midi début`, durée 5 h, et respecte `Matin fin` / `Après-midi fin` si ces fins sont plus tôt.  
- Journée complète : `Matin début` → `Après-midi fin`.  
- Nombre d’heures : début + X heures.  
- Plusieurs jours : si aucune heure n’est donnée, le module utilise `Ouverture` → `Fermeture`.

---

## 8) Réservations : statuts, couleurs, actions
Une demande publique est enregistrée en **En attente**.

Statuts :
- **⏳ En attente** : à traiter.
- **✔ Confirmée** : réservation validée.
- **✘ Annulée** : conservée en base mais affichée en gris barré (et cachée côté visiteur).

Couleurs (calendrier + grilles) :
- Confirmée : rouge doux (occupé)  
- En attente : orange  
- Annulée : gris

Actions (éditeur / admin) :
- **Confirmer**
- **Annuler**
- **Supprimer** (définitif)

---

## 9) Téléphone obligatoire : public et employé
Le module exige :
- **Nom** + **Téléphone** : obligatoires ;
- **Email** : optionnel (et validé si renseigné).

C’est valable :
- sur le formulaire public `/book` ;
- sur l’ajout rapide employé (Jour, et Mois si activé).

---

## 10) Où sont stockées les données ?
Zwii stocke en flat-file. Booking enregistre :
- config : `module/<pageId>/config`
- réservations : `module/<pageId>/bookings/<id>`

**Les réservations restent tant que tu ne les supprimes pas.**  
Il n’y a pas de purge automatique en v3.0.8.

### Sauvegarde recommandée
- utilise l’outil de **sauvegarde** de Zwii (backup site) ;
- ou exporte régulièrement le dossier de données du module si tu fais de la compta.

---

## 11) FAQ — problèmes courants

### « Contenu de votre nouvelle page. »
Désactive : **Configuration → Afficher le contenu de page**.

### Le visiteur ne voit pas le calendrier
Normal si la ressource n’est pas en **Nuitée (night)**.  
Pour slot/flex, le visiteur passe par `/book`.

### Le sélecteur de ressource “ne suit pas”
Sur le mois :
- vérifie que tu as bien plusieurs ressources **publiques** ;
- le sélecteur recharge l’URL avec `view=month&r=...&y=...&m=...`.  
Si tu as un thème très custom, évite les `<base href>` exotiques.

### Une réservation n’apparaît pas
- en hébergement, un séjour occupe des journées : vérifie les dates arrivée/départ ;
- en slot/flex, vérifie les horaires (ouverture/fermeture).

### Accents bizarres (ex. “V&eacute;lo”)
La config est normalisée : ré-enregistre la ressource, et écris directement `Vélos électriques`.

---

## 12) Bonnes pratiques (pro, simples)
- Crée une ressource par activité : **Gîte**, **Chambre 1**, **Chambre 2**, **Vélos**, **Outils**, etc.
- Pour une location, pense “unités” : un vélo = une unité.
- Confirme rapidement les demandes : ça évite les doublons côté clients.
- Sauvegarde mensuelle : au minimum une sauvegarde Zwii.

---

## 13) Checklist de mise en route (10 minutes)
1) Installer le module.  
2) Créer la page `reservation` et y associer Booking.  
3) Aller dans `/reservation/config`.  
4) Définir l’email admin.  
5) Créer :
   - une ressource **Gîte** en **Nuitée** (public) ;
   - une ressource **Vélos électriques** en **Flexible** (public) ;
   - une ressource **Restaurant** en **Créneau** (public).  
6) Tester :
   - `/reservation` : calendrier mensuel gîte ;
   - `/reservation/book?r=velos` : formulaire flex ;
   - `/reservation/book?r=restaurant` : formulaire slot.  
7) En tant qu’éditeur : tester Jour/Semaine et ajouter une réservation.