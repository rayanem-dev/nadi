# Nadi / نادي : cahier des charges (cadrage)

Version de travail du 24/12/2026. Rien n'est développé : ce document attend l'accord du propriétaire. Les règles communes (langues, hébergement, vitrine, boutons flottants, kit) sont dans `NOUVELLE-APPLICATION.md` et ne sont pas répétées ici.

## 1. Objet

Gérer un club ou une salle de sport : qui est abonné, qui peut entrer, qui doit payer, qui anime quel cours. Une installation sert plusieurs clubs clients, chacun cloisonné.

## 2. Métiers visés

| Type d'établissement | Particularités à couvrir |
|---|---|
| Salle de musculation / fitness | abonnement par durée, accès libre aux horaires d'ouverture |
| Arts martiaux | cours par groupe et niveau, grades, licence sportive, mineurs |
| Natation | créneaux et lignes d'eau, places limitées, certificat médical |
| Danse, gymnastique, yoga | cours à places, carnets de séances, saison |
| Centre multi-disciplines | plusieurs activités et formules pour un même adhérent |

## 3. Profils et droits

| Action | Éditeur | Gérant | Accueil | Coach | Adhérent |
|---|---|---|---|---|---|
| Créer un club, licence | oui | non | non | non | non |
| Réglages, formules, prix | non | oui | non | non | non |
| Adhérents et abonnements | non | oui | oui | lecture de ses groupes | le sien |
| Encaisser, reçu | non | oui | oui | non | non |
| Annuler un reçu | non | oui | non | non | non |
| Scanner l'entrée | non | oui | oui | non | non |
| Pointer un cours | non | oui | oui | ses cours | non |
| Réserver une place | non | oui | oui | non | la sienne |
| Commissions des coachs | non | oui | non | les siennes | non |
| Statistiques | totaux techniques | oui | jour même | non | non |

L'éditeur ne voit aucune donnée métier d'un club.

## 4. Écrans

**Commun** : connexion (avec le lien « Essayer gratuitement »), mot de passe oublié, langue et thème, aide Naïm.

**Accueil**
- Tableau du jour : entrées, abonnements finissant sous 7 jours, impayés, cours du jour.
- Scanner : grand résultat vert / orange / rouge, photo, nom, formule, fin, séances restantes, motif du refus.
- Adhérents : recherche (nom, téléphone, numéro, QR), fiche, photo, responsable légal d'un mineur.
- Abonnement : souscrire, renouveler, geler, reprendre, changer de formule.
- Encaissement : montant, mode (espèces par défaut), solde restant, reçu à imprimer ou partager.
- Caisse du jour : total par mode et par agent, clôture.

**Gérant** : formules et prix, activités, salles, coachs, planning, horaires d'ouverture et créneaux hommes / femmes, impayés, rappels, statistiques (affluence par heure, renouvellements, recettes), utilisateurs, exports, réglages du club (nom, logo, mentions du reçu).

**Coach** : mon planning, liste d'appel, mes séances et commissions.

**Adhérent** (lien ou QR, sans application à installer) : mon QR, mon abonnement, mes reçus, mes présences, planning, réservation et annulation.

**Console éditeur** : clubs, licences, état des sauvegardes, route `/jawla-admin/v1/`.

## 5. Règles métier

- **Formule** : durée (jours ou mois), ou carnet de N séances avec date limite ; activités incluses ; plafond facultatif d'entrées par semaine ; public (hommes, femmes, enfants, tous) ; prix saisi par le gérant.
- **Abonnement** : le prix est copié à la souscription, une hausse ne change pas les contrats en cours. Un renouvellement anticipé commence à la fin du précédent.
- **Gel** : avec dates et motif ; la fin est repoussée de la durée gelée. Entrée refusée pendant le gel.
- **Paiement partiel** : autorisé ; le reste est un impayé avec échéance.
- **Reçu** : numéro continu par club et par année, jamais supprimé ; l'annulation garde le numéro, avec motif et auteur.
- **Commission** : par séance assurée ou pourcentage, selon le coach.
- **Journal** : qui a encaissé, annulé, gelé, forcé une entrée.
- **Argent** : stocké en entiers (centimes de dinar).

## 6. Accès par QR ou carte

- Le QR contient un jeton aléatoire, sans nom ni donnée personnelle. Il peut être révoqué et réémis (perte).
- Lecture par la caméra d'un téléphone ou d'une tablette, ou par un lecteur USB se comportant comme un clavier. La carte sans contact passe par ce même type de lecteur.
- Contrôles dans l'ordre : club, statut, période, gel, séances restantes, activité, créneau (horaire et hommes / femmes), impayé, double passage rapproché.
- La photo s'affiche à chaque passage pour repérer un QR prêté.
- L'accueil peut forcer une entrée avec un motif, journalisé.
- Une séance de carnet n'est décomptée qu'une fois par passage, même en cas de double lecture.
- Coupure internet : proposition de V1 = en ligne seulement, avec saisie manuelle après coup. Le mode hors ligne est à décider (section 10).
- Tourniquet ou serrure commandée : hors V1.

## 7. Modèle de données multisite

Proposition : une base centrale pour l'éditeur, et un jeu de tables cloisonné par club. Le choix « préfixe de tables » ou « une base par club » reste à aligner sur le modèle `hebergement/` de `lib` et sur Mahd.

**Central** : `clubs` (identifiant, nom, état, licence), `editeurs`, `jetons_idempotence`, `journal_editeur`.

**Par club** :

| Table | Contenu principal |
|---|---|
| `utilisateurs` | rôle, mot de passe haché, langue |
| `adherents` | numéro, identité, sexe, naissance, téléphone, photo, responsable légal |
| `cartes` | adhérent, jeton, état |
| `activites`, `salles` | libellés FR / EN / AR, capacité |
| `formules`, `formules_activites` | durée ou séances, plafond, public, prix |
| `abonnements`, `gels` | adhérent, formule, début, fin, prix convenu, séances restantes |
| `paiements`, `recus` | abonnement, montant, mode, numéro, annulation |
| `coachs`, `commissions` | activités, règle de calcul, montants dus et versés |
| `cours`, `seances`, `reservations` | récurrence, salle, coach, places, liste d'attente |
| `creneaux` | jour, heures, public |
| `presences` | adhérent, heure, résultat, motif, agent |
| `rappels` | type, adhérent, date, canal, état |
| `documents` | certificat médical, autorisation parentale, échéance |
| `journal` | actions sensibles |

## 8. Rappels

| Déclencheur | Moment proposé | Destinataire |
|---|---|---|
| Fin d'abonnement | J-7, J-1, J+3 | adhérent ou responsable |
| Séances restantes | 2 restantes | adhérent |
| Impayé | à l'échéance puis chaque semaine | adhérent, liste au gérant |
| Certificat médical | J-30 | adhérent, accueil |
| Cours annulé | immédiat | inscrits |

V1 sans coût : liste « à relancer » avec message prêt en FR / EN / AR à envoyer d'un geste par WhatsApp, et e-mail quand l'adresse existe. Les SMS automatiques supposent un fournisseur payant. Une tâche planifiée calcule la liste chaque jour.

## 9. Lots proposés

1. Adhérents, formules, abonnements, paiements, reçus.
2. QR, scanner, présences, créneaux hommes / femmes.
3. Cours, planning, réservations, coachs, commissions.
4. Rappels, statistiques, page adhérent.
5. Multisite complet, route d'administration, démo, contrat vitrine, kit.

Le cloisonnement par club est prévu dès le lot 1. La vente en boutique (stock au format Jard) vient après la V1.

## 10. À confirmer par le propriétaire

1. Quel type de club viser en premier ?
2. Créneaux séparés : par horaires, par salles, ou les deux ? Le refus à l'entrée doit-il être strict ?
3. Un abonné impayé peut-il entrer (bloquer, avertir, ou délai de tolérance) ?
4. Gel : limite de durée et de nombre par an ? Accord du gérant obligatoire ?
5. L'internet des salles est-il assez fiable, ou faut-il un scanner hors ligne dès la V1 ?
6. Matériel d'entrée : téléphone / tablette, lecteur USB, cartes imprimées ? Tourniquet plus tard ?
7. Rappels : WhatsApp manuel et e-mail suffisent-ils pour la V1 ?
8. Réservation de cours dès la V1 ?
9. Un club peut-il avoir plusieurs salles à des adresses différentes avec un abonnement commun ?
10. Reçu : quelles mentions, quel format (A5, ticket 80 mm) ?
11. Données sensibles (photos, mineurs, certificats médicaux) : durée de conservation, et formalités au titre de la loi 18-07 sur les données personnelles à vérifier par un juriste.
12. Prix et offres de Nadi pour les clubs : à saisir par le propriétaire.
