# Booking — Module de réservation pour ZwiiCMS  
Version : 3.0.8

Booking est un module de réservation polyvalent pour **ZwiiCMS**, conçu pour gérer aussi bien un **hébergement** (gîte, chambre, caravane…), un **agenda** (restaurant, rendez-vous…), qu’une **location d’objets** (vélos, outils, matériel…).

Le module s’appuie sur des **ressources** (ce qu’on réserve) et sur 3 **modes de calcul** : `night`, `slot`, `flex`.

---

## Fonctionnalités principales

- Ressources illimitées : gîte, chambre, table, vélo, outil, salle…
- **Téléphone obligatoire** (visiteur **et** employé) ; **email optionnel**.
- Statuts : **En attente**, **Confirmée**, **Annulée**.
- Actions admin sécurisées : confirmer / annuler / supprimer.
- Affichage :
  - Visiteur : calendrier **mensuel** uniquement pour l’hébergement (mode `night`).
  - Visiteur : formulaire direct pour resto / rdv (`slot`) et location (`flex`).
  - Employé / admin : vues **Jour** et **Semaine** + gestion.
- Couleurs statut (planning) :
  - Confirmée : rouge (occupé)
  - En attente : orange
  - Annulée : gris
- Confidentialité : pas d’informations sensibles affichées publiquement dans les calendriers.
- Mode `flex` (location) : réservation par **1/2 journée (5 h)**, **journée**, **nombre d’heures**, **créneau**, **plusieurs jours**.

---

## Pré-requis

- ZwiiCMS 14.x (ou version compatible modules modernes)
- PHP 8.1+ (testé en PHP 8.3)

---

## Installation (Zwii)

1. Admin Zwii → **Modules** → **Installer / Importer**
2. Importer l’archive ZIP du module **Booking**
3. Admin Zwii → **Pages** → créer une page (ex. `reservation`)
4. Associer le module **Booking** à cette page
5. Ouvrir la page pour initialiser le module

---

## Configuration rapide

Accès : `/reservation/config` (en remplaçant `reservation` par l’URL de ta page)

### Paramètres utiles
- **Email de notification** : reçoit les demandes (optionnel mais recommandé)
- **Afficher le contenu de page** : à laisser **désactivé** pour éviter le texte par défaut « Contenu de votre nouvelle page. »
- **Nouvelle réservation sous le mois (admin)** : à activer seulement si tu en as l’usage
- **Ressource par défaut** : celle affichée au chargement

---

## Notion clé : les ressources

Une **ressource** est ce que tu proposes à la réservation :  
gîte, chambre, table, vélo, outil, etc.

Champs typiques :
- **Nom** (ex. « Vélos électriques »)
- **Mode** : `night` / `slot` / `flex`
- **Public** : visible aux visiteurs
- **Unités** : nombre d’exemplaires (tables, vélos, chambres…)
- Horaires (selon mode) :
  - `slot` : ouverture / fermeture + pas (durée)
  - `flex` : matin / après-midi + ouverture / fermeture
  - `night` : arrivée / départ (logique nuitée)

---

## Choisir le bon mode

### 1) Hébergement : gîte, chambre, caravane → `night`
- Visiteur : **calendrier mensuel**
- Réservation : **arrivée / départ**
- Affichage automatique : `X nuits — Y jours`
- Option ménage (si activée)

### 2) Restaurant / rendez-vous → `slot`
- Visiteur : **formulaire direct** (pas de calendrier public)
- Employé : **Jour** et **Semaine**
- Jour : pas de 30 minutes, de **06 h 00 à 24 h 00**

### 3) Location : vélos, outils, objets → `flex`
Visiteur (et employé) : choix de période
- **1/2 journée (5 h)** : Matin / Après-midi
- **Journée complète**
- **Nombre d’heures** (début + X heures)
- **Créneau (heure)** (début + fin)
- **Plusieurs jours** (date de fin)

---

## Parcours visiteur

### Hébergement (night)
- Page module : calendrier mensuel
- Clic sur un jour → formulaire prérempli
- Saisie :
  - nom
  - **téléphone (obligatoire)**
  - email (optionnel)
  - message (optionnel)
  - arrivée / départ

### Resto / RDV (slot) et Location (flex)
- Le visiteur est envoyé vers `/reservation/book`
- Il réserve via le formulaire adapté au mode choisi

---

## Parcours employé (éditeur)

- Vue Jour : `/reservation/day`
  - ajout rapide « Nouvelle réservation »
  - téléphone obligatoire
- Vue Semaine : `/reservation/week`
- Gestion :
  - confirmer
  - annuler
  - supprimer

---

## Données et conservation

- Stockage via le mécanisme de données Zwii (flat-file).
- Une réservation **reste** tant qu’elle n’est pas supprimée.
- Pas de purge automatique par défaut.

> Recommandation : faire une sauvegarde régulière du site (fonction backup de Zwii).

---

## Dépannage

### Je vois « Contenu de votre nouvelle page. »
- Désactiver : **Configuration → Afficher le contenu de page**

### Le sélecteur de ressource du mois ne change rien / donne un 404
- Vérifier que la ressource est **publique** et **active**
- Vérifier que la page est bien une page **Booking**
- Vérifier que le thème ne casse pas les URLs (base href atypique)

### La réservation n’apparaît pas en semaine
- Vérifier le mode de la ressource :
  - `night` : occupation par jour (séjour)
  - `slot/flex` : occupation par heure (planning)
- Vérifier les horaires (ouverture / fermeture)

### Accents affichés en entités HTML (ex. V&eacute;los)
- Ré-éditer la ressource et enregistrer avec le texte normal : « Vélos électriques ».

---

## Changelog (extrait)

### 3.0.8
- Formulaire `flex` complet : 1/2 journée (5 h) + Matin/A-P, journée, heures, créneau, plusieurs jours
- Téléphone obligatoire (visiteur + employé)
- Calendrier visiteur : réservé à l’hébergement (mode `night`)
- Actions admin en POST + CSRF
- Corrections d’affichage et cohérence statuts/couleurs

---

## Licence
À compléter selon ta distribution (GPL v3 recommandée si tu veux rester cohérent avec l’écosystème ZwiiCMS).

---

## Support
Si tu rencontres un bug, fournis :
- version ZwiiCMS + PHP
- URL de la page Booking
- mode de la ressource concernée (`night/slot/flex`)
- copie de l’erreur (ou capture) + extrait du log si disponible