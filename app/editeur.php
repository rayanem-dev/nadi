<?php
/** Console de l'éditeur : clubs, licences, sauvegardes. Elle ne montre aucune donnée métier d'un club. */
require_once __DIR__ . '/sauvegarde.php';

function editeur_courant(): ?array
{
    if (empty($_SESSION['editeur'])) return null;
    return Bd::un('SELECT id, identifiant FROM editeurs WHERE id=?', [$_SESSION['editeur']]);
}

function connexion_editeur(): void
{
    $ident = poste('identifiant', 60);
    $cle = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|editeur');
    if (trop_d_essais($cle)) { $_SESSION['msg'] = ['err', 'err_essais']; return; }
    $u = Bd::un('SELECT * FROM editeurs WHERE identifiant=?', [$ident]);
    if ($u && password_verify(mot_de_passe(), $u['passe'])) { session_regenerate_id(true); $_SESSION = ['editeur' => (int) $u['id']]; return; }
    noter_essai($cle);
    $_SESSION['msg'] = ['err', 'err_identifiants'];
}

function action_editeur(string $a, array $u): void
{
    $qui = $u['identifiant'];
    switch ($a) {
        case 'sortir': $_SESSION = []; session_regenerate_id(true); break;
        case 'ed_club':
            try { $id = creer_club(strtolower(poste('club', 40)), poste('nom', 120), poste('identifiant', 60), mot_de_passe()); }
            catch (InvalidArgumentException | PDOException $e) { throw new DomainException('err_champs'); }
            journal_editeur($qui, 'creer_club', strtolower(poste('club', 40)));
            break;
        case 'ed_licence':
            $d = ['action' => poste('action', 20)];
            if ($d['action'] === 'prolonger') $d['jours'] = (int) poste('jours', 5);
            try { action_licence((int) poste('id'), $d, $qui); } catch (DomainException $e) { throw new DomainException('err_champs'); }
            break;
        case 'ed_sauvegarde': Sauvegardes::creer(poste('espace', 40), 'manuelle', $qui); break;
        case 'ed_telecharger': envoyer_fichier(Sauvegardes::fichier(poste('id', 40), poste('espace', 40)));
        case 'ed_restaurer': Sauvegardes::restaurer(poste('id', 40), poste('espace', 40), poste('confirme', 120), $qui); break;
    }
    $_SESSION['msg'] = ['ok', 'ok'];
    aller('editeur');
}

function page_editeur(?array $u): void
{
    if (!$u) {
        page(t('editeur'), '<div class="carte etroite">' . form('ed_connexion') . champ('identifiant', 'identifiant', 'type="text" required autocomplete="username"')
            . champ('passe', 'passe', 'type="password" required autocomplete="current-password"') . '<button>' . h(t('connexion')) . '</button></form></div>');
        return;
    }
    $lignes = [];
    foreach (liste_clubs() as $c) {
        $id = '<input type="hidden" name="id" value="' . (int) $c['id'] . '">';
        $actes = form('ed_licence', 'class="ligne"') . $id . '<input type="hidden" name="action" value="prolonger">' . champ('jours', 'jours', 'type="number" min="1" max="1100" required', '30') . '<button>' . h(t('prolonger')) . '</button></form>'
            . form('ed_licence') . $id . '<input type="hidden" name="action" value="' . ($c['statut'] === 'suspendu' ? 'reactiver' : 'suspendre') . '"><button class="discret">' . h(t($c['statut'] === 'suspendu' ? 'activer' : 'suspendre')) . '</button></form>';
        $lignes[] = ['<bdi>' . h($c['nom']) . '</bdi><br>' . ltr($c['code']), h(t('etat_' . etat_club($c))), $c['licence_fin'] ? ltr(jour_fr($c['licence_fin'])) : '∞', $actes];
    }
    page(t('editeur'), form('sortir') . '<button class="discret">' . h(t('deconnexion')) . '</button></form>'
        . table(['nom', 'etat', 'fin', ''], $lignes)
        . '<details class="carte"><summary>' . h(t('nouveau_club')) . '</summary>' . form('ed_club', 'class="grille"') . champ('nom', 'nom', 'type="text" required') . champ('club', 'club', 'type="text" required pattern="[a-z0-9\-]{2,40}" dir="ltr"')
        . champ('identifiant', 'identifiant', 'type="text" required autocomplete="off"') . champ('passe', 'passe', 'type="password" required minlength="8" autocomplete="new-password"') . '<button>' . h(t('ajouter')) . '</button></form></details>'
        . '<h2>' . h(t('sauvegardes')) . '</h2>' . bloc_sauvegardes(null, 'ed_'), []);
}

function envoyer_fichier(array $f): never
{
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $f['nom'] . '"');
    echo base64_decode($f['base64']);
    exit;
}

/** Liste et actions : $espace = null pour l'éditeur (tous les espaces), sinon le seul espace du club. */
function bloc_sauvegardes(?string $espace, string $pre): string
{
    $choix = [];
    foreach (Sauvegardes::espaces() as $k => $e) if ($espace === null || $espace === $k) $choix[$k] = $e['nom'];
    $html = form($pre . 'sauvegarde', 'class="ligne"') . ($espace === null ? liste('espace', 'espace', $choix) : '<input type="hidden" name="espace" value="' . h($espace) . '">') . '<button>' . h(t('sauvegarder')) . '</button></form>';
    $lignes = [];
    foreach (array_slice(Sauvegardes::lister($espace), 0, 60) as $s) {
        $cache = '<input type="hidden" name="id" value="' . h($s['id']) . '"><input type="hidden" name="espace" value="' . h($s['espace']) . '">';
        $lignes[] = [ltr(date('d/m/Y H:i', strtotime($s['date']))), h($choix[$s['espace']] ?? $s['espace']) . '<br>' . h(t('sv_' . $s['type'])),
            form($pre . 'telecharger') . $cache . '<button class="discret">' . h(t('telecharger')) . '</button></form>'
            . '<details><summary>' . h(t('restaurer')) . '</summary>' . form($pre . 'restaurer') . $cache . champ('confirme', 'retaper', 'type="text" required autocomplete="off"') . '<button class="danger">' . h(t('restaurer')) . '</button></form></details>'];
    }
    return $html . table(['date', 'espace', ''], $lignes);
}
