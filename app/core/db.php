<?php
/** Database access layer — PDO with prepared statements only (SRS 14.3). */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute(array_values($params) === $params ? $params : $params);
    return $st;
}

function one(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

/** Quote an identifier from a trusted whitelist (table/column names are never user input). */
function qi(string $name): string
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) throw new InvalidArgumentException('Bad identifier');
    return '`' . $name . '`';
}

function insert(string $table, array $data): int
{
    $cols = array_map('qi', array_keys($data));
    $ph = implode(',', array_fill(0, count($data), '?'));
    q('INSERT INTO ' . qi($table) . ' (' . implode(',', $cols) . ') VALUES (' . $ph . ')', array_values($data));
    return (int) db()->lastInsertId();
}

function update(string $table, array $data, string $where, array $params = []): int
{
    $set = implode(',', array_map(fn($k) => qi($k) . '=?', array_keys($data)));
    return q('UPDATE ' . qi($table) . ' SET ' . $set . ' WHERE ' . $where, array_merge(array_values($data), $params))->rowCount();
}

function tx(callable $fn)
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $r = $fn();
        if ($own) $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function in_list(array $ids): string
{
    return implode(',', array_fill(0, max(1, count($ids)), '?'));
}
