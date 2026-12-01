<?php
declare(strict_types=1);

/** Stores PHP sessions in app.php_sessions, because Vercel functions have no lasting disk. */
final class PgSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private const TTL = "interval '7 days'";  // idle time before a session ends

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        return (string) q('select data from app.php_sessions where id = ? and expires_at > now()', [$id])->fetchColumn();
    }

    public function write(string $id, string $data): bool
    {
        if ($data === '') {  // don't store empty sessions
            q('delete from app.php_sessions where id = ?', [$id]);
            return true;
        }
        q('insert into app.php_sessions (id, data, expires_at) values (?, ?, now() + ' . self::TTL . ')
           on conflict (id) do update set data = excluded.data, expires_at = excluded.expires_at', [$id, $data]);
        return true;
    }

    public function destroy(string $id): bool
    {
        q('delete from app.php_sessions where id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return q('delete from app.php_sessions where expires_at < now()')->rowCount();
    }

    // Strict mode: reject session ids we never issued (stops session fixation).
    public function validateId(string $id): bool
    {
        return (bool) q('select 1 from app.php_sessions where id = ? and expires_at > now()', [$id])->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        q('update app.php_sessions set expires_at = now() + ' . self::TTL . ' where id = ?', [$id]);
        return true;
    }
}
