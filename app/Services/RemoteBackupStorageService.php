<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Pure-PHP Off-Site Backup Storage Adapter (Hostinger Shared Hosting Certified)
 *
 * Streams backup archives off-server using native PHP cURL + OpenSSL (no Node/Python/SDK bloat):
 * - S3-Compatible Object Storage (AWS S3, Cloudflare R2, Backblaze B2, Wasabi, MinIO via AWS SigV4)
 * - FTP / FTPS Explicit TLS / SFTP over SSH (cURL native transport, works without ext-ftp/ext-ssh2)
 * - Dropbox API v2 (OAuth2 Refresh Token + Single/Session Streamed Upload)
 * - Google Drive API v3 (OAuth2 Refresh Token OR Service Account RS256 JWT + Resumable Upload)
 */
class RemoteBackupStorageService {

    public const PROVIDERS = ['none', 's3', 'ftp', 'sftp', 'dropbox', 'google_drive'];

    private const SECRET_KEYS = [
        'backup_s3_secret_key',
        'backup_ftp_password',
        'backup_dropbox_access_token',
        'backup_dropbox_refresh_token',
        'backup_dropbox_app_secret',
        'backup_gdrive_client_secret',
        'backup_gdrive_refresh_token',
        'backup_gdrive_service_account_json',
    ];

    private const PLAIN_KEYS = [
        'backup_remote_provider',
        'backup_remote_auto_upload',
        'backup_s3_endpoint',
        'backup_s3_region',
        'backup_s3_bucket',
        'backup_s3_prefix',
        'backup_s3_access_key',
        'backup_s3_path_style',
        'backup_ftp_host',
        'backup_ftp_port',
        'backup_ftp_username',
        'backup_ftp_path',
        'backup_ftp_tls',
        'backup_dropbox_app_key',
        'backup_dropbox_folder',
        'backup_gdrive_client_id',
        'backup_gdrive_folder_id',
    ];

    /**
     * Load normalized off-site backup configuration from site_settings.
     *
     * @return array<string, mixed>
     */
    public static function getConfig(bool $decryptSecrets = false): array {
        $cfg = [];
        foreach (self::PLAIN_KEYS as $k) {
            $cfg[$k] = function_exists('getSetting') ? (string)getSetting($k, '') : '';
        }
        $provider = strtolower(trim((string)($cfg['backup_remote_provider'] ?? 'none')));
        $cfg['backup_remote_provider'] = in_array($provider, self::PROVIDERS, true) ? $provider : 'none';
        $cfg['backup_remote_auto_upload'] = (($cfg['backup_remote_auto_upload'] ?? '0') === '1') ? '1' : '0';
        $cfg['backup_s3_region'] = $cfg['backup_s3_region'] !== '' ? $cfg['backup_s3_region'] : 'us-east-1';
        $cfg['backup_s3_prefix'] = trim($cfg['backup_s3_prefix'] !== '' ? $cfg['backup_s3_prefix'] : 'nexhire-backups', '/');
        $cfg['backup_s3_path_style'] = (($cfg['backup_s3_path_style'] ?? '0') === '1') ? '1' : '0';
        $defaultFtpPort = ($cfg['backup_remote_provider'] === 'sftp') ? 22 : 21;
        $cfg['backup_ftp_port'] = (string)max(1, min(65535, (int)($cfg['backup_ftp_port'] ?: $defaultFtpPort)));
        $cfg['backup_ftp_path'] = trim($cfg['backup_ftp_path'] !== '' ? $cfg['backup_ftp_path'] : 'nexhire-backups', '/');
        $cfg['backup_ftp_tls'] = ($cfg['backup_ftp_tls'] === '0') ? '0' : '1';
        $cfg['backup_dropbox_folder'] = '/' . trim($cfg['backup_dropbox_folder'] !== '' ? $cfg['backup_dropbox_folder'] : 'NexHireBackups', '/');

        foreach (self::SECRET_KEYS as $sk) {
            $raw = function_exists('getSetting') ? (string)getSetting($sk, '') : '';
            $cfg['has_' . $sk] = ($raw !== '');
            $cfg[$sk] = ($decryptSecrets && $raw !== '')
                ? (function_exists('decryptSettingSecret') ? decryptSettingSecret($raw) : $raw)
                : '';
        }

        return $cfg;
    }

    /**
     * Save off-site backup storage settings securely (secrets encrypted with AES-256-GCM).
     *
     * @param array<string, mixed> $input
     */
    public static function saveConfig(array $input): void {
        $db = getDB();
        $provider = strtolower(trim((string)($input['backup_remote_provider'] ?? 'none')));
        if (!in_array($provider, self::PROVIDERS, true)) {
            $provider = 'none';
        }

        $plainValues = [
            'backup_remote_provider'    => $provider,
            'backup_remote_auto_upload' => !empty($input['backup_remote_auto_upload']) ? '1' : '0',
            'backup_s3_endpoint'        => trim((string)($input['backup_s3_endpoint'] ?? '')),
            'backup_s3_region'          => trim((string)($input['backup_s3_region'] ?? 'us-east-1')) ?: 'us-east-1',
            'backup_s3_bucket'          => trim((string)($input['backup_s3_bucket'] ?? '')),
            'backup_s3_prefix'          => trim((string)($input['backup_s3_prefix'] ?? 'nexhire-backups'), '/'),
            'backup_s3_access_key'      => trim((string)($input['backup_s3_access_key'] ?? '')),
            'backup_s3_path_style'      => !empty($input['backup_s3_path_style']) ? '1' : '0',
            'backup_ftp_host'           => trim((string)($input['backup_ftp_host'] ?? '')),
            'backup_ftp_port'           => (string)max(1, min(65535, (int)($input['backup_ftp_port'] ?? ($provider === 'sftp' ? 22 : 21)))),
            'backup_ftp_username'       => trim((string)($input['backup_ftp_username'] ?? '')),
            'backup_ftp_path'           => trim((string)($input['backup_ftp_path'] ?? 'nexhire-backups'), '/'),
            'backup_ftp_tls'            => ($provider === 'sftp') ? '0' : (!empty($input['backup_ftp_tls']) ? '1' : '0'),
            'backup_dropbox_app_key'    => trim((string)($input['backup_dropbox_app_key'] ?? '')),
            'backup_dropbox_folder'     => '/' . trim((string)($input['backup_dropbox_folder'] ?? 'NexHireBackups'), '/'),
            'backup_gdrive_client_id'   => trim((string)($input['backup_gdrive_client_id'] ?? '')),
            'backup_gdrive_folder_id'   => trim((string)($input['backup_gdrive_folder_id'] ?? '')),
        ];

        foreach ($plainValues as $key => $val) {
            self::upsertSetting($db, $key, $val);
        }

        foreach (self::SECRET_KEYS as $sk) {
            if (!array_key_exists($sk, $input)) {
                continue;
            }
            $raw = trim((string)$input[$sk]);
            if ($raw === '' || str_starts_with($raw, '••••') || str_contains($raw, '***')) {
                continue;
            }
            $stored = function_exists('encryptSettingSecret') ? encryptSettingSecret($raw) : $raw;
            self::upsertSetting($db, $sk, $stored);
        }

        if (class_exists('Cache')) {
            \Cache::forget('site_settings_all');
        }
        if (class_exists('CacheInvalidator')) {
            \CacheInvalidator::onSettingsMutated();
        }
    }

    /**
     * Test connectivity & credentials for the configured off-site backup provider.
     *
     * @param array<string, mixed>|null $overrideCfg
     * @return array{success: bool, provider: string, message: string, error: string}
     */
    public static function testConnection(?array $overrideCfg = null, ?callable $transport = null): array {
        $cfg = $overrideCfg !== null ? $overrideCfg : self::getConfig(true);
        $provider = strtolower(trim((string)($cfg['backup_remote_provider'] ?? 'none')));
        $http = $transport ?? [self::class, 'defaultCurlTransport'];

        try {
            if ($provider === 'none' || $provider === '') {
                return ['success' => false, 'provider' => 'none', 'message' => '', 'error' => 'No remote storage provider selected.'];
            }
            if ($provider === 's3') {
                self::validateS3Config($cfg);
                $probeUrl = self::buildS3ObjectUrl($cfg, '.nexhire_probe');
                $headers = self::signS3Request('HEAD', $probeUrl, $cfg, 'UNSIGNED-PAYLOAD');
                $res = $http('HEAD', $probeUrl, $headers, '', []);
                $code = (int)($res['status'] ?? 0);
                // 200 or 404 proves bucket auth + SigV4 + endpoint connectivity; 401/403 means invalid credentials
                if ($code === 200 || $code === 204 || $code === 404) {
                    return ['success' => true, 'provider' => 's3', 'message' => "Connected to S3 bucket '{$cfg['backup_s3_bucket']}' cleanly (HTTP {$code}).", 'error' => ''];
                }
                throw new \RuntimeException("S3 connection test failed with HTTP {$code}: " . substr((string)($res['body'] ?? ''), 0, 200));
            }
            if ($provider === 'ftp' || $provider === 'sftp') {
                self::validateFtpConfig($cfg);
                $scheme = self::getFtpScheme($provider, $cfg);
                $isSftp = ($scheme === 'sftp');
                if ($isSftp && $transport === null && !in_array('sftp', curl_version()['protocols'] ?? [], true)) {
                    throw new \RuntimeException('PHP libcurl on this server does not have SFTP protocol compiled in.');
                }
                $url = self::buildFtpBaseUrl($cfg, '', $provider) . '/';
                $res = $http('FTP_LIST', $url, [], '', [
                    'ftp_userpwd' => $cfg['backup_ftp_username'] . ':' . $cfg['backup_ftp_password'],
                    'ftp_tls' => (!$isSftp && ($cfg['backup_ftp_tls'] ?? '1') === '1'),
                    'is_sftp' => $isSftp,
                ]);
                if (!empty($res['ok']) || ((int)($res['errno'] ?? 0) === 0 && (int)($res['status'] ?? 0) < 400)) {
                    return ['success' => true, 'provider' => $provider, 'message' => "Connected cleanly to {$scheme}://{$cfg['backup_ftp_host']}:{$cfg['backup_ftp_port']}.", 'error' => ''];
                }
                throw new \RuntimeException(strtoupper($scheme) . ' connection test failed: ' . (string)($res['error'] ?? ('HTTP/FTP code ' . ($res['status'] ?? 0))));
            }
            if ($provider === 'dropbox') {
                $token = self::resolveDropboxAccessToken($cfg, $http);
                $res = $http('POST', 'https://api.dropboxapi.com/2/users/get_current_account', [
                    'Authorization: Bearer ' . $token,
                ], '', []);
                if ((int)($res['status'] ?? 0) === 200) {
                    $json = json_decode((string)$res['body'], true) ?: [];
                    $acct = (string)($json['email'] ?? $json['name']['display_name'] ?? 'Dropbox account');
                    return ['success' => true, 'provider' => 'dropbox', 'message' => "Connected cleanly to Dropbox ({$acct}).", 'error' => ''];
                }
                throw new \RuntimeException("Dropbox verification failed (HTTP " . ($res['status'] ?? 0) . ').');
            }
            if ($provider === 'google_drive') {
                $token = self::resolveGoogleDriveAccessToken($cfg, $http);
                $res = $http('GET', 'https://www.googleapis.com/drive/v3/about?fields=user(emailAddress,displayName)', [
                    'Authorization: Bearer ' . $token,
                ], '', []);
                if ((int)($res['status'] ?? 0) === 200) {
                    $json = json_decode((string)$res['body'], true) ?: [];
                    $who = (string)($json['user']['emailAddress'] ?? $json['user']['displayName'] ?? 'Google Drive');
                    return ['success' => true, 'provider' => 'google_drive', 'message' => "Connected cleanly to Google Drive ({$who}).", 'error' => ''];
                }
                throw new \RuntimeException("Google Drive verification failed (HTTP " . ($res['status'] ?? 0) . ').');
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'provider' => $provider, 'message' => '', 'error' => $e->getMessage()];
        }

        return ['success' => false, 'provider' => $provider, 'message' => '', 'error' => 'Unsupported provider.'];
    }

    /**
     * Push a local backup archive (plus .sha256 sidecar when present) to the configured off-site destination.
     *
     * @param array<string, mixed> $options
     * @return array{attempted: bool, success: bool, provider: string, remote_target: string, error: string}
     */
    public static function uploadBackupFile(string $localFilePath, array $options = [], ?callable $transport = null): array {
        $cfg = $options['config'] ?? self::getConfig(true);
        $provider = strtolower(trim((string)($cfg['backup_remote_provider'] ?? 'none')));
        $basename = basename($localFilePath);

        if ($provider === 'none' || $provider === '') {
            return ['attempted' => false, 'success' => false, 'provider' => 'none', 'remote_target' => '', 'error' => 'Off-site backup provider is disabled.'];
        }
        if (!is_file($localFilePath) || !is_readable($localFilePath)) {
            return ['attempted' => false, 'success' => false, 'provider' => $provider, 'remote_target' => '', 'error' => "Backup file not found: {$basename}"];
        }

        if (class_exists('BackupManager')) {
            \BackupManager::applyLongRunningGuards(0, '512M');
        }

        $http = $transport ?? [self::class, 'defaultCurlTransport'];
        $sidecarPath = $localFilePath . '.sha256';
        $result = ['attempted' => true, 'success' => false, 'provider' => $provider, 'remote_target' => '', 'error' => ''];

        try {
            $remoteTarget = self::dispatchUpload($provider, $cfg, $localFilePath, $basename, $http);
            if (is_file($sidecarPath)) {
                try {
                    self::dispatchUpload($provider, $cfg, $sidecarPath, basename($sidecarPath), $http);
                } catch (\Throwable $_sidecarErr) {
                    error_log('[RemoteBackupStorageService] Sidecar checksum upload failed (non-fatal): ' . $_sidecarErr->getMessage());
                }
            }
            $result = [
                'attempted' => true,
                'success' => true,
                'provider' => $provider,
                'remote_target' => $remoteTarget,
                'error' => '',
            ];
        } catch (\Throwable $e) {
            error_log("[REMOTE BACKUP UPLOAD FAILED] provider={$provider} file={$basename}: " . $e->getMessage());
            $result = [
                'attempted' => true,
                'success' => false,
                'provider' => $provider,
                'remote_target' => '',
                'error' => $e->getMessage(),
            ];
        }

        self::recordSyncStatus($basename, $result);
        return $result;
    }

    /**
     * Read recorded off-site sync status map keyed by backup filename.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getSyncStatusMap(): array {
        $path = self::getStatusFilePath();
        if (!is_file($path)) {
            return [];
        }
        $raw = nhReadFile($path);
        $decoded = $raw !== null ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Get the latest successful off-site upload record for dashboard and updates monitoring.
     *
     * @return array<string, mixed>|null
     */
    public static function getLastSuccessfulUpload(): ?array {
        $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $lastFile = $base . '/writable/backups/remote_last_success.json';
        if (is_file($lastFile)) {
            $raw = nhReadFile($lastFile);
            $decoded = $raw !== null ? json_decode($raw, true) : null;
            if (is_array($decoded) && !empty($decoded['synced_at'])) {
                return $decoded;
            }
        }
        $map = self::getSyncStatusMap();
        $latest = null;
        foreach ($map as $file => $info) {
            if (empty($info['success'])) {
                continue;
            }
            if ($latest === null || strcmp((string)($info['synced_at'] ?? ''), $latest['synced_at']) > 0) {
                $latest = [
                    'file' => $file,
                    'provider' => (string)($info['provider'] ?? ''),
                    'remote_target' => (string)($info['remote_target'] ?? ''),
                    'synced_at' => (string)($info['synced_at'] ?? ''),
                ];
            }
        }
        return $latest;
    }

    private static function recordSyncStatus(string $filename, array $status): void {
        $path = self::getStatusFilePath();
        $map = self::getSyncStatusMap();
        $syncedAt = date('c');
        $map[$filename] = [
            'success' => !empty($status['success']),
            'provider' => (string)($status['provider'] ?? ''),
            'remote_target' => (string)($status['remote_target'] ?? ''),
            'error' => (string)($status['error'] ?? ''),
            'synced_at' => $syncedAt,
        ];
        if (count($map) > 50) {
            $map = array_slice($map, -50, 50, true);
        }
        nhWriteFileAtomic($path, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        if (!empty($status['success'])) {
            $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
            nhWriteFileAtomic($base . '/writable/backups/remote_last_success.json', json_encode([
                'file' => $filename,
                'provider' => (string)($status['provider'] ?? ''),
                'remote_target' => (string)($status['remote_target'] ?? ''),
                'synced_at' => $syncedAt,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }
    }

    private static function getStatusFilePath(): string {
        $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        return $base . '/writable/backups/remote_sync_status.json';
    }

    private static function dispatchUpload(string $provider, array $cfg, string $localFile, string $remoteName, callable $http): string {
        return match ($provider) {
            's3' => self::uploadToS3($cfg, $localFile, $remoteName, $http),
            'ftp', 'sftp' => self::uploadToFtp($cfg, $localFile, $remoteName, $http, $provider),
            'dropbox' => self::uploadToDropbox($cfg, $localFile, $remoteName, $http),
            'google_drive' => self::uploadToGoogleDrive($cfg, $localFile, $remoteName, $http),
            default => throw new \RuntimeException("Unsupported remote backup provider: {$provider}"),
        };
    }

    private static function uploadToS3(array $cfg, string $localFile, string $remoteName, callable $http): string {
        self::validateS3Config($cfg);
        $url = self::buildS3ObjectUrl($cfg, $remoteName);
        $payloadHash = hash_file('sha256', $localFile) ?: 'UNSIGNED-PAYLOAD';
        $headers = self::signS3Request('PUT', $url, $cfg, $payloadHash, [
            'Content-Type' => str_ends_with($remoteName, '.sha256') ? 'text/plain' : 'application/octet-stream',
            'Content-Length' => (string)filesize($localFile),
        ]);
        $res = $http('PUT_FILE', $url, $headers, $localFile, []);
        $code = (int)($res['status'] ?? 0);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException("S3 upload failed (HTTP {$code}): " . substr((string)($res['body'] ?? $res['error'] ?? ''), 0, 200));
        }
        $prefix = trim((string)($cfg['backup_s3_prefix'] ?? ''), '/');
        return 's3://' . $cfg['backup_s3_bucket'] . '/' . ($prefix !== '' ? ($prefix . '/') : '') . $remoteName;
    }

    /**
     * Sign an S3-compatible HTTP request using AWS Signature Version 4 (AWS4-HMAC-SHA256).
     *
     * @param array<string, string> $extraHeaders
     * @return string[] Formatted HTTP header lines
     */
    public static function signS3Request(string $method, string $url, array $cfg, string $payloadSha256, array $extraHeaders = []): array {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host'])) {
            throw new \RuntimeException('Invalid S3 object URL.');
        }
        $host = $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
        $uriPath = $parts['path'] ?? '/';
        $queryString = $parts['query'] ?? '';
        $region = trim((string)($cfg['backup_s3_region'] ?? 'us-east-1')) ?: 'us-east-1';
        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');

        $canonHeaders = [
            'host' => strtolower($host),
            'x-amz-content-sha256' => $payloadSha256,
            'x-amz-date' => $amzDate,
        ];
        foreach ($extraHeaders as $hk => $hv) {
            $canonHeaders[strtolower($hk)] = trim((string)$hv);
        }
        ksort($canonHeaders);

        $headerBlock = '';
        $signedList = [];
        foreach ($canonHeaders as $k => $v) {
            $headerBlock .= $k . ':' . $v . "\n";
            $signedList[] = $k;
        }
        $signedHeaders = implode(';', $signedList);
        $canonicalReq = implode("\n", [
            strtoupper($method),
            $uriPath,
            $queryString,
            $headerBlock,
            $signedHeaders,
            $payloadSha256,
        ]);

        $scope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalReq),
        ]);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . (string)$cfg['backup_s3_secret_key'], true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $auth = "AWS4-HMAC-SHA256 Credential={$cfg['backup_s3_access_key']}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";
        $formatted = [];
        foreach ($canonHeaders as $k => $v) {
            if ($k === 'host' || $k === 'content-length') {
                continue;
            }
            $formatted[] = $k . ': ' . $v;
        }
        $formatted[] = 'Authorization: ' . $auth;
        return $formatted;
    }

    private static function buildS3ObjectUrl(array $cfg, string $objectName): string {
        $bucket = trim((string)($cfg['backup_s3_bucket'] ?? ''));
        $region = trim((string)($cfg['backup_s3_region'] ?? 'us-east-1')) ?: 'us-east-1';
        $prefix = trim((string)($cfg['backup_s3_prefix'] ?? ''), '/');
        $key = ($prefix !== '' ? ($prefix . '/') : '') . ltrim($objectName, '/');
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', $key)));
        $endpoint = rtrim(trim((string)($cfg['backup_s3_endpoint'] ?? '')), '/');

        if ($endpoint === '') {
            $endpoint = "https://s3.{$region}.amazonaws.com";
        } elseif (!preg_match('#^https?://#i', $endpoint)) {
            $endpoint = 'https://' . $endpoint;
        }
        $parsed = parse_url($endpoint);
        $scheme = strtolower((string)($parsed['scheme'] ?? 'https'));
        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new \RuntimeException('Invalid S3 endpoint scheme.');
        }
        $host = (string)($parsed['host'] ?? '');
        $port = !empty($parsed['port']) ? ':' . (int)$parsed['port'] : '';

        if (($cfg['backup_s3_path_style'] ?? '0') === '1') {
            return "{$scheme}://{$host}{$port}/" . rawurlencode($bucket) . "/{$encodedKey}";
        }
        return "{$scheme}://{$bucket}.{$host}{$port}/{$encodedKey}";
    }

    private static function validateS3Config(array $cfg): void {
        if (trim((string)($cfg['backup_s3_bucket'] ?? '')) === ''
            || trim((string)($cfg['backup_s3_access_key'] ?? '')) === ''
            || trim((string)($cfg['backup_s3_secret_key'] ?? '')) === '') {
            throw new \RuntimeException('S3 configuration requires Bucket, Access Key, and Secret Key.');
        }
    }

    private static function getFtpScheme(string $provider, array $cfg): string {
        if ($provider === 'sftp') {
            return 'sftp';
        }
        return (($cfg['backup_ftp_tls'] ?? '1') === '1') ? 'ftps' : 'ftp';
    }

    private static function uploadToFtp(array $cfg, string $localFile, string $remoteName, callable $http, string $provider = 'ftp'): string {
        self::validateFtpConfig($cfg);
        $scheme = self::getFtpScheme($provider, $cfg);
        $isSftp = ($scheme === 'sftp');
        if ($isSftp && !in_array('sftp', curl_version()['protocols'] ?? [], true)) {
            throw new \RuntimeException('PHP libcurl on this server does not have SFTP protocol compiled in.');
        }
        $url = self::buildFtpBaseUrl($cfg, $remoteName, $provider);
        $res = $http('FTP_PUT_FILE', $url, [], $localFile, [
            'ftp_userpwd' => $cfg['backup_ftp_username'] . ':' . $cfg['backup_ftp_password'],
            'ftp_tls' => (!$isSftp && ($cfg['backup_ftp_tls'] ?? '1') === '1'),
            'is_sftp' => $isSftp,
        ]);
        if (empty($res['ok']) && ((int)($res['errno'] ?? 0) !== 0 || (int)($res['status'] ?? 0) >= 400)) {
            throw new \RuntimeException(strtoupper($scheme) . ' upload failed: ' . (string)($res['error'] ?? ('code ' . ($res['status'] ?? 0))));
        }
        return $url;
    }

    private static function buildFtpBaseUrl(array $cfg, string $remoteName, string $provider = 'ftp'): string {
        $host = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string)($cfg['backup_ftp_host'] ?? ''));
        $scheme = self::getFtpScheme($provider, $cfg);
        $port = (int)($cfg['backup_ftp_port'] ?? ($scheme === 'sftp' ? 22 : 21));
        $dir = trim((string)($cfg['backup_ftp_path'] ?? ''), '/');
        $path = ($dir !== '' ? '/' . implode('/', array_map('rawurlencode', explode('/', $dir))) : '')
            . ($remoteName !== '' ? '/' . rawurlencode($remoteName) : '');
        return "{$scheme}://{$host}:{$port}{$path}";
    }

    private static function validateFtpConfig(array $cfg): void {
        if (trim((string)($cfg['backup_ftp_host'] ?? '')) === ''
            || trim((string)($cfg['backup_ftp_username'] ?? '')) === ''
            || (string)($cfg['backup_ftp_password'] ?? '') === '') {
            throw new \RuntimeException('FTP/FTPS configuration requires Host, Username, and Password.');
        }
    }

    private static function resolveDropboxAccessToken(array $cfg, callable $http): string {
        $refresh = trim((string)($cfg['backup_dropbox_refresh_token'] ?? ''));
        $appKey = trim((string)($cfg['backup_dropbox_app_key'] ?? ''));
        $appSecret = trim((string)($cfg['backup_dropbox_app_secret'] ?? ''));

        if ($refresh !== '' && $appKey !== '' && $appSecret !== '') {
            $body = http_build_query([
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => $appKey,
                'client_secret' => $appSecret,
            ]);
            $res = $http('POST', 'https://api.dropboxapi.com/oauth2/token', [
                'Content-Type: application/x-www-form-urlencoded',
            ], $body, []);
            $json = json_decode((string)($res['body'] ?? ''), true);
            if ((int)($res['status'] ?? 0) === 200 && !empty($json['access_token'])) {
                return (string)$json['access_token'];
            }
            throw new \RuntimeException('Dropbox token refresh failed: ' . substr((string)($res['body'] ?? ''), 0, 200));
        }

        $token = trim((string)($cfg['backup_dropbox_access_token'] ?? ''));
        if ($token === '') {
            throw new \RuntimeException('Dropbox requires either an Access Token or Refresh Token + App Key/Secret.');
        }
        return $token;
    }

    private static function uploadToDropbox(array $cfg, string $localFile, string $remoteName, callable $http): string {
        $token = self::resolveDropboxAccessToken($cfg, $http);
        $folder = '/' . trim((string)($cfg['backup_dropbox_folder'] ?? '/NexHireBackups'), '/');
        $dropboxPath = $folder . '/' . $remoteName;
        $size = (int)filesize($localFile);
        $chunkSize = 8 * 1024 * 1024; // 8 MiB chunked session threshold for shared-hosting low memory

        if ($size <= 50 * 1024 * 1024) {
            $apiArg = json_encode([
                'path' => $dropboxPath,
                'mode' => 'overwrite',
                'autorename' => false,
                'mute' => true,
            ], JSON_UNESCAPED_SLASHES);
            $res = $http('POST_FILE', 'https://content.dropboxapi.com/2/files/upload', [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . $apiArg,
                'Content-Type: application/octet-stream',
                'Content-Length: ' . $size,
            ], $localFile, []);
            if ((int)($res['status'] ?? 0) < 200 || (int)($res['status'] ?? 0) >= 300) {
                throw new \RuntimeException('Dropbox upload failed (HTTP ' . ($res['status'] ?? 0) . '): ' . substr((string)($res['body'] ?? ''), 0, 200));
            }
            return 'dropbox:' . $dropboxPath;
        }

        // Large files: Dropbox chunked upload session
        $openErr = null;
        $fp = is_readable($localFile) ? nhStreamCall(static fn () => fopen($localFile, 'rb'), $openErr) : false;
        if (!$fp) {
            throw new \RuntimeException('Unable to open backup file for Dropbox chunked upload' . ($openErr ? ": {$openErr}" : '.'));
        }
        try {
            $offset = 0;
            $sessionId = '';
            while (!feof($fp)) {
                $chunk = fread($fp, $chunkSize);
                if ($chunk === false) {
                    throw new \RuntimeException('Failed reading chunk for Dropbox upload.');
                }
                if ($sessionId === '') {
                    $arg = json_encode(['close' => false]);
                    $res = $http('POST', 'https://content.dropboxapi.com/2/files/upload_session/start', [
                        'Authorization: Bearer ' . $token,
                        'Dropbox-API-Arg: ' . $arg,
                        'Content-Type: application/octet-stream',
                    ], $chunk, []);
                    $json = json_decode((string)($res['body'] ?? ''), true);
                    if ((int)($res['status'] ?? 0) !== 200 || empty($json['session_id'])) {
                        throw new \RuntimeException('Dropbox session start failed.');
                    }
                    $sessionId = (string)$json['session_id'];
                } else {
                    $arg = json_encode(['cursor' => ['session_id' => $sessionId, 'offset' => $offset], 'close' => false]);
                    $res = $http('POST', 'https://content.dropboxapi.com/2/files/upload_session/append_v2', [
                        'Authorization: Bearer ' . $token,
                        'Dropbox-API-Arg: ' . $arg,
                        'Content-Type: application/octet-stream',
                    ], $chunk, []);
                    if ((int)($res['status'] ?? 0) !== 200) {
                        throw new \RuntimeException('Dropbox session append failed at offset ' . $offset);
                    }
                }
                $offset += strlen($chunk);
            }
            $finishArg = json_encode([
                'cursor' => ['session_id' => $sessionId, 'offset' => $offset],
                'commit' => ['path' => $dropboxPath, 'mode' => 'overwrite', 'autorename' => false, 'mute' => true],
            ], JSON_UNESCAPED_SLASHES);
            $finRes = $http('POST', 'https://content.dropboxapi.com/2/files/upload_session/finish', [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . $finishArg,
                'Content-Type: application/octet-stream',
            ], '', []);
            if ((int)($finRes['status'] ?? 0) !== 200) {
                throw new \RuntimeException('Dropbox session finish failed (HTTP ' . ($finRes['status'] ?? 0) . ').');
            }
        } finally {
            fclose($fp);
        }

        return 'dropbox:' . $dropboxPath;
    }

    private static function resolveGoogleDriveAccessToken(array $cfg, callable $http): string {
        $saRaw = trim((string)($cfg['backup_gdrive_service_account_json'] ?? ''));
        if ($saRaw !== '') {
            $sa = json_decode($saRaw, true);
            if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
                throw new \RuntimeException('Invalid Google Service Account JSON (requires client_email and private_key).');
            }
            $now = time();
            $jwtHeader = self::base64UrlEncode((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $jwtClaim = self::base64UrlEncode((string)json_encode([
                'iss' => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/drive.file',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_UNESCAPED_SLASHES));
            $signingInput = $jwtHeader . '.' . $jwtClaim;
            $sig = '';
            $signErr = null;
            $signed = function_exists('openssl_sign')
                ? nhStreamCall(static fn (): bool => openssl_sign($signingInput, $sig, (string)$sa['private_key'], OPENSSL_ALGO_SHA256), $signErr)
                : false;
            if (!$signed) {
                throw new \RuntimeException('OpenSSL RS256 signing failed for Google Service Account JWT' . ($signErr ? ": {$signErr}" : '.'));
            }
            $assertion = $signingInput . '.' . self::base64UrlEncode($sig);
            $res = $http('POST', 'https://oauth2.googleapis.com/token', [
                'Content-Type: application/x-www-form-urlencoded',
            ], http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]), []);
            $json = json_decode((string)($res['body'] ?? ''), true);
            if ((int)($res['status'] ?? 0) === 200 && !empty($json['access_token'])) {
                return (string)$json['access_token'];
            }
            throw new \RuntimeException('Google Service Account OAuth exchange failed (HTTP ' . ($res['status'] ?? 0) . ').');
        }

        $clientId = trim((string)($cfg['backup_gdrive_client_id'] ?? ''));
        $clientSecret = trim((string)($cfg['backup_gdrive_client_secret'] ?? ''));
        $refresh = trim((string)($cfg['backup_gdrive_refresh_token'] ?? ''));
        if ($clientId === '' || $clientSecret === '' || $refresh === '') {
            throw new \RuntimeException('Google Drive requires either OAuth Client ID/Secret/Refresh Token or Service Account JSON.');
        }
        $res = $http('POST', 'https://oauth2.googleapis.com/token', [
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refresh,
        ]), []);
        $json = json_decode((string)($res['body'] ?? ''), true);
        if ((int)($res['status'] ?? 0) === 200 && !empty($json['access_token'])) {
            return (string)$json['access_token'];
        }
        throw new \RuntimeException('Google Drive OAuth token refresh failed (HTTP ' . ($res['status'] ?? 0) . ').');
    }

    private static function uploadToGoogleDrive(array $cfg, string $localFile, string $remoteName, callable $http): string {
        $token = self::resolveGoogleDriveAccessToken($cfg, $http);
        $folderId = trim((string)($cfg['backup_gdrive_folder_id'] ?? ''));
        $size = (int)filesize($localFile);
        $meta = ['name' => $remoteName];
        if ($folderId !== '') {
            $meta['parents'] = [$folderId];
        }
        $metaJson = (string)json_encode($meta, JSON_UNESCAPED_SLASHES);

        // Initiate resumable upload session so large backups stream without holding full file in RAM
        $initRes = $http('POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json; charset=UTF-8',
            'X-Upload-Content-Type: application/octet-stream',
            'X-Upload-Content-Length: ' . $size,
        ], $metaJson, ['capture_headers' => true]);

        $initStatus = (int)($initRes['status'] ?? 0);
        $uploadUrl = (string)($initRes['headers']['location'] ?? '');
        if ($initStatus < 200 || $initStatus >= 300 || $uploadUrl === '') {
            throw new \RuntimeException("Google Drive resumable session start failed (HTTP {$initStatus}).");
        }

        $putRes = $http('PUT_FILE', $uploadUrl, [
            'Content-Type: application/octet-stream',
            'Content-Length: ' . $size,
        ], $localFile, []);
        $putStatus = (int)($putRes['status'] ?? 0);
        if ($putStatus < 200 || $putStatus >= 300) {
            throw new \RuntimeException("Google Drive upload failed (HTTP {$putStatus}).");
        }
        $created = json_decode((string)($putRes['body'] ?? ''), true) ?: [];
        $fileId = (string)($created['id'] ?? $remoteName);
        return 'gdrive://file/' . $fileId;
    }

    /**
     * Native PHP cURL streaming HTTP/FTPS transport.
     *
     * @param string[] $headers
     * @param array<string, mixed> $opts
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, errno: int, error: string}
     */
    public static function defaultCurlTransport(string $method, string $url, array $headers, string $bodyOrPath, array $opts = []): array {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('PHP cURL extension is required for off-site backup transfers.');
        }

        $ch = curl_init();
        $respHeaders = [];
        $fp = null;

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, string $headerLine) use (&$respHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        if ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'HEAD');
        } elseif ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyOrPath);
        } elseif ($method === 'POST_FILE') {
            $fp = fopen($bodyOrPath, 'rb');
            if (!$fp) {
                curl_close($ch);
                throw new \RuntimeException('Unable to open file stream for POST upload.');
            }
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_INFILE, $fp);
            curl_setopt($ch, CURLOPT_INFILESIZE, (int)filesize($bodyOrPath));
            curl_setopt($ch, CURLOPT_READFUNCTION, function ($ch, $stream, int $length) use ($fp): string {
                return (string)fread($fp, $length);
            });
        } elseif ($method === 'PUT_FILE' || $method === 'FTP_PUT_FILE') {
            $fp = fopen($bodyOrPath, 'rb');
            if (!$fp) {
                curl_close($ch);
                throw new \RuntimeException('Unable to open file stream for PUT upload.');
            }
            curl_setopt($ch, CURLOPT_UPLOAD, true);
            curl_setopt($ch, CURLOPT_INFILE, $fp);
            curl_setopt($ch, CURLOPT_INFILESIZE, (int)filesize($bodyOrPath));
            if ($method === 'FTP_PUT_FILE') {
                curl_setopt($ch, CURLOPT_USERPWD, (string)($opts['ftp_userpwd'] ?? ''));
                curl_setopt($ch, CURLOPT_FTP_CREATE_MISSING_DIRS, defined('CURLFTPCREATE_DIR_RETRY') ? CURLFTPCREATE_DIR_RETRY : 2);
                if (!empty($opts['is_sftp'])) {
                    curl_setopt($ch, CURLOPT_SSH_AUTH_TYPES, CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD);
                } elseif (!empty($opts['ftp_tls'])) {
                    curl_setopt($ch, CURLOPT_USE_SSL, CURLUSESSL_ALL);
                    curl_setopt($ch, CURLOPT_FTPSSLAUTH, CURLFTPAUTH_TLS);
                }
            }
        } elseif ($method === 'FTP_LIST') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
            curl_setopt($ch, CURLOPT_USERPWD, (string)($opts['ftp_userpwd'] ?? ''));
            if (!empty($opts['is_sftp'])) {
                curl_setopt($ch, CURLOPT_SSH_AUTH_TYPES, CURLSSH_AUTH_PASSWORD | CURLSSH_AUTH_KEYBOARD);
            } elseif (!empty($opts['ftp_tls'])) {
                curl_setopt($ch, CURLOPT_USE_SSL, CURLUSESSL_ALL);
                curl_setopt($ch, CURLOPT_FTPSSLAUTH, CURLFTPAUTH_TLS);
            }
        } elseif ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if ($bodyOrPath !== '') {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyOrPath);
            }
        }

        $body = (string)curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (is_resource($fp)) {
            fclose($fp);
        }

        return [
            'ok' => ($errno === 0 && $status >= 200 && $status < 300),
            'status' => $status,
            'body' => $body,
            'headers' => $respHeaders,
            'errno' => $errno,
            'error' => $err,
        ];
    }

    private static function upsertSetting(\PDO $db, string $key, string $value): void {
        $chk = $db->prepare("SELECT id FROM site_settings WHERE setting_key = ? LIMIT 1");
        $chk->execute([$key]);
        if ($chk->fetchColumn()) {
            $db->prepare("UPDATE site_settings SET setting_value = ?, setting_group = 'backup' WHERE setting_key = ?")
               ->execute([$value, $key]);
        } else {
            $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, 'backup', 'text')")
               ->execute([$key, $value]);
        }
        if (class_exists(\App\Core\SettingsRegistry::class)) {
            \App\Core\SettingsRegistry::invalidateCache();
        } elseif (function_exists('clearSettingsStaticCache')) {
            clearSettingsStaticCache();
        }
    }

    private static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
