<?php
/** « Société Démo » (demo / demo) : données fictives, recréées au premier passage de chaque jour. */
require_once __DIR__ . '/licence.php';

function preparer_demo(): void
{
    schema_central();
    $pdo = Bd::pdo();
    $pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_demo'), 20)")->fetchColumn();
    $avant = Bd::$prefixe;
    try {
        $c = $pdo->query("SELECT * FROM clubs WHERE code='demo'")->fetch();
        if ($c && $c['demo_jour'] === aujourdhui()) return;
        if (!$c) $c = ['id' => creer_club('demo', 'Société Démo', 'demo', bin2hex(random_bytes(12)))];
        Bd::$prefixe = 'c' . (int) $c['id'] . '_';
        foreach (['utilisateurs', 'adherents', 'formules', 'abonnements', 'gels', 'recus', 'compteurs', 'creneaux', 'presences'] as $t) Bd::q("DELETE FROM {{$t}}");
        foreach (['demo' => 'gerant', 'demo-accueil' => 'accueil'] as $ident => $role) {
            Bd::inserer('utilisateurs', ['identifiant' => $ident, 'nom' => $ident, 'role' => $role, 'passe' => password_hash('demo', PASSWORD_DEFAULT)]);
        }
        $mois = Bd::inserer('formules', ['nom' => 'Mensuel (démo)', 'jours' => 30, 'prix' => 100000]);
        $pack = Bd::inserer('formules', ['nom' => '10 séances (démo)', 'jours' => 90, 'seances' => 10, 'prix' => 150000]);
        // [sexe, formule, début en jours, part payée]
        foreach ([['H', $mois, -25, 1], ['F', $pack, -10, 1], ['H', $mois, -3, 0.5], ['F', $mois, -40, 1], ['H', $pack, 0, 0]] as $i => [$sexe, $f, $decal, $paye]) {
            $m = Bd::inserer('adherents', ['nom' => 'Démo', 'prenom' => 'Adhérent ' . ($i + 1), 'sexe' => $sexe, 'jeton' => bin2hex(random_bytes(16)), 'cree' => date('Y-m-d H:i:s')]);
            $a = souscrire($m, $f, plus_jours(aujourdhui(), $decal));
            $prix = (int) Bd::val('SELECT prix FROM {abonnements} WHERE id=?', [$a]);
            if ($paye) encaisser($a, (int) ($prix * $paye), 'especes', 'demo');
        }
        $pdo->prepare("UPDATE clubs SET demo_jour=?, impaye='avertir', statut='actif' WHERE id=?")->execute([aujourdhui(), $c['id']]);
    } finally {
        Bd::$prefixe = $avant;
        $pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_demo'))")->fetchColumn();
    }
}
