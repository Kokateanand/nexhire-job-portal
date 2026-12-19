<?php
/**
 * Widen sensitive 2FA & KYC/PAN columns to VARCHAR(255) and safely migrate
 * any existing plaintext rows to authenticated AES-256-GCM ciphertexts ('enc2:...').
 */
return static function (PDO $db): void {
    if (!class_exists(\App\Core\Crypto::class)) {
        $cryptoPath = dirname(__DIR__, 2) . '/app/Core/Crypto.php';
        if (is_file($cryptoPath)) {
            require_once $cryptoPath;
        }
    }

    $columnsToWiden = [
        ['table' => 'users', 'column' => 'two_factor_secret'],
        ['table' => 'companies', 'column' => 'gstin'],
        ['table' => 'companies', 'column' => 'pan'],
        ['table' => 'companies', 'column' => 'cin'],
        ['table' => 'companies', 'column' => 'kyc_document_hash'],
    ];

    // Execute all DDL before starting any data transaction (MySQL DDL commits implicitly).
    foreach ($columnsToWiden as $spec) {
        $tbl = $spec['table'];
        $col = $spec['column'];

        $colStmt = $db->prepare("
            SELECT CHARACTER_MAXIMUM_LENGTH
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $colStmt->execute([$tbl, $col]);
        $maxLen = $colStmt->fetchColumn();
        $colStmt->closeCursor();

        if ($maxLen !== false && (int)$maxLen < 255) {
            $db->exec("ALTER TABLE `{$tbl}` MODIFY COLUMN `{$col}` VARCHAR(255) NULL DEFAULT NULL");
        }
    }

    $fieldsToEncrypt = [
        ['table' => 'users',     'column' => 'two_factor_secret', 'aad' => 'users.two_factor_secret',     'upper' => true],
        ['table' => 'companies', 'column' => 'gstin',             'aad' => 'companies.gstin',             'upper' => true],
        ['table' => 'companies', 'column' => 'pan',               'aad' => 'companies.pan',               'upper' => true],
        ['table' => 'companies', 'column' => 'cin',               'aad' => 'companies.cin',               'upper' => true],
        ['table' => 'companies', 'column' => 'kyc_document_hash', 'aad' => 'companies.kyc_document_hash', 'upper' => false],
    ];

    foreach ($fieldsToEncrypt as $spec) {
        $tbl = $spec['table'];
        $col = $spec['column'];
        $aad = $spec['aad'];
        $upper = $spec['upper'];

        $hasCol = $db->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
              AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $hasCol->execute([$tbl, $col]);
        $exists = (bool)$hasCol->fetchColumn();
        $hasCol->closeCursor();
        if (!$exists) {
            continue;
        }

        $selectSql = "SELECT id, `{$col}` AS val FROM `{$tbl}` WHERE `{$col}` IS NOT NULL AND `{$col}` <> '' AND `{$col}` NOT LIKE 'enc2:%'";
        $rows = $db->query($selectSql)->fetchAll(PDO::FETCH_ASSOC);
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
                $normalized = $upper ? strtoupper($raw) : $raw;
                $cipher = \App\Core\Crypto::encrypt($normalized, $aad);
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
