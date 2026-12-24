<?php
// À relancer à chaque version : php tools/generer-kb.php
require __DIR__ . '/../app/aide.php';
$v = json_decode(file_get_contents(__DIR__ . '/../public/version.json'), true)['version'];
file_put_contents(__DIR__ . '/../public/naim-kb.json', json_encode(naim_kb($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
