<?php
/** Rappels à envoyer (liste calculée à l'affichage) et statistiques. */
require_once __DIR__ . '/metier.php';

const DELAI_ENTRE_RAPPELS = 6; // jours

/** À relancer aujourd'hui : [type (fin|seances|impaye), abonnement, adhérent, fin, reste, séances]. */
function rappels_du_jour(): array
{
    $auj = aujourdhui();
    $l = Bd::tous('SELECT a.id AS abo, a.debut, a.fin, a.prix, a.restantes, m.id, m.nom, m.prenom, m.telephone,
            (SELECT COALESCE(SUM(r.montant),0) FROM {recus} r WHERE r.abonnement_id=a.id AND r.annule IS NULL) AS paye,
            (SELECT MAX(x.fin) FROM {abonnements} x WHERE x.adherent_id=m.id) AS derniere_fin
        FROM {abonnements} a JOIN {adherents} m ON m.id=a.adherent_id ORDER BY m.nom, m.prenom, a.id');
    $faits = [];
    foreach (Bd::tous('SELECT abonnement_id, type FROM {rappels} WHERE quand>?', [plus_jours($auj, -DELAI_ENTRE_RAPPELS)]) as $r) $faits[$r['abonnement_id'] . $r['type']] = true;
    $out = [];
    foreach ($l as $a) {
        $types = [];
        // Fin : seulement le dernier abonnement de la personne, de 7 jours avant à 3 jours après.
        if ($a['fin'] === $a['derniere_fin'] && $a['fin'] >= plus_jours($auj, -3) && $a['fin'] <= plus_jours($auj, 7)) $types[] = 'fin';
        if ($a['restantes'] !== null && $a['restantes'] <= 2 && $a['debut'] <= $auj && $a['fin'] >= $auj && $a['fin'] === $a['derniere_fin']) $types[] = 'seances';
        if ($a['prix'] > $a['paye'] && $a['debut'] <= $auj) $types[] = 'impaye';
        foreach ($types as $t) if (empty($faits[$a['abo'] . $t])) $out[] = ['type' => $t, 'reste_du' => $a['prix'] - $a['paye']] + $a;
    }
    return $out;
}

/** Numéro pour WhatsApp : un numéro algérien « 0… » devient « 213… » ; vide s'il est inutilisable. */
function numero_international(string $tel): string
{
    $n = preg_replace('/\D/', '', $tel);
    if (str_starts_with($n, '00')) $n = substr($n, 2);
    elseif (str_starts_with($n, '0')) $n = '213' . substr($n, 1);
    return strlen($n) >= 11 && strlen($n) <= 15 ? $n : '';
}

function statistiques(int $jours): array
{
    $de = plus_jours(aujourdhui(), 1 - $jours);
    $heures = array_fill(0, 24, 0);
    foreach (Bd::tous("SELECT HOUR(quand) AS h, COUNT(*) AS n FROM {presences} WHERE resultat<>'rouge' AND quand>=? GROUP BY HOUR(quand)", [$de]) as $r) $heures[(int) $r['h']] = (int) $r['n'];
    $recettes = [];
    foreach (Bd::tous('SELECT mode, SUM(montant) AS s FROM {recus} WHERE annule IS NULL AND quand>=? GROUP BY mode', [$de]) as $r) $recettes[$r['mode']] = (int) $r['s'];
    // Renouvellement : parmi les abonnements terminés sur la période, ceux suivis d'un autre.
    $finis = Bd::un('SELECT COUNT(*) AS n, COALESCE(SUM(EXISTS(SELECT 1 FROM {abonnements} b WHERE b.adherent_id=a.adherent_id AND b.fin>a.fin)),0) AS r
        FROM {abonnements} a WHERE a.fin>=? AND a.fin<?', [$de, aujourdhui()]);
    return ['heures' => $heures, 'recettes' => $recettes, 'termines' => (int) $finis['n'], 'renouveles' => (int) $finis['r']];
}

/** Une cellule qui commence par = + - @ serait exécutée par un tableur : elle est neutralisée. */
function ligne_csv($f, array $l): void
{
    fputcsv($f, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : $v, $l), ';', '"', '');
}
