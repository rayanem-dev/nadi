<?php
// Copier en config.local.php (jamais dans le dépôt).
return [
    'dsn' => 'mysql:host=localhost;dbname=nadi;charset=utf8mb4', 'user' => '', 'pass' => '',
    'base_url' => 'https://nadi.jawladev.com',
    'donnees' => '',          // dossier hors du web pour les sauvegardes ; vide : donnees/ dans le dossier privé, interdit au web
    'jawla_admin_key' => '',  // console JawlaDev, 32 caractères au moins
    'cle_sauvegarde' => '',   // chiffrement des sauvegardes, 32 caractères au moins
    'install_key' => '',      // première installation depuis le navigateur
];
