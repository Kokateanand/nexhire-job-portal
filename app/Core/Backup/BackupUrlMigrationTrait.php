<?php
/**
 * Trait BackupUrlMigrationTrait
 * Safe pure-PHP database URL search & replace across plaintext, JSON, and serialized data.
 */
trait BackupUrlMigrationTrait {

    /**
     * Replace legacy domain/base URLs across database tables cleanly.
     * Handles plain URLs, JSON-escaped (\/) URLs, valid JSON blobs, and PHP serialized arrays,
     * while skipping encrypted ciphertexts (enc:/enc2:), password hashes, and system tracking tables.
     *
     * @return array{
     *   success: bool,
     *   dry_run: bool,
     *   old_url: string,
     *   new_url: string,
     *   tables_scanned: int,
     *   tables_matched: int,
     *   rows_matched: int,
     *   rows_updated: int,
     *   fields_updated: int,
     *   table_breakdown: array<string, array{matched_rows: int, fields: int, sample: string}>,
     *   error: string
     * }
     */
    public static function replaceUrlsInDatabase(PDO $db, string $oldUrl, string $newUrl, bool $dryRun = false): array {
        self::applyLongRunningGuards(0, '512M');

        $oldNorm = self::normalizeMigrationUrl($oldUrl);
        $newNorm = self::normalizeMigrationUrl($newUrl);

        if ($oldNorm === '' || $newNorm === '') {
            return [
                'success' => false, 'dry_run' => $dryRun, 'old_url' => $oldUrl, 'new_url' => $newUrl,
                'tables_scanned' => 0, 'tables_matched' => 0, 'rows_matched' => 0, 'rows_updated' => 0,
                'fields_updated' => 0, 'table_breakdown' => [],
                'error' => 'Both Source URL and Target URL must be valid http:// or https:// URLs.',
            ];
        }
        if (strcasecmp($oldNorm, $newNorm) === 0) {
            return [
                'success' => false, 'dry_run' => $dryRun, 'old_url' => $oldNorm, 'new_url' => $newNorm,
                'tables_scanned' => 0, 'tables_matched' => 0, 'rows_matched' => 0, 'rows_updated' => 0,
                'fields_updated' => 0, 'table_breakdown' => [],
                'error' => 'Source URL and Target URL are identical.',
            ];
        }

        $oldEscaped = str_replace('/', '\\/', $oldNorm);
        $needleHost = (string)(parse_url($oldNorm, PHP_URL_HOST) ?? $oldNorm);
        $skipTables = [
            'migration_history', 'migrations', 'rls_policies', 'personal_access_tokens',
            'otp_codes', 'password_resets', 'login_attempts', 'idempotency_keys',
        ];
        $skipCols = [
            'password', 'password_hash', 'two_factor_secret', 'token_hash', 'secret',
            'backup_codes', 'api_token', 'checksum', 'sha256',
        ];

        $tablesScanned = 0;
        $tablesMatched = 0;
        $rowsMatched = 0;
        $rowsUpdated = 0;
        $fieldsUpdated = 0;
        $breakdown = [];

        $startedTx = false;
        try {
            $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!$dryRun && !$db->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }

            foreach ($tables as $table) {
                $table = (string)$table;
                if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                    continue;
                }
                if (in_array(strtolower($table), $skipTables, true)
                    || str_starts_with($table, 'tmp_rst_')
                    || str_starts_with($table, 'stg_rst_')
                    || str_starts_with($table, 'old_rst_')) {
                    continue;
                }
                $tablesScanned++;

                $colsMeta = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
                $pkCols = [];
                $textCols = [];
                foreach ($colsMeta as $cm) {
                    $cName = (string)$cm['Field'];
                    $cType = strtolower((string)($cm['Type'] ?? ''));
                    if (($cm['Key'] ?? '') === 'PRI') {
                        $pkCols[] = $cName;
                    }
                    if (in_array(strtolower($cName), $skipCols, true)) {
                        continue;
                    }
                    if (str_contains($cType, 'char') || str_contains($cType, 'text') || str_contains($cType, 'json')) {
                        $textCols[] = $cName;
                    }
                }
                if (empty($textCols) || empty($pkCols)) {
                    continue;
                }

                // Fast SQL WHERE pre-filter using LIKE on raw or escaped host so clean tables scan almost instantaneously
                $likeClauses = [];
                $likeParams = [];
                foreach ($textCols as $tc) {
                    $likeClauses[] = "(`{$tc}` LIKE ? OR `{$tc}` LIKE ?)";
                    $likeParams[] = '%' . $oldNorm . '%';
                    $likeParams[] = '%' . $oldEscaped . '%';
                }
                if ($needleHost !== '' && $needleHost !== $oldNorm) {
                    // Nothing extra needed beyond exact raw + JSON-escaped URL prefixes
                }

                $selectCols = array_unique(array_merge($pkCols, $textCols));
                $selectSql = '`' . implode('`, `', $selectCols) . '`';
                $whereSql = implode(' OR ', $likeClauses);
                $stmt = $db->prepare("SELECT {$selectSql} FROM `{$table}` WHERE {$whereSql}");
                $stmt->execute($likeParams);

                $tMatched = 0;
                $tFields = 0;
                $sampleBeforeAfter = '';

                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $setParts = [];
                    $setVals = [];

                    foreach ($textCols as $tc) {
                        $origVal = $row[$tc] ?? null;
                        if (!is_string($origVal) || $origVal === '') {
                            continue;
                        }
                        if (str_starts_with($origVal, 'enc:') || str_starts_with($origVal, 'enc2:')) {
                            continue;
                        }
                        if (!str_contains($origVal, $oldNorm) && !str_contains($origVal, $oldEscaped)) {
                            continue;
                        }
                        $newVal = self::replaceUrlInValue($origVal, $oldNorm, $newNorm);
                        if ($newVal !== $origVal) {
                            $setParts[] = "`{$tc}` = ?";
                            $setVals[] = $newVal;
                            $tFields++;
                            if ($sampleBeforeAfter === '') {
                                $sampleBeforeAfter = mb_substr($origVal, 0, 80) . ' -> ' . mb_substr($newVal, 0, 80);
                            }
                        }
                    }

                    if (!empty($setParts)) {
                        $tMatched++;
                        $rowsMatched++;
                        $fieldsUpdated += count($setParts);

                        if (!$dryRun) {
                            $pkWhere = [];
                            foreach ($pkCols as $pk) {
                                $pkWhere[] = "`{$pk}` = ?";
                                $setVals[] = $row[$pk];
                            }
                            $updSql = "UPDATE `{$table}` SET " . implode(', ', $setParts) . " WHERE " . implode(' AND ', $pkWhere) . " LIMIT 1";
                            $db->prepare($updSql)->execute($setVals);
                            $rowsUpdated++;
                        }
                    }
                }
                $stmt->closeCursor();

                if ($tMatched > 0) {
                    $tablesMatched++;
                    $breakdown[$table] = [
                        'matched_rows' => $tMatched,
                        'fields' => $tFields,
                        'sample' => $sampleBeforeAfter,
                    ];
                }
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }

            if (!$dryRun) {
                if (class_exists('Cache')) {
                    Cache::flush();
                }
                if (class_exists('PageCache')) {
                    PageCache::purgeAll();
                }
            }

            return [
                'success' => true,
                'dry_run' => $dryRun,
                'old_url' => $oldNorm,
                'new_url' => $newNorm,
                'tables_scanned' => $tablesScanned,
                'tables_matched' => $tablesMatched,
                'rows_matched' => $rowsMatched,
                'rows_updated' => $rowsUpdated,
                'fields_updated' => $fieldsUpdated,
                'table_breakdown' => $breakdown,
                'error' => '',
            ];
        } catch (Throwable $e) {
            if ($startedTx && nhInTransaction($db)) {
                try {
                    $db->rollBack();
                } catch (\Throwable $re) {
                    error_log('[BackupUrlMigrationTrait] Rollback failed: ' . $re->getMessage());
                }
            }
            return [
                'success' => false,
                'dry_run' => $dryRun,
                'old_url' => $oldNorm,
                'new_url' => $newNorm,
                'tables_scanned' => $tablesScanned,
                'tables_matched' => $tablesMatched,
                'rows_matched' => $rowsMatched,
                'rows_updated' => $rowsUpdated,
                'fields_updated' => $fieldsUpdated,
                'table_breakdown' => $breakdown,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Normalize an HTTP/HTTPS base URL without trailing slash.
     */
    public static function normalizeMigrationUrl(string $rawUrl): string {
        $trimmed = rtrim(trim($rawUrl), '/');
        if ($trimmed === '' || preg_match('#^https?://[a-zA-Z0-9.-]+(?::\d+)?(?:/[^\s"\'<>]*)?$#i', $trimmed) !== 1) {
            return '';
        }
        return $trimmed;
    }

    /**
     * Replace old URL inside plain string, JSON structure, or serialized PHP value without corrupting framing.
     */
    private static function replaceUrlInValue(string $value, string $oldNorm, string $newNorm): string {
        $trim = ltrim($value);
        $oldEsc = str_replace('/', '\\/', $oldNorm);
        $newEsc = str_replace('/', '\\/', $newNorm);

        // 1. Valid JSON payload
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $hadEscapedSlashes = str_contains($value, $oldEsc);
                $replaced = self::replaceUrlRecursive($decoded, $oldNorm, $newNorm);
                $flags = JSON_UNESCAPED_UNICODE | ($hadEscapedSlashes ? 0 : JSON_UNESCAPED_SLASHES);
                $reencoded = json_encode($replaced, $flags);
                if (is_string($reencoded)) {
                    return $reencoded;
                }
            }
        }

        // 2. PHP serialized string/array (allowed_classes => false strictly prevents object instantiation attacks)
        if (preg_match('/^(a|s|d|i|b):\d+:/', $trim) === 1 || preg_match('/^s:\d+:"/', $trim) === 1) {
            $unser = function_exists('nhSafeUnserialize') ? nhSafeUnserialize($value) : unserialize($value, ['allowed_classes' => false]);
            if ($unser !== false) {
                $replaced = self::replaceUrlRecursive($unser, $oldNorm, $newNorm);
                return serialize($replaced);
            }
        }

        // 3. Plain / HTML / JSON-escaped fallback text
        $out = str_replace($oldNorm, $newNorm, $value);
        return str_replace($oldEsc, $newEsc, $out);
    }

    /**
     * @param mixed $data
     * @return mixed
     */
    private static function replaceUrlRecursive(mixed $data, string $oldNorm, string $newNorm): mixed {
        if (is_string($data)) {
            if (str_starts_with($data, 'enc:') || str_starts_with($data, 'enc2:')) {
                return $data;
            }
            return str_replace($oldNorm, $newNorm, $data);
        }
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $newKey = is_string($k) ? str_replace($oldNorm, $newNorm, $k) : $k;
                $out[$newKey] = self::replaceUrlRecursive($v, $oldNorm, $newNorm);
            }
            return $out;
        }
        return $data;
    }
}
