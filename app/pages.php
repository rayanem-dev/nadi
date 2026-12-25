<?php
function choisir_club(int $id): void { Bd::$prefixe = 'c' . $id . '_'; }

function router(bool $https): void
{
    $p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'accueil';
    schema_central();
    if ($p === 'moi') { page_moi(); return; }
    if ($p === 'aide') { entete_club(); page_aide(); return; }
    if ($p === 'passe') { page_passe(); return; }
    if ($p === 'installer') { page_installer(); return; }
    if ($p === 'editeur') { router_editeur(); return; }

    entete_club();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(csrf(), poste('csrf', 64))) { $_SESSION['msg'] = ['err', 'err_session']; aller($p, array_filter(['id' => (int) ($_GET['id'] ?? 0)])); }
        $a = poste('a', 30);
        try {
            if (!$GLOBALS['moi']) { if ($a === 'entrer_compte') connexion(); aller('accueil'); }
            action($a);
        } catch (DomainException $e) {
            $_SESSION['msg'] = ['err', $e->getMessage()];
            aller($p, array_filter(['id' => (int) ($_GET['id'] ?? 0)]));
        }
    }

    if (!$GLOBALS['moi']) { page_connexion(); return; }
    $pages = ['accueil', 'scanner', 'adherents', 'adherent', 'caisse', 'recu', 'formules', 'reglages', 'planning', 'seance', 'rappels', 'stats'];
    if (!in_array($p, $pages, true)) $p = 'accueil';
    // Un coach ne voit que son planning et ses séances.
    if ($GLOBALS['moi']['role'] === 'coach' && !in_array($p, ['planning', 'seance'], true)) $p = 'planning';
    if (in_array($p, ['formules', 'reglages', 'stats'], true) && $GLOBALS['moi']['role'] !== 'gerant') aller('accueil');
    ('page_' . $p)();
}

/** Charge le compte connecté, si son club est toujours ouvert. */
function entete_club(): void
{
    $GLOBALS['moi'] = null;
    if (empty($_SESSION['club'])) return;
    $club = club_par_id((int) $_SESSION['club']);
    if (!$club || !club_ouvert($club)) return;
    if ($club['code'] === 'demo') preparer_demo();
    choisir_club((int) $club['id']);
    // La démonstration est recréée chaque jour : on retrouve le compte par son identifiant.
    $moi = Bd::un('SELECT * FROM {utilisateurs} WHERE identifiant=? AND actif=1', [$_SESSION['ident'] ?? '']);
    if ($moi) { $GLOBALS['moi'] = $moi; $GLOBALS['club'] = $club; }
}

function router_editeur(): void
{
    $u = editeur_courant();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals(csrf(), poste('csrf', 64))) { $_SESSION['msg'] = ['err', 'err_session']; aller('editeur'); }
        try {
            if (!$u) { if (poste('a', 30) === 'ed_connexion') connexion_editeur(); aller('editeur'); }
            action_editeur(poste('a', 30), $u);
        } catch (DomainException $e) { $_SESSION['msg'] = ['err', $e->getMessage()]; }
        catch (SauvegardesErreur $e) { $_SESSION['msg'] = ['err', 'err_sauvegarde']; }
        aller('editeur');
    }
    page_editeur($u);
}

function page_aide(): void
{
    $i = ['fr' => 2, 'en' => 3, 'ar' => 4][langue()];
    $c = '';
    foreach (AIDE as $p) $c .= '<section class="carte" id="' . h($p[0]) . '"><h2>' . h($p[$i][0]) . '</h2><p>' . h($p[$i][1]) . '</p></section>';
    page(t('aide'), $c . '<p><a href="' . url('accueil') . '">' . h(t('accueil')) . '</a></p>');
}

/** Choix du mot de passe par le lien d'invitation (72 h, une seule fois). */
function page_passe(): void
{
    $jeton = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
    $l = Bd::un('SELECT * FROM liens_passe WHERE empreinte=? AND expire>?', [hash('sha256', $jeton), date('Y-m-d H:i:s')]);
    if (!$l) { page(t('choisir_passe'), '<p class="du">' . h(t('lien_perime')) . '</p>'); return; }
    $club = club_par_id((int) $l['club_id']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(csrf(), poste('csrf', 64))) {
        if (strlen(mot_de_passe()) >= 8) {
            $q = Bd::q('DELETE FROM liens_passe WHERE empreinte=?', [$l['empreinte']]);
            if ($q->rowCount()) Bd::q('UPDATE c' . (int) $l['club_id'] . '_utilisateurs SET passe=? WHERE id=?', [password_hash(mot_de_passe(), PASSWORD_DEFAULT), $l['utilisateur_id']]);
            $_SESSION['msg'] = ['ok', 'ok'];
            aller('accueil', ['club' => $club['code']]);
        }
        $_SESSION['msg'] = ['err', 'err_champs'];
    }
    page(t('choisir_passe'), '<div class="carte etroite"><p>' . h(t('club')) . ' : ' . ltr($club['code']) . '</p>' . form('passe')
        . champ('passe', 'passe', 'type="password" required minlength="8" autocomplete="new-password"') . '<button>' . h(t('enregistrer')) . '</button></form></div>');
}

/** Première installation (hébergement sans ligne de commande) : clé d'installation, puis compte éditeur. Une seule fois. */
function page_installer(): void
{
    $cle = Bd::config('install_key');
    if (strlen($cle) < 20 || Bd::val('SELECT COUNT(*) FROM editeurs')) { http_response_code(404); page(t('err_introuvable'), ''); return; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(csrf(), poste('csrf', 64))) {
        $essai = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|installer');
        if (!trop_d_essais($essai) && hash_equals($cle, poste('cle', 200)) && poste('identifiant', 60) !== '' && strlen(mot_de_passe()) >= 12) {
            creer_editeur(poste('identifiant', 60), mot_de_passe());
            preparer_demo();
            $_SESSION['msg'] = ['ok', 'ok'];
            aller('editeur');
        }
        noter_essai($essai);
        $_SESSION['msg'] = ['err', 'err_champs'];
    }
    page(t('editeur'), '<div class="carte etroite">' . form('installer') . champ('cle', 'cle_install', 'type="password" required') . champ('identifiant', 'identifiant', 'type="text" required')
        . champ('passe', 'passe', 'type="password" required minlength="12" autocomplete="new-password"') . '<button>' . h(t('valider')) . '</button></form></div>');
}

function connexion(): void
{
    $code = strtolower(poste('club', 40));
    $ident = poste('identifiant', 60);
    $cle = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $code . '|' . mb_strtolower($ident));
    Bd::$prefixe = '';
    if (trop_d_essais($cle)) { $_SESSION['msg'] = ['err', 'err_essais']; return; }
    if ($code === 'demo' && Bd::val("SELECT COUNT(*) FROM clubs WHERE code='demo'")) preparer_demo();
    $club = Bd::un('SELECT * FROM clubs WHERE code=?', [$code]);
    if ($club) {
        choisir_club((int) $club['id']);
        $u = Bd::un('SELECT * FROM {utilisateurs} WHERE identifiant=? AND actif=1', [$ident]);
        if ($u && password_verify(mot_de_passe(), $u['passe'])) {
            if (!club_ouvert($club)) { $_SESSION['msg'] = ['err', 'err_ferme']; return; }
            Bd::q('UPDATE clubs SET derniere_connexion=? WHERE id=?', [date('Y-m-d H:i:s'), $club['id']]);
            session_regenerate_id(true);
            $_SESSION = ['club' => (int) $club['id'], 'ident' => $u['identifiant']];
            return;
        }
    }
    noter_essai($cle);
    $_SESSION['msg'] = ['err', 'err_identifiants'];
}

function gerant_seul(): void { if ($GLOBALS['moi']['role'] !== 'gerant') throw new DomainException('err_droit'); }

function action(string $a): void
{
    $moi = $GLOBALS['moi'];
    $id = (int) ($_GET['id'] ?? 0);
    $ok = function (string $p, array $q = []) { $_SESSION['msg'] = ['ok', 'ok']; aller($p, $q); };
    $demo = $GLOBALS['club']['code'] === 'demo';
    if ($demo && (str_starts_with($a, 'compte') || str_starts_with($a, 'sv_'))) throw new DomainException('err_demo');
    // Licence expirée : lecture seule, sauf l'entrée des adhérents et le téléchargement de ses données.
    if (!in_array($a, ['sortir', 'entree', 'export', 'sv_telecharger', 'sv_sauvegarde'], true) && etat_club($GLOBALS['club']) === 'grace') throw new DomainException('err_lecture');
    if (!in_array($a, ['sortir', 'sv_telecharger'], true) && restauration_en_cours()) throw new DomainException('err_sauvegarde');
    if ($moi['role'] === 'coach' && !in_array($a, ['sortir', 'appel'], true)) throw new DomainException('err_droit');
    action_cours($a);
    action_suivi($a);
    switch ($a) {
        case 'sv_sauvegarde': case 'sv_telecharger': case 'sv_restaurer':
            gerant_seul();
            // L'espace est toujours celui du club connecté, jamais celui envoyé par le formulaire.
            $espace = strtoupper($GLOBALS['club']['code']);
            try {
                if ($a === 'sv_telecharger') envoyer_fichier(Sauvegardes::fichier(poste('id', 40), $espace));
                if ($a === 'sv_sauvegarde') Sauvegardes::creer($espace, 'manuelle', $moi['nom']);
                else Sauvegardes::restaurer(poste('id', 40), $espace, poste('confirme', 120), $moi['nom']);
            } catch (SauvegardesErreur $e) { throw new DomainException('err_sauvegarde'); }
            $ok('reglages');
        case 'sortir':
            $_SESSION = [];
            session_regenerate_id(true);
            aller('accueil');
        case 'adherent':
            $d = ['nom' => poste('nom', 80), 'prenom' => poste('prenom', 80), 'sexe' => poste('sexe', 1), 'naissance' => date_saisie('naissance'),
                'telephone' => poste('telephone', 30), 'responsable' => poste('responsable', 160)];
            if ($d['nom'] === '' || $d['prenom'] === '' || !in_array($d['sexe'], ['H', 'F'], true)) throw new DomainException('err_champs');
            if ($id) Bd::q('UPDATE {adherents} SET nom=?, prenom=?, sexe=?, naissance=?, telephone=?, responsable=? WHERE id=?', [...array_values($d), $id]);
            else $id = Bd::inserer('adherents', $d + ['jeton' => bin2hex(random_bytes(16)), 'cree' => date('Y-m-d H:i:s')]);
            $ok('adherent', ['id' => $id]);
        case 'nouveau_qr':
            Bd::q('UPDATE {adherents} SET jeton=? WHERE id=?', [bin2hex(random_bytes(16)), $id]);
            $ok('adherent', ['id' => $id]);
        case 'souscrire':
            souscrire($id, (int) poste('formule'), date_saisie('debut'));
            $ok('adherent', ['id' => $id]);
        case 'encaisser':
            $m = centimes(poste('montant', 20));
            if ($m === null) throw new DomainException('err_montant');
            $ab = abonnement_de((int) poste('abonnement'), $id);
            $ok('recu', ['id' => encaisser($ab, $m, poste('mode', 10), $moi['nom'])]);
        case 'geler':
            geler(abonnement_de((int) poste('abonnement'), $id), date_saisie('du') ?? '', date_saisie('au') ?? '', poste('motif'));
            $ok('adherent', ['id' => $id]);
        case 'reprendre':
            reprendre(abonnement_de((int) poste('abonnement'), $id));
            $ok('adherent', ['id' => $id]);
        case 'annuler_recu':
            gerant_seul();
            annuler_recu($id, $moi['nom'], poste('motif'));
            $ok('recu', ['id' => $id]);
        case 'entree':
            $r = entrer(poste('jeton', 80), $GLOBALS['club']['impaye'], $moi['nom'], poste('force'));
            $_SESSION['entree'] = ['resultat' => $r['resultat'], 'motif' => $r['motif'], 'id' => $r['adherent']['id'] ?? null,
                'ab' => $r['abonnement']['id'] ?? null, 'jeton' => poste('jeton', 80)];
            aller('scanner');
        case 'formule':
            gerant_seul();
            $prix = centimes(poste('prix', 20));
            $jours = (int) poste('jours');
            $seances = poste('seances') === '' ? null : (int) poste('seances');
            if (poste('nom') === '' || $prix === null || $jours < 1 || $jours > 1100 || ($seances !== null && ($seances < 1 || $seances > 1000))) throw new DomainException('err_champs');
            Bd::inserer('formules', ['nom' => poste('nom', 120), 'jours' => $jours, 'seances' => $seances, 'prix' => $prix]);
            $ok('formules');
        case 'formule_etat':
            gerant_seul();
            Bd::q('UPDATE {formules} SET actif = 1 - actif WHERE id=?', [(int) poste('id')]);
            $ok('formules');
        case 'impaye':
            gerant_seul();
            $v = poste('impaye', 10) === 'bloquer' ? 'bloquer' : 'avertir';
            Bd::q('UPDATE clubs SET impaye=? WHERE id=?', [$v, $GLOBALS['club']['id']]);
            $ok('reglages');
        case 'creneau':
            gerant_seul();
            $jour = (int) poste('jour');
            $de = poste('debut', 5);
            $au = poste('fin', 5);
            $public = poste('public', 1);
            $heure = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if ($jour < 0 || $jour > 6 || !preg_match($heure, $de) || !preg_match($heure, $au) || $au <= $de || !in_array($public, ['H', 'F', 'T'], true)) throw new DomainException('err_champs');
            Bd::inserer('creneaux', ['jour' => $jour, 'debut' => $de, 'fin' => $au, 'public' => $public]);
            $ok('reglages');
        case 'creneau_retirer':
            gerant_seul();
            Bd::q('DELETE FROM {creneaux} WHERE id=?', [(int) poste('id')]);
            $ok('reglages');
        case 'compte':
            gerant_seul();
            $ident = poste('identifiant', 60);
            $passe = is_string($_POST['passe'] ?? null) ? $_POST['passe'] : '';
            if ($ident === '' || strlen($passe) < 8 || Bd::val('SELECT COUNT(*) FROM {utilisateurs} WHERE identifiant=?', [$ident])) throw new DomainException('err_champs');
            $max = $GLOBALS['club']['limite_utilisateurs'];
            if ($max !== null && Bd::val('SELECT COUNT(*) FROM {utilisateurs} WHERE actif=1') >= $max) throw new DomainException('err_limite');
            Bd::inserer('utilisateurs', ['identifiant' => $ident, 'nom' => poste('nom', 120) ?: $ident,
                'role' => in_array(poste('role', 10), ['gerant', 'coach'], true) ? poste('role', 10) : 'accueil', 'passe' => password_hash($passe, PASSWORD_DEFAULT)]);
            $ok('reglages');
        case 'compte_etat':
            gerant_seul();
            Bd::q('UPDATE {utilisateurs} SET actif = 1 - actif WHERE id=? AND id<>?', [(int) poste('id'), $moi['id']]);
            $ok('reglages');
    }
    aller('accueil');
}

function abonnement_de(int $abonnement, int $adherent): int
{
    if (!Bd::val('SELECT COUNT(*) FROM {abonnements} WHERE id=? AND adherent_id=?', [$abonnement, $adherent])) throw new DomainException('err_introuvable');
    return $abonnement;
}

function page_connexion(): void
{
    page(t('connexion'), '<div class="carte etroite">' . form('entrer_compte')
        . champ('club', 'club', 'type="text" required autocapitalize="none" dir="ltr"', (string) ($_GET['club'] ?? ''))
        . champ('identifiant', 'identifiant', 'type="text" required autocomplete="username" autocapitalize="none"')
        . champ('passe', 'passe', 'type="password" required autocomplete="current-password"')
        . '<button>' . h(t('connexion')) . '</button></form><p class="essai"><a href="https://jawladev.com/#nadi/essai">' . h(t('essai')) . '</a></p></div>');
}

function liste_impayes(): array
{
    return Bd::tous('SELECT m.id, m.nom, m.prenom, a.formule, a.prix - COALESCE(SUM(r.montant),0) AS du
        FROM {abonnements} a JOIN {adherents} m ON m.id=a.adherent_id LEFT JOIN {recus} r ON r.abonnement_id=a.id AND r.annule IS NULL
        GROUP BY a.id, m.id, m.nom, m.prenom, a.formule, a.prix HAVING du>0 ORDER BY m.nom LIMIT 200');
}

function page_accueil(): void
{
    $n = (int) Bd::val("SELECT COUNT(*) FROM {presences} WHERE resultat<>'rouge' AND quand>=?", [aujourdhui()]);
    // Fin proche : seulement les adhérents dont le dernier abonnement se termine sous 7 jours.
    $fins = Bd::tous('SELECT m.id, m.nom, m.prenom, m.telephone, MAX(a.fin) AS fin FROM {abonnements} a JOIN {adherents} m ON m.id=a.adherent_id
        GROUP BY m.id, m.nom, m.prenom, m.telephone HAVING fin BETWEEN ? AND ? ORDER BY fin', [aujourdhui(), plus_jours(aujourdhui(), 7)]);
    page(t('accueil'), '<div class="carte chiffre"><span>' . h(t('entrees_jour')) . '</span><b>' . $n . '</b></div>'
        . '<h2>' . h(t('fin_proche')) . '</h2>' . table(['nom', 'telephone', 'fin'], array_map(fn($m) => [lien_adherent($m), ltr($m['telephone']), ltr(jour_fr($m['fin']))], $fins))
        . '<h2>' . h(t('impayes')) . '</h2>' . table(['nom', 'formule', 'reste'], array_map(fn($m) => [lien_adherent($m), h($m['formule']), ltr(da((int) $m['du']))], liste_impayes())));
}

function form_adherent(array $m = []): string
{
    return form('adherent', 'class="grille"') . champ('nom', 'nom', 'type="text" required', $m['nom'] ?? '') . champ('prenom', 'prenom', 'type="text" required', $m['prenom'] ?? '')
        . liste('sexe', 'sexe', ['H' => t('homme'), 'F' => t('femme')], $m['sexe'] ?? 'H') . champ('naissance', 'naissance', 'type="date"', $m['naissance'] ?? '')
        . champ('telephone', 'telephone', 'type="tel" dir="ltr"', $m['telephone'] ?? '') . champ('responsable', 'responsable', 'type="text"', $m['responsable'] ?? '')
        . '<button>' . h(t('enregistrer')) . '</button></form>';
}

function page_adherents(): void
{
    $q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $l = Bd::tous("SELECT * FROM {adherents} WHERE ?='' OR CONCAT(nom,' ',prenom) LIKE ? OR telephone LIKE ? OR id=? ORDER BY nom, prenom LIMIT 200",
        [$q, $like, $like, ctype_digit($q) ? (int) $q : 0]);
    page(t('adherents'), '<form method="get" class="ligne"><input type="hidden" name="p" value="adherents"><input type="search" name="q" value="' . h($q) . '" placeholder="' . h(t('rechercher')) . '" aria-label="' . h(t('rechercher')) . '"><button>OK</button></form>'
        . table(['numero', 'nom', 'telephone'], array_map(fn($m) => [(int) $m['id'], lien_adherent($m), ltr($m['telephone'])], $l))
        . '<details class="carte"' . ($l || $q !== '' ? '' : ' open') . '><summary>' . h(t('nouvel_adherent')) . '</summary>' . form_adherent() . '</details>');
}

function qr_bloc(string $jeton): string { return '<div class="qr" data-qr="NADI:' . h($jeton) . '"></div><p class="code">' . ltr($jeton) . '</p>'; }

function page_adherent(): void
{
    $m = Bd::un('SELECT * FROM {adherents} WHERE id=?', [(int) ($_GET['id'] ?? 0)]);
    if (!$m) aller('adherents');
    $cartes = '';
    foreach (Bd::tous('SELECT * FROM {abonnements} WHERE adherent_id=? ORDER BY debut DESC, id DESC', [$m['id']]) as $a) {
        $du = $a['prix'] - paye((int) $a['id']);
        $gel = Bd::un('SELECT * FROM {gels} WHERE abonnement_id=? AND fin>=? ORDER BY debut LIMIT 1', [$a['id'], aujourdhui()]);
        $cache = '<input type="hidden" name="abonnement" value="' . (int) $a['id'] . '">';
        $c = '<h3>' . h($a['formule']) . '</h3><p>' . ltr(jour_fr($a['debut']) . ' → ' . jour_fr($a['fin'])) . ' · ' . ltr(da((int) $a['prix']))
            . ($a['restantes'] !== null ? ' · ' . h(t('restantes')) . ' : ' . (int) $a['restantes'] . '/' . (int) $a['seances'] : '') . '</p>';
        if ($du > 0) $c .= '<p class="du">' . h(t('reste')) . ' : ' . ltr(da($du)) . '</p>' . form('encaisser', 'class="ligne"') . $cache
            . champ('montant', 'montant', 'type="text" inputmode="decimal" required', (string) ($du / 100))
            . liste('mode', 'mode', ['especes' => t('especes'), 'cheque' => t('cheque'), 'virement' => t('virement'), 'carte' => t('carte')])
            . '<button>' . h(t('encaisser')) . '</button></form>';
        if ($gel) $c .= '<p class="du">' . h(t('gele')) . ' : ' . ltr(jour_fr($gel['debut']) . ' → ' . jour_fr($gel['fin'])) . ' (' . h($gel['motif']) . ')</p>'
            . form('reprendre') . $cache . '<button class="discret">' . h(t('reprendre')) . '</button></form>';
        elseif ($a['fin'] >= aujourdhui()) $c .= '<details><summary>' . h(t('geler')) . '</summary>' . form('geler', 'class="ligne"') . $cache
            . champ('du', 'du', 'type="date" required', max(aujourdhui(), $a['debut'])) . champ('au', 'au', 'type="date" required')
            . champ('motif', 'motif', 'type="text" required') . '<button>' . h(t('geler')) . '</button></form></details>';
        $cartes .= '<section class="carte">' . $c . '</section>';
    }
    $formules = [];
    foreach (Bd::tous('SELECT * FROM {formules} WHERE actif=1 ORDER BY nom') as $f) $formules[$f['id']] = $f['nom'] . ' · ' . da((int) $f['prix']);
    $recus = Bd::tous('SELECT r.* FROM {recus} r JOIN {abonnements} a ON a.id=r.abonnement_id WHERE a.adherent_id=? ORDER BY r.id DESC', [$m['id']]);
    $lien = url('moi', ['c' => $GLOBALS['club']['code'], 't' => $m['jeton']]);
    page($m['nom'] . ' ' . $m['prenom'],
        '<div class="deux"><section class="carte qrcarte"><h2>' . h(t('carte_qr')) . '</h2>' . qr_bloc($m['jeton'])
        . '<p><a href="' . h($lien) . '">' . h(t('lien_adherent')) . '</a></p><button type="button" data-imprimer>' . h(t('imprimer')) . '</button>'
        . form('nouveau_qr') . '<button class="discret">' . h(t('nouveau_qr')) . '</button></form></section>'
        . '<details class="carte"><summary>' . h(t('modifier')) . '</summary>' . form_adherent($m) . '</details></div>'
        . '<h2>' . h(t('abonnements')) . '</h2>' . $cartes
        . ($formules ? '<section class="carte">' . form('souscrire', 'class="ligne"') . liste('formule', 'formule', $formules)
            . champ('debut', 'debut_auto', 'type="date"') . '<button>' . h(t('abonner')) . '</button></form></section>' : '<p class="vide">' . h(t('formules')) . ' : ' . h(t('rien')) . '</p>')
        . '<h2>' . h(t('recus')) . '</h2>' . table(['numero', 'date', 'montant', ''], array_map(fn($r) => [
            '<a href="' . h(url('recu', ['id' => $r['id']])) . '">' . ltr($r['annee'] . '-' . str_pad($r['numero'], 5, '0', STR_PAD_LEFT)) . '</a>',
            ltr(jour_fr($r['quand'])), ltr(da((int) $r['montant'])), $r['annule'] ? h(t('annule')) : ''], $recus)),
        ['assets/qrcode.js', 'assets/qr.js']);
}

function page_recu(): void
{
    $r = Bd::un('SELECT r.*, a.formule, a.debut, a.fin, a.prix, a.id AS ab, m.id AS mid, m.nom, m.prenom FROM {recus} r
        JOIN {abonnements} a ON a.id=r.abonnement_id JOIN {adherents} m ON m.id=a.adherent_id WHERE r.id=?', [(int) ($_GET['id'] ?? 0)]);
    if (!$r) aller('caisse');
    $lignes = ['recu_de' => h($r['nom'] . ' ' . $r['prenom']), 'formule' => h($r['formule']), 'date' => ltr(date('d/m/Y H:i', strtotime($r['quand']))),
        'montant' => '<b>' . ltr(da((int) $r['montant'])) . '</b>', 'mode' => h(t($r['mode'])), 'reste' => ltr(da($r['prix'] - paye((int) $r['ab']))), 'agent' => h($r['auteur'])];
    $c = '<section class="carte recu"><h2>' . h(t('recu')) . ' ' . ltr($r['annee'] . '-' . str_pad($r['numero'], 5, '0', STR_PAD_LEFT)) . '</h2><p>' . h($GLOBALS['club']['nom']) . '</p><dl>';
    foreach ($lignes as $k => $v) $c .= '<dt>' . h(t($k)) . '</dt><dd>' . $v . '</dd>';
    $c .= '</dl>' . ($r['annule'] ? '<p class="du">' . h(t('annule')) . ' : ' . h($r['motif']) . ' (' . h($r['annule_par']) . ')</p>' : '') . '</section>'
        . '<p class="ligne"><button type="button" data-imprimer>' . h(t('imprimer')) . '</button> <a href="' . h(url('adherent', ['id' => $r['mid']])) . '">' . h($r['nom'] . ' ' . $r['prenom']) . '</a></p>';
    if (!$r['annule'] && $GLOBALS['moi']['role'] === 'gerant') $c .= '<details class="carte"><summary>' . h(t('annuler')) . '</summary>' . form('annuler_recu', 'class="ligne"')
        . champ('motif', 'motif', 'type="text" required') . '<button class="danger">' . h(t('annuler')) . '</button></form></details>';
    page(t('recu'), $c);
}

function page_caisse(): void
{
    $jour = is_string($_GET['jour'] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/', $_GET['jour']) ? $_GET['jour'] : aujourdhui();
    $l = Bd::tous('SELECT * FROM {recus} WHERE DATE(quand)=? ORDER BY id DESC', [$jour]);
    $totaux = [];
    foreach ($l as $r) if (!$r['annule']) $totaux[$r['mode']] = ($totaux[$r['mode']] ?? 0) + $r['montant'];
    $c = '<form method="get" class="ligne"><input type="hidden" name="p" value="caisse"><input type="date" name="jour" value="' . h($jour) . '" aria-label="' . h(t('date')) . '"><button>OK</button></form>'
        . '<div class="carte chiffre"><span>' . h(t('total')) . '</span><b>' . ltr(da((int) array_sum($totaux))) . '</b><small>';
    foreach ($totaux as $mode => $v) $c .= h(t($mode)) . ' : ' . ltr(da((int) $v)) . ' ';
    page(t('caisse'), $c . '</small></div>' . table(['numero', 'montant', 'mode', 'agent', ''], array_map(fn($r) => [
        '<a href="' . h(url('recu', ['id' => $r['id']])) . '">' . ltr($r['annee'] . '-' . str_pad($r['numero'], 5, '0', STR_PAD_LEFT)) . '</a>',
        ltr(da((int) $r['montant'])), h(t($r['mode'])), h($r['auteur']), $r['annule'] ? h(t('annule')) : ''], $l)));
}

function page_scanner(): void
{
    $e = $_SESSION['entree'] ?? null;
    unset($_SESSION['entree']);
    $c = '';
    if ($e) {
        $m = $e['id'] ? Bd::un('SELECT * FROM {adherents} WHERE id=?', [$e['id']]) : null;
        $a = $e['ab'] ? Bd::un('SELECT * FROM {abonnements} WHERE id=?', [$e['ab']]) : null;
        $motif = isset(TEXTES[$e['motif']]) ? t($e['motif']) : $e['motif'];
        $c = '<section class="verdict ' . h($e['resultat']) . '" role="status"><p class="grand">' . h($motif) . '</p>';
        if ($m) $c .= '<p>' . lien_adherent($m) . '</p>';
        if ($a) $c .= '<p>' . h($a['formule']) . ' · ' . ltr(jour_fr($a['fin'])) . ($a['restantes'] !== null ? ' · ' . h(t('restantes')) . ' : ' . (int) $a['restantes'] : '') . '</p>';
        if ($e['resultat'] === 'rouge' && $m) $c .= form('entree', 'class="ligne"') . '<input type="hidden" name="jeton" value="' . h($e['jeton']) . '">'
            . champ('force', 'motif', 'type="text" required') . '<button>' . h(t('forcer')) . '</button></form>';
        $c .= '</section>';
    }
    $c .= form('entree', 'class="ligne" id="entree"') . champ('jeton', 'code', 'type="text" required autofocus autocomplete="off" dir="ltr"')
        . '<button>' . h(t('valider')) . '</button></form><p><button type="button" id="camera" class="discret">' . h(t('camera')) . '</button></p>'
        . '<p id="camera-ko" class="du" hidden>' . h(t('camera_ko')) . '</p><video id="video" playsinline muted hidden></video>';
    page(t('scanner'), $c, ['assets/jsQR.js', 'assets/scan.js']);
}

function page_formules(): void
{
    $l = Bd::tous('SELECT * FROM {formules} ORDER BY actif DESC, nom');
    page(t('formules'), table(['formule', 'jours', 'seances', 'prix', ''], array_map(fn($f) => [h($f['nom']), (int) $f['jours'], $f['seances'] === null ? '∞' : (int) $f['seances'], ltr(da((int) $f['prix'])),
        form('formule_etat') . '<input type="hidden" name="id" value="' . (int) $f['id'] . '"><button class="discret">' . h(t($f['actif'] ? 'desactiver' : 'activer')) . '</button></form>'], $l))
        . '<section class="carte">' . form('formule', 'class="grille"') . champ('nom', 'formule', 'type="text" required') . champ('jours', 'jours', 'type="number" min="1" max="1100" required')
        . champ('seances', 'seances', 'type="number" min="1" max="1000"') . champ('prix', 'prix', 'type="text" inputmode="decimal" required') . '<button>' . h(t('ajouter')) . '</button></form></section>');
}

function page_reglages(): void
{
    $publics = ['H' => t('homme'), 'F' => t('femme'), 'T' => t('tous')];
    $jours = [];
    foreach ([6, 0, 1, 2, 3, 4, 5] as $j) $jours[$j] = t('j' . $j);
    $retirer = fn($c) => form('creneau_retirer') . '<input type="hidden" name="id" value="' . (int) $c['id'] . '"><button class="discret">' . h(t('retirer')) . '</button></form>';
    $cr = Bd::tous('SELECT * FROM {creneaux} ORDER BY (jour+1)%7, debut');
    $comptes = Bd::tous('SELECT * FROM {utilisateurs} ORDER BY nom');
    page(t('reglages'),
        '<section class="carte">' . form('impaye', 'class="ligne"') . liste('impaye', 'si_impaye', ['avertir' => t('avertir'), 'bloquer' => t('bloquer')], $GLOBALS['club']['impaye']) . '<button>' . h(t('enregistrer')) . '</button></form></section>'
        . '<h2>' . h(t('creneaux')) . '</h2><p class="vide">' . h(t('creneaux_aide')) . '</p>'
        . table(['jour', 'du', 'au', 'public', ''], array_map(fn($c) => [h(t('j' . $c['jour'])), ltr(substr($c['debut'], 0, 5)), ltr(substr($c['fin'], 0, 5)), h($publics[$c['public']]), $retirer($c)], $cr))
        . '<section class="carte">' . form('creneau', 'class="grille"') . liste('jour', 'jour', $jours) . champ('debut', 'du', 'type="time" required') . champ('fin', 'au', 'type="time" required')
        . liste('public', 'public', $publics) . '<button>' . h(t('ajouter')) . '</button></form></section>'
        . '<h2>' . h(t('utilisateurs')) . '</h2>' . table(['nom', 'identifiant', 'role', ''], array_map(fn($u) => [h($u['nom']), ltr($u['identifiant']), h(t(['gerant' => 'gerant', 'coach' => 'coach'][$u['role']] ?? 'agent_accueil')),
            $u['id'] == $GLOBALS['moi']['id'] ? '' : form('compte_etat') . '<input type="hidden" name="id" value="' . (int) $u['id'] . '"><button class="discret">' . h(t($u['actif'] ? 'desactiver' : 'activer')) . '</button></form>'], $comptes))
        . '<section class="carte">' . form('compte', 'class="grille"') . champ('nom', 'nom') . champ('identifiant', 'identifiant', 'type="text" required autocapitalize="none" autocomplete="off"')
        . champ('passe', 'passe', 'type="password" required minlength="8" autocomplete="new-password"') . liste('role', 'role', ['accueil' => t('agent_accueil'), 'coach' => t('coach'), 'gerant' => t('gerant')])
        . '<button>' . h(t('ajouter')) . '</button></form></section>'
        . ($GLOBALS['club']['code'] === 'demo' ? '' : '<h2>' . h(t('sauvegardes')) . '</h2>' . bloc_sauvegardes(strtoupper($GLOBALS['club']['code']), 'sv_')));
}

/** Page de l'adhérent, sans compte : le lien contient son jeton secret. */
function page_moi(): void
{
    $club = Bd::un('SELECT * FROM clubs WHERE code=?', [is_string($_GET['c'] ?? null) ? $_GET['c'] : '']);
    $m = null;
    if ($club && club_ouvert($club)) {
        choisir_club((int) $club['id']);
        $m = Bd::un('SELECT * FROM {adherents} WHERE jeton=?', [is_string($_GET['t'] ?? null) ? $_GET['t'] : '']);
    }
    $GLOBALS['moi'] = null;
    if ($m && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // Le jeton de l'adresse tient lieu de compte : on n'agit que pour cet adhérent.
        if (hash_equals(csrf(), poste('csrf', 64)) && etat_club($club) !== 'grace' && !restauration_en_cours()) {
            try {
                if (poste('a', 20) === 'moi_reserver') $_SESSION['msg'] = ['ok', reserver((int) poste('seance'), (int) $m['id'], true) ? 'ok' : 'en_attente'];
                elseif (poste('a', 20) === 'moi_annuler') { desinscrire((int) poste('seance'), (int) $m['id']); $_SESSION['msg'] = ['ok', 'ok']; }
            } catch (DomainException $e) { $_SESSION['msg'] = ['err', $e->getMessage()]; }
        }
        aller('moi', ['c' => $club['code'], 't' => $m['jeton']]);
    }
    if (!$m) { http_response_code(404); page(t('err_introuvable'), ''); return; }
    $GLOBALS['club'] = $club;
    $abos = Bd::tous('SELECT * FROM {abonnements} WHERE adherent_id=? AND fin>=? ORDER BY debut', [$m['id'], aujourdhui()]);
    $pres = Bd::tous("SELECT quand FROM {presences} WHERE adherent_id=? AND resultat<>'rouge' ORDER BY id DESC LIMIT 20", [$m['id']]);
    page($m['prenom'] . ' ' . $m['nom'], '<section class="carte qrcarte">' . qr_bloc($m['jeton']) . '</section>' . bloc_reservation($m) . '<h2>' . h(t('abonnements')) . '</h2>'
        . table(['formule', 'debut', 'fin', 'restantes', 'reste'], array_map(fn($a) => [h($a['formule']), ltr(jour_fr($a['debut'])), ltr(jour_fr($a['fin'])),
            $a['restantes'] === null ? '∞' : (int) $a['restantes'], ltr(da($a['prix'] - paye((int) $a['id'])))], $abos))
        . '<h2>' . h(t('mes_presences')) . '</h2>' . table(['date'], array_map(fn($p) => [ltr(date('d/m/Y H:i', strtotime($p['quand'])))], $pres)),
        ['assets/qrcode.js', 'assets/qr.js']);
}
