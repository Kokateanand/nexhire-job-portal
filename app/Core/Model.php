<?php
/**
 * NexHire - Base Model
 * PDO wrapper with common CRUD operations
 */

class Model {
    protected PDO $db;
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected bool $softDelete = false;
    protected bool $includeTrashed = false;
    protected bool $onlyTrashed = false;
    
    protected array $fillable = [];

    /**
     * Include soft-deleted records for the next query call on this model instance.
     */
    public function withTrashed(): static {
        $this->includeTrashed = true;
        $this->onlyTrashed = false;
        return $this;
    }

    /**
     * Restrict the next query call on this model instance to soft-deleted records only.
     */
    public function onlyTrashed(): static {
        $this->onlyTrashed = true;
        $this->includeTrashed = false;
        return $this;
    }

    /**
     * Build the active soft-delete SQL predicate without mutating scope state.
     */
    protected function resolveSoftDeleteClause(string $alias = ''): string {
        if (!$this->softDelete) {
            return '';
        }
        $col = ($alias !== '') ? "`{$alias}`.`deleted_at`" : "`deleted_at`";
        if ($this->onlyTrashed) {
            return "{$col} IS NOT NULL";
        }
        if ($this->includeTrashed) {
            return '';
        }
        return "{$col} IS NULL";
    }

    /**
     * Reset per-query trashed modifiers after execution.
     */
    protected function resetSoftDeleteScope(): void {
        $this->includeTrashed = false;
        $this->onlyTrashed = false;
    }

    /**
     * Resolve the actor user ID for audit fields (deleted_by) without throwing in CLI context.
     */
    protected function resolveActorUserId(): ?int {
        if (class_exists('Session') && Session::isLoggedIn()) {
            $uid = (int)Session::userId();
            return $uid > 0 ? $uid : null;
        }
        return null;
    }
    
    public function __construct() {
        $this->db = getDB();
    }
    
    public function getFillable(): array {
        return $this->fillable;
    }
    
    
    public function validateIdentifier(string $identifier): string {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $identifier)) {
            throw new \InvalidArgumentException("Invalid database identifier: {$identifier}");
        }
        return $identifier;
    }

    /**
     * Validate and sanitize ORDER BY clause against SQL injection
     */
    public function validateOrderBy(string $orderBy): string {
        $orderBy = trim($orderBy);
        if ($orderBy === '') {
            return "`{$this->primaryKey}` DESC";
        }
        
        $parts = explode(',', $orderBy);
        $cleanParts = [];
        
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') continue;
            
            // Allow: identifier or table.column with optional ASC|DESC
            // e.g. "id DESC", "j.created_at ASC", "salary_max"
            if (!preg_match('/^([a-zA-Z0-9_]+(?:\.[a-zA-Z0-9_]+)?)(?:\s+(ASC|DESC))?$/i', $part, $matches)) {
                throw new \InvalidArgumentException("Invalid ORDER BY expression: " . htmlspecialchars($part));
            }
            
            $column = $matches[1];
            $direction = isset($matches[2]) ? strtoupper($matches[2]) : 'ASC';
            $cleanParts[] = "{$column} {$direction}";
        }
        
        if (empty($cleanParts)) {
            return "`{$this->primaryKey}` DESC";
        }
        
        return implode(', ', $cleanParts);
    }

    /**
     * Hook for subclasses to encrypt/normalize write payloads prior to mass-assignment filtering.
     */
    protected function prepareWriteDataForPersistence(array $data): array {
        return $data;
    }

    /**
     * Hook for subclasses to decrypt/transform a single hydrated row.
     */
    protected function afterHydrateRecord(?array $row): ?array {
        return $row;
    }

    /**
     * Hook for subclasses to decrypt/transform a list of hydrated rows.
     */
    protected function afterHydrateRecords(array $rows): array {
        if (empty($rows)) {
            return $rows;
        }
        return array_map(fn(array $row): ?array => $this->afterHydrateRecord($row), $rows);
    }

    /**
     * Find a record by ID
     */
    public function findById(int $id): ?array {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        try {
            $sd = $this->resolveSoftDeleteClause();
            $where = "`{$this->primaryKey}` = :id" . ($sd !== '' ? " AND {$sd}" : '');
            $sql = "SELECT * FROM `{$this->table}` WHERE {$where} LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $id]);
            $result = $stmt->fetch();
            return $this->afterHydrateRecord($result ?: null);
        } finally {
            $this->resetSoftDeleteScope();
        }
    }

    /**
     * Alias for findById()
     */
    public function find(int $id): ?array {
        return $this->findById($id);
    }

    /**
     * Find a single record by column
     */
    public function findBy(string $column, mixed $value): ?array {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        $this->validateIdentifier($column);
        try {
            $sd = $this->resolveSoftDeleteClause();
            $where = "`{$column}` = :value" . ($sd !== '' ? " AND {$sd}" : '');
            $sql = "SELECT * FROM `{$this->table}` WHERE {$where} LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['value' => $value]);
            $result = $stmt->fetch();
            return $this->afterHydrateRecord($result ?: null);
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Find all records matching criteria
     */
    public function findAllBy(string $column, mixed $value, string $orderBy = 'id DESC', int $limit = 0): array {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($column);
        $safeOrderBy = $this->validateOrderBy($orderBy);
        try {
            $sd = $this->resolveSoftDeleteClause();
            $where = "`{$column}` = :value" . ($sd !== '' ? " AND {$sd}" : '');
            $sql = "SELECT * FROM `{$this->table}` WHERE {$where} ORDER BY {$safeOrderBy}";
            if ($limit > 0) {
                $sql .= " LIMIT " . (int)$limit;
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['value' => $value]);
            return $this->afterHydrateRecords($stmt->fetchAll());
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Get all records
     */
    public function all(string $orderBy = 'id DESC', int $limit = 0): array {
        $this->validateIdentifier($this->table);
        $safeOrderBy = $this->validateOrderBy($orderBy);
        try {
            $sd = $this->resolveSoftDeleteClause();
            $sql = "SELECT * FROM `{$this->table}`";
            if ($sd !== '') {
                $sql .= " WHERE {$sd}";
            }
            $sql .= " ORDER BY {$safeOrderBy}";
            if ($limit > 0) {
                $sql .= " LIMIT " . (int)$limit;
            }
            $stmt = $this->db->query($sql);
            return $this->afterHydrateRecords($stmt->fetchAll());
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Insert a new record with mass-assignment whitelist protection
     */
    public function create(array $data): int {
        $this->validateIdentifier($this->table);
        if (empty($this->fillable)) {
            throw new \LogicException("Model " . static::class . " must define protected array \$fillable for mass-assignment protection.");
        }
        $data = $this->prepareWriteDataForPersistence($data);
        $data = array_intersect_key($data, array_flip($this->fillable));
        if (empty($data)) {
            throw new \InvalidArgumentException("No valid fillable fields provided for insert in {$this->table}.");
        }
        foreach (array_keys($data) as $key) {
            $this->validateIdentifier((string)$key);
        }
        $columns = implode('`, `', array_keys($data));
        $placeholders = ':' . implode(', :', array_keys($data));
        $sql = "INSERT INTO `{$this->table}` (`{$columns}`) VALUES ({$placeholders})";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        $insertId = (int) $this->db->lastInsertId();
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onTableMutated($this->table, $insertId, 'create');
        }
        return $insertId;
    }
    
    /**
     * Update a record by ID with mass-assignment whitelist protection
     */
    public function update(int $id, array $data): bool {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        if (empty($this->fillable)) {
            throw new \LogicException("Model " . static::class . " must define protected array \$fillable for mass-assignment protection.");
        }
        $data = $this->prepareWriteDataForPersistence($data);
        $data = array_intersect_key($data, array_flip($this->fillable));
        if (empty($data)) {
            return false;
        }
        $sets = [];
        foreach (array_keys($data) as $key) {
            $this->validateIdentifier((string)$key);
            $sets[] = "`{$key}` = :{$key}";
        }
        $setString = implode(', ', $sets);
        $sql = "UPDATE `{$this->table}` SET {$setString} WHERE `{$this->primaryKey}` = :_id";
        $data['_id'] = $id;
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute($data);
        if ($success && class_exists('CacheInvalidator')) {
            CacheInvalidator::onTableMutated($this->table, $id, 'update');
        }
        return $success;
    }
    
    /**
     * Delete a record by ID (soft delete when $this->softDelete is true).
     */
    public function delete(int $id): bool {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        if ($this->softDelete) {
            $sql = "UPDATE `{$this->table}` SET `deleted_at` = COALESCE(`deleted_at`, NOW()), `deleted_by` = COALESCE(`deleted_by`, :deleted_by) WHERE `{$this->primaryKey}` = :id";
            $stmt = $this->db->prepare($sql);
            $actorId = $this->resolveActorUserId();
            $stmt->bindValue(':deleted_by', $actorId, $actorId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $success = $stmt->execute();
            if ($success && class_exists('CacheInvalidator')) {
                CacheInvalidator::onTableMutated($this->table, $id, 'delete');
            }
            return $success;
        }
        return $this->forceDelete($id);
    }

    /**
     * Restore a soft-deleted record by ID.
     */
    public function restore(int $id): bool {
        if (!$this->softDelete) {
            return false;
        }
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        $sql = "UPDATE `{$this->table}` SET `deleted_at` = NULL, `deleted_by` = NULL WHERE `{$this->primaryKey}` = :id";
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute(['id' => $id]);
        if ($success && class_exists('CacheInvalidator')) {
            CacheInvalidator::onTableMutated($this->table, $id, 'update');
        }
        return $success;
    }

    /**
     * Permanently delete a record from the database, bypassing soft delete.
     */
    public function forceDelete(int $id): bool {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        $sql = "DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id";
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute(['id' => $id]);
        if ($success && class_exists('CacheInvalidator')) {
            CacheInvalidator::onTableMutated($this->table, $id, 'delete');
        }
        return $success;
    }
    
    /**
     * Count records with optional condition
     */
    public function count(string $condition = '', array $params = []): int {
        $this->validateIdentifier($this->table);
        try {
            $sd = $this->resolveSoftDeleteClause();
            $clauses = [];
            if ($sd !== '') {
                $clauses[] = $sd;
            }
            if ($condition !== '') {
                $clauses[] = "({$condition})";
            }
            $sql = "SELECT COUNT(*) as total FROM `{$this->table}`";
            if (!empty($clauses)) {
                $sql .= " WHERE " . implode(' AND ', $clauses);
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetch()['total'];
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Paginate results
     */
    public function paginate(int $page = 1, ?int $perPage = null, string $condition = '', array $params = [], string $orderBy = 'id DESC'): array {
        $this->validateIdentifier($this->table);
        $page = max(1, min(10000000, $page));
        $resolvedPerPage = $perPage ?? (function_exists('getItemsPerPage') ? getItemsPerPage() : (defined('ITEMS_PER_PAGE') ? (int)ITEMS_PER_PAGE : 6));
        $perPage = max(1, min(100, $resolvedPerPage));
        $offset = (int) (($page - 1) * $perPage);
        $safeOrderBy = $this->validateOrderBy($orderBy);

        try {
            $sd = $this->resolveSoftDeleteClause();
            $clauses = [];
            if ($sd !== '') {
                $clauses[] = $sd;
            }
            if ($condition !== '') {
                $clauses[] = "({$condition})";
            }
            $whereSql = !empty($clauses) ? (' WHERE ' . implode(' AND ', $clauses)) : '';

            $countStmt = $this->db->prepare("SELECT COUNT(*) as total FROM `{$this->table}`{$whereSql}");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetch()['total'];
            $totalPages = (int) ceil($total / $perPage);

            $sql = "SELECT * FROM `{$this->table}`{$whereSql} ORDER BY {$safeOrderBy} LIMIT :_lim OFFSET :_off";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue(is_int($k) ? ($k + 1) : (':' . ltrim((string)$k, ':')), $v);
            }
            $stmt->bindValue(':_lim', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':_off', $offset, PDO::PARAM_INT);
            $stmt->execute();

            return [
                'data'        => $this->afterHydrateRecords($stmt->fetchAll()),
                'total'       => $total,
                'per_page'    => $perPage,
                'current_page'=> $page,
                'total_pages' => $totalPages,
                'has_prev'    => $page > 1,
                'has_next'    => $page < $totalPages,
            ];
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Prepare a PDO statement and bind parameters with type awareness.
     */
    private function prepareAndBind(string $sql, array $params = []): \PDOStatement {
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $isLimitOrOffset = is_string($key) && (preg_match('/^(?:limit|offset|page|per_?page)$/i', ltrim($key, ':')));
            $isDigitString = is_string($value) && ctype_digit($value) && strlen($value) <= 18 && (!str_starts_with($value, '0') || $value === '0');

            if (is_int($value) || ($isLimitOrOffset && $isDigitString)) {
                $type = PDO::PARAM_INT;
                $value = (int)$value;
            } elseif (is_bool($value)) {
                $type = PDO::PARAM_BOOL;
            } elseif (is_null($value)) {
                $type = PDO::PARAM_NULL;
            } else {
                $type = PDO::PARAM_STR;
            }
            $paramName = is_int($key) ? $key + 1 : (str_starts_with($key, ':') ? $key : ":{$key}");
            $stmt->bindValue($paramName, $value, $type);
        }
        return $stmt;
    }

    /**
     * Execute raw query with type-aware parameter binding
     */
    public function query(string $sql, array $params = []): array {
        $stmt = $this->prepareAndBind($sql, $params);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Execute raw statement with type-aware parameter binding
     */
    public function execute(string $sql, array $params = []): bool {
        return $this->prepareAndBind($sql, $params)->execute();
    }
    
    /**
     * Check if a record exists
     */
    public function exists(string $column, mixed $value, ?int $excludeId = null): bool {
        try {
            $sd = $this->resolveSoftDeleteClause();
            $sql = "SELECT COUNT(*) as total FROM `{$this->table}` WHERE `{$column}` = :value";
            if ($sd !== '') {
                $sql .= " AND {$sd}";
            }
            $params = ['value' => $value];
            if ($excludeId !== null) {
                $sql .= " AND `{$this->primaryKey}` != :exclude_id";
                $params['exclude_id'] = $excludeId;
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (int) $stmt->fetch()['total'] > 0;
        } finally {
            $this->resetSoftDeleteScope();
        }
    }
    
    /**
     * Begin transaction
     */
    public function beginTransaction(): bool {
        return $this->db->beginTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit(): bool {
        return $this->db->commit();
    }
    
    /**
     * Rollback transaction
     */
    public function rollback(): bool {
        return $this->db->rollBack();
    }

    /**
     * Check whether a database transaction is currently active
     */
    public function inTransaction(): bool {
        return $this->db->inTransaction();
    }

    /**
     * Lightweight connectivity probe for system health endpoints
     */
    public static function pingDatabase(): bool {
        $stmt = getDB()->query("SELECT 1");
        return (bool)($stmt && $stmt->fetch());
    }

    /**
     * Execute a callback within an isolated database transaction.
     * Automatically commits on success or rolls back and rethrows on Throwable.
     * Handles nested transactions cleanly without throwing active transaction errors.
     *
     * @param callable $callback function(PDO $db, Model $model): mixed
     * @return mixed The return value of the callback
     * @throws \Throwable
     */
    public function transaction(callable $callback): mixed {
        $wasInTransaction = $this->db->inTransaction();
        if (!$wasInTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $result = $callback($this->db, $this);
            if (!$wasInTransaction && $this->db->inTransaction()) {
                $this->db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if (!$wasInTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Static helper to execute a transaction on default database connection.
     *
     * @param callable $callback function(PDO $db): mixed
     * @return mixed
     * @throws \Throwable
     */
    public static function runTransaction(callable $callback): mixed {
        $db = getDB();
        $wasInTransaction = $db->inTransaction();
        if (!$wasInTransaction) {
            $db->beginTransaction();
        }
        try {
            $result = $callback($db);
            if (!$wasInTransaction && $db->inTransaction()) {
                $db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if (!$wasInTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Row-Level Security: Scope query conditions to active tenant (e.g. company_id)
     */
    public function scopeTenant(array &$conditions, array &$params, string $tenantColumn = 'company_id', ?int $tenantId = null): void {
        $this->validateIdentifier($tenantColumn);
        if ($tenantId === null && class_exists('Session')) {
            $tenantId = Session::get('company_id') ?? (class_exists('AdminScopeService') ? AdminScopeService::getAdminContext()['company_id'] : null);
        }
        if (!empty($tenantId)) {
            $paramKey = 'rls_tenant_' . $tenantColumn . '_' . bin2hex(random_bytes(4));
            $conditions[] = "`{$tenantColumn}` = :{$paramKey}";
            $params[$paramKey] = (int)$tenantId;
        }
    }

    /**
     * Row-Level Security: Scope query conditions to active user/owner (e.g. user_id or recruiter_id)
     */
    public function scopeOwner(array &$conditions, array &$params, string $ownerColumn = 'user_id', ?int $ownerId = null): void {
        $this->validateIdentifier($ownerColumn);
        if ($ownerId === null && class_exists('Session') && Session::isLoggedIn()) {
            $ownerId = (int)Session::userId();
        }
        if (!empty($ownerId)) {
            $paramKey = 'rls_owner_' . $ownerColumn . '_' . bin2hex(random_bytes(4));
            $conditions[] = "`{$ownerColumn}` = :{$paramKey}";
            $params[$paramKey] = (int)$ownerId;
        }
    }

    /**
     * Row-Level Security: Assert row ownership against database record
     */
    public function assertRowOwnership(int $recordId, string $ownerColumn = 'user_id', ?int $expectedOwnerId = null): bool {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        $this->validateIdentifier($ownerColumn);
        if ($expectedOwnerId === null && class_exists('Session') && Session::isLoggedIn()) {
            $expectedOwnerId = (int)Session::userId();
        }
        if (empty($expectedOwnerId)) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT `{$ownerColumn}` FROM `{$this->table}` WHERE `{$this->primaryKey}` = ? LIMIT 1");
        $stmt->execute([$recordId]);
        $val = $stmt->fetchColumn();
        return ($val !== false && (int)$val === (int)$expectedOwnerId);
    }

    /**
     * Row-Level Security: Assert tenant ownership against database record
     */
    public function assertTenantOwnership(int $recordId, string $tenantColumn = 'company_id', ?int $expectedTenantId = null): bool {
        $this->validateIdentifier($this->table);
        $this->validateIdentifier($this->primaryKey);
        $this->validateIdentifier($tenantColumn);
        if ($expectedTenantId === null && class_exists('AdminScopeService')) {
            $ctx = AdminScopeService::getAdminContext();
            if ($ctx['is_super_admin']) return true;
            $expectedTenantId = $ctx['company_id'] ?? null;
        }
        if (empty($expectedTenantId)) {
            return true;
        }
        $stmt = $this->db->prepare("SELECT `{$tenantColumn}` FROM `{$this->table}` WHERE `{$this->primaryKey}` = ? LIMIT 1");
        $stmt->execute([$recordId]);
        $val = $stmt->fetchColumn();
        return ($val !== false && (int)$val === (int)$expectedTenantId);
    }

    /**
     * Row-Level Security: Automatically apply table-level RLS read policy
     */
    public function scopeRLS(array &$conditions, array &$params, ?array $actor = null): void {
        if (class_exists('\\App\\Core\\RowLevelSecurity')) {
            \App\Core\RowLevelSecurity::applyReadScope($this->table, $conditions, $params, $actor);
        }
    }

    /**
     * Row-Level Security: Assert write operation permission against active policy
     */
    public function assertRLSWrite(?array $existingRow = null, string $operation = 'update', ?array $actor = null): void {
        if (class_exists('\\App\\Core\\RowLevelSecurity')) {
            \App\Core\RowLevelSecurity::assertCanWrite($this->table, $existingRow, $operation, $actor);
        }
    }
}
