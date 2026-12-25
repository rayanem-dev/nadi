# Mise en ligne et APK

Rien ne part tout seul : la publication se lance à la main. Nadi est en ligne depuis le 25/12. Chez cet hébergeur, PHP ne lit pas un dossier voisin du site : le code privé est dans `nadi-app/` **à l'intérieur** du dossier du site, fermé par `.htaccess`.

## Publier une nouvelle version (le seul geste habituel)
GitHub → Actions → « Publication sur nadi.jawladev.com » → Run workflow, branche `main`. Les tests passent d'abord ; la dernière étape appelle le site et échoue s'il ne répond pas.

## Réglages (déjà faits, à refaire seulement sur un nouvel hébergement)
| Où | Quoi |
|---|---|
| Hébergeur | sous-domaine `nadi.jawladev.com` avec HTTPS, PHP 8.1 ou plus ; base MySQL, son utilisateur et tous les droits ; boîte `nadi@jawladev.com` |
| GitHub, Secrets | `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `INSTALL_KEY` (20 caractères au moins), `BACKUP_KEY` (32 au moins, à conserver : sans elle les sauvegardes sont illisibles), `JAWLA_ADMIN_KEY` (32 au moins, la même que dans la console JawlaDev) |
| GitHub, Variables | `FTP_DIR` = `nadi/` ; `FTP_DIR_PRIVE` = `nadi/nadi-app/` |
| Première fois | `https://nadi.jawladev.com/index.php?p=installer` avec `INSTALL_KEY` pour créer le compte éditeur, puis « Connecter » dans la console JawlaDev |

Le serveur FTPS est `ftps2.fi.cloudlogin.co`.

## Après la mise en ligne, vérifier
- `http://nadi.jawladev.com/` renvoie vers `https://`.
- `https://nadi.jawladev.com/version.json` affiche la version ; `/.htaccess` est refusé.
- La connexion `demo` / `demo` (code du club `demo`) ouvre la « Société Démo ».
- Sauvegarder un club depuis la console, puis télécharger le fichier.
- Scanner une carte avec la caméra d'un vrai téléphone.
- Créer une évaluation depuis la console JawlaDev et vérifier que **l'e-mail d'invitation arrive** (envoi par la fonction `mail()` de l'hébergeur, non testé).
- Dans la console JawlaDev : « Connecter » Nadi avec `JAWLA_ADMIN_KEY`, puis activer la sauvegarde de nuit.

## Si la publication échoue
« Ne peut pas lire le dossier privé » : vérifier que `FTP_DIR_PRIVE` vaut `<FTP_DIR>nadi-app/`, et que `https://nadi.jawladev.com/nadi-app/i18n.php` reste refusé.

La dernière étape appelle le site : elle échoue si une page ne répond pas. Page vide en erreur 500 : lire le journal d'erreurs PHP du sous-domaine chez l'hébergeur (souvent un fichier `error_log` dans son dossier) et vérifier la version de PHP (8.1 au moins).

Le compte FTP doit pouvoir écrire dans le dossier du site. Les sauvegardes sont écrites dans `nadi-app/donnees/`, dossier interdit au web et qui doit être accessible en écriture à PHP.

« Base de données indisponible (erreur N) » : 1045 = utilisateur ou mot de passe, 1049 = nom de la base, 1044 = droits de l'utilisateur, 2002 = `DB_HOST`.

Une version suivante qui ajoute des tables devra les créer pour les clubs existants : à prévoir avant de la publier.

## APK pour essayer
GitHub → Actions → « APK d'essai » → dernier essai réussi → Artifacts → `nadi-apk` (ou Run workflow). Décompresser, copier sur le téléphone, ouvrir, autoriser l'installation. L'essai installe et lance l'application sur un téléphone simulé et échoue si elle plante.

- APK d'essai, signé avec une clé jetable : désinstaller avant d'installer une version plus récente.
- Une barre d'adresse reste visible tant que la clé n'est pas déclarée dans `public/.well-known/assetlinks.json`. Ce sera fait avec votre clé définitive, pour Google Play.
- Android demande Chrome (ou un navigateur compatible) sur le téléphone.

## Essayer sans APK
Dès que le site est en ligne, le bouton « Installer » de l'application l'ajoute à l'écran d'accueil.
