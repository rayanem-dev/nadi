<?php
/** Accès à la base. Chaque club a ses propres tables, préfixées c<id>_ (écrites « {nom} » dans les requêtes). */
final class Bd
{
    public static string $prefixe = '';

    /** config.local.php sur le serveur, sinon variables NADI_<CLÉ>. */
    public static function config(string $cle): string
    {
        static $c;
        if ($c === null) {
            $fichier = getenv('NADI_CONFIG') ?: __DIR__ . '/config.local.php';
            $c = is_file($fichier) ? require $fichier : [];
        }
        return (string) ($c[$cle] ?? (getenv('NADI_' . strtoupper($cle)) ?: ''));
    }

    public static function pdo(): PDO
    {
        static $pdo;
        if ($pdo) return $pdo;
        $c = ['dsn' => self::config('dsn'), 'user' => self::config('user'), 'pass' => self::config('pass')];
        return $pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    public static function q(string $sql, array $p = []): PDOStatement
    {
        $sql = preg_replace('/\{(\w+)\}/', self::$prefixe . '$1', $sql);
        $s = self::pdo()->prepare($sql);
        $s->execute($p);
        return $s;
    }
    public static function un(string $sql, array $p = []): ?array { return self::q($sql, $p)->fetch() ?: null; }
    public static function tous(string $sql, array $p = []): array { return self::q($sql, $p)->fetchAll(); }
    public static function val(string $sql, array $p = []) { return self::q($sql, $p)->fetchColumn(); }
    public static function inserer(string $table, array $d): int
    {
        self::q("INSERT INTO {{$table}} (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
        return (int) self::pdo()->lastInsertId();
    }
    public static function transaction(callable $f)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try { $r = $f(); $pdo->commit(); return $r; }
        catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    }
}
