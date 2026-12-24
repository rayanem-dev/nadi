<?php
function lundi_ou_date(): string
{
    $d = is_string($_GET['de'] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/', $_GET['de']) ? $_GET['de'] : aujourdhui();
    return $d;
}

function coach_connecte(): ?int
{
    if ($GLOBALS['moi']['role'] !== 'coach') return null;
    return (int) (Bd::val('SELECT id FROM {coachs} WHERE utilisateur_id=?', [$GLOBALS['moi']['id']]) ?: 0);
}

/** La séance demandée, si le compte a le droit de la voir (un coach : les siennes). */
function seance_permise(int $id): array
{
    $s = seance($id);
    $moi = coach_connecte();
    if (!$s || ($moi !== null && (int) $s['coach_id'] !== $moi)) throw new DomainException('err_introuvable');
    return $s;
}

function action_cours(string $a): void
{
    $id = (int) ($_GET['id'] ?? 0);
    $ok = function (string $p, array $q = []) { $_SESSION['msg'] = ['ok', 'ok']; aller($p, $q); };
    switch ($a) {
        case 'coach':
            gerant_seul();
            $tarif = centimes(poste('tarif', 20));
            $compte = (int) poste('compte') ?: null;
            if (poste('nom') === '' || $tarif === null) throw new DomainException('err_champs');
            if ($compte && !Bd::val("SELECT COUNT(*) FROM {utilisateurs} WHERE id=? AND role='coach'", [$compte])) throw new DomainException('err_champs');
            Bd::inserer('coachs', ['nom' => poste('nom', 120), 'tarif' => $tarif, 'utilisateur_id' => $compte]);
            $ok('planning');
        case 'cours':
            gerant_seul();
            $jour = (int) poste('jour');
            $debut = poste('debut', 5);
            $places = (int) poste('places');
            $public = poste('public', 1);
            if (poste('nom') === '' || $jour < 0 || $jour > 6 || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $debut) || $places < 1 || $places > 1000
                || !in_array($public, ['H', 'F', 'T'], true) || !Bd::val('SELECT COUNT(*) FROM {coachs} WHERE id=?', [(int) poste('coach')])) throw new DomainException('err_champs');
            Bd::inserer('cours', ['nom' => poste('nom', 120), 'coach_id' => (int) poste('coach'), 'salle' => poste('salle', 60), 'jour' => $jour, 'debut' => $debut, 'places' => $places, 'public' => $public]);
            $ok('planning');
        case 'cours_arreter':
            gerant_seul();
            $c = (int) poste('id');
            Bd::q('UPDATE {cours} SET actif=0 WHERE id=?', [$c]);
            $ok('planning');
        case 'seance_annuler':
            if ($GLOBALS['moi']['role'] === 'coach') throw new DomainException('err_droit');
            Bd::q('UPDATE {seances} SET annulee=1-annulee WHERE id=? AND tarif IS NULL', [$id]);
            $ok('seance', ['id' => $id]);
        case 'inscrire':
            if ($GLOBALS['moi']['role'] === 'coach') throw new DomainException('err_droit');
            $ferme = reserver($id, (int) poste('adherent'));
            $_SESSION['msg'] = ['ok', $ferme ? 'ok' : 'en_attente'];
            aller('seance', ['id' => $id]);
        case 'retirer':
            if ($GLOBALS['moi']['role'] === 'coach') throw new DomainException('err_droit');
            desinscrire($id, (int) poste('adherent'));
            $ok('seance', ['id' => $id]);
        case 'appel':
            seance_permise($id);
            faire_appel($id, array_filter((array) ($_POST['present'] ?? []), 'is_string'));
            $ok('seance', ['id' => $id]);
        case 'verser':
            gerant_seul();
            if (!preg_match('/^\d{4}-\d\d$/', poste('mois', 7))) throw new DomainException('err_champs');
            verser((int) poste('id'), poste('mois', 7));
            $ok('planning', ['mois' => poste('mois', 7)]);
    }
}

function heure_seance(array $s): string { return ltr(jour_fr($s['date']) . ' ' . substr($s['debut'], 0, 5)); }
function nom_jour(string $date): string { return t('j' . date('w', strtotime($date))); }

function page_planning(): void
{
    $moi = coach_connecte();
    $role = $GLOBALS['moi']['role'];
    $de = lundi_ou_date();
    $lignes = [];
    foreach (seances($de) as $s) {
        if ($moi !== null && (int) $s['coach_id'] !== $moi) continue;
        $etat = $s['annulee'] ? h(t('seance_annulee')) : ($s['tarif'] !== null ? h(t('faite')) : ltr(min($s['inscrits'], $s['places']) . '/' . $s['places']) . ($s['inscrits'] > $s['places'] ? ' (+' . ($s['inscrits'] - $s['places']) . ')' : ''));
        $lignes[] = [h(nom_jour($s['date'])) . '<br>' . heure_seance($s), '<a href="' . h(url('seance', ['id' => $s['id']])) . '"><bdi>' . h($s['nom']) . '</bdi></a><br><bdi>' . h(trim($s['coach'] . ' · ' . $s['salle'], ' ·')) . '</bdi>', $etat];
    }
    $c = '<p class="ligne"><a href="' . h(url('planning', ['de' => plus_jours($de, -7)])) . '">' . h(t('precedent')) . '</a> <a href="' . h(url('planning', ['de' => plus_jours($de, 7)])) . '">' . h(t('suivant')) . '</a></p>'
        . table(['date', 'cours', 'places'], $lignes);

    if ($role !== 'accueil') {
        $mois = is_string($_GET['mois'] ?? null) && preg_match('/^\d{4}-\d\d$/', $_GET['mois']) ? $_GET['mois'] : date('Y-m');
        $rows = [];
        foreach (commissions($mois) as $k) {
            if ($moi !== null && (int) $k['id'] !== $moi) continue;
            $rows[] = ['<bdi>' . h($k['nom']) . '</bdi>', (int) $k['n'], ltr(da((int) $k['du'])), ltr(da((int) $k['verse'])),
                $role === 'gerant' && $k['du'] > 0 ? form('verser') . '<input type="hidden" name="id" value="' . (int) $k['id'] . '"><input type="hidden" name="mois" value="' . h($mois) . '"><button class="discret">' . h(t('verser')) . '</button></form>' : ''];
        }
        $c .= '<h2>' . h(t('commissions')) . '</h2><form method="get" class="ligne"><input type="hidden" name="p" value="planning"><input type="month" name="mois" value="' . h($mois) . '" aria-label="' . h(t('date')) . '"><button>OK</button></form>'
            . table(['coach', 'seances_faites', 'a_verser', 'verse', ''], $rows);
    }

    if ($role === 'gerant') {
        $coachs = [];
        foreach (Bd::tous('SELECT * FROM {coachs} WHERE actif=1 ORDER BY nom') as $k) $coachs[$k['id']] = $k['nom'];
        $comptes = ['' => '—'];
        foreach (Bd::tous("SELECT id, nom FROM {utilisateurs} WHERE role='coach' AND actif=1 ORDER BY nom") as $u) $comptes[$u['id']] = $u['nom'];
        $jours = [];
        foreach ([6, 0, 1, 2, 3, 4, 5] as $j) $jours[$j] = t('j' . $j);
        $c .= '<details class="carte"><summary>' . h(t('nouveau_coach')) . '</summary>' . form('coach', 'class="grille"') . champ('nom', 'nom', 'type="text" required')
            . champ('tarif', 'tarif', 'type="text" inputmode="decimal" required') . liste('compte', 'compte_lie', $comptes) . '<button>' . h(t('ajouter')) . '</button></form></details>';
        if ($coachs) $c .= '<details class="carte"><summary>' . h(t('nouveau_cours')) . '</summary>' . form('cours', 'class="grille"') . champ('nom', 'cours', 'type="text" required') . liste('coach', 'coach', $coachs)
            . champ('salle', 'salle') . liste('jour', 'jour', $jours) . champ('debut', 'heure', 'type="time" required') . champ('places', 'places', 'type="number" min="1" max="1000" required')
            . liste('public', 'public', ['T' => t('tous'), 'H' => t('homme'), 'F' => t('femme')]) . '<button>' . h(t('ajouter')) . '</button></form></details>';
        $c .= table(['cours', 'jour', ''], array_map(fn($x) => ['<bdi>' . h($x['nom']) . '</bdi>', h(t('j' . $x['jour'])) . ' ' . ltr(substr($x['debut'], 0, 5)),
            form('cours_arreter') . '<input type="hidden" name="id" value="' . (int) $x['id'] . '"><button class="discret">' . h(t('retirer')) . '</button></form>'], Bd::tous('SELECT * FROM {cours} WHERE actif=1 ORDER BY (jour+1)%7, debut')));
    }
    page(t('planning'), $c);
}

function page_seance(): void
{
    try { $s = seance_permise((int) ($_GET['id'] ?? 0)); } catch (DomainException $e) { aller('planning'); }
    $coach = $GLOBALS['moi']['role'] === 'coach';
    $l = inscrits((int) $s['id']);
    $peutAppel = !$s['annulee'] && $s['date'] <= aujourdhui() && !$s['versee'];
    $c = '<p><bdi>' . h($s['coach']) . '</bdi> · ' . heure_seance($s) . ' · ' . ltr(min(count($l), $s['places']) . '/' . $s['places']) . ($s['annulee'] ? ' · <b class="du">' . h(t('seance_annulee')) . '</b>' : '') . ($s['tarif'] !== null ? ' · ' . h(t('faite')) : '') . '</p>';
    $rangs = '';
    foreach ($l as $i => $x) {
        $rangs .= '<li><label class="case">' . ($peutAppel ? '<input type="checkbox" name="present[]" value="' . (int) $x['adherent_id'] . '"' . ($x['present'] ? ' checked' : '') . '>' : '')
            . '<bdi>' . h($x['nom'] . ' ' . $x['prenom']) . '</bdi>' . ($i >= $s['places'] ? ' <span class="du">(' . h(t('attente')) . ')</span>' : '') . '</label></li>';
    }
    if ($l) $c .= '<section class="carte">' . ($peutAppel ? form('appel') : '') . '<ul class="appel">' . $rangs . '</ul>' . ($peutAppel ? '<button>' . h(t('valider_appel')) . '</button></form>' : '') . '</section>';
    else {
        $c .= '<p class="vide">' . h(t('rien')) . '</p>';
        if ($peutAppel) $c .= form('appel') . '<button>' . h(t('valider_appel')) . '</button></form>';
    }
    if (!$coach) {
        if (!$s['annulee'] && $s['date'] >= aujourdhui()) {
            $choix = [];
            foreach (Bd::tous('SELECT DISTINCT m.id, m.nom, m.prenom FROM {adherents} m JOIN {abonnements} a ON a.adherent_id=m.id WHERE a.debut<=? AND a.fin>=? ORDER BY m.nom, m.prenom LIMIT 500', [$s['date'], $s['date']]) as $m) $choix[$m['id']] = $m['nom'] . ' ' . $m['prenom'] . ' (' . $m['id'] . ')';
            if ($choix) $c .= '<section class="carte">' . form('inscrire', 'class="ligne"') . liste('adherent', 'adherents', $choix) . '<button>' . h(t('inscrire')) . '</button></form>';
            if ($choix && $l) {
                $ins = [];
                foreach ($l as $x) $ins[$x['adherent_id']] = $x['nom'] . ' ' . $x['prenom'];
                $c .= form('retirer', 'class="ligne"') . liste('adherent', 'adherents', $ins) . '<button class="discret">' . h(t('retirer')) . '</button></form>';
            }
            if ($choix) $c .= '</section>';
        }
        if ($s['tarif'] === null) $c .= form('seance_annuler') . '<button class="discret">' . h(t($s['annulee'] ? 'retablir' : 'annuler_seance')) . '</button></form>';
    }
    page($s['nom'], $c);
}

/** Cours proposés à l'adhérent sur sa page personnelle. */
function bloc_reservation(array $m): string
{
    $mes = array_column(Bd::tous('SELECT seance_id FROM {inscriptions} WHERE adherent_id=?', [$m['id']]), 'seance_id');
    $lignes = [];
    foreach (seances(aujourdhui(), JOURS_RESERVATION) as $s) {
        if ($s['annulee'] || $s['tarif'] !== null || ($s['public'] !== 'T' && $s['public'] !== $m['sexe'])) continue;
        $reserve = in_array($s['id'], $mes);
        $rang = $reserve ? array_search($m['id'], array_column(inscrits((int) $s['id']), 'adherent_id')) : null;
        $lignes[] = [h(nom_jour($s['date'])) . '<br>' . heure_seance($s), '<bdi>' . h($s['nom']) . '</bdi><br>' . ($reserve ? h(t($rang >= $s['places'] ? 'attente' : 'reserve')) : ltr(max(0, $s['places'] - $s['inscrits']) . '/' . $s['places'])),
            form($reserve ? 'moi_annuler' : 'moi_reserver') . '<input type="hidden" name="seance" value="' . (int) $s['id'] . '"><button class="discret">' . h(t($reserve ? 'annuler_resa' : ($s['inscrits'] >= $s['places'] ? 'attente' : 'reserver'))) . '</button></form>'];
    }
    return $lignes ? '<h2>' . h(t('cours_semaine')) . '</h2>' . table(['date', 'cours', ''], $lignes) : '';
}
