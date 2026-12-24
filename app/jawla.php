<?php
/** Routes /jawla-admin/v1/… de la console JawlaDev (docs/reference/API-ADMIN-APPS.md). Pas de session ; la seule porte est la signature. */
require_once __DIR__ . '/sauvegarde.php';

function jd_sortie(int $code, array $corps): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jd_client(array $c): array
{
    $etat = etat_club($c);
    $n = (int) Bd::pdo()->query('SELECT COUNT(*) FROM c' . (int) $c['id'] . '_utilisateurs WHERE actif=1')->fetchColumn();
    return ['id' => (string) $c['id'], 'nom' => $c['nom'], 'contact_email' => $c['contact_email'],
        'licence' => ['type' => $c['licence_type'], 'debut' => $c['licence_debut'], 'fin' => $c['licence_fin'], 'statut' => $etat],
        'utilisateurs' => $n, 'limite_utilisateurs' => $c['limite_utilisateurs'] === null ? null : (int) $c['limite_utilisateurs'], 'modules' => null,
        'cree' => substr($c['cree'], 0, 10), 'derniere_connexion' => $c['derniere_connexion'] ? date('c', strtotime($c['derniere_connexion'])) : null];
}

function jd_repondre(string $chemin, bool $https): never
{
    schema_central();
    $pdo = Bd::pdo();
    if (!$https && !Bd::config('http_test')) jd_sortie(403, ['ok' => false, 'err' => 'https']);
    // Lien de téléchargement à usage unique : le jeton tient lieu de signature.
    if (preg_match('#/jawla-admin/v1/telechargement/([a-f0-9]{32})$#', $chemin, $m)) {
        $f = Sauvegardes::fichierParJeton($m[1]);
        if (!$f) jd_sortie(404, ['ok' => false, 'err' => 'introuvable']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $f['nom'] . '"');
        header('Cache-Control: no-store');
        echo $f['octets'];
        exit;
    }
    // 30 appels par minute et par adresse, refusés compris.
    $ip = hash('sha256', 'jawla|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $pdo->prepare('INSERT INTO tentatives VALUES (?,?)')->execute([$ip, date('Y-m-d H:i:s')]);
    $q = $pdo->prepare('SELECT COUNT(*) FROM tentatives WHERE cle=? AND quand>?');
    $q->execute([$ip, date('Y-m-d H:i:s', time() - 60)]);
    if ($q->fetchColumn() > 30) jd_sortie(429, ['ok' => false, 'err' => 'debit']);

    $cle = Bd::config('jawla_admin_key') ?: (string) getenv('JAWLA_ADMIN_KEY');
    if (strlen($cle) < 32) jd_sortie(503, ['ok' => false, 'err' => 'non_configure']);
    $methode = $_SERVER['REQUEST_METHOD'];
    $corps = (string) file_get_contents('php://input');
    $t = (int) ($_SERVER['HTTP_X_JD_TIME'] ?? 0);
    $nonce = (string) ($_SERVER['HTTP_X_JD_NONCE'] ?? '');
    $sig = hash_hmac('sha256', "$methode\n$chemin\n$t\n$nonce\n" . hash('sha256', $corps), $cle);
    if (abs(time() - $t) > 120 || !preg_match('/^[a-f0-9]{16,64}$/', $nonce) || !hash_equals($sig, (string) ($_SERVER['HTTP_X_JD_SIG'] ?? ''))) jd_sortie(401, ['ok' => false, 'err' => 'auth']);
    $pdo->prepare('DELETE FROM jawla_nonces WHERE quand<?')->execute([time() - 300]);
    try { $pdo->prepare('INSERT INTO jawla_nonces VALUES (?,?)')->execute([$nonce, time()]); }
    catch (PDOException $e) { jd_sortie(401, ['ok' => false, 'err' => 'auth']); }

    if (!preg_match('#/jawla-admin/v1/(ping|clients|evaluation|licence|sauvegardes|sauvegarde|restauration)(?:/(S\d{14}[a-f0-9]{8})/fichier)?/?$#', $chemin, $m)) jd_sortie(404, ['ok' => false, 'err' => 'route']);
    $route = $m[1];
    $fichier = $m[2] ?? '';
    if ($fichier !== '' && $route !== 'sauvegardes') jd_sortie(404, ['ok' => false, 'err' => 'route']);
    $ecrit = in_array($route, ['evaluation', 'licence', 'sauvegarde', 'restauration'], true);
    if (($methode === 'POST') !== $ecrit || !in_array($methode, ['GET', 'POST'], true)) jd_sortie(404, ['ok' => false, 'err' => 'route']);
    $app = ['api' => 1, 'app' => 'nadi', 'version' => Sauvegardes::version()];

    if (!$ecrit) {
        if ($route === 'ping') jd_sortie(200, $app + ['ok' => true]);
        if ($route === 'clients') jd_sortie(200, $app + ['generated' => date('c'), 'clients' => array_map('jd_client', liste_clubs())]);
        if ($fichier !== '') {
            try { jd_sortie(200, ['ok' => true] + Sauvegardes::lienFichier($fichier)); }
            catch (SauvegardesErreur $e) { jd_sortie(404, ['ok' => false, 'err' => 'introuvable']); }
        }
        jd_sortie(200, $app + ['sauvegardes' => Sauvegardes::lister(), 'derniere_ok' => Sauvegardes::derniereOk(), 'prochaine' => Sauvegardes::prochaine()]);
    }

    $idem = (string) ($_SERVER['HTTP_X_JD_IDEM'] ?? '');
    if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) jd_sortie(400, ['ok' => false, 'err' => 'idem']);
    $b = json_decode($corps, true);
    if (!is_array($b)) jd_sortie(400, ['ok' => false, 'err' => 'corps']);
    // Verrou par action : deux appels simultanés ne la font pas deux fois.
    $v = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $v->execute(['jd_' . substr($idem, 0, 50)]);
    $q = $pdo->prepare('SELECT code, reponse FROM jawla_idem WHERE cle=?');
    $q->execute([$idem]);
    if ($deja = $q->fetch()) jd_sortie((int) $deja['code'], json_decode($deja['reponse'], true));
    $texte = fn(string $k) => is_string($b[$k] ?? null) || is_int($b[$k] ?? null) ? (string) $b[$k] : '';
    try {
        if ($route === 'evaluation') {
            $r = creer_evaluation($texte('nom'), $texte('contact_email'), (int) $texte('jours'), 'console');
            envoyer_invitation($texte('contact_email'), $r['code'], $r['lien']);
            $rep = ['ok' => true, 'client' => jd_client(club_par_id($r['id']))];
        } elseif ($route === 'licence') {
            $rep = ['ok' => true, 'client' => jd_client(action_licence((int) $texte('id'), $b, 'console'))];
        } elseif ($route === 'sauvegarde') {
            $esp = strtoupper($texte('espace'));
            $tous = $esp === 'TOUS';
            if (!$tous && !isset(Sauvegardes::espaces()[$esp])) throw new DomainException('client');
            $type = $texte('type') === 'manuelle' ? 'manuelle' : 'auto';
            $faites = $echecs = [];
            foreach ($tous ? array_keys(Sauvegardes::espaces()) : [$esp] as $c) {
                try { $faites[] = Sauvegardes::creer((string) $c, $type, 'console'); }
                catch (Throwable $e) { error_log('sauvegarde ' . $c . ' : ' . $e->getMessage()); $echecs[] = ['espace' => $c, 'err' => 'echec']; }
            }
            if (!$faites) jd_sortie(500, ['ok' => false, 'err' => 'echec']);
            $rep = ['ok' => true, 'sauvegardes' => $faites, 'echecs' => $echecs];
        } else {
            $rep = ['ok' => true, 'restauration' => Sauvegardes::restaurer($texte('id'), strtoupper($texte('espace')), $texte('confirme'), 'console')];
        }
        $code = 200;
    } catch (DomainException $e) {
        $code = ['corps' => 400, 'client' => 404, 'etat' => 409][$e->getMessage()] ?? 422;
        $rep = ['ok' => false, 'err' => $e->getMessage()];
    } catch (SauvegardesErreur $e) {
        $code = ['INTROUVABLE' => 404, 'CONFIRMATION' => 422, 'ESPACE' => 409, 'SCHEMA' => 409][$e->errCode] ?? 422;
        $rep = ['ok' => false, 'err' => strtolower($e->errCode)];
    }
    $pdo->prepare('INSERT INTO jawla_idem VALUES (?,?,?,?)')->execute([$idem, $code, json_encode($rep), date('Y-m-d H:i:s')]);
    journal_editeur('console', 'api_' . $route, '', "code $code");
    jd_sortie($code, $rep);
}

/** Invitation : un lien pour choisir le mot de passe, jamais le mot de passe. */
function envoyer_invitation(string $email, string $code, string $lien): void
{
    $sujet = '=?UTF-8?B?' . base64_encode('Nadi : votre évaluation gratuite / تقييمك المجاني') . '?=';
    $texte = "Bonjour,\n\nVotre espace Nadi est prêt. Code du club : $code\nChoisissez votre mot de passe (lien valable 72 h) :\n$lien\n\nمرحبا، فضاؤك في نادي جاهز. اختر كلمة السر عبر الرابط أعلاه.\n";
    if (!@mail($email, $sujet, $texte, "From: Nadi <nadi@jawladev.com>\r\nContent-Type: text/plain; charset=utf-8")) error_log("invitation non envoyée pour le club $code");
}
