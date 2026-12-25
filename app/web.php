<?php
// Panne imprévue : un message utile au lieu d'une page vide. Seul le numéro d'erreur MySQL est montré, jamais le détail.
set_exception_handler(function (Throwable $e): void {
    error_log('Nadi : ' . $e);
    if (!headers_sent()) {
        http_response_code($e instanceof PDOException ? 503 : 500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    $code = $e instanceof PDOException ? (int) ($e->errorInfo[1] ?? $e->getCode()) : 0;
    echo $e instanceof PDOException ? "Base de données indisponible (erreur $code)." : 'Erreur interne.';
});
require __DIR__ . '/metier.php';
require __DIR__ . '/i18n.php';
require __DIR__ . '/demo.php';
require __DIR__ . '/editeur.php';
require __DIR__ . '/aide.php';
require __DIR__ . '/cours.php';
require __DIR__ . '/pages_cours.php';
require __DIR__ . '/suivi.php';
require __DIR__ . '/pages_suivi.php';
date_default_timezone_set('Africa/Algiers');

$chemin = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (str_contains($chemin, '/jawla-admin/v1/')) {
    require __DIR__ . '/jawla.php';
    jd_repondre($chemin, !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}

header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self' https://naim.jawladev.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('nadi');
session_set_cookie_params(['httponly' => true, 'secure' => $https, 'samesite' => 'Lax', 'path' => '/']);
session_start();

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function da(int $c): string { return number_format($c / 100, $c % 100 ? 2 : 0, ',', ' ') . ' ' . (langue() === 'ar' ? 'دج' : 'DA'); }
function jour_fr(string $d): string { return date('d/m/Y', strtotime($d)); }
function ltr(string $s): string { return '<bdi dir="ltr">' . h($s) . '</bdi>'; }
function poste(string $k, int $max = 200): string { return mb_substr(trim(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''), 0, $max); }
function date_saisie(string $k): ?string
{
    $d = poste($k, 10);
    if ($d === '') return null;
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    if (!$x || $x->format('Y-m-d') !== $d) throw new DomainException('err_dates');
    return $d;
}
function url(string $p, array $q = []): string { return 'index.php?' . http_build_query(['p' => $p] + $q); }
function aller(string $p, array $q = []): void { header('Location: ' . url($p, $q), true, 303); exit; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
/** Début d'un formulaire : jeton CSRF et action. */
function form(string $action, string $attr = ''): string
{
    return "<form method=\"post\" $attr><input type=\"hidden\" name=\"csrf\" value=\"" . csrf() . '"><input type="hidden" name="a" value="' . h($action) . '">';
}
function champ(string $nom, string $libelle, string $attr = 'type="text"', string $valeur = ''): string
{
    return '<label>' . h(t($libelle)) . "<input name=\"$nom\" value=\"" . h($valeur) . "\" $attr></label>";
}
function liste(string $nom, string $libelle, array $options, string $choix = ''): string
{
    $o = '';
    foreach ($options as $v => $l) $o .= '<option value="' . h($v) . '"' . ((string) $v === $choix ? ' selected' : '') . '>' . h($l) . '</option>';
    return '<label>' . h(t($libelle)) . "<select name=\"$nom\">$o</select></label>";
}
function table(array $entetes, array $lignes): string
{
    if (!$lignes) return '<p class="vide">' . h(t('rien')) . '</p>';
    $r = '<div class="defile" tabindex="0"><table><thead><tr>';
    foreach ($entetes as $e) $r .= '<th>' . ($e === '' ? '' : h(t($e))) . '</th>';
    $r .= '</tr></thead><tbody>';
    foreach ($lignes as $l) $r .= '<tr><td>' . implode('</td><td>', $l) . '</td></tr>';
    return $r . '</tbody></table></div>';
}
function lien_adherent(array $m): string
{
    return '<a href="' . h(url('adherent', ['id' => $m['id']])) . '">' . '<bdi>' . h($m['nom'] . ' ' . $m['prenom']) . '</bdi></a>';
}

function mot_de_passe(): string { return is_string($_POST['passe'] ?? null) ? $_POST['passe'] : ''; }
function trop_d_essais(string $cle): bool
{
    Bd::pdo()->prepare('DELETE FROM tentatives WHERE quand<?')->execute([date('Y-m-d H:i:s', time() - 900)]);
    $q = Bd::pdo()->prepare('SELECT COUNT(*) FROM tentatives WHERE cle=?');
    $q->execute([$cle]);
    return $q->fetchColumn() >= 8;
}
function noter_essai(string $cle): void { Bd::pdo()->prepare('INSERT INTO tentatives VALUES (?,?)')->execute([$cle, date('Y-m-d H:i:s')]); }

function page(string $titre, string $corps, array $scripts = []): void
{
    $l = langue();
    $version = json_decode(file_get_contents($_SERVER['DOCUMENT_ROOT'] . '/version.json') ?: '{}', true)['version'] ?? '';
    $menu = '';
    if (!empty($GLOBALS['moi'])) {
        $pages = $GLOBALS['moi']['role'] === 'coach' ? ['planning'] : ['accueil', 'scanner', 'adherents', 'caisse', 'planning', 'rappels'];
        if ($GLOBALS['moi']['role'] === 'gerant') array_push($pages, 'stats', 'formules', 'reglages');
        foreach ($pages as $p) $menu .= '<a href="' . url($p) . '"' . (($_GET['p'] ?? 'accueil') === $p ? ' aria-current="page"' : '') . '>' . h(t($p)) . '</a>';
        $menu = '<nav>' . $menu . '</nav>' . form('sortir', 'class="sortie"') . '<button class="discret">' . h(t('deconnexion')) . '</button></form>';
    }
    $msg = $_SESSION['msg'] ?? null;
    unset($_SESSION['msg']);
    echo '<!doctype html><html lang="' . $l . '" dir="' . ($l === 'ar' ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="theme-color" content="#12283f">'
        . '<title>' . h($titre) . ' · ' . h(t('app')) . '</title><link rel="manifest" href="manifest.json"><link rel="apple-touch-icon" href="apple-touch-icon.png">'
        . '<link rel="icon" href="icon-192.png"><link rel="stylesheet" href="themedynamique.css"><link rel="stylesheet" href="assets/app.css"></head><body data-version="' . h($version) . '" data-ecran="' . (empty($GLOBALS['moi']) ? 'accueil' : 'travail') . '">'
        . '<header><img src="icon-192.png" alt="" width="32" height="32"><strong>' . h($GLOBALS['club']['nom'] ?? t('app')) . '</strong><span id="installer"></span><a href="' . url('aide') . '">' . h(t('aide')) . '</a>' . $menu . '</header><main>'
        . ($msg ? '<p class="msg ' . h($msg[0]) . '" role="status">' . h(t($msg[1])) . '</p>' : '')
        . '<h1>' . h($titre) . '</h1>' . $corps . '</main><div id="pied"></div>';
    foreach (array_merge(['basdepage.js', 'boutoninstaller.js', 'themedynamique.js', 'naim.js', 'assets/app.js'], $scripts) as $s) echo '<script src="' . $s . '"></script>';
    echo '</body></html>';
}

require __DIR__ . '/pages.php';
router($https);
