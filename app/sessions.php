<?php
final class SessionsClub implements SessionHandlerInterface
{
    public function __construct(private PDO $db) {}
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool
    {
        return !$this->db->inTransaction() || $this->db->commit();
    }
    public function read(string $id): string|false
    {
        // Sérialise les requêtes simultanées d’une même session, même avec le pool Neon.
        if (!$this->db->inTransaction()) { $this->db->beginTransaction(); }
        $this->db->prepare('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))')->execute([$id]);
        $stmt = $this->db->prepare('SELECT contenu FROM php_sessions WHERE cle = ? AND expiration > ?');
        $stmt->execute([hash('sha256', $id), time()]);
        return (string) $stmt->fetchColumn();
    }
    public function write(string $id, string $data): bool
    {
        return $this->db->prepare('INSERT INTO php_sessions (cle, contenu, expiration) VALUES (?, ?, ?)
            ON CONFLICT (cle) DO UPDATE SET contenu = EXCLUDED.contenu, expiration = EXCLUDED.expiration')
            ->execute([hash('sha256', $id), $data, time() + (int) ini_get('session.gc_maxlifetime')]);
    }
    public function destroy(string $id): bool
    {
        return $this->db->prepare('DELETE FROM php_sessions WHERE cle = ?')->execute([hash('sha256', $id)]);
    }
    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->db->prepare('DELETE FROM php_sessions WHERE expiration <= ?');
        $stmt->execute([time()]);
        return $stmt->rowCount();
    }
}

function installerSessions(PDO $db): void
{
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (getenv('VERCEL')) { ini_set('session.cookie_secure', '1'); }
    session_set_save_handler(new SessionsClub($db), true);
}
