# Nadi / نادي : club et salle de sport

Application de l'écosystème JawlaDev (PHP 8 / MariaDB ou MySQL, sans dépendance à installer). Voir `CLAUDE.md` et `docs/CAHIER-DES-CHARGES.md`.

## Ce qui est fait 
Connexion (gérant, accueil), formules, adhérents, abonnements, gel et reprise, paiements partiels, reçus numérotés et annulables, caisse du jour, carte QR, contrôle à l'entrée (créneaux hommes / femmes, impayés), page de l'adhérent, cours, réservations, appel, commissions, console éditeur, licences, API JawlaDev, sauvegardes, démo, aide, Naïm, rappels, statistiques et exports. FR / EN / AR.

## Mise en ligne
Mise en ligne : voir `docs/PUBLICATION.md`.

## Choix provisoires, à confirmer par le propriétaire
- Un reste à payer avertit à l'entrée sans bloquer (réglable par club).
- Créneaux hommes / femmes par horaires ; hors créneau, refus, que l'accueil peut forcer avec un motif.
- Gel d'un an au plus, accordé par le gérant ou l'accueil, sans limite de nombre.
- Scanner en ligne seulement.
- La formule est la même pour tous les publics ; pas de plafond hebdomadaire ni de photo pour l'instant.

## Installer
`public/` est la racine web ; `app/` reste hors du web (à côté, sous le nom `app` ou `nadi-app`).
Copier `app/config.exemple.php` en `app/config.local.php`, puis créer un club :

    NADI_PASSE='…' php app/installer.php <code> "<nom du club>" <identifiant>

## Tests
    NADI_DSN='mysql:host=localhost;dbname=nadi_test;charset=utf8mb4' NADI_USER=… NADI_PASS=… sh tests/tout.sh   # vide la base de test

## Kit commercial
`kit/{fr,en,ar}/` : manuel, présentation, flyer, dépliant, e-mails. Le refaire : `sh tools/kit.sh` (base de test, voir l'en-tête).

## Code repris
`app/Creneaux.php` : brique `agenda` 1.0.0 de `lib`, telle quelle (contrôle des doubles réservations).
`basdepage`, `boutoninstaller`, `sw.js` : dépôt `lib`, tels quels. `qrcode-generator` 2.0.4 (MIT), `jsQR` 1.4.0 (Apache 2.0).
