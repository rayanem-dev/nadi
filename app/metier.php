<?php
/** Règles métier. Les montants sont en centimes de dinar, les dates au format AAAA-MM-JJ. */
require_once __DIR__ . '/bd.php';

const DELAI_DOUBLE_PASSAGE = 180; // secondes

function aujourdhui(): string { return date('Y-m-d'); }
function plus_jours(string $date, int $n): string { return date('Y-m-d', strtotime("$date " . ($n >= 0 ? '+' : '') . "$n day")); }
function ecart_jours(string $a, string $b): int { return (int) (new DateTime($a))->diff(new DateTime($b))->format('%r%a'); }

/** « 2500 », « 2 500,50 » → centimes ; null si la saisie n'est pas un montant. */
function centimes(string $s): ?int
{
    $s = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($s));
    return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $s) ? (int) round((float) $s * 100) : null;
}

/** Début d'un nouvel abonnement : à la suite du dernier encore en cours, sinon aujourd'hui. */
function debut_propose(int $adherent): string
{
    $fin = Bd::val('SELECT MAX(fin) FROM {abonnements} WHERE adherent_id=? AND (restantes IS NULL OR restantes>0)', [$adherent]);
    return $fin && $fin >= aujourdhui() ? plus_jours($fin, 1) : aujourdhui();
}

function souscrire(int $adherent, int $formule, ?string $debut = null): int
{
    $f = Bd::un('SELECT * FROM {formules} WHERE id=? AND actif=1', [$formule]);
    if (!$f || !Bd::un('SELECT id FROM {adherents} WHERE id=?', [$adherent])) throw new DomainException('err_introuvable');
    $debut = $debut ?: debut_propose($adherent);
    return Bd::inserer('abonnements', [
        'adherent_id' => $adherent, 'formule' => $f['nom'], 'debut' => $debut, 'fin' => plus_jours($debut, $f['jours'] - 1),
        'prix' => $f['prix'], 'seances' => $f['seances'], 'restantes' => $f['seances'],
    ]);
}

function paye(int $abonnement): int
{
    return (int) Bd::val('SELECT COALESCE(SUM(montant),0) FROM {recus} WHERE abonnement_id=? AND annule IS NULL', [$abonnement]);
}

/** Encaisse et émet un reçu au numéro continu par année. */
function encaisser(int $abonnement, int $montant, string $mode, string $auteur): int
{
    return Bd::transaction(function () use ($abonnement, $montant, $mode, $auteur) {
        $a = Bd::un('SELECT prix FROM {abonnements} WHERE id=? FOR UPDATE', [$abonnement]);
        if (!$a) throw new DomainException('err_introuvable');
        if ($montant <= 0 || $montant > $a['prix'] - paye($abonnement)) throw new DomainException('err_montant');
        if (!in_array($mode, ['especes', 'cheque', 'virement', 'carte'], true)) throw new DomainException('err_montant');
        $annee = (int) date('Y');
        Bd::q('INSERT INTO {compteurs} (annee, dernier) VALUES (?, 1) ON DUPLICATE KEY UPDATE dernier = dernier + 1', [$annee]);
        return Bd::inserer('recus', [
            'annee' => $annee, 'numero' => (int) Bd::val('SELECT dernier FROM {compteurs} WHERE annee=?', [$annee]),
            'abonnement_id' => $abonnement, 'montant' => $montant, 'mode' => $mode, 'quand' => date('Y-m-d H:i:s'), 'auteur' => $auteur,
        ]);
    });
}

/** Un reçu n'est jamais supprimé : il garde son numéro, avec motif et auteur de l'annulation. */
function annuler_recu(int $recu, string $auteur, string $motif): void
{
    if (trim($motif) === '') throw new DomainException('err_motif');
    Bd::q('UPDATE {recus} SET annule=?, annule_par=?, motif=? WHERE id=? AND annule IS NULL', [date('Y-m-d H:i:s'), $auteur, mb_substr($motif, 0, 200), $recu]);
}

/** Gèle un abonnement : la fin est repoussée de la durée gelée, et les abonnements suivants avec elle. */
function geler(int $abonnement, string $debut, string $fin, string $motif): void
{
    Bd::transaction(function () use ($abonnement, $debut, $fin, $motif) {
        $a = Bd::un('SELECT * FROM {abonnements} WHERE id=? FOR UPDATE', [$abonnement]);
        if (!$a) throw new DomainException('err_introuvable');
        if (trim($motif) === '') throw new DomainException('err_motif');
        if ($debut < aujourdhui() || $fin < $debut || $debut > $a['fin'] || $debut < $a['debut'] || ecart_jours($debut, $fin) > 365
            || Bd::val('SELECT COUNT(*) FROM {gels} WHERE abonnement_id=? AND debut<=? AND fin>=?', [$abonnement, $fin, $debut])) {
            throw new DomainException('err_dates');
        }
        Bd::inserer('gels', ['abonnement_id' => $abonnement, 'debut' => $debut, 'fin' => $fin, 'motif' => mb_substr($motif, 0, 200)]);
        decaler($a, ecart_jours($debut, $fin) + 1);
    });
}

/** Reprise : met fin au gel en cours ou à venir et rend les jours non consommés. */
function reprendre(int $abonnement): void
{
    Bd::transaction(function () use ($abonnement) {
        $a = Bd::un('SELECT * FROM {abonnements} WHERE id=? FOR UPDATE', [$abonnement]);
        if (!$a) throw new DomainException('err_introuvable');
        foreach (Bd::tous('SELECT * FROM {gels} WHERE abonnement_id=? AND fin>=?', [$abonnement, aujourdhui()]) as $g) {
            $depuis = max($g['debut'], aujourdhui());
            $rendus = ecart_jours($depuis, $g['fin']) + 1;
            if ($g['debut'] >= aujourdhui()) Bd::q('DELETE FROM {gels} WHERE id=?', [$g['id']]);
            else Bd::q('UPDATE {gels} SET fin=? WHERE id=?', [plus_jours(aujourdhui(), -1), $g['id']]);
            decaler($a, -$rendus);
            $a['fin'] = plus_jours($a['fin'], -$rendus);
        }
    });
}

function decaler(array $a, int $jours): void
{
    $n = (int) $jours;
    Bd::q("UPDATE {abonnements} SET debut = debut + INTERVAL $n DAY, fin = fin + INTERVAL $n DAY WHERE adherent_id=? AND debut>?", [$a['adherent_id'], $a['fin']]);
    Bd::q("UPDATE {abonnements} SET fin = fin + INTERVAL $n DAY WHERE id=?", [$a['id']]);
}

/** Abonnement valable aujourd'hui (le plus ancien d'abord), sinon null. */
function abonnement_actif(int $adherent): ?array
{
    return Bd::un('SELECT * FROM {abonnements} WHERE adherent_id=? AND debut<=? AND fin>=? AND (restantes IS NULL OR restantes>0) ORDER BY fin, id LIMIT 1',
        [$adherent, aujourdhui(), aujourdhui()]);
}

/** Créneaux : sans aucun créneau saisi, le club est ouvert à tous ; sinon il faut un créneau du moment pour ce public. */
function creneau_ouvert(string $sexe, ?int $instant = null): bool
{
    if (!Bd::val('SELECT COUNT(*) FROM {creneaux}')) return true;
    $instant = $instant ?? time();
    return (bool) Bd::val("SELECT COUNT(*) FROM {creneaux} WHERE jour=? AND debut<=? AND fin>? AND public IN (?, 'T')",
        [(int) date('w', $instant), date('H:i:s', $instant), date('H:i:s', $instant), $sexe]);
}

/**
 * Contrôle à l'entrée. Retourne ['resultat' => vert|orange|rouge, 'motif' => clé, 'adherent', 'abonnement'].
 * Une séance n'est décomptée qu'une fois ; un second passage rapproché ne recompte rien.
 * $force : motif saisi par l'accueil pour laisser entrer malgré un refus.
 */
function entrer(string $jeton, string $impaye, string $agent, string $force = ''): array
{
    return Bd::transaction(function () use ($jeton, $impaye, $agent, $force) {
        $m = Bd::un('SELECT * FROM {adherents} WHERE jeton=? FOR UPDATE', [preg_replace('/^NADI:/', '', trim($jeton))]);
        if (!$m) return ['resultat' => 'rouge', 'motif' => 'acc_inconnu', 'adherent' => null, 'abonnement' => null];
        $a = abonnement_actif((int) $m['id']);
        $rep = fn(string $r, string $motif) => ['resultat' => $r, 'motif' => $motif, 'adherent' => $m, 'abonnement' => $a];
        $noter = function (string $r, string $motif) use ($m, $agent, $rep) {
            Bd::inserer('presences', ['adherent_id' => $m['id'], 'quand' => date('Y-m-d H:i:s'), 'resultat' => $r, 'motif' => mb_substr($motif, 0, 200), 'agent' => $agent]);
            return $rep($r, $motif);
        };
        $dernier = Bd::val("SELECT MAX(quand) FROM {presences} WHERE adherent_id=? AND resultat<>'rouge'", [$m['id']]);
        if ($dernier && time() - strtotime($dernier) < DELAI_DOUBLE_PASSAGE) return $rep('orange', 'acc_double');

        $refus = null;
        $du = $a ? $a['prix'] - paye((int) $a['id']) : 0;
        if (!$a) {
            $refus = Bd::val('SELECT COUNT(*) FROM {abonnements} WHERE adherent_id=? AND debut<=? AND fin>=? AND restantes=0', [$m['id'], aujourdhui(), aujourdhui()])
                ? 'acc_seances' : 'acc_expire';
        } elseif (Bd::val('SELECT COUNT(*) FROM {gels} WHERE abonnement_id=? AND debut<=? AND fin>=?', [$a['id'], aujourdhui(), aujourdhui()])) {
            $refus = 'acc_gel';
        } elseif (!creneau_ouvert($m['sexe'])) {
            $refus = 'acc_creneau';
        } elseif ($du > 0 && $impaye === 'bloquer') {
            $refus = 'acc_impaye';
        }
        $force = trim($force);
        if ($refus && $force === '') return $noter('rouge', $refus);

        if ($a && $a['restantes'] !== null) {
            Bd::q('UPDATE {abonnements} SET restantes = restantes - 1 WHERE id=?', [$a['id']]);
            $a['restantes']--;
        }
        if ($refus) return $noter('orange', $force);
        if ($du > 0) return $noter('orange', 'acc_impaye');
        return $noter('vert', 'acc_ok');
    });
}
