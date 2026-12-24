# Mise en ligne et APK

Rien ne part tout seul : la publication se lance à la main.

## Ce que vous faites une fois
1. Chez l'hébergeur : sous-domaine `nadi.jawladev.com` (avec certificat HTTPS), base MySQL et son utilisateur, boîte `nadi@jawladev.com`.
2. GitHub, dépôt `nadi`, Settings → Secrets and variables → Actions.
   - Secrets : `FTP_USERNAME`, `FTP_PASSWORD`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `INSTALL_KEY` (20 caractères au moins), `BACKUP_KEY` (32 au moins, à garder : sans elle les sauvegardes sont illisibles), `JAWLA_ADMIN_KEY` (32 au moins, la même que dans la console JawlaDev).
   - Variables : `FTP_DIR` (dossier web du sous-domaine, ex. `nadi.jawladev.com/`), `FTP_DIR_PRIVE` (dossier **voisin**, nommé `nadi-app/`, jamais dans le dossier web).
3. Fusionner la branche dans `main`, puis Actions → « Publication sur nadi.jawladev.com » → Run workflow.
4. Ouvrir `https://nadi.jawladev.com/index.php?p=installer`, saisir `INSTALL_KEY` et créer le compte éditeur (12 caractères au moins). La page se ferme ensuite définitivement.
5. Créer vos clubs dans `https://nadi.jawladev.com/index.php?p=editeur`.

Le serveur, `ftps2.fi.cloudlogin.co`, est celui du modèle `lib/hebergement` : à vérifier pour ce compte.

## APK pour essayer
L'APK affiche le site : **il ne montre Nadi qu'une fois le site en ligne**.
GitHub → Actions → « APK d'essai » → Run workflow, puis Artifacts → `nadi-apk`. Décompresser, copier sur le téléphone, ouvrir, autoriser l'installation. (Il faut de la place dans le stockage des artifacts du compte : supprimer d'anciens artifacts si l'envoi échoue.)

- APK d'essai, signé avec une clé jetable : désinstaller avant d'installer une version plus récente.
- Une barre d'adresse reste visible tant que la clé n'est pas déclarée dans `public/.well-known/assetlinks.json`. Ce sera fait avec votre clé définitive, pour Google Play.
- Android demande Chrome (ou un navigateur compatible) sur le téléphone.

## Essayer sans APK
Dès que le site est en ligne, le bouton « Installer » de l'application l'ajoute à l'écran d'accueil.
