Lire d'abord docs/NOUVELLE-APPLICATION.md (règles du propriétaire, briques de `rayanem-dev/lib`, contrat avec la vitrine). Logo : `assets/logo-nadi.webp` (bouclier, QR et pouls, bleu nuit et orange).

# Nadi / نادي : club et salle de sport (vague 1)

Répondre et écrire les commits en français. Interface FR (source) / EN / AR (RTL). PHP / MySQL multisite comme Mahd et Sijil. Dépôt privé ; la session « JawlaDev » (vitrine, session_01Gm8azKyuh7KwfEqA8TGYJD) coordonne et active la fiche à ton annonce « prête pour la vitrine ». Prix et offres : saisis par le propriétaire, jamais inventés ; aucune donnée réelle dans la démo ni les captures. Aucune clé dans le dépôt. Rien n'est publié sans l'accord du propriétaire. Android : PWA puis TWA (voir Siraj : dossier android/). Servie sur `https://nadi.jawladev.com/` (sous-domaine, base, boîte `nadi@` créés par le propriétaire).

## Mission
Gestion de clubs, salles de sport et centres (musculation, arts martiaux, natation, danse…) : **adhérents et abonnements** (formules, durées, séances, renouvellements, gel / reprise), **contrôle d'accès par QR / carte** à l'entrée (pointage des présences), **paiements, reçus numérotés et impayés**, **cours et plannings** (salles, coachs, places, réservations), **coachs** (séances, commissions), **rappels** (fin d'abonnement, impayé), statistiques (affluence, renouvellements), page adhérent par lien / QR. Contexte algérien : paiement le plus souvent en espèces, mixité et créneaux séparés hommes / femmes à prévoir.

## Réutilisation
Mahd est la meilleure base : abonnements, paiements, QR, présences, agenda (tu n'as peut-être pas accès à son dépôt : demande-moi les passages utiles). Briques de `lib` (basdepage, boutoninstaller, naim, themedynamique, sauvegardes multisites, hébergement). Stock de la boutique du club : format d'inventaire de Jard (en cours de définition).

## Première tâche (cadrage, sans lourd développement)
Écris `docs/CAHIER-DES-CHARGES.md` (métiers, profils, écrans, modèle de données multisite, accès QR, rappels, à confirmer), puis envoie-moi un résumé court avec tes questions au propriétaire. Rien de lourd avant son accord.
