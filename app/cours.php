<?php
/** Cours hebdomadaires, séances, réservations (avec liste d'attente), appel et commissions des coachs. */
require_once __DIR__ . '/metier.php';
require_once __DIR__ . '/Creneaux.php'; // brique « agenda » 1.0.0 de lib, telle quelle

const JOURS_RESERVATION = 7;

/**
 * Crée un cours hebdomadaire. Un coach et une salle ne servent qu'un cours à la fois : intervalles [début, fin),
 * donc un cours peut commencer à l'heure où le précédent finit. Une salle vide n'est pas contrôlée.
 */
function creer_cours(string $nom, int $coach, string $salle, int $jour, string $debut, int $duree, int $places, string $public): int
{
    if (trim($nom) === '' || $jour < 0 || $jour > 6 || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $debut) || $duree < 15 || $duree > 480 || $places < 1 || $places > 1000
        || !in_array($public, ['H', 'F', 'T'], true) || !Bd::val('SELECT COUNT(*) FROM {coachs} WHERE id=?', [$coach])) throw new DomainException('err_champs');
    $de = (int) substr($debut, 0, 2) * 60 + (int) substr($debut, 3, 2);
    if ($de + $duree > 1440) throw new DomainException('err_champs');
    // Verrou : deux créations simultanées ne passent pas toutes les deux le contrôle.
    $verrou = [Bd::$prefixe . 'cours'];
    if (!Bd::val('SELECT GET_LOCK(CONCAT(DATABASE(), ?), 10)', $verrou)) throw new DomainException('err_session');
    try {
        foreach (Bd::tous('SELECT coach_id, salle, TIME_TO_SEC(debut) DIV 60 AS de, duree FROM {cours} WHERE actif=1 AND jour=?', [$jour]) as $c) {
            if (!Creneaux::chevauche([[$de, $de + $duree]], [[(int) $c['de'], $c['de'] + $c['duree']]])) continue;
            if ((int) $c['coach_id'] === $coach) throw new DomainException('err_coach_pris');
            if (trim($salle) !== '' && mb_strtolower(trim($salle)) === mb_strtolower(trim($c['salle']))) throw new DomainException('err_salle_prise');
        }
        return Bd::inserer('cours', ['nom' => trim($nom), 'coach_id' => $coach, 'salle' => trim($salle), 'jour' => $jour, 'debut' => $debut, 'duree' => $duree, 'places' => $places, 'public' => $public]);
    } finally {
        Bd::val('SELECT RELEASE_LOCK(CONCAT(DATABASE(), ?))', $verrou);
    }
}

/** Les séances des 7 prochains jours (ou à partir de $de), créées à la demande depuis les cours actifs. */
function seances(string $de, int $jours = 7): array
{
    foreach (Bd::tous('SELECT id, jour, coach_id FROM {cours} WHERE actif=1') as $c) {
        for ($i = 0; $i < $jours; $i++) {
            $d = plus_jours($de, $i);
            // Le passé n'est jamais créé après coup.
            if ($d >= aujourdhui() && (int) date('w', strtotime($d)) === (int) $c['jour']) {
                Bd::q('INSERT IGNORE INTO {seances} (cours_id, date, coach_id) VALUES (?,?,?)', [$c['id'], $d, $c['coach_id']]);
            }
        }
    }
    return Bd::tous('SELECT s.*, c.nom, c.salle, c.debut, c.places, c.public, k.nom AS coach,
            (SELECT COUNT(*) FROM {inscriptions} i WHERE i.seance_id=s.id) AS inscrits
        FROM {seances} s JOIN {cours} c ON c.id=s.cours_id JOIN {coachs} k ON k.id=s.coach_id
        WHERE s.date BETWEEN ? AND ? AND (c.actif=1 OR s.tarif IS NOT NULL) ORDER BY s.date, c.debut', [$de, plus_jours($de, $jours - 1)]);
}

function seance(int $id): ?array
{
    return Bd::un('SELECT s.*, c.nom, c.salle, c.debut, c.places, c.public, k.nom AS coach, k.utilisateur_id
        FROM {seances} s JOIN {cours} c ON c.id=s.cours_id JOIN {coachs} k ON k.id=s.coach_id WHERE s.id=?', [$id]);
}

/** Inscrits dans l'ordre d'arrivée : au-delà du nombre de places, c'est la liste d'attente. */
function inscrits(int $seance): array
{
    return Bd::tous('SELECT i.*, m.nom, m.prenom FROM {inscriptions} i JOIN {adherents} m ON m.id=i.adherent_id WHERE i.seance_id=? ORDER BY i.id', [$seance]);
}

/** Retourne true si la place est ferme, false si l'adhérent est en liste d'attente. */
function reserver(int $seance, int $adherent, bool $parAdherent = false): bool
{
    return Bd::transaction(function () use ($seance, $adherent, $parAdherent) {
        $s = Bd::un('SELECT s.date, s.annulee, c.places, c.public, c.actif FROM {seances} s JOIN {cours} c ON c.id=s.cours_id WHERE s.id=? FOR UPDATE', [$seance]);
        $m = Bd::un('SELECT id, sexe FROM {adherents} WHERE id=?', [$adherent]);
        if (!$s || !$m || !$s['actif'] || $s['annulee'] || $s['date'] < aujourdhui()) throw new DomainException('err_seance');
        if ($parAdherent && $s['date'] > plus_jours(aujourdhui(), JOURS_RESERVATION)) throw new DomainException('err_seance');
        if ($s['public'] !== 'T' && $s['public'] !== $m['sexe']) throw new DomainException('err_public');
        if (!Bd::val('SELECT COUNT(*) FROM {abonnements} WHERE adherent_id=? AND debut<=? AND fin>=? AND (restantes IS NULL OR restantes>0)', [$adherent, $s['date'], $s['date']])
            || Bd::val('SELECT COUNT(*) FROM {gels} g JOIN {abonnements} a ON a.id=g.abonnement_id WHERE a.adherent_id=? AND g.debut<=? AND g.fin>=?', [$adherent, $s['date'], $s['date']])) {
            throw new DomainException('acc_expire');
        }
        Bd::q('INSERT IGNORE INTO {inscriptions} (seance_id, adherent_id) VALUES (?,?)', [$seance, $adherent]);
        $rang = (int) Bd::val('SELECT COUNT(*) FROM {inscriptions} WHERE seance_id=? AND id<=(SELECT id FROM {inscriptions} WHERE seance_id=? AND adherent_id=?)', [$seance, $seance, $adherent]);
        return $rang <= $s['places'];
    });
}

function desinscrire(int $seance, int $adherent): void
{
    Bd::q('DELETE i FROM {inscriptions} i JOIN {seances} s ON s.id=i.seance_id WHERE i.seance_id=? AND i.adherent_id=? AND s.date>=? AND s.tarif IS NULL', [$seance, $adherent, aujourdhui()]);
}

/** Valide l'appel : la séance est assurée et le tarif du coach est figé à cet instant. */
function faire_appel(int $seance, array $presents): void
{
    Bd::transaction(function () use ($seance, $presents) {
        $s = Bd::un('SELECT * FROM {seances} WHERE id=? FOR UPDATE', [$seance]);
        if (!$s || $s['annulee'] || $s['date'] > aujourdhui() || $s['versee']) throw new DomainException('err_seance');
        Bd::q('UPDATE {inscriptions} SET present=0 WHERE seance_id=?', [$seance]);
        foreach ($presents as $id) Bd::q('UPDATE {inscriptions} SET present=1 WHERE seance_id=? AND adherent_id=?', [$seance, (int) $id]);
        if ($s['tarif'] === null) Bd::q('UPDATE {seances} SET tarif=(SELECT tarif FROM {coachs} WHERE id=?) WHERE id=?', [$s['coach_id'], $seance]);
    });
}

/** Par coach et pour un mois AAAA-MM : séances assurées, reste à verser, déjà versé. */
function commissions(string $mois): array
{
    return Bd::tous('SELECT k.id, k.nom, k.utilisateur_id, COUNT(s.tarif) AS n,
            COALESCE(SUM(IF(s.versee IS NULL, s.tarif, 0)),0) AS du, COALESCE(SUM(IF(s.versee IS NOT NULL, s.tarif, 0)),0) AS verse
        FROM {coachs} k LEFT JOIN {seances} s ON s.coach_id=k.id AND s.tarif IS NOT NULL AND s.date LIKE ?
        GROUP BY k.id, k.nom, k.utilisateur_id ORDER BY k.nom', [$mois . '-%']);
}

function verser(int $coach, string $mois): void
{
    Bd::q('UPDATE {seances} SET versee=? WHERE coach_id=? AND tarif IS NOT NULL AND versee IS NULL AND date LIKE ?', [date('Y-m-d H:i:s'), $coach, $mois . '-%']);
}
