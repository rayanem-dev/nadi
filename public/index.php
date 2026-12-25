<?php
/** Point d'entrée unique. Le code privé est dans app/ (hors de la racine web). */
if (PHP_VERSION_ID < 80100) {
    http_response_code(503);
    exit('Nadi demande PHP 8.1 ou plus (8.3 conseillé). Version actuelle : ' . PHP_VERSION);
}
$app = is_dir(__DIR__ . '/../app') ? __DIR__ . '/../app' : __DIR__ . '/../nadi-app';
require $app . '/web.php';
