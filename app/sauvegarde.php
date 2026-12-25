<?php
/** Adaptateur de la brique « sauvegardes » (lib) : un espace par club, plus l'éditeur. La démonstration est exclue. */
require_once __DIR__ . '/licence.php';
require_once __DIR__ . '/Sauvegardes.php';

final class AdaptateurNadi implements SauvegardesHote
{
    private const TABLES = ['utilisateurs', 'adherents', 'formules', 'abonnements', 'gels', 'recus', 'compteurs', 'creneaux', 'presences', 'coachs', 'cours', 'seances', 'inscriptions', 'rappels'];

    public function application(): string { return 'nadi'; }
    public function version(): string { return (string) (json_decode((string) @file_get_contents(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/version.json'), true)['version'] ?? ''); }
    public function schema(): int { return 2; }

    public function espaces(): array
    {
        $o = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur']];
        foreach (liste_clubs() as $c) {
            $k = strtoupper($c['code']);
            $o[$k] = ['code' => $k, 'nom' => $c['nom'], 'prefixe' => 'c' . (int) $c['id'] . '_', 'portee' => 'espace', 'club' => (int) $c['id']];
        }
        return $o;
    }

    private function tables(array $e): array
    {
        return $e['portee'] === 'editeur' ? ['editeurs', 'journal_editeur'] : array_map(fn($t) => $e['prefixe'] . $t, self::TABLES);
    }

    public function exporter(array $e): array
    {
        $d = [];
        foreach ($this->tables($e) as $t) $d[substr($t, strlen($e['prefixe']))] = Bd::pdo()->query("SELECT * FROM `$t`")->fetchAll();
        if (isset($e['club'])) $d['impaye'] = club_par_id($e['club'])['impaye'];
        return ['tables' => $d];
    }

    /** Tout ou rien (transaction). Les numéros de reçu déjà émis ne sont jamais redistribués. */
    public function importer(array $e, array $contenu): array
    {
        $d = $contenu['tables'] ?? [];
        $pdo = Bd::pdo();
        $compteurs = isset($e['club']) ? $pdo->query("SELECT annee, dernier FROM `{$e['prefixe']}compteurs`")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        $pdo->beginTransaction();
        try {
            $n = 0;
            foreach ($this->tables($e) as $t) {
                $pdo->exec("DELETE FROM `$t`");
                foreach ($d[substr($t, strlen($e['prefixe']))] ?? [] as $l) {
                    $col = array_keys($l);
                    foreach ($col as $k) if (!preg_match('/^\w+$/', $k)) throw new SauvegardesErreur('Colonne inattendue');
                    $pdo->prepare("INSERT INTO `$t` (`" . implode('`,`', $col) . '`) VALUES (' . implode(',', array_fill(0, count($col), '?')) . ')')->execute(array_values($l));
                    $n++;
                }
            }
            foreach ($compteurs as $annee => $dernier) {
                $pdo->prepare("INSERT INTO `{$e['prefixe']}compteurs` (annee, dernier) VALUES (?,?) ON DUPLICATE KEY UPDATE dernier=GREATEST(dernier, VALUES(dernier))")->execute([$annee, $dernier]);
            }
            if (isset($e['club']) && in_array($d['impaye'] ?? '', ['avertir', 'bloquer'], true)) {
                $pdo->prepare('UPDATE clubs SET impaye=? WHERE id=?')->execute([$d['impaye'], $e['club']]);
            }
            $pdo->commit();
        } catch (Throwable $x) { $pdo->rollBack(); throw $x; }
        return ['lignes' => $n];
    }

    public function exclusif(callable $f)
    {
        $q = Bd::pdo()->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_restauration'), 10)")->fetchColumn();
        if (!$q) throw new SauvegardesErreur('Une autre restauration est en cours');
        try { return $f(); } finally { Bd::pdo()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_restauration'))")->fetchColumn(); }
    }

    public function nomsConfirmation(array $e): array { return [$e['nom']]; }
    public function dossierDonnees(): string
    {
        $d = Bd::config('donnees') ?: __DIR__ . '/donnees'; // dans le dossier protégé : son voisin peut être servi par le web
        if (!is_dir($d)) mkdir($d, 0750, true);
        return $d;
    }
    public function urlBase(): string
    {
        if (!Bd::config('base_url')) throw new SauvegardesErreur('base_url non configurée');
        return rtrim(Bd::config('base_url'), '/');
    }
    public function cleConfiguree(): string { return Bd::config('cle_sauvegarde'); }
}
Sauvegardes::hote(new AdaptateurNadi());

/** Vrai pendant une restauration : les écritures sont refusées. */
function restauration_en_cours(): bool { return (bool) Bd::pdo()->query("SELECT IS_USED_LOCK(CONCAT(DATABASE(), '_restauration'))")->fetchColumn(); }
