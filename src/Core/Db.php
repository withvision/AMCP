<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

use PDO;
use PDOStatement;

final class Db
{
    private static ?PDO $pdo = null;

    public static function connect(?array $cfg = null): PDO
    {
        if ($cfg === null && self::$pdo) return self::$pdo;
        $c = $cfg ?? (array)Config::get('db', []);
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'] ?? 'localhost', (int)($c['port'] ?? 3306), $c['name'] ?? '', $c['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        if ($cfg === null) self::$pdo = $pdo;
        return $pdo;
    }

    /** For tests: inject any PDO. */
    public static function set(PDO $pdo): void { self::$pdo = $pdo; }

    public static function pdo(): PDO { return self::connect(); }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }
    public static function all(string $sql, array $params = []): array { return self::q($sql, $params)->fetchAll(); }
    public static function one(string $sql, array $params = []): ?array { $r = self::q($sql, $params)->fetch(); return $r === false ? null : $r; }
    public static function val(string $sql, array $params = []): mixed { $r = self::q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }
    public static function exec(string $sql, array $params = []): int { return self::q($sql, $params)->rowCount(); }
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::q($sql, array_values($data));
        return (int)self::pdo()->lastInsertId();
    }
    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
        return self::exec("UPDATE $table SET $set WHERE $where", [...array_values($data), ...$params]);
    }
}
