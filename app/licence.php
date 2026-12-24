<?php
/** Licences des clubs et actions de l'éditeur (console locale et console JawlaDev). */
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/metier.php';

const JOURS_GRACE = 7;

/** actif | essai | grace (lecture seule) | suspendu | expire */
function etat_club(array $c): string
{
    if ($c['statut'] === 'suspendu') return 'suspendu';
    if (!$c['licence_fin'] || $c['licence_fin'] >= aujourdhui()) return $c['statut'];
    return aujourdhui() <= plus_jours($c['licence_fin'], JOURS_GRACE) ? 'grace' : 'expire';
}
function club_ouvert(array $c): bool { return !in_array(etat_club($c), ['suspendu', 'expire'], true); }

function journal_editeur(string $auteur, string $action, string $club = '', string $detail = ''): void
{
    Bd::pdo()->prepare('INSERT INTO journal_editeur (quand, auteur, action, club, detail) VALUES (?,?,?,?,?)')
        ->execute([date('Y-m-d H:i:s'), mb_substr($auteur, 0, 60), $action, $club, mb_substr($detail, 0, 200)]);
}

function club_par_id(int $id): ?array { $p = Bd::$prefixe; Bd::$prefixe = ''; $c = Bd::un('SELECT * FROM clubs WHERE id=?', [$id]); Bd::$prefixe = $p; return $c; }

/** Actions du contrat v2. DomainException : 'corps' (400), 'client' (404), 'etat' (409), 'valeur' (422). */
function action_licence(int $id, array $d, string $auteur): array
{
    $c = club_par_id($id);
    if (!$c || $c['code'] === 'demo') throw new DomainException('client');
    $date = fn($v) => is_string($v) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : throw new DomainException('valeur');
    $entier = fn($v, int $max) => is_int($v) && $v >= 1 && $v <= $max ? $v : throw new DomainException('valeur');
    $action = is_string($d['action'] ?? null) ? $d['action'] : '';
    switch ($action) {
        case 'prolonger':
            $de = $c['licence_fin'] && $c['licence_fin'] > aujourdhui() ? $c['licence_fin'] : aujourdhui();
            $maj = ['licence_fin' => plus_jours($de, $entier($d['jours'] ?? null, 1100))];
            break;
        case 'fin': $maj = ['licence_fin' => $date($d['date'] ?? null)]; break;
        case 'suspendre': $maj = ['statut' => 'suspendu']; break;
        case 'reactiver':
            if ($c['statut'] !== 'suspendu') throw new DomainException('etat');
            $maj = ['statut' => $c['licence_type'] === 'essai' ? 'essai' : 'actif'];
            break;
        case 'convertir':
            if ($c['licence_type'] !== 'essai') throw new DomainException('etat');
            $type = $d['type'] ?? '';
            if (!in_array($type, ['mensuel', 'annuel'], true)) throw new DomainException('valeur');
            $maj = ['licence_type' => $type, 'statut' => 'actif', 'licence_debut' => aujourdhui(), 'licence_fin' => $date($d['fin'] ?? null),
                'limite_utilisateurs' => isset($d['limite_utilisateurs']) ? $entier($d['limite_utilisateurs'], 100000) : null];
            break;
        default: throw new DomainException('corps');
    }
    $set = implode(',', array_map(fn($k) => "$k=?", array_keys($maj)));
    Bd::pdo()->prepare("UPDATE clubs SET $set WHERE id=?")->execute([...array_values($maj), $id]);
    journal_editeur($auteur, $action, $c['code'], json_encode($maj));
    return club_par_id($id);
}

/** Crée un club d'évaluation et un lien à usage unique pour choisir le mot de passe. */
function creer_evaluation(string $nom, string $email, int $jours, string $auteur): array
{
    $nom = trim($nom);
    if ($nom === '' || mb_strlen($nom) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 60 || $jours < 1 || $jours > 60) throw new DomainException('valeur');
    $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom))), '-');
    $base = substr(strlen($base) < 2 ? 'club' : $base, 0, 30);
    schema_central();
    $existe = Bd::pdo()->prepare('SELECT COUNT(*) FROM clubs WHERE code=?');
    for ($code = $base, $i = 2; ; $code = $base . '-' . $i++) {
        $existe->execute([$code]);
        if (!$existe->fetchColumn() && !in_array($code, ['admin', 'tous', 'demo'], true)) break;
    }
    $avant = Bd::$prefixe;
    $id = creer_club($code, $nom, $email, bin2hex(random_bytes(20)));
    Bd::$prefixe = $avant;
    Bd::pdo()->prepare("UPDATE clubs SET statut='essai', licence_type='essai', licence_debut=?, licence_fin=?, contact_email=? WHERE id=?")
        ->execute([aujourdhui(), plus_jours(aujourdhui(), $jours), $email, $id]);
    $jeton = bin2hex(random_bytes(32));
    Bd::pdo()->prepare('INSERT INTO liens_passe VALUES (?,?,(SELECT MIN(id) FROM c' . $id . '_utilisateurs),?)')
        ->execute([hash('sha256', $jeton), $id, date('Y-m-d H:i:s', time() + 72 * 3600)]);
    journal_editeur($auteur, 'evaluation', $code, "$jours jours");
    return ['id' => $id, 'code' => $code, 'lien' => rtrim(Bd::config('base_url'), '/') . '/index.php?p=passe&t=' . $jeton];
}

/** La démonstration n'est jamais un client. */
function liste_clubs(): array { return Bd::pdo()->query("SELECT * FROM clubs WHERE code<>'demo' ORDER BY nom LIMIT 2000")->fetchAll(); }

function creer_editeur(string $identifiant, string $passe): void
{
    schema_central();
    if ($identifiant === '' || strlen($passe) < 12) throw new InvalidArgumentException('mot de passe éditeur : 12 caractères au moins');
    Bd::pdo()->prepare('INSERT INTO editeurs (identifiant, passe) VALUES (?,?)')->execute([$identifiant, password_hash($passe, PASSWORD_DEFAULT)]);
}
