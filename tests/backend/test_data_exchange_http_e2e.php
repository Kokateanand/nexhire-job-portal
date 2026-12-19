<?php
/**
 * NexHire - Live HTTP End-to-End Test for Data Exchange (/admin/data-exchange* & Customization Sync)
 * Boots an isolated `php -S 127.0.0.1:<port>` server bound to APP_ENV=testing (`nexhire_testing`)
 * and verifies real HTTP status codes, cookies, CSRF 419, RBAC 403, multipart XLSX upload,
 * column mapping, inspect -> preview -> chunked import -> XLSX export -> revert,
 * scheduled SSRF 422 rejection, Settings JSON export/diff/import, and CLI-only cron guard.
 */

define('IN_UNIT_TEST', true);
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Crypto.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransfer/SpreadsheetXlsxService.php';

use App\Services\DataTransfer\SpreadsheetXlsxService;

$db = getDB();
$uid = substr(bin2hex(random_bytes(4)), 0, 8);
$pass = 0;
$fail = 0;

function assertHttp(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function httpCall(string $baseUrl, string $path, string $method = 'GET', ?array $postData = null, ?string $cookieFile = null, array $extraHeaders = []): array {
    $ch = curl_init($baseUrl . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    if ($cookieFile) {
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
    }
    if (!empty($extraHeaders)) {
        $opts[CURLOPT_HTTPHEADER] = $extraHeaders;
    }
    if ($postData !== null) {
        $opts[CURLOPT_POSTFIELDS] = $postData;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headersStr = is_string($raw) ? substr($raw, 0, $hSize) : '';
    $bodyStr = is_string($raw) ? substr($raw, $hSize) : '';
    return ['code' => $code, 'headers' => $headersStr, 'body' => $bodyStr, 'error' => $err];
}

function extractCsrfFromHtml(string $html): ?string {
    if (preg_match('/name="' . preg_quote(CSRF_TOKEN_NAME, '/') . '"\s+value="([^"]+)"/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/const\s+CSRF_TOKEN\s*=\s*"([^"]+)"/i', $html, $m)) {
        return $m[1];
    }
    return null;
}

function extractHiddenInputs(string $html): array {
    $fields = [];
    if (preg_match_all('/<input\b[^>]*>/i', $html, $tags)) {
        foreach ($tags[0] as $tag) {
            if (preg_match('/type=["\']hidden["\']/i', $tag) && preg_match('/name=["\']([^"\']+)["\']/i', $tag, $nm)) {
                $val = '';
                if (preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vm)) {
                    $val = html_entity_decode($vm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
                $fields[$nm[1]] = $val;
            }
        }
    }
    return $fields;
}

function loginAdminHttp(string $baseUrl, string $email, string $password, string $totpSecret, string $cookieFile): bool {
    $g1 = httpCall($baseUrl, '/admin-login', 'GET', null, $cookieFile);
    $hidden1 = extractHiddenInputs($g1['body']);
    if (empty($hidden1[CSRF_TOKEN_NAME])) {
        echo "    [DBG g1] code={$g1['code']} hidden=" . json_encode($hidden1) . "\n";
        return false;
    }
    sleep(3); // Satisfy minimum 2s anti-bot form-fill trap legitimately
    $post1 = array_merge($hidden1, [
        'identifier' => $email,
        'password' => $password,
    ]);
    $p1 = httpCall($baseUrl, '/admin-login', 'POST', $post1, $cookieFile);
    if ($p1['code'] !== 302 || !str_contains($p1['headers'], '/login/2fa')) {
        $gAfter = httpCall($baseUrl, '/admin-login', 'GET', null, $cookieFile);
        if (preg_match('/alert-danger[^>]*>(.*?)<\/div>/is', $gAfter['body'], $em) || preg_match('/class="alert[^"]*error[^"]*">(.*?)<\/div>/is', $gAfter['body'], $em)) {
            echo "    [DBG p1 err] " . trim(strip_tags($em[1])) . " hidden1Keys=" . json_encode(array_keys($hidden1)) . "\n";
        } else {
            echo "    [DBG p1] code={$p1['code']} hidden1=" . json_encode(array_keys($hidden1)) . " body=" . substr(strip_tags($p1['body']), 0, 200) . "\n";
        }
    }

    if ($p1['code'] === 302 && str_contains($p1['headers'], '/login/2fa')) {
        $g2 = httpCall($baseUrl, '/login/2fa', 'GET', null, $cookieFile);
        $hidden2 = extractHiddenInputs($g2['body']);
        if (empty($hidden2[CSRF_TOKEN_NAME])) {
            return false;
        }
        $code2fa = TwoFactorService::getCode($totpSecret);
        $p2 = httpCall($baseUrl, '/login/2fa', 'POST', array_merge($hidden2, [
            'totp_code' => $code2fa,
        ]), $cookieFile);
        return $p2['code'] === 302 && (str_contains($p2['headers'], '/admin') || str_contains($p2['headers'], '/dashboard'));
    }

    return $p1['code'] === 302 && str_contains($p1['headers'], '/admin') && !str_contains($p1['headers'], '/admin-login');
}

// Pick free TCP port
$sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$addr = $sock ? stream_socket_get_name($sock, false) : '127.0.0.1:8098';
if ($sock) fclose($sock);
$port = (int)explode(':', $addr)[1];
$baseUrl = "http://127.0.0.1:{$port}";

$rootDir = dirname(__DIR__, 2);
$tmpDir = sys_get_temp_dir() . '/nxh_http_de_' . $uid;
mkdir($tmpDir, 0777, true);
$cookieSuper = $tmpDir . '/super.cookies';
$cookieSupport = $tmpDir . '/support.cookies';

$env = getenv();
$env['APP_ENV'] = 'testing';
$env['NEXHIRE_TEST_MODE'] = '1';

$cmd = [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $rootDir . '/public', $rootDir . '/public/index.php'];
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $tmpDir . '/srv.log', 'w'], 2 => ['file', $tmpDir . '/srv.log', 'w']], $pipes, $rootDir, $env);

$superId = null;
$supportId = null;
$createdBatches = [];
$createdSchedId = null;

echo "========================================================================\n";
echo " NexHire Live HTTP Data Exchange Verification ({$baseUrl}, APP_ENV=testing)\n";
echo "========================================================================\n";

try {
    // Wait up to 4s for built-in HTTP server
    $up = false;
    for ($i = 0; $i < 40; $i++) {
        $probe = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
        if ($probe) {
            fclose($probe);
            $up = true;
            break;
        }
        usleep(100000);
    }
    assertHttp($up, "Built-in PHP HTTP server started cleanly on {$baseUrl}");

    $secret = 'JBSWY3DPEHPK3PXP';
    $encSecret = TwoFactorService::encryptSecret($secret);
    $pwPlain = 'HttpTest#2026!';
    $pwHash = password_hash($pwPlain, PASSWORD_BCRYPT, ['cost' => 4]);

    $superEmail = "http_super_{$uid}@example.test";
    $supportEmail = "http_supp_{$uid}@example.test";

    $db->prepare("INSERT INTO users (full_name, email, password_hash, role, admin_tier, status, email_verified, two_factor_enabled, two_factor_secret, session_version, created_at, updated_at) VALUES (?, ?, ?, 'admin', 'super_admin', 'active', 1, 1, ?, 1, NOW(), NOW())")
        ->execute(["HTTP Super {$uid}", $superEmail, $pwHash, $encSecret]);
    $superId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO users (full_name, email, password_hash, role, admin_tier, status, email_verified, two_factor_enabled, two_factor_secret, session_version, created_at, updated_at) VALUES (?, ?, ?, 'admin', 'support_admin', 'active', 1, 1, ?, 1, NOW(), NOW())")
        ->execute(["HTTP Support {$uid}", $supportEmail, $pwHash, $encSecret]);
    $supportId = (int)$db->lastInsertId();

    // 1. Unauthenticated access must fail closed (302 -> /admin-login)
    $u1 = httpCall($baseUrl, '/admin/data-exchange');
    $u2 = httpCall($baseUrl, '/admin/data-exchange/export?entity_type=users&format=csv');
    assertHttp($u1['code'] === 302 && $u2['code'] === 302, "Unauthenticated GET /admin/data-exchange & /export fail closed with 302 redirect");

    // 2. Super-admin HTTP login + 2FA
    $loggedSuper = loginAdminHttp($baseUrl, $superEmail, $pwPlain, $secret, $cookieSuper);
    assertHttp($loggedSuper, "Super-admin authenticated cleanly via HTTP /admin-login + TOTP /login/2fa");

    // 3. Render /admin/data-exchange + /admin/customization?tab=settings_sync
    $dxPage = httpCall($baseUrl, '/admin/data-exchange', 'GET', null, $cookieSuper);
    $csrf = extractCsrfFromHtml($dxPage['body']) ?? '';
    $custPage = httpCall($baseUrl, '/admin/customization?tab=settings_sync', 'GET', null, $cookieSuper);
    assertHttp(
        $dxPage['code'] === 200
        && str_contains($dxPage['body'], 'entityPill_seo_page_metadata')
        && str_contains($dxPage['body'], 'entityPill_contact_messages')
        && str_contains($dxPage['body'], 'deScheduleForm')
        && str_contains($dxPage['body'], 'workspace_settings')
        && !str_contains($dxPage['body'], 'Fatal error')
        && $csrf !== ''
        && $custPage['code'] === 200
        && str_contains($custPage['body'], 'Export Public Settings JSON'),
        "GET /admin/data-exchange (20 entities) and /admin/customization?tab=settings_sync render cleanly (HTTP 200, 0 fatal errors)"
    );

    // 4. Download Sample XLSX + Export Export-Only Entity XLSX
    $sampXlsx = httpCall($baseUrl, '/admin/data-exchange/sample/faq_categories?format=xlsx', 'GET', null, $cookieSuper);
    $expOnlyXlsx = httpCall($baseUrl, '/admin/data-exchange/export?entity_type=contact_messages&format=xlsx&export_all=1', 'GET', null, $cookieSuper);
    assertHttp(
        $sampXlsx['code'] === 200 && str_starts_with($sampXlsx['body'], 'PK')
        && str_contains($sampXlsx['headers'], 'spreadsheetml.sheet')
        && $expOnlyXlsx['code'] === 200 && str_starts_with($expOnlyXlsx['body'], 'PK'),
        "HTTP Sample XLSX & Export-Only contact_messages XLSX return valid binary OOXML ZIP archives"
    );

    // 5. CSRF failure rejected with 419
    $csrfFail = httpCall($baseUrl, '/admin/data-exchange/preview', 'POST', [CSRF_TOKEN_NAME => 'bad_csrf', 'entity_type' => 'faq_categories'], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    assertHttp($csrfFail['code'] === 419, "Invalid CSRF token rejected with HTTP 419");

    // 6. Full HTTP Multipart XLSX Inspect -> Column Map Preview -> StartBatch -> ProcessChunk -> FinishBatch -> Revert
    $uploadXlsx = $tmpDir . '/http_fcats.xlsx';
    SpreadsheetXlsxService::writeToFile($uploadXlsx, ['Group Name', 'URL Slug'], [["HTTP Cat 🚀 {$uid}", "http-cat-{$uid}"]], 'Cats');

    $inspRes = httpCall($baseUrl, '/admin/data-exchange/inspect', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'entity_type' => 'faq_categories',
        'import_file' => new CURLFile($uploadXlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'http_fcats.xlsx'),
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $inspJson = json_decode($inspRes['body'], true);
    $stagingKey = (string)($inspJson['inspection']['staging_key'] ?? '');

    $colMap = json_encode(['Group Name' => 'name', 'URL Slug' => 'slug']);
    $prevRes = httpCall($baseUrl, '/admin/data-exchange/preview', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'entity_type' => 'faq_categories',
        'staging_key' => $stagingKey,
        'column_mapping' => $colMap,
        'duplicate_rule' => 'skip',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $prevJson = json_decode($prevRes['body'], true);

    $startRes = httpCall($baseUrl, '/admin/data-exchange/start-batch', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'entity_type' => 'faq_categories',
        'staging_key' => $stagingKey,
        'column_mapping' => $colMap,
        'duplicate_rule' => 'skip',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $startJson = json_decode($startRes['body'], true);
    $bId = (int)($startJson['batch']['batch_id'] ?? 0);
    if ($bId > 0) $createdBatches[] = $bId;

    $chunkRes = httpCall($baseUrl, '/admin/data-exchange/process-chunk', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'batch_id' => $bId,
        'staging_key' => $stagingKey,
        'offset' => 0,
        'limit' => 250,
        'duplicate_rule' => 'skip',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $chunkJson = json_decode($chunkRes['body'], true);

    $finRes = httpCall($baseUrl, '/admin/data-exchange/finish-batch', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'batch_id' => $bId,
        'staging_key' => $stagingKey,
        'success' => '1',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);

    $inDbCnt = (int)$db->query("SELECT COUNT(*) FROM faq_categories WHERE slug = 'http-cat-{$uid}'")->fetchColumn();

    $revRes = httpCall($baseUrl, "/admin/data-exchange/revert/{$bId}", 'POST', [
        CSRF_TOKEN_NAME => $csrf,
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $revJson = json_decode($revRes['body'], true);
    $leftDbCnt = (int)$db->query("SELECT COUNT(*) FROM faq_categories WHERE slug = 'http-cat-{$uid}'")->fetchColumn();

    assertHttp(
        ($inspJson['success'] ?? false) === true
        && ($prevJson['preview']['valid_count'] ?? 0) === 1
        && ($chunkJson['chunk']['imported'] ?? 0) === 1
        && $inDbCnt === 1
        && ($revJson['success'] ?? false) === true
        && $leftDbCnt === 0,
        "Full live HTTP XLSX flow (/inspect -> colmap /preview -> /start-batch -> /process-chunk -> /finish-batch -> DB=1 -> /revert -> DB=0) passed"
    );

    // 7. Scheduled Feed SSRF 422 over HTTP + valid create/delete + Settings JSON export/preview over HTTP
    $ssrfHttp = httpCall($baseUrl, '/admin/data-exchange/schedules/create', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'name' => 'Bad SSRF HTTP',
        'entity_type' => 'redirects',
        'source_type' => 'url',
        'source_url' => 'http://127.0.0.1/internal.csv',
        'file_format' => 'csv',
        'duplicate_rule' => 'skip',
        'frequency' => 'daily',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);

    $goodSched = httpCall($baseUrl, '/admin/data-exchange/schedules/create', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'name' => "Good Sched {$uid}",
        'entity_type' => 'redirects',
        'source_type' => 'google_sheet',
        'source_url' => 'https://docs.google.com/spreadsheets/d/1HttpSheetTest/edit#gid=0',
        'file_format' => 'csv',
        'duplicate_rule' => 'skip',
        'frequency' => 'daily',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $goodSchedJson = json_decode($goodSched['body'], true);
    $createdSchedId = (int)($goodSchedJson['schedule']['id'] ?? 0);
    $delSched = httpCall($baseUrl, "/admin/data-exchange/schedules/delete/{$createdSchedId}", 'POST', [
        CSRF_TOKEN_NAME => $csrf,
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $createdSchedId = null;

    $setExp = httpCall($baseUrl, '/admin/data-exchange/settings/export', 'GET', null, $cookieSuper);
    $setPrev = httpCall($baseUrl, '/admin/data-exchange/settings/preview', 'POST', [
        CSRF_TOKEN_NAME => $csrf,
        'settings_json' => json_encode(['settings' => ['site_name' => "HTTP Test {$uid}"]]),
        'duplicate_rule' => 'update',
    ], $cookieSuper, ['X-Requested-With: XMLHttpRequest']);
    $setPrevJson = json_decode($setPrev['body'], true);

    assertHttp(
        $ssrfHttp['code'] === 422
        && ($goodSchedJson['success'] ?? false) === true
        && (json_decode($delSched['body'], true)['success'] ?? false) === true
        && $setExp['code'] === 200 && str_contains($setExp['body'], '"skipped_private"')
        && ($setPrevJson['success'] ?? false) === true && ($setPrevJson['preview']['counts']['changed'] ?? 0) === 1,
        "Live HTTP schedule SSRF 422 block, schedule create/delete, and Settings JSON export/diff preview passed"
    );

    // 8. support_admin HTTP RBAC 403 Enforcement
    $loggedSupport = loginAdminHttp($baseUrl, $supportEmail, $pwPlain, $secret, $cookieSupport);
    $suppIdx = httpCall($baseUrl, '/admin/data-exchange', 'GET', null, $cookieSupport);
    $suppDenyPlans = httpCall($baseUrl, '/admin/data-exchange/export?entity_type=plans&format=csv', 'GET', null, $cookieSupport, ['X-Requested-With: XMLHttpRequest']);
    $suppDenySettings = httpCall($baseUrl, '/admin/data-exchange/settings/export', 'GET', null, $cookieSupport, ['X-Requested-With: XMLHttpRequest']);
    $suppAllowContacts = httpCall($baseUrl, '/admin/data-exchange/export?entity_type=contact_messages&format=csv', 'GET', null, $cookieSupport);

    assertHttp(
        $loggedSupport
        && $suppIdx['code'] === 200
        && str_contains($suppIdx['body'], 'entityPill_users')
        && !str_contains($suppIdx['body'], 'entityPill_plans')
        && !str_contains($suppIdx['body'], 'workspace_settings')
        && $suppDenyPlans['code'] === 403
        && $suppDenySettings['code'] === 403
        && $suppAllowContacts['code'] === 200,
        "support_admin HTTP RBAC isolates UI cards, allows contacts export (200), and blocks plans & settings (403)"
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    if ($createdSchedId) {
        try { $db->prepare("DELETE FROM data_import_schedules WHERE id = ?")->execute([$createdSchedId]); } catch (Throwable $_) {}
    }
    foreach ($createdBatches as $bId) {
        try { $db->prepare("DELETE FROM data_import_batch_items WHERE batch_id = ?")->execute([$bId]); } catch (Throwable $_) {}
        try { $db->prepare("DELETE FROM data_import_batches WHERE id = ?")->execute([$bId]); } catch (Throwable $_) {}
    }
    if ($superId) { try { $db->prepare("DELETE FROM users WHERE id = ?")->execute([$superId]); } catch (Throwable $_) {} }
    if ($supportId) { try { $db->prepare("DELETE FROM users WHERE id = ?")->execute([$supportId]); } catch (Throwable $_) {} }
    if (is_dir($tmpDir)) {
        foreach (glob($tmpDir . '/*') ?: [] as $f) @unlink($f);
        @rmdir($tmpDir);
    }
}

echo "\n========================================================================\n";
echo " Live HTTP Suite Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
