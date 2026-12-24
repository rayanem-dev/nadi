<?php
/** En ligne de commande : php app/installer.php <code> "<nom du club>" <identifiant> ; le mot de passe est lu dans NADI_PASSE. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/schema.php';
if ($argc < 4 || !getenv('NADI_PASSE')) { fwrite(STDERR, "Usage : NADI_PASSE=… php app/installer.php <code> \"<nom>\" <identifiant>\n"); exit(1); }
$id = creer_club($argv[1], $argv[2], $argv[3], getenv('NADI_PASSE'));
echo "Club $id créé.\n";
