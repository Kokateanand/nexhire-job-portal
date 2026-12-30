<?php
/**
 * NexHire - Pure-PHP PWA Web Push Notification Engine (RFC 8291 aes128gcm + RFC 8292 VAPID ES256)
 * Works 100% natively on Hostinger Shared Hosting using PHP OpenSSL + cURL (zero Node.js or GMP required).
 */
class WebPushService {

    public static function isPwaEnabled(): bool {
        return !function_exists('getSetting') || getSetting('pwa_enabled', '1') === '1';
    }

    public static function isOfflineCacheEnabled(): bool {
        return self::isPwaEnabled() && (!function_exists('getSetting') || getSetting('pwa_offline_cache_enabled', '1') === '1');
    }

    public static function isEnabled(): bool {
        return function_exists('getSetting') && getSetting('web_push_enabled', '1') === '1' && self::isPwaEnabled();
    }

    public static function isCategoryEnabled(string $type): bool {
        if (!self::isEnabled() || !function_exists('getSetting')) {
            return false;
        }
        $lower = strtolower(trim($type));
        if (str_contains($lower, 'message') || $lower === 'chat') {
            return getSetting('web_push_messages_enabled', '1') === '1';
        }
        if (str_contains($lower, 'interview')) {
            return getSetting('web_push_interviews_enabled', '1') === '1';
        }
        if (str_contains($lower, 'job') || $lower === 'alert') {
            return getSetting('web_push_job_alerts_enabled', '1') === '1';
        }
        if (str_contains($lower, 'app') || $lower === 'status') {
            return getSetting('web_push_applications_enabled', '1') === '1';
        }
        return true;
    }

    public static function getVapidPublicKey(): string {
        $pub = function_exists('getSetting') ? trim((string)getSetting('vapid_public_key', '')) : '';
        if ($pub === '' && function_exists('env')) {
            $pub = trim((string)env('VAPID_PUBLIC_KEY', ''));
        }
        return $pub;
    }

    public static function getVapidPrivateKey(): string {
        $priv = function_exists('getSetting') ? trim((string)getSetting('vapid_private_key', '')) : '';
        if ($priv === '' && function_exists('env')) {
            $priv = trim((string)env('VAPID_PRIVATE_KEY', ''));
        }
        return $priv;
    }

    /**
     * Create an EC P-256 OpenSSL key resource cleanly on both Linux and Windows XAMPP
     */
    public static function createEcP256Key() {
        $opts = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];
        $res = nhStreamCall(static fn () => openssl_pkey_new($opts), $_);
        if ($res) {
            return $res;
        }
        $candidates = [
            getenv('OPENSSL_CONF') ?: '',
            dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf',
            dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf',
            'C:/xampp/php/extras/ssl/openssl.cnf',
            'C:/xampp/apache/conf/openssl.cnf',
            '/etc/ssl/openssl.cnf',
        ];
        foreach ($candidates as $cnf) {
            if ($cnf !== '' && file_exists($cnf)) {
                $opts['config'] = $cnf;
                $res = nhStreamCall(static fn () => openssl_pkey_new($opts), $_);
                if ($res) {
                    return $res;
                }
            }
        }
        return false;
    }

    /**
     * Generate fresh EC P-256 VAPID keys and persist into site_settings cleanly
     */
    public static function generateAndStoreVapidKeys(): array {
        if (!function_exists('openssl_pkey_new')) {
            return ['success' => false, 'error' => 'PHP OpenSSL extension is required to generate VAPID keys.'];
        }
        $res = self::createEcP256Key();
        if (!$res) {
            return ['success' => false, 'error' => 'Failed generating EC P-256 keypair in OpenSSL.'];
        }
        $details = openssl_pkey_get_details($res);
        $ec = $details['ec'] ?? [];
        if (empty($ec['x']) || empty($ec['y']) || empty($ec['d'])) {
            return ['success' => false, 'error' => 'OpenSSL returned incomplete EC curve parameters.'];
        }

        $x = str_pad($ec['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $d = str_pad($ec['d'], 32, "\0", STR_PAD_LEFT);

        $pubB64  = self::base64UrlEncode("\x04" . $x . $y);
        $privB64 = self::base64UrlEncode($d);
        $privStored = function_exists('encryptSettingSecret') ? encryptSettingSecret($privB64) : $privB64;

        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description)
            VALUES (?, ?, 'realtime', 'text', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        $stmt->execute(['vapid_public_key', $pubB64, 'EC P-256 public key for Web Push subscriptions']);
        $stmt->execute(['vapid_private_key', $privStored, 'Encrypted EC P-256 VAPID private key']);

        if (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        } elseif (class_exists('Cache')) {
            Cache::forget('site_settings_all');
        }

        return ['success' => true, 'public_key' => $pubB64];
    }

    public static function saveSubscription(int $userId, array $subscription, string $userAgent = ''): array {
        $endpoint = trim((string)($subscription['endpoint'] ?? ''));
        $p256dh   = trim((string)($subscription['keys']['p256dh'] ?? ''));
        $auth     = trim((string)($subscription['keys']['auth'] ?? ''));
        $encoding = trim((string)($subscription['contentEncoding'] ?? 'aes128gcm')) ?: 'aes128gcm';

        if (!filter_var($endpoint, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($endpoint), 'https://')) {
            return ['success' => false, 'error' => 'Valid HTTPS push endpoint is required.'];
        }
        if (!function_exists('isSafeRemoteUrl') && is_file(dirname(__DIR__) . '/Core/Helpers/SecurityHelpers.php')) {
            require_once dirname(__DIR__) . '/Core/Helpers/SecurityHelpers.php';
        }
        $ssrfErr = null;
        if (function_exists('isSafeRemoteUrl') && !isSafeRemoteUrl($endpoint, true, $ssrfErr)) {
            return ['success' => false, 'error' => 'Blocked or unsafe push endpoint URL: ' . ($ssrfErr ?: 'SSRF validation failed.')];
        }
        if ($p256dh === '' || $auth === '') {
            return ['success' => false, 'error' => 'Subscription cryptographic keys are missing.'];
        }
        $p256dhRaw = base64_decode(strtr($p256dh, '-_', '+/') . str_repeat('=', (4 - strlen($p256dh) % 4) % 4), true);
        $authRaw = base64_decode(strtr($auth, '-_', '+/') . str_repeat('=', (4 - strlen($auth) % 4) % 4), true);
        if ($p256dhRaw === false || strlen($p256dhRaw) !== 65 || $authRaw === false || strlen($authRaw) !== 16) {
            return ['success' => false, 'error' => 'Invalid Web Push subscription key lengths.'];
        }

        $endpointHash = hash('sha256', $endpoint);
        $db = getDB();
        $chkStmt = $db->prepare("SELECT id, is_active FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ? LIMIT 1");
        $chkStmt->execute([$userId, $endpointHash]);
        $existingSub = $chkStmt->fetch(PDO::FETCH_ASSOC);
        $isNewSubscription = !$existingSub || (int)($existingSub['is_active'] ?? 0) === 0;

        $stmt = $db->prepare("
            INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, public_key, auth_token, content_encoding, user_agent, is_active, fail_count)
            VALUES (:uid, :eh, :ep, :pk, :at, :ce, :ua, 1, 0)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                endpoint = VALUES(endpoint),
                public_key = VALUES(public_key),
                auth_token = VALUES(auth_token),
                content_encoding = VALUES(content_encoding),
                user_agent = VALUES(user_agent),
                is_active = 1,
                fail_count = 0,
                updated_at = NOW()
        ");
        $stmt->execute([
            'uid' => $userId,
            'eh'  => $endpointHash,
            'ep'  => $endpoint,
            'pk'  => $p256dh,
            'at'  => $auth,
            'ce'  => substr($encoding, 0, 32),
            'ua'  => substr($userAgent, 0, 255),
        ]);

        return ['success' => true, 'is_new' => $isNewSubscription];
    }

    public static function removeSubscription(int $userId, string $endpoint): bool {
        $hash = hash('sha256', trim($endpoint));
        $db = getDB();
        return $db->prepare("DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?")
                  ->execute([$userId, $hash]);
    }

    public static function getDefaultPushIcon(): string {
        $favicon = function_exists('getSetting') ? trim((string)getSetting('site_favicon', '')) : '';
        if ($favicon !== '' && function_exists('getSettingMediaUrl')) {
            return getSettingMediaUrl($favicon);
        }
        return function_exists('asset') ? asset('android-chrome-192x192.png') : '/android-chrome-192x192.png';
    }

    /**
     * Resolve dynamic Admin-configured Web Push welcome/test notification title & body
     * Supports {site_name}, {{site_name}}, {Site Name}, and {user_name} tokens case-insensitively.
     */
    public static function getWelcomeCopy(?array $user = null, ?string $titleOverride = null, ?string $bodyOverride = null): array {
        $siteName = function_exists('getSetting')
            ? (trim((string)getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'Job Portal')) ?: (defined('APP_NAME') ? APP_NAME : 'Job Portal'))
            : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $userName = trim((string)($user['full_name'] ?? $user['name'] ?? (class_exists('Session') ? (string)Session::get('user_name', '') : '')));
        if ($userName === '') {
            $userName = 'there';
        }

        $rawTitle = trim((string)($titleOverride ?? (function_exists('getSetting') ? getSetting('web_push_welcome_title', '') : '')));
        $rawBody  = trim((string)($bodyOverride  ?? (function_exists('getSetting') ? getSetting('web_push_welcome_body', '') : '')));

        if ($rawTitle === '') {
            $rawTitle = $siteName . ' Push Alerts Active';
        }
        if ($rawBody === '') {
            $rawBody = 'Your browser is now receiving real-time job alerts, messages & interview updates from ' . $siteName . '.';
        }

        $tokens = ['{{site_name}}', '{site_name}', '{{site name}}', '{site name}', '{{user_name}}', '{user_name}', '{{user name}}', '{user name}', '{{name}}', '{name}'];
        $values = [$siteName, $siteName, $siteName, $siteName, $userName, $userName, $userName, $userName, $userName, $userName];

        return [
            str_ireplace($tokens, $values, $rawTitle),
            str_ireplace($tokens, $values, $rawBody),
        ];
    }

    /**
     * Dispatch a push notification to all active subscriptions of a user
     */
    public static function sendToUser(int $userId, string $title, string $body, string $url = '', string $type = 'info'): array {
        if ($userId <= 0 || !self::isCategoryEnabled($type)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }
        if (defined('NEXHIRE_TESTING') || defined('NEXHIRE_TEST_MODE')) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => true];
        }

        $pubKey  = self::getVapidPublicKey();
        $privKey = self::getVapidPrivateKey();
        if ($pubKey === '' || $privKey === '') {
            return ['sent' => 0, 'failed' => 0, 'error' => 'VAPID keys not configured'];
        }

        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM push_subscriptions WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 10");
        $stmt->execute([$userId]);
        $subs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($subs)) {
            return ['sent' => 0, 'failed' => 0];
        }

        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'portal')) ?: 'portal') : 'portal';
        $siteSlug = trim((string)preg_replace('/[^a-z0-9]+/i', '-', strtolower($siteName)), '-') ?: 'portal';

        $payload = json_encode([
            'title' => $title,
            'body'  => $body,
            'url'   => $url ?: (function_exists('url') ? url('/notifications') : '/notifications'),
            'icon'  => self::getDefaultPushIcon(),
            'badge' => function_exists('asset') ? asset('favicon-32x32.png') : '/favicon-32x32.png',
            'tag'   => $siteSlug . '-' . (preg_replace('/[^a-z0-9\-]/i', '', $type) ?: 'alert'),
            'ts'    => time(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $sent = 0;
        $failed = 0;
        $okIds = [];
        $deactivateIds = [];
        $retryFailIds = [];
        foreach ($subs as $sub) {
            $res = self::deliverSingle($sub, $payload, $pubKey, $privKey);
            $subId = (int)$sub['id'];
            if ($res['ok']) {
                $sent++;
                $okIds[] = $subId;
            } else {
                $failed++;
                $httpCode = (int)($res['http_code'] ?? 0);
                if (in_array($httpCode, [404, 410], true)) {
                    $deactivateIds[] = $subId;
                } else {
                    $retryFailIds[] = $subId;
                }
            }
        }

        if (!empty($okIds)) {
            $ph = implode(',', array_fill(0, count($okIds), '?'));
            $db->prepare("UPDATE push_subscriptions SET fail_count = 0, last_pushed_at = NOW() WHERE id IN ({$ph})")->execute($okIds);
        }
        if (!empty($deactivateIds)) {
            $ph = implode(',', array_fill(0, count($deactivateIds), '?'));
            $db->prepare("UPDATE push_subscriptions SET is_active = 0, fail_count = fail_count + 1 WHERE id IN ({$ph})")->execute($deactivateIds);
        }
        if (!empty($retryFailIds)) {
            $ph = implode(',', array_fill(0, count($retryFailIds), '?'));
            $db->prepare("UPDATE push_subscriptions SET fail_count = fail_count + 1, is_active = IF(fail_count >= 4, 0, is_active) WHERE id IN ({$ph})")->execute($retryFailIds);
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Encrypt payload per RFC 8291 (aes128gcm) and POST with RFC 8292 VAPID Authorization
     */
    public static function deliverSingle(array $sub, string $plaintextPayload, string $vapidPubB64, string $vapidPrivB64): array {
        if (!function_exists('curl_init') || !function_exists('openssl_pkey_derive')) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'cURL or OpenSSL ECDH unavailable'];
        }

        if (!function_exists('isSafeRemoteUrl') && is_file(dirname(__DIR__) . '/Core/Helpers/SecurityHelpers.php')) {
            require_once dirname(__DIR__) . '/Core/Helpers/SecurityHelpers.php';
        }
        $endpointUrl = trim((string)($sub['endpoint'] ?? ''));
        $ssrfErr = null;
        $pinnedIp = null;
        if (class_exists(\App\Core\SsrfProtector::class)) {
            if (!\App\Core\SsrfProtector::isSafeUrl($endpointUrl, true, $ssrfErr, \App\Core\SsrfProtector::DEFAULT_ALLOWED_PORTS, $pinnedIp)) {
                return ['ok' => false, 'http_code' => 0, 'error' => 'Blocked Web Push endpoint (SSRF): ' . ($ssrfErr ?: 'restricted target')];
            }
        } elseif (function_exists('isSafeRemoteUrl') && !isSafeRemoteUrl($endpointUrl, true, $ssrfErr)) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'Blocked Web Push endpoint (SSRF): ' . ($ssrfErr ?: 'restricted target')];
        }

        try {
            $encrypted = self::encryptAes128Gcm($plaintextPayload, (string)$sub['public_key'], (string)$sub['auth_token']);
            $parts = parse_url($endpointUrl);
            $aud = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
            if (!empty($parts['port'])) {
                $aud .= ':' . $parts['port'];
            }
            $jwt = self::signVapidJwt($aud, $vapidPubB64, $vapidPrivB64);

            $ch = curl_init($endpointUrl);
            $curlOpts = [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $encrypted,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/octet-stream',
                    'Content-Encoding: aes128gcm',
                    'TTL: 86400',
                    'Urgency: high',
                    'Authorization: vapid t=' . $jwt . ', k=' . $vapidPubB64,
                ],
            ];
            if ($pinnedIp !== null && !empty($parts['host'])) {
                $portNum = (int)($parts['port'] ?? 443);
                $curlOpts[CURLOPT_RESOLVE] = ["{$parts['host']}:{$portNum}:{$pinnedIp}"];
            }
            curl_setopt_array($ch, $curlOpts);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            return ['ok' => ($code >= 200 && $code < 300), 'http_code' => $code, 'error' => $err];
        } catch (\Throwable $e) {
            return ['ok' => false, 'http_code' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * RFC 8291 aes128gcm encryption using PHP OpenSSL P-256 ECDH & AES-128-GCM
     */
    public static function encryptAes128Gcm(string $plaintext, string $userPubB64, string $userAuthB64): string {
        $uaPublic = self::base64UrlDecode($userPubB64);
        $authSecret = self::base64UrlDecode($userAuthB64);
        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new \RuntimeException('Invalid subscriber Web Push public key or auth secret length.');
        }

        $ephemeral = self::createEcP256Key();
        if (!$ephemeral) {
            throw new \RuntimeException('Failed generating ephemeral EC P-256 keypair in OpenSSL.');
        }
        $ephemeralDetails = openssl_pkey_get_details($ephemeral);
        $ec = $ephemeralDetails['ec'];
        $asPublic = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

        $uaSpkiDer = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $uaPublic;
        $uaPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($uaSpkiDer), 64, "\n") . "-----END PUBLIC KEY-----\n";

        $sharedSecret = openssl_pkey_derive($uaPem, $ephemeral, 256);
        if ($sharedSecret === false || strlen($sharedSecret) !== 32) {
            throw new \RuntimeException('ECDH key derivation failed.');
        }

        // HKDF per RFC 8291 Section 3.3 / 3.4
        $prkKey = hash_hmac('sha256', $sharedSecret, $authSecret, true);
        $keyInfo = "WebPush: info\x00" . $uaPublic . $asPublic . "\x01";
        $ikm = substr(hash_hmac('sha256', $keyInfo, $prkKey, true), 0, 32);

        $salt = random_bytes(16);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\x00\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\x00\x01", $prk, true), 0, 12);

        $tag = '';
        $ciphertext = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new \RuntimeException('AES-128-GCM encryption failed.');
        }

        // Record header: salt (16) || rs (4 bytes big-endian 4096) || idlen (1 byte = 65) || keyid (asPublic 65B)
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $ciphertext . $tag;
    }

    /**
     * Sign RFC 8292 VAPID ES256 JWT without GMP using OpenSSL PEM + DER-to-P1363 transcoding
     */
    public static function signVapidJwt(string $audience, string $vapidPubB64, string $vapidPrivB64): string {
        $defaultSub = 'mailto:' . (function_exists('siteAdminEmail') ? siteAdminEmail() : 'admin@example.com');
        $subject = function_exists('getSetting') ? trim((string)getSetting('vapid_subject', $defaultSub)) : $defaultSub;
        if ($subject === '') {
            $subject = $defaultSub;
        }

        $headerB64 = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claimsB64 = self::base64UrlEncode(json_encode([
            'aud' => $audience,
            'exp' => time() + 43200,
            'sub' => $subject,
        ], JSON_UNESCAPED_SLASHES));

        $signingInput = $headerB64 . '.' . $claimsB64;
        $pem = self::buildEcPrivatePem($vapidPubB64, $vapidPrivB64);

        $derSig = '';
        if (!openssl_sign($signingInput, $derSig, $pem, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('VAPID ES256 signing failed.');
        }

        $rawSig = self::derSignatureToRaw64($derSig);
        return $signingInput . '.' . self::base64UrlEncode($rawSig);
    }

    private static function buildEcPrivatePem(string $pubB64, string $privB64): string {
        $pub = self::base64UrlDecode($pubB64);
        $d   = self::base64UrlDecode($privB64);
        if (strlen($pub) !== 65 || strlen($d) !== 32) {
            throw new \RuntimeException('Invalid VAPID EC key dimensions.');
        }

        // SEC1 ECPrivateKey DER structure for P-256 (prime256v1)
        $oidPrime256v1 = hex2bin('06082a8648ce3d030107');
        $inner = "\x02\x01\x01"
               . "\x04\x20" . $d
               . "\xa0" . chr(strlen($oidPrime256v1)) . $oidPrime256v1
               . "\xa1\x44\x03\x42\x00" . $pub;
        $der = "\x30" . self::asn1Length(strlen($inner)) . $inner;

        return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
    }

    private static function asn1Length(int $len): string {
        if ($len < 128) return chr($len);
        $hex = dechex($len);
        if (strlen($hex) % 2 !== 0) $hex = '0' . $hex;
        $bin = hex2bin($hex);
        return chr(0x80 | strlen($bin)) . $bin;
    }

    private static function derSignatureToRaw64(string $der): string {
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += (ord($der[1]) & 0x7F);
        }
        $rLen = ord($der[$offset + 1]);
        $r = substr($der, $offset + 2, $rLen);
        $offset += 2 + $rLen;

        $sLen = ord($der[$offset + 1]);
        $s = substr($der, $offset + 2, $sLen);

        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");
        return str_pad($r, 32, "\0", STR_PAD_LEFT) . str_pad($s, 32, "\0", STR_PAD_LEFT);
    }

    public static function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return (string)base64_decode(strtr($data, '-_', '+/'));
    }
}
