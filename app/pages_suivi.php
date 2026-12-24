<?php
function message_rappel(array $r, string $club): string
{
    $v = ['{prenom}' => $r['prenom'], '{club}' => $club, '{fin}' => jour_fr($r['fin']), '{reste}' => da((int) $r['reste_du']), '{seances}' => (string) $r['restantes']];
    return strtr(t('msg_' . $r['type']), $v);
}

function page_rappels(): void
{
    $lignes = [];
    foreach (rappels_du_jour() as $r) {
        $texte = message_rappel($r, $GLOBALS['club']['nom']);
        $n = numero_international($r['telephone']);
        $envoi = $n ? '<a href="https://wa.me/' . h($n) . '?text=' . h(rawurlencode($texte)) . '" target="_blank" rel="noopener">WhatsApp</a> · <a href="sms:+' . h($n) . '?body=' . h(rawurlencode($texte)) . '">SMS</a>' : h(t('sans_numero'));
        $lignes[] = [lien_adherent($r) . '<br>' . h(t('rp_' . $r['type'])) . ($r['type'] === 'impaye' ? ' : ' . ltr(da((int) $r['reste_du'])) : ($r['type'] === 'fin' ? ' : ' . ltr(jour_fr($r['fin'])) : '')),
            $envoi, form('relance') . '<input type="hidden" name="abonnement" value="' . (int) $r['abo'] . '"><input type="hidden" name="type" value="' . h($r['type']) . '"><button class="discret">' . h(t('fait')) . '</button></form>'];
    }
    page(t('rappels'), '<p class="vide">' . h(t('rappels_aide')) . '</p>' . table(['nom', 'envoyer', ''], $lignes));
}

function page_stats(): void
{
    $jours = ($_GET['jours'] ?? '') === '90' ? 90 : 30;
    $s = statistiques($jours);
    $max = max(1, ...$s['heures']);
    $barres = '';
    foreach ($s['heures'] as $heure => $n) if ($n) $barres .= '<tr><td>' . ltr(sprintf('%02d h', $heure)) . '</td><td class="large"><span class="barre" style="width:' . round($n * 100 / $max) . '%"></span></td><td>' . $n . '</td></tr>';
    $recettes = [];
    foreach ($s['recettes'] as $mode => $v) $recettes[] = [h(t($mode)), ltr(da($v))];
    $c = '<p class="ligne"><a href="' . url('stats', ['jours' => 30]) . '">' . h(t('j30')) . '</a> <a href="' . url('stats', ['jours' => 90]) . '">' . h(t('j90')) . '</a> <b>' . h(t($jours === 90 ? 'j90' : 'j30')) . '</b></p>'
        . '<div class="carte chiffre"><span>' . h(t('renouvellement')) . '</span><b>' . ($s['termines'] ? ltr(round($s['renouveles'] * 100 / $s['termines']) . ' %') : '—') . '</b><small>' . ltr($s['renouveles'] . ' / ' . $s['termines']) . '</small></div>'
        . '<h2>' . h(t('affluence')) . '</h2>' . ($barres ? '<table>' . $barres . '</table>' : '<p class="vide">' . h(t('rien')) . '</p>')
        . '<h2>' . h(t('recettes')) . '</h2>' . table(['mode', 'total'], $recettes)
        . '<p class="ligne">' . form('export') . '<input type="hidden" name="quoi" value="adherents"><button class="discret">' . h(t('export_adherents')) . '</button></form>'
        . form('export') . '<input type="hidden" name="quoi" value="recus"><button class="discret">' . h(t('export_recus')) . '</button></form></p>';
    page(t('stats'), $c);
}

function action_suivi(string $a): void
{
    if ($a === 'relance') {
        $type = poste('type', 8);
        if (!in_array($type, ['fin', 'seances', 'impaye'], true) || !Bd::val('SELECT COUNT(*) FROM {abonnements} WHERE id=?', [(int) poste('abonnement')])) throw new DomainException('err_introuvable');
        Bd::inserer('rappels', ['abonnement_id' => (int) poste('abonnement'), 'type' => $type, 'quand' => date('Y-m-d H:i:s'), 'auteur' => $GLOBALS['moi']['nom']]);
        $_SESSION['msg'] = ['ok', 'ok'];
        aller('rappels');
    }
    if ($a === 'export') {
        gerant_seul();
        $recus = poste('quoi', 10) === 'recus';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nadi-' . ($recus ? 'recus' : 'adherents') . '-' . aujourdhui() . '.csv"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        if ($recus) {
            ligne_csv($f, [t('numero'), t('date'), t('nom'), t('prenom'), t('montant'), t('mode'), t('agent'), t('annule')]);
            foreach (Bd::tous('SELECT r.*, m.nom, m.prenom FROM {recus} r JOIN {abonnements} a ON a.id=r.abonnement_id JOIN {adherents} m ON m.id=a.adherent_id ORDER BY r.id') as $r) {
                ligne_csv($f, [$r['annee'] . '-' . $r['numero'], $r['quand'], $r['nom'], $r['prenom'], number_format($r['montant'] / 100, 2, ',', ''), t($r['mode']), $r['auteur'], (string) $r['motif']]);
            }
        } else {
            ligne_csv($f, [t('numero'), t('nom'), t('prenom'), t('sexe'), t('naissance'), t('telephone'), t('responsable')]);
            foreach (Bd::tous('SELECT * FROM {adherents} ORDER BY id') as $m) ligne_csv($f, [$m['id'], $m['nom'], $m['prenom'], $m['sexe'], (string) $m['naissance'], $m['telephone'], $m['responsable']]);
        }
        exit;
    }
}
