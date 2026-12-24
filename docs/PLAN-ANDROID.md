# Plan Android (TWA) : com.jawladev.nadi

Rien à coder avant que `https://nadi.jawladev.com/` réponde.

## Principe
PWA (déjà : `manifest.json`, `sw.js`, icônes, bouton Installer) puis Trusted Web Activity générée avec Bubblewrap, dans un dossier `android/`. Modèle à reprendre : `android/` de Siraj (à me transmettre).

## Étapes
1. Publier l'application, vérifier l'installation PWA sur un téléphone.
2. Icône « maskable » dédiée, avec sa marge de sécurité (l'icône actuelle sert aux deux usages), et captures sans donnée réelle.
3. Générer le projet : paquet `com.jawladev.nadi`, nom « Nadi », départ `/index.php`, couleurs `#12283f` / blanc, orientation libre.
4. Clé de signature créée et conservée par le propriétaire (secrets GitHub), jamais dans le dépôt ni dans une conversation.
5. Publier `public/.well-known/assetlinks.json` avec l'empreinte SHA-256 de la clé (et celle de Play App Signing si Google Play).
6. Compiler APK / AAB par GitHub Actions.
7. Essais sur appareil : plein écran sans barre d'adresse, caméra du scanner, impression ou partage du reçu, arabe, retour arrière, coupure réseau.

## Points d'attention
- La caméra passe par l'autorisation du navigateur sous-jacent : à essayer sur un vrai appareil.
- `window.print()` est à vérifier dans la TWA.
- Sans cache hors ligne (choix actuel), l'application affiche l'erreur du navigateur sans réseau : prévoir une page « hors ligne ».

## Décisions du propriétaire
Google Play ou APK direct ? Qui garde la clé ? Fiche de confidentialité (obligatoire sur Play).
