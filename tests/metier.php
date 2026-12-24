<?php
/** NADI_DSN, NADI_USER, NADI_PASS : une base de test vide (ses tables sont supprimées). */
require __DIR__ . '/../app/metier.php';
require __DIR__ . '/../app/schema.php';
require __DIR__ . '/../app/cours.php';
require __DIR__ . '/../app/suivi.php';
require __DIR__ . '/../app/i18n.php';
require __DIR__ . '/../app/aide.php';
date_default_timezone_set('Africa/Algiers');
if (!str_contains((string) getenv('NADI_DSN'), 'test')) { fwrite(STDERR, "Base de test attendue (nom contenant « test »).\n"); exit(1); }
foreach (Bd::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) Bd::pdo()->exec("DROP TABLE `$t`");

$ko = 0;
function verifier(string $quoi, $obtenu, $attendu): void
{
    global $ko;
    if ($obtenu !== $attendu) { $ko++; echo "ÉCHEC $quoi : " . var_export($obtenu, true) . ' au lieu de ' . var_export($attendu, true) . "\n"; }
}
function refuse(callable $f): string { try { $f(); return ''; } catch (DomainException $e) { return $e->getMessage(); } }
function membre(string $sexe = 'H'): array
{
    $id = Bd::inserer('adherents', ['nom' => 'Test', 'prenom' => 'A', 'sexe' => $sexe, 'jeton' => bin2hex(random_bytes(16)), 'cree' => date('Y-m-d H:i:s')]);
    return Bd::un('SELECT * FROM {adherents} WHERE id=?', [$id]);
}
function oublier_passages(): void { Bd::q('UPDATE {presences} SET quand = quand - INTERVAL 1 HOUR'); }

$c1 = creer_club('club-un', 'Club un', 'gerant', 'motdepasse1');
$c2 = creer_club('club-deux', 'Club deux', 'gerant', 'motdepasse2');
Bd::$prefixe = "c{$c1}_";
$mois = Bd::inserer('formules', ['nom' => 'Mois', 'jours' => 30, 'prix' => 300000]);
$pack = Bd::inserer('formules', ['nom' => 'Deux séances', 'jours' => 60, 'seances' => 2, 'prix' => 100000]);

verifier('centimes', [centimes('2 500,50'), centimes('10'), centimes('-1'), centimes('abc')], [250050, 1000, null, null]);

$m = membre();
verifier('sans abonnement', entrer($m['jeton'], 'avertir', 't')['motif'], 'acc_expire');
verifier('carte inconnue', entrer('NADI:' . str_repeat('0', 32), 'avertir', 't')['motif'], 'acc_inconnu');
$a = souscrire((int) $m['id'], $mois);
verifier('impayé bloqué', entrer($m['jeton'], 'bloquer', 't')['resultat'], 'rouge');
verifier('impayé averti', entrer($m['jeton'], 'avertir', 't')['resultat'], 'orange');
verifier('double passage', entrer($m['jeton'], 'avertir', 't')['motif'], 'acc_double');
oublier_passages();
$r1 = encaisser($a, 100000, 'especes', 't');
verifier('trop-perçu', refuse(fn() => encaisser($a, 200001, 'especes', 't')), 'err_montant');
$r2 = encaisser($a, 200000, 'especes', 't');
verifier('numéros continus', Bd::q('SELECT numero FROM {recus} ORDER BY id')->fetchAll(PDO::FETCH_COLUMN), [1, 2]);
verifier('soldé', entrer('NADI:' . $m['jeton'], 'bloquer', 't')['resultat'], 'vert');
verifier('annulation sans motif', refuse(fn() => annuler_recu($r2, 't', ' ')), 'err_motif');
annuler_recu($r2, 't', 'erreur');
verifier('annulé non compté', paye($a), 100000);
$r3 = encaisser($a, 50000, 'cheque', 't');
verifier('numéro jamais réutilisé', (int) Bd::val('SELECT numero FROM {recus} WHERE id=?', [$r3]), 3);

$suite = souscrire((int) $m['id'], $mois);
verifier('renouvellement à la suite', Bd::val('SELECT debut FROM {abonnements} WHERE id=?', [$suite]), plus_jours(aujourdhui(), 30));
oublier_passages();
geler($a, aujourdhui(), plus_jours(aujourdhui(), 9), 'voyage');
verifier('gel refuse', entrer($m['jeton'], 'avertir', 't')['motif'], 'acc_gel');
verifier('gel prolonge', Bd::val('SELECT fin FROM {abonnements} WHERE id=?', [$a]), plus_jours(aujourdhui(), 39));
verifier('gel décale le suivant', Bd::val('SELECT debut FROM {abonnements} WHERE id=?', [$suite]), plus_jours(aujourdhui(), 40));
verifier('gel chevauchant', refuse(fn() => geler($a, aujourdhui(), aujourdhui(), 'x')), 'err_dates');
reprendre($a);
verifier('reprise rend les jours', Bd::val('SELECT fin FROM {abonnements} WHERE id=?', [$a]), plus_jours(aujourdhui(), 29));
verifier('reprise recale le suivant', Bd::val('SELECT debut FROM {abonnements} WHERE id=?', [$suite]), plus_jours(aujourdhui(), 30));
verifier('gel retiré', entrer($m['jeton'], 'avertir', 't')['motif'], 'acc_impaye');

$p = membre('F');
$ap = souscrire((int) $p['id'], $pack);
foreach ([1, 0] as $reste) {
    entrer($p['jeton'], 'avertir', 't');
    entrer($p['jeton'], 'avertir', 't'); // double lecture : une seule séance décomptée
    verifier("séances restantes $reste", (int) Bd::val('SELECT restantes FROM {abonnements} WHERE id=?', [$ap]), $reste);
    oublier_passages();
}
verifier('carnet épuisé', entrer($p['jeton'], 'avertir', 't')['motif'], 'acc_seances');
verifier('entrée forcée', entrer($p['jeton'], 'avertir', 't', 'accord gérant')['resultat'], 'orange');

verifier('sans créneau : ouvert', creneau_ouvert('H'), true);
$samedi10h = strtotime('2027-01-02 10:00');
Bd::inserer('creneaux', ['jour' => 6, 'debut' => '09:00', 'fin' => '12:00', 'public' => 'F']);
verifier('créneau femmes', [creneau_ouvert('F', $samedi10h), creneau_ouvert('H', $samedi10h), creneau_ouvert('F', $samedi10h + 3 * 3600)], [true, false, false]);

$coach = Bd::inserer('coachs', ['nom' => 'K', 'tarif' => 50000]);
Bd::inserer('cours', ['nom' => 'C', 'coach_id' => $coach, 'jour' => (int) date('w'), 'debut' => '18:00', 'places' => 1, 'public' => 'T']);
Bd::inserer('cours', ['nom' => 'F', 'coach_id' => $coach, 'jour' => (int) date('w'), 'debut' => '19:00', 'places' => 5, 'public' => 'F']);
seances(aujourdhui());
$l = seances(aujourdhui());
verifier('séances créées une seule fois', count($l), 2);
[$sc, $sf] = [(int) $l[0]['id'], (int) $l[1]['id']];
$x = membre(); $y = membre();
verifier('sans abonnement : pas de réservation', refuse(fn() => reserver($sc, (int) $x['id'])), 'acc_expire');
souscrire((int) $x['id'], $mois); souscrire((int) $y['id'], $mois);
verifier('place ferme puis attente', [reserver($sc, (int) $x['id']), reserver($sc, (int) $y['id']), reserver($sc, (int) $x['id'])], [true, false, true]);
verifier('public respecté', refuse(fn() => reserver($sf, (int) $x['id'])), 'err_public');
desinscrire($sc, (int) $x['id']);
verifier('la liste d’attente avance', reserver($sc, (int) $y['id']), true);
faire_appel($sc, [(string) $y['id']]);
Bd::q('UPDATE {coachs} SET tarif=90000');
faire_appel($sc, []);
$k = commissions(date('Y-m'))[0];
verifier('tarif figé, séance comptée une fois', [(int) $k['n'], (int) $k['du']], [1, 50000]);
verser($coach, date('Y-m'));
$k = commissions(date('Y-m'))[0];
verifier('versement', [(int) $k['du'], (int) $k['verse']], [0, 50000]);
verifier('appel fermé après versement', refuse(fn() => faire_appel($sc, [])), 'err_seance');

$r = membre();
$ar = souscrire((int) $r['id'], $mois, plus_jours(aujourdhui(), -25));
$types = fn() => array_values(array_map(fn($x) => $x['type'], array_filter(rappels_du_jour(), fn($x) => $x['abo'] == $ar)));
verifier('rappels fin et impayé', $types(), ['fin', 'impaye']);
Bd::inserer('rappels', ['abonnement_id' => $ar, 'type' => 'fin', 'quand' => date('Y-m-d H:i:s'), 'auteur' => 't']);
verifier('relancé : masqué', $types(), ['impaye']);
souscrire((int) $r['id'], $mois);
verifier('renouvelé : plus de rappel de fin', $types(), ['impaye']);
verifier('numéros', [numero_international('0550 00 00 00'), numero_international('00213550000000'), numero_international('12')], ['213550000000', '213550000000', '']);
$f = fopen('php://temp', 'w+'); ligne_csv($f, ['=1+1', 'ok']); rewind($f);
verifier('CSV neutralisé', trim(stream_get_contents($f)), "'=1+1;ok");
$st = statistiques(30);
verifier('statistiques', [array_sum($st['heures']) > 0, array_sum($st['recettes']) > 0], [true, true]);

$k1 = Bd::inserer('coachs', ['nom' => 'K1', 'tarif' => 0]);
$k2 = Bd::inserer('coachs', ['nom' => 'K2', 'tarif' => 0]);
$cr = fn(int $k, string $salle, string $h, int $d = 60, int $j = 1) => refuse(fn() => creer_cours('X', $k, $salle, $j, $h, $d, 5, 'T'));
verifier('premier cours', $cr($k1, 'Salle A', '10:00'), '');
verifier('coach déjà pris', $cr($k1, 'Salle B', '10:30'), 'err_coach_pris');
verifier('salle déjà prise', $cr($k2, ' salle a ', '09:30'), 'err_salle_prise');
verifier('cours englobant', $cr($k2, 'Salle A', '09:00', 180), 'err_salle_prise');
verifier('à la suite : permis', [$cr($k1, 'Salle A', '11:00'), $cr($k1, 'Salle A', '09:00')], ['', '']);
verifier('autre jour : permis', $cr($k1, 'Salle A', '10:00', 60, 2), '');
verifier('autre coach et autre salle : permis', $cr($k2, 'Salle B', '10:00'), '');
verifier('dépasse minuit', $cr($k2, 'Salle C', '23:30'), 'err_champs');
Bd::q('UPDATE {cours} SET actif=0 WHERE coach_id=?', [$k1]);
verifier('un cours retiré libère', $cr($k1, 'Salle A', '10:00'), '');

Bd::$prefixe = "c{$c2}_";
verifier('club cloisonné', (int) Bd::val('SELECT COUNT(*) FROM {adherents}'), 0);
verifier('jeton d’un autre club', entrer($m['jeton'], 'avertir', 't')['motif'], 'acc_inconnu');

foreach (TEXTES as $k => $v) if (count($v) !== 3 || in_array('', array_map('trim', $v), true)) verifier("traduction $k", false, true);
preg_match_all("/\\bt\\('([a-z0-9_]+)'\\)|DomainException\\('(\\w+)'\\)|'(acc_\\w+)'/", file_get_contents(__DIR__ . '/../app/pages.php') . file_get_contents(__DIR__ . '/../app/metier.php') . file_get_contents(__DIR__ . '/../app/web.php') . file_get_contents(__DIR__ . '/../app/cours.php') . file_get_contents(__DIR__ . '/../app/pages_cours.php') . file_get_contents(__DIR__ . '/../app/suivi.php') . file_get_contents(__DIR__ . '/../app/pages_suivi.php'), $x);
foreach (array_unique(array_filter(array_merge($x[1], $x[2], $x[3]))) as $k) if (!isset(TEXTES[$k]) && !preg_match('/_$/', $k)) verifier("clé $k présente", false, true);

// naim-kb.json publié : à jour et conforme au contrat (docs/reference/CONTRAT-NAIM-KB.md).
$version = json_decode(file_get_contents(__DIR__ . '/../public/version.json'), true)['version'];
$kb = json_decode(file_get_contents(__DIR__ . '/../public/naim-kb.json'), true);
verifier('naim-kb.json à jour (php tools/generer-kb.php)', $kb, naim_kb($version));
foreach ($kb['passages'] as $p) {
    $ok = preg_match('/^[a-z0-9][a-z0-9._-]{1,79}$/', $p['id']) && mb_strlen($p['titre']) >= 3 && mb_strlen($p['titre']) <= 120
        && mb_strlen($p['texte']) >= 40 && mb_strlen($p['texte']) <= 1200 && in_array($p['audience'], ['utilisateur', 'responsable'], true);
    if (!$ok) verifier("passage {$p['id']} {$p['langue']}", false, true);
}
verifier('nouveautés en tête', json_decode(file_get_contents(__DIR__ . '/../public/nouveautes.json'), true)['versions'][0]['version'], $version);

echo $ko ? "$ko échec(s)\n" : "Règles métier : tout passe.\n";
exit($ko ? 1 : 0);
