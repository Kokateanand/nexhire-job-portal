<?php
/**
 * Priority 4 (Database Design):
 * 1. Add soft-delete tracking columns (deleted_at, deleted_by) + indexes on:
 *    - users
 *    - companies
 *    - jobs
 *    - job_applications
 * 2. Widen remaining plaintext PII/KYC columns and add deterministic keyed HMAC-SHA256
 *    blind index (users.mobile_hash) for searchable encrypted mobile lookups.
 * 3. Encrypt existing plaintext rows in-place using AES-256-GCM ('enc2:...') bound to
 *    per-column AAD context (`table.column`).
 */
return static function (PDO $db): void {
    if (!class_exists(\App\Core\Crypto::class)) {
        $cryptoPath = dirname(__DIR__, 2) . '/app/Core/Crypto.php';
        if (is_file($cryptoPath)) {
            require_once $cryptoPath;
        }
    }

    $colMeta = static function (string $table, string $column) use ($db): ?array {
        $st = $db->prepare("
            SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLUMN_TYPE
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $st->execute([$table, $column]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $st->closeCursor();
        return $row ?: null;
    };

    $tableExists = static function (string $table) use ($db): bool {
        $st = $db->prepare("
            SELECT 1
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
            LIMIT 1
        ");
        $st->execute([$table]);
        $ok = (bool)$st->fetchColumn();
        $st->closeCursor();
        return $ok;
    };

    $indexExists = static function (string $table, string $indexName) use ($db): bool {
        $st = $db->prepare("
            SELECT 1
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND INDEX_NAME = ?
            LIMIT 1
        ");
        $st->execute([$table, $indexName]);
        $ok = (bool)$st->fetchColumn();
        $st->closeCursor();
        return $ok;
    };

    // ---------------------------------------------------------
    // DDL Phase 1: Soft-delete columns & composite indexes
    // ---------------------------------------------------------
    $softDeleteTables = [
        'users'            => [
            'single'    => 'idx_users_deleted_at',
            'composite' => ['name' => 'idx_users_status_deleted', 'cols' => '`status`, `deleted_at`'],
        ],
        'companies'        => [
            'single'    => 'idx_companies_deleted_at',
            'composite' => ['name' => 'idx_companies_status_deleted', 'cols' => '`is_active`, `status`, `deleted_at`'],
        ],
        'jobs'             => [
            'single'    => 'idx_jobs_deleted_at',
            'composite' => ['name' => 'idx_jobs_status_deleted', 'cols' => '`status`, `deleted_at`'],
        ],
        'job_applications' => [
            'single'    => 'idx_job_applications_deleted_at',
            'composite' => ['name' => 'idx_job_applications_job_deleted', 'cols' => '`job_id`, `deleted_at`'],
        ],
    ];

    foreach ($softDeleteTables as $table => $idxSpec) {
        if (!$tableExists($table)) {
            continue;
        }
        if ($colMeta($table, 'deleted_at') === null) {
            $afterClause = ($colMeta($table, 'updated_at') !== null) ? ' AFTER `updated_at`' : '';
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL{$afterClause}");
        }
        if ($colMeta($table, 'deleted_by') === null) {
            $db->exec("ALTER TABLE `{$table}` ADD COLUMN `deleted_by` INT UNSIGNED NULL DEFAULT NULL AFTER `deleted_at`");
        }
        if (!$indexExists($table, $idxSpec['single'])) {
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$idxSpec['single']}` (`deleted_at`)");
        }
        if (!empty($idxSpec['composite']) && !$indexExists($table, $idxSpec['composite']['name'])) {
            $db->exec("ALTER TABLE `{$table}` ADD INDEX `{$idxSpec['composite']['name']}` ({$idxSpec['composite']['cols']})");
        }
    }

    // ---------------------------------------------------------
    // DDL Phase 2: Blind index & widen PII columns to VARCHAR(255)
    // ---------------------------------------------------------
    if ($tableExists('users')) {
        if ($colMeta('users', 'mobile_hash') === null) {
            $db->exec("ALTER TABLE `users` ADD COLUMN `mobile_hash` CHAR(64) NULL DEFAULT NULL AFTER `mobile`");
        }

        // Drop legacy UNIQUE indexes on users.mobile (replaced by uq_users_mobile_hash)
        $idxStmt = $db->prepare("
            SELECT DISTINCT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'mobile'
              AND NON_UNIQUE = 0
              AND INDEX_NAME != 'PRIMARY'
        ");
        $idxStmt->execute();
        $mobileUniqueIndexes = $idxStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $idxStmt->closeCursor();
        foreach ($mobileUniqueIndexes as $idxName) {
            if (preg_match('/^[a-zA-Z0-9_]+$/', (string)$idxName)) {
                $db->exec("ALTER TABLE `users` DROP INDEX `{$idxName}`");
            }
        }

        $mCol = $colMeta('users', 'mobile');
        if ($mCol !== null && ((int)($mCol['CHARACTER_MAXIMUM_LENGTH'] ?? 0) < 255 || strtolower((string)$mCol['DATA_TYPE']) !== 'varchar')) {
            $db->exec("ALTER TABLE `users` MODIFY COLUMN `mobile` VARCHAR(255) NULL DEFAULT NULL");
        }
    }

    $columnsToWiden = [
        ['table' => 'jobseeker_profiles', 'column' => 'date_of_birth',     'target' => 'VARCHAR(255)'],
        ['table' => 'recruiter_profiles', 'column' => 'phone',             'target' => 'VARCHAR(255)'],
        ['table' => 'recruiter_profiles', 'column' => 'alternate_phone',   'target' => 'VARCHAR(255)'],
        ['table' => 'companies',          'column' => 'phone',             'target' => 'VARCHAR(255)'],
        ['table' => 'companies',          'column' => 'pan',               'target' => 'VARCHAR(255)'],
        ['table' => 'companies',          'column' => 'gstin',             'target' => 'VARCHAR(255)'],
        ['table' => 'companies',          'column' => 'cin',               'target' => 'VARCHAR(255)'],
        ['table' => 'companies',          'column' => 'kyc_document_hash', 'target' => 'VARCHAR(255)'],
        ['table' => 'contact_messages',   'column' => 'phone',             'target' => 'VARCHAR(255)'],
    ];

    foreach ($columnsToWiden as $spec) {
        if (!$tableExists($spec['table'])) {
            continue;
        }
        $meta = $colMeta($spec['table'], $spec['column']);
        if ($meta === null) {
            continue;
        }
        $dtype = strtolower((string)($meta['DATA_TYPE'] ?? ''));
        $maxLen = (int)($meta['CHARACTER_MAXIMUM_LENGTH'] ?? 0);
        if ($dtype !== 'varchar' || $maxLen < 255) {
            $db->exec("ALTER TABLE `{$spec['table']}` MODIFY COLUMN `{$spec['column']}` {$spec['target']} NULL DEFAULT NULL");
        }
    }

    // ---------------------------------------------------------
    // DML Phase 1: Sync deleted_at for pre-existing soft-deleted users
    // ---------------------------------------------------------
    if ($tableExists('users') && $colMeta('users', 'deleted_at') !== null) {
        $db->exec("UPDATE `users` SET `deleted_at` = COALESCE(`updated_at`, NOW()) WHERE `status` = 'deleted' AND `deleted_at` IS NULL");
    }

    // ---------------------------------------------------------
    // DML Phase 2: Encrypt users.mobile & compute blind index
    // ---------------------------------------------------------
    if ($tableExists('users') && $colMeta('users', 'mobile') !== null && $colMeta('users', 'mobile_hash') !== null) {
        $existingHashRows = $db->query("SELECT id, `mobile_hash` FROM `users` WHERE `mobile_hash` IS NOT NULL AND `mobile_hash` <> ''")->fetchAll(PDO::FETCH_ASSOC);
        $seenHashes = [];
        foreach ($existingHashRows as $hr) {
            $seenHashes[$hr['mobile_hash']] = (int)$hr['id'];
        }

        $pendingUsers = $db->query("
            SELECT id, `mobile`, `mobile_hash`, `status`
            FROM `users`
            WHERE `mobile` IS NOT NULL
              AND `mobile` <> ''
              AND (`mobile` NOT LIKE 'enc2:%' OR `mobile_hash` IS NULL)
            ORDER BY CASE WHEN `status` = 'deleted' THEN 1 ELSE 0 END ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($pendingUsers)) {
            $startedTx = !$db->inTransaction();
            if ($startedTx) {
                $db->beginTransaction();
            }
            try {
                $upd = $db->prepare("UPDATE `users` SET `mobile` = ?, `mobile_hash` = ? WHERE id = ?");
                foreach ($pendingUsers as $row) {
                    $raw = trim((string)$row['mobile']);
                    if ($raw === '') {
                        continue;
                    }
                    $plain = \App\Core\Crypto::isEncrypted($raw)
                        ? \App\Core\Crypto::decrypt($raw, 'users.mobile', false)
                        : $raw;
                    $cipher = \App\Core\Crypto::isEncrypted($raw)
                        ? $raw
                        : \App\Core\Crypto::encrypt($plain, 'users.mobile');
                    $hash = ($plain !== '') ? \App\Core\Crypto::blindIndex($plain, 'users.mobile', true) : null;

                    if ($hash !== null && isset($seenHashes[$hash]) && $seenHashes[$hash] !== (int)$row['id']) {
                        // Guard against rare legacy format collision (e.g., 9876543210 vs +91 9876543210)
                        $hash = null;
                    } elseif ($hash !== null) {
                        $seenHashes[$hash] = (int)$row['id'];
                    }

                    $upd->execute([$cipher, $hash, (int)$row['id']]);
                }
                if ($startedTx && $db->inTransaction()) {
                    $db->commit();
                }
            } catch (\Throwable $e) {
                if ($startedTx && $db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        }

        if (!$indexExists('users', 'uq_users_mobile_hash')) {
            $db->exec("ALTER TABLE `users` ADD UNIQUE KEY `uq_users_mobile_hash` (`mobile_hash`)");
        }
    }

    // ---------------------------------------------------------
    // DML Phase 3: Encrypt remaining plaintext PII/KYC columns
    // ---------------------------------------------------------
    $fieldsToEncrypt = [
        ['table' => 'jobseeker_profiles', 'column' => 'date_of_birth',     'aad' => 'jobseeker_profiles.date_of_birth',     'upper' => false],
        ['table' => 'jobseeker_profiles', 'column' => 'address',           'aad' => 'jobseeker_profiles.address',           'upper' => false],
        ['table' => 'recruiter_profiles', 'column' => 'phone',             'aad' => 'recruiter_profiles.phone',             'upper' => false],
        ['table' => 'recruiter_profiles', 'column' => 'alternate_phone',   'aad' => 'recruiter_profiles.alternate_phone',   'upper' => false],
        ['table' => 'companies',          'column' => 'phone',             'aad' => 'companies.phone',                      'upper' => false],
        ['table' => 'companies',          'column' => 'address',           'aad' => 'companies.address',                    'upper' => false],
        ['table' => 'companies',          'column' => 'pan',               'aad' => 'companies.pan',                        'upper' => true],
        ['table' => 'companies',          'column' => 'gstin',             'aad' => 'companies.gstin',                      'upper' => true],
        ['table' => 'companies',          'column' => 'cin',               'aad' => 'companies.cin',                        'upper' => true],
        ['table' => 'companies',          'column' => 'kyc_document_hash', 'aad' => 'companies.kyc_document_hash',          'upper' => false],
        ['table' => 'contact_messages',   'column' => 'phone',             'aad' => 'contact_messages.phone',               'upper' => false],
    ];

    foreach ($fieldsToEncrypt as $spec) {
        $tbl = $spec['table'];
        $col = $spec['column'];
        if (!$tableExists($tbl) || $colMeta($tbl, $col) === null) {
            continue;
        }

        $rows = $db->query("SELECT id, `{$col}` AS val FROM `{$tbl}` WHERE `{$col}` IS NOT NULL AND `{$col}` <> '' AND `{$col}` NOT LIKE 'enc2:%'")->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            continue;
        }

        $startedTx = !$db->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }
        try {
            $updateStmt = $db->prepare("UPDATE `{$tbl}` SET `{$col}` = ? WHERE id = ?");
            foreach ($rows as $row) {
                $raw = trim((string)$row['val']);
                if ($raw === '') {
                    continue;
                }
                $normalized = $spec['upper'] ? strtoupper($raw) : $raw;
                $cipher = \App\Core\Crypto::encrypt($normalized, $spec['aad']);
                $updateStmt->execute([$cipher, (int)$row['id']]);
            }
            if ($startedTx && $db->inTransaction()) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
};
