<?php
/** Cours hebdomadaires, séances, réservations (avec liste d'attente), appel et commissions des coachs. */
require_once __DIR__ . '/metier.php';

const JOURS_RESERVATION = 7;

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
