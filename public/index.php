<?php
/** Point d'entrée unique. Le code privé est dans app/ (hors de la racine web), ou dans nadi-app/ à côté du site,
 *  ou, si l'hébergeur interdit à PHP de sortir du dossier du site, dans nadi-app/ à l'intérieur (fermé par .htaccess). */
if (PHP_VERSION_ID < 80100) {
    http_response_code(503);
    exit('Nadi demande PHP 8.1 ou plus (8.3 conseillé). Version actuelle : ' . PHP_VERSION);
}
$app = is_dir(__DIR__ . '/nadi-app') ? __DIR__ . '/nadi-app'
    : (is_dir(__DIR__ . '/../app') ? __DIR__ . '/../app' : __DIR__ . '/../nadi-app');
// Diagnostic du démarrage : nom du fichier et ligne seulement, jamais de chemin ni de détail.
register_shutdown_function(function (): void {
    $e = error_get_last();
    if ($e && ($e['type'] & (E_ERROR | E_PARSE | E_COMPILE_ERROR)) && !headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Erreur PHP ' . PHP_VERSION . ' dans ' . basename($e['file']) . ' ligne ' . $e['line'] . '.';
    }
});
if (!is_readable($app . '/web.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('PHP ' . PHP_VERSION . ' ne peut pas lire le dossier privé nadi-app' . (ini_get('open_basedir') ? ' (restriction open_basedir active).' : '.'));
}
require $app . '/web.php';
