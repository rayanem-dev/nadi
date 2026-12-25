# Mise en ligne et APK

Rien ne part tout seul : la publication se lance à la main. La disposition (site dans un dossier, `nadi-app/` à côté) a été essayée sous Apache en local ; le FTPS et l'hébergeur ne l'ont pas été.

## Ce que vous faites une fois
1. Chez l'hébergeur : sous-domaine `nadi.jawladev.com` (avec certificat HTTPS), base MySQL et son utilisateur, boîte `nadi@jawladev.com`.
2. GitHub, dépôt `nadi`, Settings → Secrets and variables → Actions.
   - Secrets : `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `INSTALL_KEY` (20 caractères au moins), `BACKUP_KEY` (32 au moins, à garder : sans elle les sauvegardes sont illisibles), `JAWLA_ADMIN_KEY` (32 au moins, la même que dans la console JawlaDev).
   - Variables : `FTP_DIR` (dossier web du sous-domaine, ex. `nadi.jawladev.com/`), `FTP_DIR_PRIVE` (dossier **voisin**, nommé `nadi-app/`, jamais dans le dossier web).
3. Fusionner la branche dans `main`, puis Actions → « Publication sur nadi.jawladev.com » → Run workflow.
4. Ouvrir `https://nadi.jawladev.com/index.php?p=installer`, saisir `INSTALL_KEY` et créer le compte éditeur (12 caractères au moins). La page se ferme ensuite définitivement.
5. Créer vos clubs dans `https://nadi.jawladev.com/index.php?p=editeur`.

Le serveur, `ftps2.fi.cloudlogin.co`, est celui du modèle `lib/hebergement` : à vérifier pour ce compte.

## Après la mise en ligne, vérifier
- `http://nadi.jawladev.com/` renvoie vers `https://`.
- `https://nadi.jawladev.com/version.json` affiche la version ; `/.htaccess` est refusé.
- La connexion `demo` / `demo` (code du club `demo`) ouvre la « Société Démo ».
- Sauvegarder un club depuis la console, puis télécharger le fichier.
- Scanner une carte avec la caméra d'un vrai téléphone.
- Créer une évaluation depuis la console JawlaDev et vérifier que **l'e-mail d'invitation arrive** (envoi par la fonction `mail()` de l'hébergeur, non testé).
- Dans la console JawlaDev : « Connecter » Nadi avec `JAWLA_ADMIN_KEY`, puis activer la sauvegarde de nuit.

## Si la publication échoue
« Ne peut pas lire le dossier privé » : mettre la variable `FTP_DIR_PRIVE` à `<FTP_DIR>nadi-app/` (ici `nadi/nadi-app/`). Le code est alors dans le dossier du site, fermé par `.htaccess` ; vérifier que `https://nadi.jawladev.com/nadi-app/i18n.php` est refusé.

La dernière étape appelle le site : elle échoue si une page ne répond pas. Page vide en erreur 500 : lire le journal d'erreurs PHP du sous-domaine chez l'hébergeur (souvent un fichier `error_log` dans son dossier) et vérifier la version de PHP (8.1 au moins).

Le compte FTP doit pouvoir écrire dans les **deux** dossiers. S'il est enfermé dans le dossier du sous-domaine, utiliser le compte FTP principal. Les sauvegardes sont écrites dans `nadi-app/donnees/`, dossier interdit au web et qui doit être accessible en écriture à PHP.

« Base de données indisponible (erreur N) » : 1045 = utilisateur ou mot de passe, 1049 = nom de la base, 1044 = droits de l'utilisateur, 2002 = `DB_HOST`.

Une version suivante qui ajoute des tables devra les créer pour les clubs existants : à prévoir avant de la publier.

## APK pour essayer
L'APK affiche le site : **il ne montre Nadi qu'une fois le site en ligne**.
GitHub → Actions → « APK d'essai » → Run workflow, puis Artifacts → `nadi-apk`. Décompresser, copier sur le téléphone, ouvrir, autoriser l'installation. (Il faut de la place dans le stockage des artifacts du compte : supprimer d'anciens artifacts si l'envoi échoue.)

- APK d'essai, signé avec une clé jetable : désinstaller avant d'installer une version plus récente.
- Une barre d'adresse reste visible tant que la clé n'est pas déclarée dans `public/.well-known/assetlinks.json`. Ce sera fait avec votre clé définitive, pour Google Play.
- Android demande Chrome (ou un navigateur compatible) sur le téléphone.

## Essayer sans APK
Dès que le site est en ligne, le bouton « Installer » de l'application l'ajoute à l'écran d'accueil.
