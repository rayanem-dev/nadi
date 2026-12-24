<?php
/** Point d'entrée unique. Le code privé est dans app/ (hors de la racine web). */
$app = is_dir(__DIR__ . '/../app') ? __DIR__ . '/../app' : __DIR__ . '/../nadi-app';
require $app . '/web.php';
