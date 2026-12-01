<?php
declare(strict_types=1);

/**
 * One PDO connection per request, to Supabase Postgres through the transaction pooler
 * (DATABASE_URL from Supabase: Connect > Transaction pooler, port 6543).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $url = env('DATABASE_URL') ?? throw new RuntimeException('DATABASE_URL is not set');
    $p = parse_url($url);
    if (!$p || empty($p['host'])) throw new RuntimeException('DATABASE_URL is not a valid postgres:// URL');

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=5',
        $p['host'],
        $p['port'] ?? 5432,
        ltrim($p['path'] ?? '/postgres', '/') ?: 'postgres',
        IS_LOCAL && in_array($p['host'], ['localhost', '127.0.0.1'], true) ? 'disable' : 'require'
    );
    $pdo = new PDO($dsn, urldecode($p['user'] ?? ''), urldecode($p['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => true,  // the transaction pooler can't keep server-side prepared statements
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    return $pdo;
}

/** Prepared query. Never build SQL from user input; pass it in $params. Don't pass PHP bools: use 't'/'f'. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Runs $fn in a transaction with the audit actor set. */
function tx(callable $fn, ?string $actorId = null): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q("select set_config('app.actor_id', ?, true)", [$actorId ?? '']);
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** PHP int list to a Postgres array literal for `= any(?::bigint[])`. */
function pg_int_array(array $ints): string
{
    return '{' . implode(',', array_map('intval', $ints)) . '}';
}
