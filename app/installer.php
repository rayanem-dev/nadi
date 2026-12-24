<?php
/**
 * php app/installer.php <code> "<nom du club>" <identifiant>   nouveau club (mot de passe dans NADI_PASSE)
 * php app/installer.php --editeur <identifiant>                compte de l'éditeur (NADI_PASSE, 12 caractères)
 * php app/installer.php --demo                                 (re)crée la Société Démo
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Africa/Algiers');
require __DIR__ . '/demo.php';
$passe = (string) getenv('NADI_PASSE');
if (($argv[1] ?? '') === '--demo') { preparer_demo(); echo "Démonstration prête.\n"; }
elseif (($argv[1] ?? '') === '--editeur' && isset($argv[2])) { creer_editeur($argv[2], $passe); echo "Compte éditeur créé.\n"; }
elseif ($argc >= 4 && $passe !== '') { echo 'Club ' . creer_club($argv[1], $argv[2], $argv[3], $passe) . " créé.\n"; }
else { fwrite(STDERR, "Voir l'en-tête de app/installer.php\n"); exit(1); }
