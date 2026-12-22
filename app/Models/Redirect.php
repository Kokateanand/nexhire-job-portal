<?php
/**
 * NexHire - Redirect Model
 * Manages HTTP URL redirection rules (301, 302, 307, 308).
 */

class Redirect extends Model {
    protected string $table = 'redirects';

    protected array $fillable = [
        'source_url',
        'target_url',
        'status_code',
        'hits_count',
        'last_accessed_at',
        'created_at',
        'updated_at'
    ];

    public function findBySource(string $sourceUrl): ?array {
        $sourceUrl = '/' . ltrim(trim($sourceUrl), '/');
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE source_url = :src LIMIT 1");
        $stmt->execute(['src' => $sourceUrl]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function recordHit(int $id): void {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET hits_count = hits_count + 1, last_accessed_at = NOW() WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function getAllOrdered(): array {
        return $this->db->query("SELECT id, source_url, target_url, status_code, hits_count, last_accessed_at, created_at, updated_at FROM {$this->table} ORDER BY hits_count DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }
}
