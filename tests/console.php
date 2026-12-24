<?php
/** API signée, licences, sauvegardes et démo, via HTTP. Variables NADI_* comme pour le serveur lancé (voir tests/tout.sh). */
require __DIR__ . '/../app/demo.php';
require __DIR__ . '/../app/sauvegarde.php';
date_default_timezone_set('Africa/Algiers');
$_SERVER['DOCUMENT_ROOT'] = __DIR__ . '/../public';
$base = Bd::config('base_url');
$cle = Bd::config('jawla_admin_key');
$ko = 0;
function verifier(string $quoi, $obtenu, $attendu): void
{
    global $ko;
    if ($obtenu !== $attendu) { $ko++; echo "ÉCHEC $quoi : " . var_export($obtenu, true) . ' au lieu de ' . var_export($attendu, true) . "\n"; }
}
function appel(string $methode, string $chemin, ?array $corps = null, array $o = []): array
{
    global $base, $cle;
    $b = $corps === null ? '' : json_encode($corps);
    $t = $o['t'] ?? time();
    $n = $o['nonce'] ?? bin2hex(random_bytes(12));
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $n", 'X-JD-Sig: ' . hash_hmac('sha256', "$methode\n$chemin\n$t\n$n\n" . hash('sha256', $b), $o['cle'] ?? $cle)];
    if ($methode === 'POST') array_push($h, 'Content-Type: application/json', 'X-JD-Idem: ' . ($o['idem'] ?? bin2hex(random_bytes(12))));
    $r = file_get_contents($base . $chemin, false, stream_context_create(['http' => ['method' => $methode, 'header' => implode("\r\n", $h), 'content' => $b, 'ignore_errors' => true]]));
    return [(int) explode(' ', $http_response_header[0])[1], json_decode($r, true) ?? $r];
}
$v1 = '/jawla-admin/v1';

preparer_demo();
verifier('sans signature', appel('GET', "$v1/clients", null, ['cle' => str_repeat('x', 40)])[0], 401);
verifier('heure périmée', appel('GET', "$v1/ping", null, ['t' => time() - 600])[0], 401);
$n = bin2hex(random_bytes(12));
verifier('ping', appel('GET', "$v1/ping", null, ['nonce' => $n])[0], 200);
verifier('rejeu refusé', appel('GET', "$v1/ping", null, ['nonce' => $n])[0], 401);
verifier('démo absente des clients', appel('GET', "$v1/clients")[1]['clients'], []);

$idem = bin2hex(random_bytes(12));
$corps = ['nom' => 'Salle Évaluation', 'contact_email' => 'essai@exemple.test', 'jours' => 14];
[$code, $r] = appel('POST', "$v1/evaluation", $corps, ['idem' => $idem]);
verifier('évaluation créée', $code, 200);
$id = $r['client']['id'];
verifier('licence d’essai', [$r['client']['licence']['type'], $r['client']['licence']['statut'], $r['client']['licence']['fin']], ['essai', 'essai', plus_jours(aujourdhui(), 14)]);
verifier('aucun mot de passe dans la réponse', str_contains(json_encode($r), 'passe'), false);
verifier('même action, même réponse', appel('POST', "$v1/evaluation", $corps, ['idem' => $idem])[1]['client']['id'], $id);
verifier('aucune double création', count(appel('GET', "$v1/clients")[1]['clients']), 1);
verifier('prolonger', appel('POST', "$v1/licence", ['id' => $id, 'action' => 'prolonger', 'jours' => 6])[1]['client']['licence']['fin'], plus_jours(aujourdhui(), 20));
verifier('suspendre', appel('POST', "$v1/licence", ['id' => $id, 'action' => 'suspendre'])[1]['client']['licence']['statut'], 'suspendu');
verifier('réactiver', appel('POST', "$v1/licence", ['id' => $id, 'action' => 'reactiver'])[1]['client']['licence']['statut'], 'essai');
$conv = ['id' => $id, 'action' => 'convertir', 'type' => 'annuel', 'fin' => plus_jours(aujourdhui(), 365), 'limite_utilisateurs' => 5];
verifier('convertir', appel('POST', "$v1/licence", $conv)[1]['client']['licence']['type'], 'annuel');
verifier('déjà payant', appel('POST', "$v1/licence", $conv)[0], 409);
verifier('client inconnu', appel('POST', "$v1/licence", ['id' => '999', 'action' => 'suspendre'])[0], 404);
verifier('valeur refusée', appel('POST', "$v1/licence", ['id' => $id, 'action' => 'fin', 'date' => '2027-02-30'])[0], 422);
verifier('états', array_map(fn($f) => etat_club(['statut' => 'actif', 'licence_fin' => $f]), [aujourdhui(), plus_jours(aujourdhui(), -1), plus_jours(aujourdhui(), -8)]), ['actif', 'grace', 'expire']);

// Sauvegarde, restauration, cloisonnement.
$club = club_par_id((int) $id);
$esp = strtoupper($club['code']);
Bd::$prefixe = "c{$id}_";
$m = Bd::inserer('adherents', ['nom' => 'Avant', 'prenom' => 'A', 'sexe' => 'H', 'jeton' => bin2hex(random_bytes(16)), 'cree' => date('Y-m-d H:i:s')]);
$f = Bd::inserer('formules', ['nom' => 'M', 'jours' => 30, 'prix' => 1000]);
$a = souscrire($m, $f);
encaisser($a, 100, 'especes', 't');
[$code, $r] = appel('POST', "$v1/sauvegarde", ['espace' => $esp, 'type' => 'manuelle']);
verifier('sauvegarde', $code, 200);
$sid = $r['sauvegardes'][0]['id'];
encaisser($a, 100, 'especes', 't');
Bd::q('UPDATE {adherents} SET nom=?', ['Après']);
verifier('confirmation fausse', appel('POST', "$v1/restauration", ['id' => $sid, 'espace' => $esp, 'confirme' => 'non'])[0], 422);
verifier('vers l’éditeur refusé', appel('POST', "$v1/restauration", ['id' => $sid, 'espace' => 'ADMIN', 'confirme' => 'Éditeur'])[0], 409);
verifier('restauration', appel('POST', "$v1/restauration", ['id' => $sid, 'espace' => $esp, 'confirme' => $club['nom']])[0], 200);
verifier('données revenues', [Bd::val('SELECT nom FROM {adherents}'), (int) Bd::val('SELECT COUNT(*) FROM {recus}')], ['Avant', 1]);
$r3 = encaisser($a, 100, 'especes', 't');
verifier('numéro de reçu non réattribué', (int) Bd::val('SELECT numero FROM {recus} WHERE id=?', [$r3]), 3);
$l = appel('GET', "$v1/sauvegardes")[1]['sauvegardes'];
verifier('avant_restauration présente', in_array('avant_restauration', array_column($l, 'type'), true), true);
verifier('démo non sauvegardée', in_array('DEMO', array_column($l, 'espace'), true), false);
verifier('tous les espaces', count(appel('POST', "$v1/sauvegarde", ['espace' => 'tous'])[1]['sauvegardes']), 2);
[$code, $lien] = appel('GET', "$v1/sauvegardes/$sid/fichier");
$fichier = file_get_contents($lien['url']);
verifier('téléchargement', hash('sha256', $fichier), $lien['sha256']);
verifier('fichier chiffré', [substr($fichier, 0, 4), str_contains($fichier, 'Avant')], ['SBK1', false]);
verifier('lien à usage unique', @file_get_contents($lien['url']), false);
for ($i = 0; $i < 30; $i++) $dernier = appel('GET', "$v1/ping")[0];
verifier('limite de débit', $dernier, 429);

echo $ko ? "$ko échec(s)\n" : "API, sauvegardes et licences : tout passe.\n";
exit($ko ? 1 : 0);
