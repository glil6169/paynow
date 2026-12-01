<?php
/**
 * Penyimpan session di tabel MySQL `php_sessions`.
 * Dipakai di hosting serverless (Vercel) karena file session lokal tidak dibagi antar request.
 * Tabel dibuat otomatis bila belum ada.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS php_sessions (
            id VARCHAR(128) NOT NULL PRIMARY KEY,
            data MEDIUMTEXT NOT NULL,
            last_activity INT UNSIGNED NOT NULL,
            KEY idx_sess_act (last_activity)
        ) ENGINE=InnoDB");
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $st = $this->pdo->prepare("SELECT data FROM php_sessions WHERE id = :id AND last_activity > :min");
        $st->execute(['id' => $id, 'min' => time() - (int)ini_get('session.gc_maxlifetime')]);
        $data = $st->fetchColumn();
        return $data === false ? '' : (string)$data;
    }

    public function write(string $id, string $data): bool
    {
        $this->pdo->prepare("REPLACE INTO php_sessions (id, data, last_activity) VALUES (:id, :d, :t)")
            ->execute(['id' => $id, 'd' => $data, 't' => time()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->pdo->prepare("DELETE FROM php_sessions WHERE id = :id")->execute(['id' => $id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = $this->pdo->prepare("DELETE FROM php_sessions WHERE last_activity < :t");
        $st->execute(['t' => time() - $max_lifetime]);
        return $st->rowCount();
    }
}
