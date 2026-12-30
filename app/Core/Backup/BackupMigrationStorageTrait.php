<?php
/**
 * Trait BackupMigrationStorageTrait
 * Pending migrations runner, archive crypto/HMAC, retention, upload/download.
 */
trait BackupMigrationStorageTrait {

    /**
     * Run all pending migrations programmatically (pure PHP PDO, no exec required)
     * Attempts a pre-migration safety snapshot (when enabled) and restores it if captured and a migration fails.
     */
    public static function runPendingMigrations(bool $takeSafetySnapshot = true): array {
        $db = getDB();
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        $migrationsDir = $rootPath . '/database/migrations';

        // Ensure tracking tables exist & have legacy `batch` column + synced names (BUG-J-01)
        self::ensureMigrationTrackingTables($db);

        // Get executed list
        $executed = [];
        $stmt = $db->query("SELECT migration FROM migration_history");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $canon = self::canonicalMigrationName((string)$r['migration']);
            $executed[$canon] = true;
        }
        $stmt->closeCursor();

        // Get files sorted
        $allFiles = self::getCodeMigrationFiles();
        $pending = array_diff_key($allFiles, $executed);

        if (empty($pending)) {
            return [];
        }

        // Capture automatic safety snapshot before altering live schema
        $safetyFile = '';
        if ($takeSafetySnapshot) {
            try {
                $snap = self::createBackup('pre_auto_mig_' . date('Ymd_His'), 'database', false, ['encrypt' => false]);
                if (!empty($snap['success']) && !empty($snap['file'])) {
                    $safetyFile = (string)$snap['file'];
                }
            } catch (Throwable $snapErr) {
                error_log("[AUTO-MIGRATION SAFETY SNAPSHOT WARNING]: " . $snapErr->getMessage());
            }
        }

        // Get next batch number
        $curBatch = 0;
        $bStmt = $db->query("SELECT MAX(batch) as b FROM migration_history");
        if ($bStmt) {
            $curBatch = (int)($bStmt->fetchColumn() ?: 0);
        }
        $nextBatch = $curBatch + 1;

        $applied = [];
        foreach ($pending as $name => $path) {
            try {
                ob_start();
                self::executeMigrationFile($db, $path);
                if (ob_get_level() > 0) ob_end_clean();

                $db->prepare("INSERT INTO migration_history (migration, batch) VALUES (?, ?) ON DUPLICATE KEY UPDATE batch = VALUES(batch)")->execute([$name, $nextBatch]);
                $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES (?, ?)")->execute([$name, $nextBatch]);
                $applied[] = $name;
            } catch (Throwable $e) {
                if (ob_get_level() > 0) ob_end_clean();
                error_log("[AUTO-MIGRATION ERROR for {$name}]: " . $e->getMessage());
                if ($safetyFile !== '') {
                    $rolledBack = self::restoreSafetySnapshot($safetyFile, $db);
                    error_log("[AUTO-MIGRATION ROLLBACK]: safety='{$safetyFile}' restored=" . ($rolledBack ? 'yes' : 'no'));
                }
                break;
            }
        }

        return $applied;
    }

    /**
     * Ensure migration_history & migrations tables exist with `batch` column and normalized synced entries.
     */
    public static function ensureMigrationTrackingTables(PDO $db): void {
        $db->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        foreach (['migration_history', 'migrations'] as $tbl) {
            try {
                $col = $db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tbl}' AND COLUMN_NAME = 'batch' LIMIT 1")->fetchColumn();
                if (!$col) {
                    $db->exec("ALTER TABLE `{$tbl}` ADD COLUMN `batch` INT UNSIGNED NOT NULL DEFAULT 1");
                }
            } catch (Throwable $_e) {}
            try {
                $rows = $db->query("SELECT id, migration, batch FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $r) {
                    $orig = (string)($r['migration'] ?? '');
                    $canon = self::canonicalMigrationName($orig);
                    if ($orig !== '' && $canon !== $orig) {
                        $db->prepare("INSERT IGNORE INTO `{$tbl}` (migration, batch) VALUES (?, ?)")->execute([$canon, (int)($r['batch'] ?? 1)]);
                        $db->prepare("DELETE FROM `{$tbl}` WHERE id = ?")->execute([(int)$r['id']]);
                    }
                }
            } catch (Throwable $_e) {}
        }

        // Two-way sync between legacy `migrations` and `migration_history`
        try {
            $db->exec("INSERT IGNORE INTO `migration_history` (migration, batch) SELECT migration, batch FROM `migrations`");
            $db->exec("INSERT IGNORE INTO `migrations` (migration, batch) SELECT migration, batch FROM `migration_history`");
        } catch (Throwable $_e) {}
    }

    /**
     * Canonical migration stem name (strips .php / .sql suffix)
     */
    public static function canonicalMigrationName(string $name): string {
        return preg_replace('/\.(php|sql)$/i', '', basename(trim($name))) ?? basename(trim($name));
    }

    /**
     * Sort migration associative arrays [name => path/meta] in dependency order
     */
    public static function sortMigrationKeys(array &$files): void {
        uksort($files, function (string $a, string $b): int {
            $aKey = self::canonicalMigrationName($a);
            $bKey = self::canonicalMigrationName($b);
            $aIsPhase = preg_match('/^migrate_phase(\d+)/i', $aKey, $mA) ? (int)$mA[1] : null;
            $bIsPhase = preg_match('/^migrate_phase(\d+)/i', $bKey, $mB) ? (int)$mB[1] : null;
            if ($aIsPhase !== null && $bIsPhase !== null) {
                return $aIsPhase <=> $bIsPhase;
            }
            if ($aIsPhase !== null) return -1;
            if ($bIsPhase !== null) return 1;

            $aIsMigrateDate = preg_match('/^migrate_(\d{4}_\d{2}_\d{2})/i', $aKey, $dmA);
            $bIsMigrateDate = preg_match('/^migrate_(\d{4}_\d{2}_\d{2})/i', $bKey, $dmB);
            if ($aIsMigrateDate && $bIsMigrateDate) {
                return strnatcasecmp($dmA[1] . '_' . $aKey, $dmB[1] . '_' . $bKey);
            }
            $aIsMigrate = !$aIsMigrateDate && (str_starts_with($aKey, 'migrate_') || str_starts_with($aKey, 'add_'));
            $bIsMigrate = !$bIsMigrateDate && (str_starts_with($bKey, 'migrate_') || str_starts_with($bKey, 'add_'));
            if ($aIsMigrate && !$bIsMigrate) return -1;
            if (!$aIsMigrate && $bIsMigrate) return 1;
            $aCmp = $aIsMigrateDate ? $dmA[1] . '_' . $aKey : $aKey;
            $bCmp = $bIsMigrateDate ? $dmB[1] . '_' . $bKey : $bKey;

            return strnatcasecmp($aCmp, $bCmp);
        });
    }

    /**
     * Split raw SQL script into statements while respecting string literals and comments
     * @return string[]
     */
    public static function splitSqlStatements(string $sql): array {
        $statements = [];
        $current = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($c === "\n") {
                    $inLineComment = false;
                    $current .= ' ';
                }
                continue;
            }
            if ($inBlockComment) {
                if ($c === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }
            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($c === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($c === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($inSingle) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $current .= $sql[++$i];
                } elseif ($c === "'" && $next === "'") {
                    $current .= $sql[++$i];
                } elseif ($c === "'") {
                    $inSingle = false;
                }
                continue;
            }
            if ($inDouble) {
                $current .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $current .= $sql[++$i];
                } elseif ($c === '"') {
                    $inDouble = false;
                }
                continue;
            }
            if ($inBacktick) {
                $current .= $c;
                if ($c === '`') {
                    $inBacktick = false;
                }
                continue;
            }

            if ($c === "'") {
                $inSingle = true;
                $current .= $c;
            } elseif ($c === '"') {
                $inDouble = true;
                $current .= $c;
            } elseif ($c === '`') {
                $inBacktick = true;
                $current .= $c;
            } elseif ($c === ';') {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $current = '';
            } else {
                $current .= $c;
            }
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }
        return $statements;
    }

    /**
     * Execute one SQL migration statement idempotently
     */
    public static function executeMigrationStatement(PDO $db, string $sql): void {
        $trimmed = trim($sql);
        if ($trimmed === '' || preg_match('/^USE\s+/i', $trimmed)) {
            return;
        }
        try {
            // Execute via unprepared text protocol (COM_QUERY) and drain any rowsets
            // so dynamic PREPARE/EXECUTE/SELECT statements never leave unbuffered results (Error 2014).
            $stmt = $db->query($trimmed);
            if ($stmt instanceof PDOStatement) {
                do {
                    if ($stmt->columnCount() > 0) {
                        $stmt->fetchAll();
                    }
                } while ($stmt->nextRowset());
                $stmt->closeCursor();
            }
        } catch (PDOException $pe) {
            $code = (int)($pe->errorInfo[1] ?? 0);
            $msg = $pe->getMessage();
            if (
                in_array($code, [1050, 1060, 1061, 1091], true)
                || str_contains($msg, 'Duplicate key')
                || str_contains($msg, 'Duplicate column')
                || str_contains($msg, 'already exists')
                || str_contains($msg, "Can't DROP")
            ) {
                return;
            }
            throw $pe;
        }
    }

    /**
     * Execute a single migration file (.php object/array/Closure/procedural or .sql)
     */
    public static function executeMigrationFile(PDO $db, string $path): void {
        if (!is_file($path)) {
            throw new RuntimeException("Migration file not found: {$path}");
        }
        if (str_ends_with(strtolower($path), '.sql')) {
            $rawSql = (string)file_get_contents($path);
            foreach (self::splitSqlStatements($rawSql) as $stmtSql) {
                self::executeMigrationStatement($db, $stmtSql);
            }
            return;
        }

        $mig = require $path;
        if ($mig instanceof Closure || (is_object($mig) && is_callable($mig) && !method_exists($mig, 'up'))) {
            $mig($db);
        } elseif (is_object($mig) && method_exists($mig, 'up')) {
            $mig->up($db);
        } elseif (is_array($mig) && !empty($mig['up'])) {
            if (is_callable($mig['up'])) {
                call_user_func($mig['up'], $db);
            } else {
                $upStmts = is_array($mig['up']) ? $mig['up'] : [$mig['up']];
                foreach ($upStmts as $sql) {
                    if (is_string($sql) && trim($sql) !== '') {
                        self::executeMigrationStatement($db, $sql);
                    }
                }
            }
        }
    }

    /**
     * Check whether a migration filename should be discovered and executed
     */
    public static function isRunnableMigrationFile(string $filename): bool {
        if ($filename === '2026_11_26_mysql_rls_views.sql') {
            // MySQL/MariaDB error 1351 forbids @session variables inside CREATE VIEW definitions
            return false;
        }
        return (str_starts_with($filename, 'migrate_') || str_starts_with($filename, 'add_') || preg_match('/^\d{4}_\d{2}_\d{2}_/', $filename) === 1)
            && (str_ends_with($filename, '.php') || str_ends_with($filename, '.sql'));
    }

    /**
     * Get all codebase migration files sorted by dependency
     */
    public static function getCodeMigrationFiles(): array {
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        $dir = $rootPath . '/database/migrations';
        if (!is_dir($dir)) return [];

        $files = [];
        foreach (scandir($dir) ?: [] as $file) {
            if (self::isRunnableMigrationFile($file)) {
                $files[self::canonicalMigrationName($file)] = $dir . '/' . $file;
            }
        }

        self::sortMigrationKeys($files);

        return $files;
    }

    /**
     * Total migration files in codebase
     */
    public static function getCodeMigrationCount(): int {
        return count(self::getCodeMigrationFiles());
    }

    /**
     * Total migrations recorded as executed in database
     */
    public static function getExecutedMigrationCount(): int {
        try {
            $db = getDB();
            $chk = $db->query("SELECT COUNT(DISTINCT migration) FROM migration_history");
            return $chk ? (int)$chk->fetchColumn() : 0;
        } catch (Exception $e) {
            if (class_exists(\App\Core\ErrorHandler::class)) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'BackupMigrationStorageTrait::getExecutedMigrationCount failed');
            }
            return 0;
        }
    }

    /**
     * Latest migration name executed
     */
    public static function getLatestExecutedMigration(): string {
        try {
            $db = getDB();
            $chk = $db->query("SELECT migration FROM migration_history ORDER BY id DESC LIMIT 1");
            return $chk ? (string)($chk->fetchColumn() ?: '') : '';
        } catch (Exception $e) {
            if (class_exists(\App\Core\ErrorHandler::class)) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'BackupMigrationStorageTrait::getLatestExecutedMigration failed');
            }
            return '';
        }
    }

    /**
     * List all available backups sorted newest first
     */
    public static function listBackups(): array {
        self::init();
        $backups = [];

        $zipFiles = glob(self::$backupDir . '/nexhire_backup_*.zip') ?: [];
        $encFiles = glob(self::$backupDir . '/nexhire_backup_*.zip.enc') ?: [];
        $sqlFiles = glob(self::$backupDir . '/nexhire_backup_*.sql') ?: [];
        $gzFiles = glob(self::$backupDir . '/nexhire_backup_*.sql.gz') ?: [];
        $files = array_merge($zipFiles, $encFiles, $sqlFiles, $gzFiles);

        if (!$files) return [];

        usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });

        foreach ($files as $file) {
            $filename = basename($file);
            // Matches nexhire_backup_YYYYMMDD_HHMMSS_[type]_[label].ext
            preg_match('/nexhire_backup_(\d{8}_\d{6})_(?:(full|database|files)_)?(.+?)(\.(zip\.enc|zip|sql|sql\.gz))$/i', $filename, $matches);
            $dateStr = $matches[1] ?? '';
            $type = $matches[2] ?? 'database';
            $label = $matches[3] ?? 'manual';
            $ext = strtolower($matches[4] ?? '');

            $format = 'sql';
            $isZip = false;
            $isEncrypted = false;
            if (str_ends_with($ext, '.zip.enc')) {
                $format = 'zip.enc';
                $isZip = true;
                $isEncrypted = true;
            } elseif (str_ends_with($ext, '.zip')) {
                $format = 'zip';
                $isZip = true;
            } elseif (str_ends_with($ext, '.gz')) {
                $format = 'gzip';
            }

            $date = '';
            if ($dateStr) {
                $dt = DateTime::createFromFormat('Ymd_His', $dateStr);
                $date = $dt ? $dt->format('d M Y, h:i A') : $dateStr;
            } else {
                $date = date('d M Y, h:i A', filemtime($file));
            }

            $manifest = [];
            if ($isZip && !$isEncrypted && class_exists('ZipArchive')) {
                $zip = new ZipArchive();
                if ($zip->open($file) === true) {
                    $mRaw = $zip->getFromName('manifest.json');
                    if ($mRaw) {
                        $manifest = json_decode($mRaw, true) ?: [];
                    }
                    $zip->close();
                }
            }

            $type = $manifest['backup_type'] ?? $type;

            $backups[] = [
                'file' => $filename,
                'path' => $file,
                'date' => $date,
                'size' => filesize($file),
                'size_human' => self::humanSize(filesize($file)),
                'type' => $type,
                'label' => $label,
                'format' => $format,
                'is_zip' => $isZip,
                'encrypted' => $isEncrypted || !empty($manifest['encrypted']),
                'encryption_mode' => $isEncrypted ? self::inspectEncryptionMode($file) : 'none',
                'is_safety' => self::isSafetySnapshotFilename($filename),
                'has_checksum' => file_exists($file . '.sha256') || ($isZip && !$isEncrypted && !empty($manifest['checksums']['database.sql'])),
                'manifest' => $manifest
            ];
        }

        return $backups;
    }

    /**
     * Stream secure backup file download with path traversal defense
     */
    public static function downloadBackup(string $filename): void {
        self::applyLongRunningGuards(0, '512M');
        self::init();
        $cleanName = basename($filename);

        // Path traversal validation
        if (!preg_match('/^nexhire_backup_\d{8}_\d{6}_[a-zA-Z0-9_\-]+\.(zip|zip\.enc|sql|sql\.gz)$/i', $cleanName)) {
            http_response_code(400);
            echo "Invalid backup filename format.";
            exit;
        }

        $filepath = self::$backupDir . '/' . $cleanName;
        if (!file_exists($filepath) || !is_readable($filepath)) {
            http_response_code(404);
            echo "Backup file not found.";
            exit;
        }

        $mime = 'application/octet-stream';
        if (str_ends_with(strtolower($cleanName), '.zip')) {
            $mime = 'application/zip';
        } elseif (str_ends_with(strtolower($cleanName), '.sql.gz')) {
            $mime = 'application/gzip';
        } elseif (str_ends_with(strtolower($cleanName), '.sql')) {
            $mime = 'text/plain';
        }

        while (ob_get_level() > 0) {
            nhStreamCall(static fn (): bool => ob_end_clean());
        }
        if (function_exists('ini_set')) {
            nhStreamCall(static fn (): string|false => ini_set('zlib.output_compression', '0'));
        }

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Content-Description: File Transfer');
            header("Content-Type: {$mime}");
            header("Content-Disposition: attachment; filename=\"{$cleanName}\"");
            header('Content-Transfer-Encoding: binary');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . filesize($filepath));
        }

        self::streamFileToOutput($filepath);
        exit;
    }

    /**
     * Stream a file to output in 64 KiB chunks to ensure O(1) memory overhead even on 500 MB+ archives.
     */
    public static function streamFileToOutput(string $filepath): int {
        $fp = is_readable($filepath) ? nhStreamCall(static fn () => fopen($filepath, 'rb'), $_) : false;
        if (!$fp) {
            return 0;
        }
        $sent = 0;
        try {
            while (!feof($fp)) {
                $chunk = fread($fp, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $sent += strlen($chunk);
                flush();
            }
        } finally {
            fclose($fp);
        }
        return $sent;
    }

    /**
     * Create a short-lived, single-use HMAC-signed download token bound to the filename and super-admin ID.
     *
     * @return array{file: string, admin_id: int, exp: int, nonce: string, sig: string}
     */
    public static function createSignedDownloadToken(string $filename, int $adminId, int $ttlSeconds = 120): array {
        self::init();
        $cleanName = basename($filename);
        if ($adminId <= 0 || !preg_match('/^nexhire_backup_\d{8}_\d{6}_[a-zA-Z0-9_\-]+\.(zip|zip\.enc|sql|sql\.gz)$/i', $cleanName)) {
            throw new RuntimeException('Invalid parameters for signed backup download token.');
        }

        $tokensDir = self::$backupDir . '/tokens';
        nhEnsureDir($tokensDir, 0755);
        $htFile = $tokensDir . '/.htaccess';
        if (!is_file($htFile)) {
            nhWriteFileAtomic($htFile, "Require all denied\nOptions -Indexes -ExecCGI\n", 0644);
        }

        // Purge stale tokens older than 1 hour
        $now = time();
        foreach (scandir($tokensDir) ?: [] as $f) {
            if (!str_starts_with($f, 'dl_') || !str_ends_with($f, '.json')) continue;
            $tp = $tokensDir . '/' . $f;
            $mt = file_exists($tp) ? filemtime($tp) : false;
            if ($mt !== false && ($now - $mt) > 3600) {
                nhSafeUnlink($tp);
            }
        }

        $ttl = max(30, min(600, $ttlSeconds));
        $exp = $now + $ttl;
        $nonce = bin2hex(random_bytes(16));
        $hmacKey = self::resolveDownloadSigningKey();
        $sig = hash_hmac('sha256', "{$cleanName}|{$adminId}|{$exp}|{$nonce}", $hmacKey);

        $tokenPath = $tokensDir . '/dl_' . $nonce . '.json';
        nhWriteFileAtomic($tokenPath, json_encode([
            'file' => $cleanName,
            'admin_id' => $adminId,
            'exp' => $exp,
            'used' => false,
            'created_at' => $now,
        ], JSON_UNESCAPED_SLASHES), 0600);

        return [
            'file' => $cleanName,
            'admin_id' => $adminId,
            'exp' => $exp,
            'nonce' => $nonce,
            'sig' => $sig,
        ];
    }

    /**
     * Validate and atomically consume a short-lived single-use backup download token.
     *
     * @return array{valid: bool, error: string}
     */
    public static function verifyAndConsumeSignedDownloadToken(string $filename, int $adminId, int $exp, string $nonce, string $sig): array {
        self::init();
        $cleanName = basename($filename);
        if ($adminId <= 0 || $exp <= 0 || time() > $exp) {
            return ['valid' => false, 'error' => 'Download link has expired. Re-authenticate to generate a fresh download link.'];
        }
        if (preg_match('/^[a-f0-9]{32}$/', $nonce) !== 1 || preg_match('/^[a-f0-9]{64}$/', $sig) !== 1) {
            return ['valid' => false, 'error' => 'Malformed download signature parameters.'];
        }

        $expectedSig = hash_hmac('sha256', "{$cleanName}|{$adminId}|{$exp}|{$nonce}", self::resolveDownloadSigningKey());
        if (!hash_equals($expectedSig, strtolower($sig))) {
            return ['valid' => false, 'error' => 'Invalid download signature.'];
        }

        $tokenPath = self::$backupDir . '/tokens/dl_' . $nonce . '.json';
        if (!is_file($tokenPath)) {
            return ['valid' => false, 'error' => 'Download token does not exist or has already expired.'];
        }

        $fp = fopen($tokenPath, 'c+b');
        if (!$fp) {
            return ['valid' => false, 'error' => 'Unable to lock download token record.'];
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return ['valid' => false, 'error' => 'Unable to verify download token exclusivity.'];
            }
            $raw = stream_get_contents($fp);
            $data = json_decode((string)$raw, true);
            if (!is_array($data)) {
                return ['valid' => false, 'error' => 'Corrupted download token record.'];
            }
            if (!empty($data['used'])) {
                return ['valid' => false, 'error' => 'This signed backup download link has already been used (single-use policy).'];
            }
            if (($data['file'] ?? '') !== $cleanName || (int)($data['admin_id'] ?? 0) !== $adminId || (int)($data['exp'] ?? 0) !== $exp) {
                return ['valid' => false, 'error' => 'Download token binding mismatch.'];
            }
            if (time() > (int)$data['exp']) {
                return ['valid' => false, 'error' => 'Signed download link has expired.'];
            }

            $data['used'] = true;
            $data['used_at'] = time();
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES));
            fflush($fp);
            return ['valid' => true, 'error' => ''];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * Derive HMAC key dedicated to short-lived backup download links.
     */
    private static function resolveDownloadSigningKey(): string {
        $base = '';
        if (defined('APP_KEY') && APP_KEY !== '') {
            $base = APP_KEY;
        } elseif (function_exists('env')) {
            $base = (string)env('APP_KEY', '');
        }
        if ($base === '') {
            $base = (defined('JWT_SECRET') ? (string)JWT_SECRET : '') . '|' . (defined('DB_PASS') ? (string)DB_PASS : __DIR__);
        }
        return hash_hkdf('sha256', $base, 32, 'nexhire:backup:download_link:v1', '');
    }

    /**
     * Upload and inspect an external backup archive
     */
    public static function uploadBackup(array $file, string $passphrase = ''): array {
        self::init();

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['success' => false, 'file' => '', 'format' => '', 'error' => 'No valid uploaded file received.'];
        }

        $origName = basename($file['name']);
        $isEncUpload = str_ends_with(strtolower($origName), '.zip.enc');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if (!$isEncUpload && !in_array($ext, ['zip', 'sql', 'gz'], true)) {
            return ['success' => false, 'file' => '', 'format' => '', 'error' => 'Only .zip, .zip.enc, .sql, and .sql.gz backup archives are supported.'];
        }

        $timestamp = date('Ymd_His');
        $targetName = "nexhire_backup_{$timestamp}_uploaded.{$ext}";
        if ($isEncUpload) {
            $targetName = "nexhire_backup_{$timestamp}_uploaded.zip.enc";
        } elseif (str_ends_with(strtolower($origName), '.sql.gz')) {
            $targetName = "nexhire_backup_{$timestamp}_uploaded.sql.gz";
        }

        $targetPath = self::$backupDir . '/' . $targetName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            return ['success' => false, 'file' => '', 'format' => '', 'error' => 'Failed to move uploaded archive to storage.'];
        }

        // Validate archive integrity
        $inspection = self::inspectBackup($targetName, $passphrase !== '' ? $passphrase : null);
        if (!$inspection['valid']) {
            nhSafeUnlink($targetPath);
            return ['success' => false, 'file' => '', 'format' => '', 'error' => 'Uploaded file is rejected: ' . $inspection['error']];
        }

        return [
            'success' => true,
            'file' => $targetName,
            'format' => $inspection['format'],
            'error' => ''
        ];
    }

    /**
     * Delete a backup file
     */
    public static function deleteBackup(string $filename): bool {
        self::init();
        $cleanName = basename($filename);
        if (!preg_match('/^nexhire_backup_\d{8}_\d{6}_[a-zA-Z0-9_\-]+\.(zip|zip\.enc|sql|sql\.gz)$/i', $cleanName)) {
            return false;
        }
        $filepath = self::$backupDir . '/' . $cleanName;
        if (file_exists($filepath)) {
            $deleted = nhSafeUnlink($filepath);
            nhSafeUnlink($filepath . '.sha256');
            if ($deleted && class_exists('App\\Services\\AuditService')) {
                \App\Services\AuditService::logAdminAction('backup_deleted', "Backup deleted: {$cleanName}", 'system');
            }
            return $deleted;
        }
        return false;
    }

    public static function setRetentionLimit(?int $limit): void {
        self::$retentionOverride = ($limit === null) ? null : max(1, $limit);
    }

    /**
     * Read current automated backup schedule & notification settings from site_settings.
     *
     * @return array{frequency: string, backup_type: string, retention: int, notify_email: string, interval_seconds: ?int, auto_remote: bool}
     */
    public static function getScheduleConfig(): array {
        $freq = function_exists('getSetting') ? strtolower(trim((string)getSetting('backup_schedule_frequency', 'daily'))) : 'daily';
        if (!in_array($freq, ['disabled', 'daily', 'weekly'], true)) {
            $freq = 'daily';
        }
        $type = function_exists('getSetting') ? strtolower(trim((string)getSetting('backup_schedule_type', 'database'))) : 'database';
        if (!in_array($type, ['database', 'files', 'full'], true)) {
            $type = 'database';
        }
        $retRaw = function_exists('getSetting') ? (string)getSetting('backup_retention_limit', (string)self::$defaultRetention) : '';
        $retention = is_numeric($retRaw) && (int)$retRaw > 0 ? max(1, min(100, (int)$retRaw)) : self::$defaultRetention;
        $notifyEmail = function_exists('getSetting') ? trim((string)getSetting('backup_notify_email', '')) : '';
        $autoRemote = function_exists('getSetting') && ((string)getSetting('backup_remote_auto_upload', '0') === '1');

        $interval = match ($freq) {
            'weekly' => 604800,
            'daily' => 86400,
            default => null,
        };

        return [
            'frequency' => $freq,
            'backup_type' => $type,
            'retention' => $retention,
            'notify_email' => $notifyEmail,
            'interval_seconds' => $interval,
            'auto_remote' => $autoRemote,
        ];
    }

    /**
     * Save automated backup schedule, retention count, and report email into site_settings.
     *
     * @param array<string, mixed> $input
     */
    public static function saveScheduleConfig(array $input): array {
        $freq = strtolower(trim((string)($input['backup_schedule_frequency'] ?? 'daily')));
        if (!in_array($freq, ['disabled', 'daily', 'weekly'], true)) {
            $freq = 'daily';
        }
        $type = strtolower(trim((string)($input['backup_schedule_type'] ?? 'database')));
        if (!in_array($type, ['database', 'files', 'full'], true)) {
            $type = 'database';
        }
        $retention = max(1, min(100, (int)($input['backup_retention_limit'] ?? self::$defaultRetention)));
        $notifyEmail = trim((string)($input['backup_notify_email'] ?? ''));
        if ($notifyEmail !== '' && !filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid notification email address for backup reports.');
        }

        $db = getDB();
        $upsert = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
            VALUES (?, ?, 'maintenance', 'text')
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        foreach ([
            'backup_schedule_frequency' => $freq,
            'backup_schedule_type' => $type,
            'backup_retention_limit' => (string)$retention,
            'backup_notify_email' => $notifyEmail,
        ] as $k => $v) {
            $upsert->execute([$k, $v]);
        }

        self::$defaultRetention = $retention;
        if (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        } elseif (class_exists('Cache')) {
            Cache::forget('site_settings_all');
            Cache::flush();
        }
        return self::getScheduleConfig();
    }

    /**
     * Execute a scheduled backup honoring retention, encryption, optional remote push, and email reporting.
     */
    public static function runScheduledBackup(string $label = 'cron_scheduled', bool $force = false, ?string $overrideType = null, ?int $overrideRetention = null, ?string $overrideEmail = null, ?bool $overrideRemote = null): array {
        $cfg = self::getScheduleConfig();
        if (!$force && $cfg['frequency'] === 'disabled') {
            return ['success' => true, 'skipped' => true, 'reason' => 'Scheduled backups are disabled.', 'file' => '', 'error' => ''];
        }

        $type = $overrideType !== null && in_array(strtolower($overrideType), ['database', 'files', 'full'], true)
            ? strtolower($overrideType)
            : $cfg['backup_type'];
        $retention = $overrideRetention !== null ? max(1, min(100, $overrideRetention)) : $cfg['retention'];
        $notifyEmail = ($overrideEmail !== null && trim($overrideEmail) !== '') ? trim($overrideEmail) : $cfg['notify_email'];

        self::setRetentionLimit($retention);
        $opts = ['encrypt' => true];
        if ($overrideRemote !== null) {
            $opts['upload_remote'] = $overrideRemote;
        }

        $start = microtime(true);
        $result = self::createBackup($label, $type, false, $opts);
        $duration = round(microtime(true) - $start, 2);

        if ($notifyEmail !== '' && filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            self::sendBackupReportEmail($notifyEmail, $result, $duration, $label);
        }

        return $result;
    }

    /**
     * Dispatch a concise HTML report email summarizing backup outcome & off-site sync status.
     */
    public static function sendBackupReportEmail(string $notifyEmail, array $result, float $durationSec, string $label = 'scheduled'): bool {
        if ($notifyEmail === '' || !filter_var($notifyEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        if (!class_exists('Mailer') && is_file($rootPath . '/app/Core/Mailer.php')) {
            require_once $rootPath . '/app/Core/Mailer.php';
        }
        if (!class_exists('Mailer')) {
            return false;
        }

        if (!empty($result['success'])) {
            $remote = $result['remote_upload'] ?? [];
            $remoteSummary = !empty($remote['attempted'])
                ? (!empty($remote['success']) ? "Uploaded ({$remote['provider']}: {$remote['remote_target']})" : "FAILED ({$remote['provider']}: {$remote['error']})")
                : 'Local only (off-site disabled or skipped)';
            $file = htmlspecialchars((string)($result['file'] ?? ''), ENT_QUOTES, 'UTF-8');
            $type = htmlspecialchars((string)($result['type'] ?? ''), ENT_QUOTES, 'UTF-8');
            $sizeHuman = htmlspecialchars((string)($result['size_human'] ?? ''), ENT_QUOTES, 'UTF-8');
            $backupBrand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
            $safeBackupBrand = htmlspecialchars($backupBrand, ENT_QUOTES, 'UTF-8');
            $subject = "[SUCCESS] {$backupBrand} Backup Completed ({$result['file']})";
            $body = "<h2>{$safeBackupBrand} Automated Backup Report</h2>"
                . "<p>Scheduled trigger <strong>" . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "</strong> completed successfully.</p>"
                . "<ul>"
                . "<li><strong>File:</strong> {$file}</li>"
                . "<li><strong>Type:</strong> {$type}</li>"
                . "<li><strong>Size:</strong> {$sizeHuman}</li>"
                . "<li><strong>Tables:</strong> " . (int)($result['manifest']['total_tables'] ?? 0) . "</li>"
                . "<li><strong>Rows:</strong> " . number_format((int)($result['manifest']['total_rows'] ?? 0)) . "</li>"
                . "<li><strong>Files:</strong> " . number_format((int)($result['manifest']['total_files'] ?? 0)) . "</li>"
                . "<li><strong>Off-Site Copy:</strong> " . htmlspecialchars($remoteSummary, ENT_QUOTES, 'UTF-8') . "</li>"
                . "<li><strong>Duration:</strong> {$durationSec}s</li>"
                . "<li><strong>Time:</strong> " . date('Y-m-d H:i:s') . "</li>"
                . "</ul>";
        } else {
            $backupBrand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
            $safeBackupBrand = htmlspecialchars($backupBrand, ENT_QUOTES, 'UTF-8');
            $subject = "[ALERT] {$backupBrand} Scheduled Backup FAILED";
            $body = "<h2>{$safeBackupBrand} Backup Failure Notice</h2>"
                . "<p>Scheduled backup <strong>" . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . "</strong> failed:</p>"
                . "<pre>" . htmlspecialchars((string)($result['error'] ?? 'Unknown error'), ENT_QUOTES, 'UTF-8') . "</pre>"
                . "<p>Timestamp: " . date('Y-m-d H:i:s') . "</p>";
        }

        try {
            return (bool)Mailer::send($notifyEmail, $subject, $body);
        } catch (Throwable $e) {
            error_log('[BackupMigrationStorageTrait] Report email failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check whether a backup filename is an automatic safety snapshot excluded from auto-retention pruning.
     */
    public static function isSafetySnapshotFilename(string $filename): bool {
        foreach (['prerestore_safety', 'preimport_safety', 'premigration_safety', 'preupdate_safety', 'preupdate_db_', 'preurlreplace_safety'] as $marker) {
            if (str_contains($filename, $marker)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Purge old backups keeping only latest N files (setting: backup_retention_limit).
     * NEVER purges automatic pre-restore, pre-import, pre-migration, or pre-update safety snapshots.
     */
    private static function purgeOldBackups(): void {
        if (self::$retentionOverride !== null) {
            $retentionLimit = self::$retentionOverride;
        } else {
            $retentionLimit = self::$defaultRetention;
            if (function_exists('getSetting')) {
                $val = getSetting('backup_retention_limit');
                if (is_numeric($val) && (int)$val > 0) {
                    $retentionLimit = (int)$val;
                }
            }
        }

        // Filter for regular backups only (excluding automatic safety snapshots from count and deletion)
        $regularBackups = array_values(array_filter(self::listBackups(), function($b) {
            return !self::isSafetySnapshotFilename((string)$b['file']);
        }));

        if (count($regularBackups) > $retentionLimit) {
            $toDelete = array_slice($regularBackups, $retentionLimit);
            foreach ($toDelete as $b) {
                nhSafeUnlink($b['path']);
                nhSafeUnlink($b['path'] . '.sha256');
            }
        }
    }

    /**
     * Derive dedicated 256-bit backup encryption key from APP_KEY via HKDF-SHA256.
     */
    private static function resolveBackupKey(): string {
        $appKey = '';
        if (defined('APP_KEY') && APP_KEY !== '') {
            $appKey = APP_KEY;
        } elseif (function_exists('env')) {
            $k = env('APP_KEY', '');
            if (is_string($k) && $k !== '') {
                $appKey = $k;
            }
        } else {
            $k = $_ENV['APP_KEY'] ?? $_SERVER['APP_KEY'] ?? getenv('APP_KEY');
            $appKey = is_string($k) ? $k : '';
        }
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY is not configured; cannot encrypt or decrypt backups.');
        }
        return hash_hkdf('sha256', $appKey, 32, 'nexhire:backup:aes256gcm:v1', '');
    }

    /**
     * Derive a 256-bit AES-GCM key from an explicit admin backup passphrase + 16-byte salt (NXHBKP2).
     */
    private static function derivePassphraseKey(string $passphrase, string $salt): string {
        return hash_pbkdf2('sha256', $passphrase, $salt, 100000, 32, true);
    }

    /**
     * Inspect an encrypted archive's magic header without decrypting its payload.
     *
     * @return string 'app_key' | 'passphrase' | 'invalid'
     */
    public static function inspectEncryptionMode(string $encInPath): string {
        $fp = is_readable($encInPath) ? nhStreamCall(static fn () => fopen($encInPath, 'rb'), $_) : false;
        if (!$fp) {
            return 'invalid';
        }
        try {
            $magic = fread($fp, 8);
            if ($magic === self::ENC_MAGIC) {
                return 'app_key';
            }
            if ($magic === self::ENC_MAGIC_PASSPHRASE) {
                return 'passphrase';
            }
            return 'invalid';
        } finally {
            fclose($fp);
        }
    }

    /**
     * Encrypt a backup ZIP archive stream using chunked AES-256-GCM authenticated frames.
     * Supports both APP_KEY envelope (NXHBKP1) and passphrase-derived portable envelope (NXHBKP2).
     */
    private static function encryptArchiveFile(string $plainZipPath, string $encOutPath, ?string $passphrase = null): void {
        if (!function_exists('openssl_encrypt') || !in_array(self::ENC_CIPHER, openssl_get_cipher_methods(), true)) {
            throw new RuntimeException('AES-256-GCM cipher is unavailable for backup encryption.');
        }

        $usePassphrase = ($passphrase !== null && $passphrase !== '');
        if ($usePassphrase) {
            $salt = random_bytes(16);
            $key = self::derivePassphraseKey($passphrase, $salt);
            $headerBytes = self::ENC_MAGIC_PASSPHRASE . $salt . pack('N', self::ENC_CHUNK_SIZE);
            $aadPrefix = 'NXHBKP2:';
        } else {
            $key = self::resolveBackupKey();
            $headerBytes = self::ENC_MAGIC . pack('N', self::ENC_CHUNK_SIZE);
            $aadPrefix = 'NXHBKP1:';
        }

        $in = is_readable($plainZipPath) ? nhStreamCall(static fn () => fopen($plainZipPath, 'rb'), $_) : false;
        if (!$in) {
            throw new RuntimeException('Unable to open plaintext backup archive for encryption.');
        }
        $out = nhStreamCall(static fn () => fopen($encOutPath, 'wb'), $_);
        if (!$out) {
            fclose($in);
            throw new RuntimeException('Unable to create encrypted backup output file.');
        }

        try {
            fwrite($out, $headerBytes);
            $chunkIndex = 0;
            while (true) {
                $plain = fread($in, self::ENC_CHUNK_SIZE);
                if ($plain === false) {
                    throw new RuntimeException('Read failure while encrypting backup archive.');
                }
                $isFinal = feof($in);
                if ($plain === '' && $chunkIndex > 0) {
                    $isFinal = true;
                }
                $iv = random_bytes(12);
                $tag = '';
                $aad = $aadPrefix . pack('N', $chunkIndex) . ':' . ($isFinal ? '1' : '0');
                $cipher = openssl_encrypt($plain, self::ENC_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
                if ($cipher === false || strlen($tag) !== 16) {
                    throw new RuntimeException('AES-256-GCM encryption failed on backup chunk.');
                }
                fwrite($out, $iv . $tag . pack('N', strlen($cipher)) . $cipher);
                $chunkIndex++;
                if ($isFinal) {
                    break;
                }
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * Decrypt a chunked AES-256-GCM backup archive (.zip.enc), rejecting any tamper, reorder, or truncation.
     */
    private static function decryptArchiveFile(string $encInPath, string $plainZipOutPath, ?string $passphrase = null): void {
        if (!function_exists('openssl_decrypt')) {
            throw new RuntimeException('OpenSSL extension is unavailable for backup decryption.');
        }

        $in = is_readable($encInPath) ? nhStreamCall(static fn () => fopen($encInPath, 'rb'), $_) : false;
        if (!$in) {
            throw new RuntimeException('Unable to open encrypted backup archive.');
        }
        $out = nhStreamCall(static fn () => fopen($plainZipOutPath, 'wb'), $_);
        if (!$out) {
            fclose($in);
            throw new RuntimeException('Unable to allocate temporary decrypted backup zip.');
        }

        try {
            $magic = fread($in, 8);
            if ($magic === self::ENC_MAGIC) {
                $lenBin = fread($in, 4);
                if ($lenBin === false || strlen($lenBin) !== 4) {
                    throw new RuntimeException('Truncated encrypted backup header.');
                }
                $key = self::resolveBackupKey();
                $aadPrefix = 'NXHBKP1:';
                $isPassphraseMode = false;
            } elseif ($magic === self::ENC_MAGIC_PASSPHRASE) {
                $restHdr = fread($in, 20); // 16-byte salt + 4-byte chunk size
                if ($restHdr === false || strlen($restHdr) !== 20) {
                    throw new RuntimeException('Truncated passphrase-encrypted backup header.');
                }
                if ($passphrase === null || $passphrase === '') {
                    throw new RuntimeException('This backup archive is passphrase-protected (NXHBKP2). Enter the backup passphrase to decrypt it.');
                }
                $salt = substr($restHdr, 0, 16);
                $key = self::derivePassphraseKey($passphrase, $salt);
                $aadPrefix = 'NXHBKP2:';
                $isPassphraseMode = true;
            } else {
                throw new RuntimeException('Invalid encrypted backup header magic.');
            }

            $chunkIndex = 0;
            $seenFinal = false;

            while (!feof($in)) {
                $frameHdr = fread($in, 32);
                if ($frameHdr === '' || $frameHdr === false) {
                    break;
                }
                if (strlen($frameHdr) !== 32) {
                    throw new RuntimeException('Truncated encrypted backup chunk frame.');
                }
                if ($seenFinal) {
                    throw new RuntimeException('Unexpected trailing bytes after encrypted backup EOF.');
                }

                $iv = substr($frameHdr, 0, 12);
                $tag = substr($frameHdr, 12, 16);
                $cipherLen = unpack('N', substr($frameHdr, 28, 4))[1];
                if ($cipherLen > (self::ENC_CHUNK_SIZE + 64)) {
                    throw new RuntimeException('Encrypted backup chunk size exceeds safe bound.');
                }

                $cipher = ($cipherLen > 0) ? self::readExactBytes($in, $cipherLen) : '';
                if ($cipher === null) {
                    throw new RuntimeException('Unexpected EOF reading encrypted backup chunk.');
                }

                $aadFinal = $aadPrefix . pack('N', $chunkIndex) . ':1';
                $aadMore = $aadPrefix . pack('N', $chunkIndex) . ':0';

                $plain = openssl_decrypt($cipher, self::ENC_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $aadMore);
                if ($plain !== false) {
                    fwrite($out, $plain);
                    $chunkIndex++;
                    continue;
                }

                $plainFinal = openssl_decrypt($cipher, self::ENC_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, $aadFinal);
                if ($plainFinal !== false) {
                    fwrite($out, $plainFinal);
                    $seenFinal = true;
                    $chunkIndex++;
                    continue;
                }

                $secretLabel = $isPassphraseMode ? 'passphrase' : 'APP_KEY';
                throw new RuntimeException("AES-256-GCM tag verification failed (tampered archive or wrong {$secretLabel}).");
            }

            if (!$seenFinal) {
                throw new RuntimeException('Encrypted backup stream was truncated before final authenticated chunk.');
            }
        } catch (Throwable $e) {
            fclose($in);
            fclose($out);
            nhSafeUnlink($plainZipOutPath);
            throw $e;
        }
        fclose($in);
        fclose($out);
    }

    private static function readExactBytes($fp, int $len): ?string {
        $buf = '';
        while (strlen($buf) < $len && !feof($fp)) {
            $chunk = fread($fp, $len - strlen($buf));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buf .= $chunk;
        }
        return strlen($buf) === $len ? $buf : null;
    }

    /**
     * Verify companion <file>.sha256 sidecar checksum if present.
     * Returns true if verified, false if tampered/malformed, null if no sidecar file exists.
     */
    private static function verifySidecarChecksum(string $filepath): ?bool {
        $sidecar = $filepath . '.sha256';
        $raw = nhReadFile($sidecar);
        if ($raw === null) {
            return null;
        }
        if (!preg_match('/^([a-f0-9]{64})\b/i', trim($raw), $m)) {
            return false;
        }
        $actual = hash_file('sha256', $filepath);
        return is_string($actual) && hash_equals(strtolower($m[1]), strtolower($actual));
    }

    /**
     * Recursively delete directory
     */
    private static function deleteDirRecursive(string $dir): void {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? self::deleteDirRecursive($path) : nhSafeUnlink($path);
        }
        nhStreamCall(static fn (): bool => rmdir($dir), $_);
    }

    /**
     * App version reader
     */
    private static function getAppVersion(): string {
        if (defined('APP_VERSION')) {
            return (string)APP_VERSION;
        }
        $path = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3)) . '/version_metadata.json';
        if (file_exists($path)) {
            $data = json_decode(file_get_contents($path), true);
            return $data['next_version'] ?? '2.0.5';
        }
        return '2.0.5';
    }

    /**
     * Format byte sizes
     */
    public static function humanSize(int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }

}
