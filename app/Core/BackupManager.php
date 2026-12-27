<?php
/**
 * NexHire - BackupManager
 * Database & files backup, archive packaging, verification, and restore engine.
 * Pure-PHP PDO implementation (no mysqldump or external binary required — 100% Hostinger compatible).
 * 
 * Supports:
 * - 3 Backup Types: Full (DB + Uploaded Files), Database only, Files only.
 * - Pure-PHP unbuffered streaming SQL dump (DDL + chunked inserts, BLOBs/NULLs/utf8mb4, O(1) memory).
 * - Self-contained .zip archives with verified manifest.json (v3.0) and SHA-256 integrity checksums.
 * - Full Restore (Replace mode with Atomic Table Swapping & auto-increment recovery).
 * - Merge Restore (Add missing records with smart duplicate detection and relational foreign key remapping, 0 duplicate guarantee).
 * - Automatic Pre-Restore Safety Snapshot & Automated Emergency Rollback on failure.
 * - Application ownership verification (rejects backups from external applications: app_name === 'NexHire').
 * - Schema version inspection (older backups restored and auto-migrated; newer schema backups safely rejected).
 * - Maintenance mode during restore (visitors see 503 "Back soon" page, admin session stays active).
 * - Post-restore cache flushing, non-admin session invalidation, and data integrity verification.
 * - Retention management (configurable backup_retention_limit, protects safety snapshots).
 */

declare(strict_types=1);

if (!trait_exists('BackupCreationTrait', false)) {
    require_once __DIR__ . '/Backup/BackupCreationTrait.php';
}
if (!trait_exists('BackupRestoreEngineTrait', false)) {
    require_once __DIR__ . '/Backup/BackupRestoreEngineTrait.php';
}
if (!trait_exists('BackupMigrationStorageTrait', false)) {
    require_once __DIR__ . '/Backup/BackupMigrationStorageTrait.php';
}
if (!trait_exists('BackupUrlMigrationTrait', false)) {
    require_once __DIR__ . '/Backup/BackupUrlMigrationTrait.php';
}
if (!trait_exists('BackupChunkedJobTrait', false)) {
    require_once __DIR__ . '/Backup/BackupChunkedJobTrait.php';
}

class BackupManager {
    use BackupCreationTrait, BackupRestoreEngineTrait, BackupMigrationStorageTrait, BackupUrlMigrationTrait, BackupChunkedJobTrait;

    private static string $backupDir = '';
    private static ?string $backupDirOverride = null;
    private static int $defaultRetention = 10;
    private static ?int $retentionOverride = null;
    private const ENCRYPTED_EXT = '.zip.enc';
    private const ENC_MAGIC = "NXHBKP1\0";
    private const ENC_MAGIC_PASSPHRASE = "NXHBKP2\0";
    private const ENC_CIPHER = 'aes-256-gcm';
    private const ENC_CHUNK_SIZE = 1048576; // 1 MiB streaming chunks

    /**
     * Raise PHP execution time and memory ceilings and keep running on client disconnect.
     * Essential for shared hosting environments (Hostinger LSAPI / Apache).
     */
    public static function applyLongRunningGuards(int $seconds = 0, string $memory = '512M'): void {
        set_error_handler(static fn (): bool => true);
        try {
            if (function_exists('ignore_user_abort')) {
                ignore_user_abort(true);
            }
            if ($memory !== '' && function_exists('ini_set')) {
                ini_set('memory_limit', $memory);
            }
            if (function_exists('ini_set')) {
                ini_set('max_execution_time', (string)$seconds);
            }
            if (function_exists('set_time_limit')) {
                set_time_limit($seconds);
            }
        } finally {
            restore_error_handler();
        }
    }

    public static function setBackupDir(?string $dir): void {
        self::$backupDirOverride = ($dir !== null && trim($dir) !== '') ? rtrim($dir, '/\\') : null;
        self::$backupDir = '';
        self::init();
    }

    /**
     * Initialize backup storage directory and security guard files
     */
    public static function init(): void {
        self::$backupDir = self::$backupDirOverride ?: ((defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/backups');
        if (function_exists('nhEnsureDir')) {
            nhEnsureDir(self::$backupDir, 0755);
        } elseif (!is_dir(self::$backupDir)) {
            mkdir(self::$backupDir, 0755, true);
        }

        // Ensure strict Apache/LiteSpeed web protection (.htaccess deny-all)
        $htaccessPath = self::$backupDir . '/.htaccess';
        if (!file_exists($htaccessPath)) {
            $htContent = "# Deny all direct web access to backups\n"
                       . "<IfModule mod_authz_core.c>\n"
                       . "    Require all denied\n"
                       . "</IfModule>\n"
                       . "<IfModule !mod_authz_core.c>\n"
                       . "    Order Deny,Allow\n"
                       . "    Deny from all\n"
                       . "</IfModule>\n"
                       . "Options -Indexes -ExecCGI\n";
            if (function_exists('nhWriteFileAtomic')) {
                nhWriteFileAtomic($htaccessPath, $htContent, 0644);
            } else {
                file_put_contents($htaccessPath, $htContent, LOCK_EX);
            }
        }

        // Ensure blank index.html exists
        $indexPath = self::$backupDir . '/index.html';
        if (!file_exists($indexPath)) {
            $guardHtml = '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>Directory access is forbidden.</h1></body></html>';
            if (function_exists('nhWriteFileAtomic')) {
                nhWriteFileAtomic($indexPath, $guardHtml, 0644);
            } else {
                file_put_contents($indexPath, $guardHtml, LOCK_EX);
            }
        }
    }

    /**
     * Get absolute path to backups directory
     */
    public static function getBackupDir(): string {
        self::init();
        return self::$backupDir;
    }

    /**
     * Maintenance mode flag file path
     */
    public static function getMaintenanceFlagPath(): string {
        return (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2)) . '/writable/maintenance.flag';
    }

    /**
     * Check if maintenance mode flag is active
     */
    public static function isMaintenanceMode(): bool {
        return file_exists(self::getMaintenanceFlagPath());
    }

    /**
     * Enable system maintenance mode with structured JSON metadata
     */
    public static function enableMaintenanceMode(array $metadata = []): void {
        $flagPath = self::getMaintenanceFlagPath();
        $payload = array_merge([
            'enabled_at' => date('c'),
            'admin_user_id' => class_exists('Session') ? Session::userId() : null,
            'reason' => 'Database restoration and integrity verification in progress',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ], $metadata);
        if (function_exists('nhWriteFileAtomic')) {
            nhWriteFileAtomic($flagPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 0640);
        } else {
            file_put_contents($flagPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }

    /**
     * Disable system maintenance mode
     */
    public static function disableMaintenanceMode(): void {
        $flagPath = self::getMaintenanceFlagPath();
        if (function_exists('nhSafeUnlink')) {
            nhSafeUnlink($flagPath);
        } elseif (file_exists($flagPath)) {
            unlink($flagPath);
        }
    }

}
