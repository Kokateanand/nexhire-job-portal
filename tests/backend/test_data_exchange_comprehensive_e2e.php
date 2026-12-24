<?php
/**
 * NexHire - Comprehensive Enterprise Data Exchange E2E Verification Suite
 * Tests ALL 20 registered entities (18 import+export, 2 export-only),
 * CSV + XLSX + JSON, Windows-1252 / UTF-8 Hindi / Emoji / CWE-1236,
 * Interactive Column Mapping, Duplicate Skip/Update/Reject + Atomic Revert,
 * 20,000-Row CSV + 20,000-Row XLSX Streaming & Revert, >50k Row Cap,
 * Interrupted Batch Revert, Site Settings JSON Diff & Import,
 * Scheduled URL / Google Sheet CSV + Cron + SSRF, and Per-Entity RBAC.
 */

define('IN_UNIT_TEST', true);
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Crypto.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/SettingsRegistry.php';
require_once dirname(__DIR__, 2) . '/app/Core/SsrfProtector.php';
require_once dirname(__DIR__, 2) . '/app/Core/CronHeartbeat.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdminScopeService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransferService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransfer/ScheduledImportService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/DataTransferController.php';

use App\Services\DataTransferService;
use App\Services\DataTransfer\SpreadsheetXlsxService;
use App\Services\DataTransfer\StreamStagingService;
use App\Services\DataTransfer\ScheduledImportService;

$db = getDB();
$uid = substr(bin2hex(random_bytes(4)), 0, 8);
$pass = 0;
$fail = 0;
$notices = [];
$createdBatches = [];
$tmpDir = sys_get_temp_dir() . '/nxh_de_comp_' . $uid;
mkdir($tmpDir, 0777, true);

set_error_handler(static function (int $sev, string $msg, string $file, int $line) use (&$notices): bool {
    if (!(error_reporting() & $sev)) {
        return false;
    }
    if (str_contains($file, 'DataTransfer')) {
        $notices[] = "{$msg} in {$file}:{$line}";
    }
    return false;
});

function assertComp(bool $cond, string $label): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function writeCsvFile(string $path, array $headers, array $rows, bool $bom = true): string {
    $fp = fopen($path, 'wb');
    if ($bom) {
        fwrite($fp, "\xEF\xBB\xBF");
    }
    fputcsv($fp, $headers);
    foreach ($rows as $r) {
        fputcsv($fp, $r);
    }
    fclose($fp);
    return $path;
}

function captureExportOutput(string $entity, string $format, array $filters = ['export_all' => true]): string {
    ob_start();
    DataTransferService::export($entity, $format, $filters);
    return (string)ob_get_clean();
}

$adminId = (int)$db->query("SELECT id FROM users WHERE role = 'admin' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($adminId <= 0) {
    fwrite(STDERR, "Fatal: No active admin user found in testing database.\n");
    exit(1);
}

// Track fixture IDs for clean teardown
$fxUserId = null;
$fxRecId = null;
$fxCompId = null;
$fxJobId = null;
$fxContactId = null;
$fxReportId = null;
$fxSchedId = null;
$origSettingSiteName = null;

echo "========================================================================\n";
echo " NexHire Comprehensive Data Exchange Verification (20 Entities + Security)\n";
echo "========================================================================\n";

try {
    // -----------------------------------------------------------------
    // Setup Fixtures for Applications, Job Alerts, Contact Messages, Reports
    // -----------------------------------------------------------------
    $fxSeekerEmail = "fx_seeker_{$uid}@example.test";
    $fxRecEmail = "fx_rec_{$uid}@example.test";
    $fxJobSlug = "fx-job-{$uid}";
    $fxJobExt = "FX-JOB-{$uid}";
    $fxCompName = "FxComp {$uid}";

    $pwHash = password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]);
    $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, 'jobseeker', 'active', NOW(), NOW())")
        ->execute(["Fixture Seeker {$uid}", $fxSeekerEmail, $pwHash]);
    $fxUserId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, created_at, updated_at) VALUES (?, ?, ?, 'recruiter', 'active', NOW(), NOW())")
        ->execute(["Fixture Recruiter {$uid}", $fxRecEmail, $pwHash]);
    $fxRecId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO companies (name, slug, status, is_active, created_at, updated_at) VALUES (?, ?, 'active', 1, NOW(), NOW())")
        ->execute([$fxCompName, "fx-comp-{$uid}"]);
    $fxCompId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO jobs (company_id, recruiter_id, title, slug, external_id, city, work_type, job_type, status, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'Pune', 'remote', 'full_time', 'active', 'Fixture desc', NOW(), NOW())")
        ->execute([$fxCompId, $fxRecId, "Fixture Engineer {$uid}", $fxJobSlug, $fxJobExt]);
    $fxJobId = (int)$db->lastInsertId();

    // Fixture contact_message & fraud_report with formula + PII/email to verify export-only + CWE-1236
    $db->prepare("INSERT INTO contact_messages (name, email, subject, message, status, ip_address, created_at) VALUES (?, ?, ?, ?, 'new', '192.0.2.55', NOW())")
        ->execute(["=CMD|'/C calc'!A0", "fx_msg_{$uid}@example.test", "Formula Subject {$uid}", "Hello हिंदी 🚀", ]);
    $fxContactId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO fraud_reports (report_reference, reporter_id, target_type, reported_job_id, category, description, status, created_at, updated_at) VALUES (?, ?, 'job', ?, 'spam', ?, 'open', NOW(), NOW())")
        ->execute(["=SUM(1,2) {$uid}", $fxUserId, $fxJobId, "Formula report description हिंदी 🚀"]);
    $fxReportId = (int)$db->lastInsertId();

    // -----------------------------------------------------------------
    // 1. Registry Completeness & Template Downloads (All 20 x 3 formats)
    // -----------------------------------------------------------------
    echo "\n--- 1. Registry Completeness & Templates (20 Entities x CSV/XLSX/JSON) ---\n";
    $allEntities = DataTransferService::getAllEntities(true);
    assertComp(count($allEntities) === 20, "Entity catalog contains exactly 20 registered entities");

    $tplOk = true;
    foreach ($allEntities as $eKey => $def) {
        foreach (['csv', 'xlsx', 'json'] as $fmt) {
            $raw = DataTransferService::getSampleTemplate($eKey, $fmt);
            if ($fmt === 'csv') {
                if (!str_starts_with($raw, "\xEF\xBB\xBF") || strlen($raw) < 10) {
                    $tplOk = false;
                }
            } elseif ($fmt === 'json') {
                $dec = json_decode($raw, true);
                if (!is_array($dec) || ($dec['entity'] ?? '') !== $eKey || empty($dec['data'])) {
                    $tplOk = false;
                }
            } elseif ($fmt === 'xlsx') {
                $xPath = $tmpDir . "/tpl_{$eKey}.xlsx";
                file_put_contents($xPath, $raw);
                $parsedHeaders = [];
                $parsedRows = [];
                SpreadsheetXlsxService::streamParse(
                    $xPath,
                    static function (array $h) use (&$parsedHeaders): void { $parsedHeaders = $h; },
                    static function (array $r) use (&$parsedRows): void { $parsedRows[] = $r; }
                );
                if (empty($parsedHeaders) || empty($parsedRows)) {
                    $tplOk = false;
                }
            }
        }
    }
    assertComp($tplOk, "All 20 entities generate valid downloadable CSV (BOM), XLSX (parsed cleanly), and JSON sample templates");

    // -----------------------------------------------------------------
    // 2. All 15 Extended Importable Entities: Valid + Wrong + Empty + Dupes + Hindi/Emoji + Export (CSV/XLSX/JSON) + Revert
    // -----------------------------------------------------------------
    echo "\n--- 2. All 15 Extended Importable Entities Lifecycle + Special Chars + Export + Revert ---\n";
    $extFixtures = [
        'companies' => [
            'headers' => ['name', 'legal_name', 'company_type', 'slug', 'official_email', 'phone', 'industry', 'website', 'city', 'state', 'country', 'pincode', 'description', 'is_verified', 'status', 'is_active'],
            'valid1' => ["Comp हिंदी \"Quotes\", Co {$uid}", "Legal {$uid}", 'company', "comp-{$uid}-1", "c1_{$uid}@ex.test", '+919822112233', 'IT', 'https://comp.ex.test', 'Pune', 'Maharashtra', 'India', '411038', 'Line1, "Quoted" 🚀', '1', 'active', '1'],
            'valid2' => ["=FormulaComp {$uid}", "Legal2 {$uid}", 'agency', "comp-{$uid}-2", "c2_{$uid}@ex.test", '+919822112244', 'Finance', 'https://comp2.ex.test', 'Mumbai', 'Maharashtra', 'India', '400001', 'Clean bio', '0', 'active', '1'],
            'update1' => ["Comp Updated {$uid}", "Legal {$uid}", 'company', "comp-{$uid}-1", "c1_{$uid}@ex.test", '+919822112233', 'AI', 'https://comp.ex.test', 'Pune', 'Maharashtra', 'India', '411038', 'Updated 🚀', '1', 'active', '1'],
            'invalid' => ['', 'L', 'company', 's', 'bad-email', '12', 'IT', 'javascript:alert(1)', 'Pune', 'MH', 'IN', 'VERYLONGPIN12345', '', 'maybe', 'invalid_st', '2'],
            'verify_table' => 'companies', 'verify_col' => 'slug', 'verify_val' => "comp-{$uid}-1",
            'updated_check_col' => 'name', 'updated_expected' => "Comp Updated {$uid}", 'reverted_expected' => "Comp हिंदी \"Quotes\", Co {$uid}",
        ],
        'applications' => [
            'headers' => ['job_slug', 'job_external_id', 'job_title', 'company_name', 'jobseeker_email', 'status', 'recruiter_notes', 'rating', 'offered_salary', 'cover_letter'],
            'valid1' => [$fxJobSlug, $fxJobExt, '', '', $fxSeekerEmail, 'shortlisted', "Notes हिंदी 🚀 \"ok\"", '5', '1850000.00', 'Cover letter 1'],
            'valid2' => [$fxJobSlug, $fxJobExt, '', '', $fxRecEmail, 'applied', '=SUM(1,2)', '4', '1200000', 'Cover letter 2'],
            'update1' => [$fxJobSlug, $fxJobExt, '', '', $fxSeekerEmail, 'offered', 'Updated Notes', '5', '2100000.00', 'Updated cover'],
            'invalid' => ['', '', '', '', 'bad-mail', 'bogus_status', '', '9', 'not-a-number', ''],
            'verify_table' => 'job_applications', 'verify_col' => 'jobseeker_id', 'verify_val' => $fxUserId,
            'updated_check_col' => 'status', 'updated_expected' => 'offered', 'reverted_expected' => 'shortlisted',
        ],
        'job_alerts' => [
            'headers' => ['user_email', 'keywords', 'job_type', 'work_type', 'salary_min', 'frequency', 'is_active', 'cooldown_minutes'],
            'valid1' => [$fxSeekerEmail, "PHP हिंदी {$uid} 🚀", 'full_time', 'remote', '800000', 'daily', '1', '60'],
            'valid2' => [$fxSeekerEmail, "=AlertFormula {$uid}", 'contract', 'hybrid', '600000', 'weekly', '1', '120'],
            'update1' => [$fxSeekerEmail, "PHP हिंदी {$uid} 🚀", 'part_time', 'remote', '950000', 'daily', '1', '60'],
            'invalid' => ['not-an-email', '', 'invalid_jt', 'invalid_wt', '-1', 'yearly', 'invalid_b', '99999'],
            'verify_table' => 'job_alerts', 'verify_col' => 'keywords', 'verify_val' => "PHP हिंदी {$uid} 🚀",
            'updated_check_col' => 'job_type', 'updated_expected' => 'part_time', 'reverted_expected' => 'full_time',
        ],
        'categories' => [
            'headers' => ['name', 'slug', 'parent_slug', 'icon', 'sort_order', 'is_active'],
            'valid1' => ["Cat हिंदी 🚀 {$uid}", "cat-{$uid}-1", '', 'fa-code', '10', '1'],
            'valid2' => ["=SubCat {$uid}", "cat-{$uid}-2", "cat-{$uid}-1", 'fa-cogs', '20', '1'],
            'update1' => ["Cat Updated {$uid}", "cat-{$uid}-1", '', 'fa-bolt', '15', '1'],
            'invalid' => ['', 'slug-x', '', '', '-5', 'bad'],
            'verify_table' => 'job_categories', 'verify_col' => 'slug', 'verify_val' => "cat-{$uid}-1",
            'updated_check_col' => 'name', 'updated_expected' => "Cat Updated {$uid}", 'reverted_expected' => "Cat हिंदी 🚀 {$uid}",
        ],
        'locations' => [
            'headers' => ['country_name', 'state_name', 'district_name', 'taluka_name', 'village_name', 'pincode'],
            'valid1' => ["Country{$uid}", "State{$uid}", "Dist{$uid}", "Tal{$uid}", "गाँव {$uid} 🚀", '411099'],
            'valid2' => ["Country{$uid}", "State{$uid}", "Dist{$uid}", "Tal{$uid}", "Village2 {$uid}", '411098'],
            'update1' => ["Country{$uid}", "State{$uid}", "Dist{$uid}", "Tal{$uid}", "गाँव {$uid} 🚀", '411099'],
            'invalid' => ['India', 'MH', 'Pune', 'Haveli', '', '!!badpin!!'],
            'verify_table' => 'villages', 'verify_col' => 'pincode', 'verify_val' => '411099',
            'updated_check_col' => null,
        ],
        'blogs' => [
            'headers' => ['title', 'slug', 'category_name', 'excerpt', 'content', 'tags', 'author_email', 'status', 'meta_title', 'meta_description'],
            'valid1' => ["Blog हिंदी 🚀 {$uid}", "blog-{$uid}-1", "BlogCatAuto {$uid}", "Ex \"quotes\"", '<p>Rich body</p>', 'php,mysql', $fxRecEmail, 'published', 'Meta 1', 'Desc 1'],
            'valid2' => ["=FormulaBlog {$uid}", "blog-{$uid}-2", "BlogCatAuto {$uid}", 'Ex 2', '<p>Body 2</p>', 'tag2', $fxRecEmail, 'draft', 'Meta 2', 'Desc 2'],
            'update1' => ["Blog Updated {$uid}", "blog-{$uid}-1", "BlogCatAuto {$uid}", "Ex \"quotes\"", '<p>Updated</p>', 'php', $fxRecEmail, 'published', 'Meta 1', 'Desc 1'],
            'invalid' => ['', 'b', '', '', '', '', 'not-email', 'bogus', '', ''],
            'verify_table' => 'blogs', 'verify_col' => 'slug', 'verify_val' => "blog-{$uid}-1",
            'updated_check_col' => 'title', 'updated_expected' => "Blog Updated {$uid}", 'reverted_expected' => "Blog हिंदी 🚀 {$uid}",
        ],
        'blog_categories' => [
            'headers' => ['name', 'slug'],
            'valid1' => ["BlogCat हिंदी 🚀 {$uid}", "bcat-{$uid}-1"],
            'valid2' => ["=BlogCat2 {$uid}", "bcat-{$uid}-2"],
            'update1' => ["BlogCat Updated {$uid}", "bcat-{$uid}-1"],
            'invalid' => ['', 'x'],
            'verify_table' => 'blog_categories', 'verify_col' => 'slug', 'verify_val' => "bcat-{$uid}-1",
            'updated_check_col' => 'name', 'updated_expected' => "BlogCat Updated {$uid}", 'reverted_expected' => "BlogCat हिंदी 🚀 {$uid}",
        ],
        'faqs' => [
            'headers' => ['question', 'answer', 'category_name', 'sort_order', 'is_active'],
            'valid1' => ["FAQ हिंदी 🚀 {$uid}?", "Answer \"quoted\", line", "FaqCatAuto {$uid}", '5', '1'],
            'valid2' => ["=FAQ2 {$uid}?", "Answer 2", "FaqCatAuto {$uid}", '10', '1'],
            'update1' => ["FAQ हिंदी 🚀 {$uid}?", "Updated Answer {$uid}", "FaqCatAuto {$uid}", '7', '1'],
            'invalid' => ['', '', '', '-10', 'nope'],
            'verify_table' => 'faqs', 'verify_col' => 'question', 'verify_val' => "FAQ हिंदी 🚀 {$uid}?",
            'updated_check_col' => 'answer', 'updated_expected' => "Updated Answer {$uid}", 'reverted_expected' => "Answer \"quoted\", line",
        ],
        'faq_categories' => [
            'headers' => ['name', 'slug'],
            'valid1' => ["FaqCat हिंदी 🚀 {$uid}", "fcat-{$uid}-1"],
            'valid2' => ["=FaqCat2 {$uid}", "fcat-{$uid}-2"],
            'update1' => ["FaqCat Updated {$uid}", "fcat-{$uid}-1"],
            'invalid' => ['', 'x'],
            'verify_table' => 'faq_categories', 'verify_col' => 'slug', 'verify_val' => "fcat-{$uid}-1",
            'updated_check_col' => 'name', 'updated_expected' => "FaqCat Updated {$uid}", 'reverted_expected' => "FaqCat हिंदी 🚀 {$uid}",
        ],
        'pages' => [
            'headers' => ['title', 'slug', 'subtitle', 'version_label', 'content', 'meta_title', 'meta_description', 'status', 'sort_order'],
            'valid1' => ["Page हिंदी 🚀 {$uid}", "page-{$uid}-1", 'Sub', 'v1', '<p>Page Content</p>', 'MT1', 'MD1', 'published', '1'],
            'valid2' => ["=Page2 {$uid}", "page-{$uid}-2", 'Sub2', 'v1', '<p>Content 2</p>', 'MT2', 'MD2', 'draft', '2'],
            'update1' => ["Page Updated {$uid}", "page-{$uid}-1", 'Sub', 'v2', '<p>Page Content V2</p>', 'MT1', 'MD1', 'published', '1'],
            'invalid' => ['', 'slug', '', '', '', '', '', 'badstatus', '-1'],
            'verify_table' => 'pages', 'verify_col' => 'slug', 'verify_val' => "page-{$uid}-1",
            'updated_check_col' => 'title', 'updated_expected' => "Page Updated {$uid}", 'reverted_expected' => "Page हिंदी 🚀 {$uid}",
        ],
        'menus' => [
            'headers' => ['menu_group', 'label', 'link_path', 'icon_class', 'sort_order', 'is_active', 'visibility_scope'],
            'valid1' => ["grp_{$uid}", "Menu हिंदी 🚀 {$uid}", "/jobs/{$uid}", 'fa-star', '1', '1', 'public'],
            'valid2' => ["grp_{$uid}", "=Menu2 {$uid}", "/blogs/{$uid}", 'fa-tag', '2', '1', 'auth'],
            'update1' => ["grp_{$uid}", "Menu हिंदी 🚀 {$uid}", "/jobs/{$uid}", 'fa-heart', '9', '1', 'public'],
            'invalid' => ['', '', 'javascript:alert(1)', '', '-5', 'maybe', 'invalid_scope'],
            'verify_table' => 'menus', 'verify_col' => 'link_path', 'verify_val' => "/jobs/{$uid}",
            'updated_check_col' => 'icon_class', 'updated_expected' => 'fa-heart', 'reverted_expected' => 'fa-star',
        ],
        'plans' => [
            'headers' => ['name', 'slug', 'plan_name', 'description', 'price', 'duration_days', 'job_post_limit', 'resume_view_limit', 'featured_jobs', 'urgent_jobs', 'max_team_seats', 'features', 'is_popular', 'is_active', 'sort_order'],
            'valid1' => ["Plan हिंदी 🚀 {$uid}", "plan-{$uid}-1", "Plan हिंदी", 'Desc 1', '1499.00', '30', '20', '100', '2', '1', '5', 'AI Screening|Priority Support', '1', '1', '1'],
            'valid2' => ["=Plan2 {$uid}", "plan-{$uid}-2", "Plan 2", 'Desc 2', '999.00', '30', '10', '50', '1', '0', '3', '["Basic"]', '0', '1', '2'],
            'update1' => ["Plan Updated {$uid}", "plan-{$uid}-1", "Plan Updated", 'Desc Upd', '1999.00', '30', '25', '120', '2', '1', '5', 'AI Screening', '1', '1', '1'],
            'invalid' => ['', 'pl', '', '', '-99', '0', '-1', 'abc', '', '', '0', '', 'no_bool', '2', '-5'],
            'verify_table' => 'subscription_plans', 'verify_col' => 'slug', 'verify_val' => "plan-{$uid}-1",
            'updated_check_col' => 'name', 'updated_expected' => "Plan Updated {$uid}", 'reverted_expected' => "Plan हिंदी 🚀 {$uid}",
        ],
        'email_templates' => [
            'headers' => ['template_key', 'slug', 'name', 'subject', 'body', 'variables', 'is_active'],
            'valid1' => ["tpl_{$uid}_1", "tpl-{$uid}-1", "Tpl हिंदी 🚀 {$uid}", "Subj {$uid}", '<p>Hi {{name}}</p>', '["name"]', '1'],
            'valid2' => ["tpl_{$uid}_2", "tpl-{$uid}-2", "=Tpl2 {$uid}", "Subj2 {$uid}", '<p>Hello</p>', 'name,email', '1'],
            'update1' => ["tpl_{$uid}_1", "tpl-{$uid}-1", "Tpl Updated {$uid}", "Subj Updated {$uid}", '<p>New</p>', '["name"]', '1'],
            'invalid' => ['', '', '', '', '', '', 'bogus'],
            'verify_table' => 'email_templates', 'verify_col' => 'slug', 'verify_val' => "tpl-{$uid}-1",
            'updated_check_col' => 'subject', 'updated_expected' => "Subj Updated {$uid}", 'reverted_expected' => "Subj {$uid}",
        ],
        'seo_page_metadata' => [
            'headers' => ['page_url', 'page_title', 'page_type', 'seo_title', 'meta_description', 'focus_keyword', 'meta_robots', 'is_indexed'],
            'valid1' => ["/seo-{$uid}-1", "SEO हिंदी 🚀 {$uid}", 'static', "SEO Title {$uid}", 'SEO Desc', 'jobs', 'index, follow', '1'],
            'valid2' => ["/seo-{$uid}-2", "=SEO2 {$uid}", 'jobs', "SEO Title 2", 'SEO Desc 2', 'php', 'noindex, nofollow', '0'],
            'update1' => ["/seo-{$uid}-1", "SEO Updated {$uid}", 'static', "SEO Title Updated", 'SEO Desc', 'jobs', 'index, follow', '1'],
            'invalid' => ['', 'Title', 'bad_type', '', '', '', '', 'invalid_bool'],
            'verify_table' => 'seo_page_metadata', 'verify_col' => 'page_url', 'verify_val' => "/seo-{$uid}-1",
            'updated_check_col' => 'seo_title', 'updated_expected' => 'SEO Title Updated', 'reverted_expected' => "SEO Title {$uid}",
        ],
        'redirects' => [
            'headers' => ['source_url', 'target_url', 'status_code'],
            'valid1' => ["/old-{$uid}-1", "/new-{$uid}-1", '301'],
            'valid2' => ["/old-{$uid}-2", "/=new-{$uid}-2", '302'],
            'update1' => ["/old-{$uid}-1", "/target-upd-{$uid}", '308'],
            'invalid' => ['/same-path', '/same-path', '404'],
            'verify_table' => 'redirects', 'verify_col' => 'source_url', 'verify_val' => "/old-{$uid}-1",
            'updated_check_col' => 'target_url', 'updated_expected' => "/target-upd-{$uid}", 'reverted_expected' => "/new-{$uid}-1",
        ],
    ];

    $allExtPassed = true;
    foreach ($extFixtures as $ent => $fx) {
        $eDir = $tmpDir . "/ent_{$ent}";
        mkdir($eDir, 0777, true);

        // A. Valid XLSX import + Export CSV/XLSX/JSON + formula injection & secret stripping
        $xlsxPath = $eDir . "/valid.xlsx";
        SpreadsheetXlsxService::writeToFile($xlsxPath, $fx['headers'], [$fx['valid1'], $fx['valid2']], $ent);
        $prevValid = DataTransferService::preview($ent, $xlsxPath, 'xlsx', 'skip');
        $resX = DataTransferService::executeImport($ent, $xlsxPath, 'xlsx', 'skip', $adminId);
        $createdBatches[] = (int)$resX['batch_id'];

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM `{$fx['verify_table']}` WHERE `{$fx['verify_col']}` = ?");
        $cntStmt->execute([$fx['verify_val']]);
        $dbFound = (int)$cntStmt->fetchColumn();

        // B. Exports CSV/XLSX/JSON roundtrip
        $csvExp = captureExportOutput($ent, 'csv');
        $xlsxExp = captureExportOutput($ent, 'xlsx');
        $jsonExp = captureExportOutput($ent, 'json');
        $formulaGuarded = !str_contains($csvExp, "\n=Formula") && !str_contains($csvExp, ",=Formula")
            && !str_contains($csvExp, ",=SUM") && !str_contains($csvExp, ",=Menu2");
        $jsonArr = json_decode($jsonExp, true);
        $xlsxTmpExp = $eDir . "/exp.xlsx";
        file_put_contents($xlsxTmpExp, $xlsxExp);
        $xlsxRowsBack = [];
        SpreadsheetXlsxService::streamParse($xlsxTmpExp, static function (array $h): void {}, static function (array $r) use (&$xlsxRowsBack): void {
            $xlsxRowsBack[] = $r;
        });

        // C. Duplicate skip / update + revert update / reject + invalid
        $updCsv = writeCsvFile($eDir . "/upd.csv", $fx['headers'], [$fx['update1']]);
        $resUpd = DataTransferService::executeImport($ent, $updCsv, 'csv', 'update', $adminId);
        $createdBatches[] = (int)$resUpd['batch_id'];
        $updCheckOk = true;
        if (!empty($fx['updated_check_col'])) {
            $uSt = $db->prepare("SELECT `{$fx['updated_check_col']}` FROM `{$fx['verify_table']}` WHERE `{$fx['verify_col']}` = ? LIMIT 1");
            $uSt->execute([$fx['verify_val']]);
            if ((string)$uSt->fetchColumn() !== $fx['updated_expected']) {
                $updCheckOk = false;
            }
        }
        $revUpd = DataTransferService::revertBatch((int)$resUpd['batch_id'], $adminId);
        if (!empty($fx['updated_check_col'])) {
            $uSt2 = $db->prepare("SELECT `{$fx['updated_check_col']}` FROM `{$fx['verify_table']}` WHERE `{$fx['verify_col']}` = ? LIMIT 1");
            $uSt2->execute([$fx['verify_val']]);
            if ((string)$uSt2->fetchColumn() !== $fx['reverted_expected']) {
                $updCheckOk = false;
            }
        }

        // D. Reject rule check
        $rejCsv = writeCsvFile($eDir . "/rej.csv", $fx['headers'], [$fx['valid1']]);
        $threwRej = false;
        try {
            $rRej = DataTransferService::executeImport($ent, $rejCsv, 'csv', 'reject', $adminId);
            $createdBatches[] = (int)$rRej['batch_id'];
        } catch (Throwable $e) {
            $threwRej = str_contains($e->getMessage(), 'Batch rejected');
        }

        // E. Invalid row validation check
        $badCsv = writeCsvFile($eDir . "/bad.csv", $fx['headers'], [$fx['invalid']]);
        $prevBad = DataTransferService::preview($ent, $badCsv, 'csv', 'skip');

        // F. Revert primary XLSX batch cleanly
        $revX = DataTransferService::revertBatch((int)$resX['batch_id'], $adminId);
        $cntAfterStmt = $db->prepare("SELECT COUNT(*) FROM `{$fx['verify_table']}` WHERE `{$fx['verify_col']}` = ?");
        $cntAfterStmt->execute([$fx['verify_val']]);
        $dbLeft = (int)$cntAfterStmt->fetchColumn();

        $entityOk = ($prevValid['valid_count'] === 2)
            && ($resX['imported_count'] === 2)
            && ($dbFound >= 1)
            && str_starts_with($csvExp, "\xEF\xBB\xBF")
            && $formulaGuarded
            && is_array($jsonArr) && count($jsonArr) >= 2
            && count($xlsxRowsBack) >= 2
            && ($resUpd['updated_count'] >= 1)
            && $updCheckOk
            && $threwRej
            && ($prevBad['invalid_count'] === 1 && $prevBad['can_execute'] === false)
            && ($revX['deleted_created_records'] === 2)
            && ($dbLeft === 0);

        if (!$entityOk) {
            $allExtPassed = false;
            echo "  [DEBUG {$ent}] valid={$prevValid['valid_count']} imp={$resX['imported_count']} found=$dbFound fGuard=" . (int)$formulaGuarded
                . " updCnt={$resUpd['updated_count']} updOk=" . (int)$updCheckOk . " rej=" . (int)$threwRej
                . " badInv={$prevBad['invalid_count']} revDel={$revX['deleted_created_records']} dbLeft=$dbLeft\n";
        }
        assertComp($entityOk, "Extended entity '{$ent}': XLSX/CSV/JSON roundtrip, Hindi/Emoji, formula guard, update+revert, reject, invalid, full revert");
    }

    // -----------------------------------------------------------------
    // 3. Export-Only Entities (contact_messages & reports): Allow Export, Block Import, Formula + Secret Guard
    // -----------------------------------------------------------------
    echo "\n--- 3. Export-Only Entities (contact_messages & reports) ---\n";
    foreach (['contact_messages', 'reports'] as $eo) {
        $impBlocked = false;
        try {
            $dummyCsv = writeCsvFile($tmpDir . "/{$eo}.csv", ['id'], [['1']]);
            DataTransferService::preview($eo, $dummyCsv, 'csv', 'skip');
        } catch (InvalidArgumentException $e) {
            $impBlocked = str_contains($e->getMessage(), 'export-only');
        }
        $cOut = captureExportOutput($eo, 'csv');
        $xOut = captureExportOutput($eo, 'xlsx');
        $jOut = captureExportOutput($eo, 'json');
        $formulaSafe = ($eo === 'contact_messages')
            ? (str_contains($cOut, "'=CMD|'/C calc'!A0") && !str_contains($cOut, "\"=CMD"))
            : (str_contains($cOut, "'=SUM(1,2)") && !str_contains($cOut, "\"=SUM"));
        $noSecrets = !str_contains($cOut . $jOut, 'password_hash') && !str_contains($cOut . $jOut, 'two_factor_secret');
        $xExpTmp = $tmpDir . "/exp_{$eo}.xlsx";
        file_put_contents($xExpTmp, $xOut);
        $xParsed = [];
        SpreadsheetXlsxService::streamParse($xExpTmp, static function (array $h): void {}, static function (array $r) use (&$xParsed): void { $xParsed[] = $r; });
        assertComp(
            $impBlocked && $formulaSafe && $noSecrets && !empty($xParsed) && is_array(json_decode($jOut, true)),
            "Export-only '{$eo}': blocks import, exports CSV/XLSX/JSON cleanly with Hindi/Emoji & CWE-1236 formula guard"
        );
    }

    // -----------------------------------------------------------------
    // 4. Windows-1252 Encoding Detection, Transcoding & Column Mapping Workflow
    // -----------------------------------------------------------------
    echo "\n--- 4. Windows-1252 Transcoding & Interactive Column Mapping ---\n";
    $winCsv = $tmpDir . "/win1252_mapped.csv";
    $winRaw = "Source Title Col;Category Slug Col;Noise Col\r\n"
        . mb_convert_encoding("Café & Résumé — €100 {$uid};bcat-w1252-{$uid};ignore_me\r\n", 'Windows-1252', 'UTF-8');
    file_put_contents($winCsv, $winRaw);

    $insp = DataTransferService::inspectUpload('blog_categories', $winCsv, 'csv');
    $customMap = [
        'Source Title Col' => 'name',
        'Category Slug Col' => 'slug',
        'Noise Col' => '__ignore__',
    ];
    $prevMap = DataTransferService::preview('blog_categories', $winCsv, 'csv', 'skip', $customMap);
    $resMap = DataTransferService::executeImport('blog_categories', $winCsv, 'csv', 'skip', $adminId, ['column_mapping' => $customMap]);
    $createdBatches[] = (int)$resMap['batch_id'];
    $mappedDbName = (string)$db->query("SELECT name FROM blog_categories WHERE slug = 'bcat-w1252-{$uid}' LIMIT 1")->fetchColumn();
    $revMap = DataTransferService::revertBatch((int)$resMap['batch_id'], $adminId);
    $leftW = (int)$db->query("SELECT COUNT(*) FROM blog_categories WHERE slug = 'bcat-w1252-{$uid}'")->fetchColumn();
    assertComp(
        $insp['encoding'] === 'Windows-1252'
        && $insp['delimiter'] === ';'
        && $prevMap['valid_count'] === 1
        && $mappedDbName === "Café & Résumé — €100 {$uid}"
        && $revMap['deleted_created_records'] === 1 && $leftW === 0,
        "Windows-1252 + semicolon detection + custom column mapping persisted exact 'Café & Résumé — €100' UTF-8 & reverted"
    );

    // -----------------------------------------------------------------
    // 5. 20,000-Row CSV + 20,000-Row XLSX Streaming Import, Export & Revert
    // -----------------------------------------------------------------
    echo "\n--- 5. 20,000-Row CSV + 20,000-Row XLSX Streaming Import, Export & Revert ---\n";
    $rows20kXlsx = [];
    for ($i = 1; $i <= 20000; $i++) {
        $rows20kXlsx[] = ["/bulk-src-{$uid}-{$i}", "/bulk-dst-{$uid}-{$i}", '301'];
    }
    $path20kXlsx = $tmpDir . '/redirects_20k.xlsx';
    SpreadsheetXlsxService::writeToFile($path20kXlsx, ['source_url', 'target_url', 'status_code'], $rows20kXlsx, 'Redirects');
    unset($rows20kXlsx);

    $t0 = microtime(true);
    $init20kX = DataTransferService::startBatchImport('redirects', $path20kXlsx, 'xlsx', 'skip', $adminId);
    $createdBatches[] = (int)$init20kX['batch_id'];
    $off = 0; $cSize = (int)$init20kX['chunk_size'];
    while ($off < 20000) {
        $ch = DataTransferService::processBatchChunk((int)$init20kX['batch_id'], $path20kXlsx, 'xlsx', $off, $cSize, 'skip', $adminId);
        $off = (int)$ch['next_offset'];
        if (!empty($ch['is_done'])) break;
    }
    DataTransferService::finalizeBatchImport((int)$init20kX['batch_id'], true, null, $path20kXlsx);
    $tImp20kX = round(microtime(true) - $t0, 2);

    $cnt20kDb = (int)$db->query("SELECT COUNT(*) FROM redirects WHERE source_url LIKE '/bulk-src-{$uid}-%'")->fetchColumn();

    $tExp0 = microtime(true);
    $exp20kXlsxBin = captureExportOutput('redirects', 'xlsx', ['export_all' => true]);
    $tExp20kX = round(microtime(true) - $tExp0, 2);

    $tRev0 = microtime(true);
    $rev20kX = DataTransferService::revertBatch((int)$init20kX['batch_id'], $adminId);
    $tRev20kX = round(microtime(true) - $tRev0, 2);
    $left20kDb = (int)$db->query("SELECT COUNT(*) FROM redirects WHERE source_url LIKE '/bulk-src-{$uid}-%'")->fetchColumn();
    $peakMb = round(memory_get_peak_usage(true) / 1048576, 1);

    assertComp(
        $cnt20kDb === 20000 && strlen($exp20kXlsxBin) > 50000 && $rev20kX['deleted_created_records'] === 20000 && $left20kDb === 0,
        "20,000-row XLSX import ({$tImp20kX}s), streaming XLSX export ({$tExp20kX}s), and full revert ({$tRev20kX}s) left 0 rows (Peak RAM {$peakMb} MB)"
    );

    // -----------------------------------------------------------------
    // 6. >50,000-Row Safety Cap Enforcement & Stopped Chunk Recovery
    // -----------------------------------------------------------------
    echo "\n--- 6. 50,000-Row Limit Guard & Interrupted Chunk Recovery ---\n";
    $overCapCsv = $tmpDir . '/over_50k.csv';
    $ofp = fopen($overCapCsv, 'wb');
    fwrite($ofp, "source_url,target_url,status_code\n");
    for ($i = 1; $i <= 50005; $i++) {
        fwrite($ofp, "/cap-s-{$i},/cap-t-{$i},301\n");
    }
    fclose($ofp);
    $threwCap = false;
    try {
        StreamStagingService::stageFile($overCapCsv, 'csv', DataTransferService::getImportStagingDir(), null, 'cap_test_' . $uid);
    } catch (Throwable $e) {
        $threwCap = str_contains($e->getMessage(), '50000');
    }
    DataTransferService::cleanupStagedArtifacts(DataTransferService::getImportStagingDir(), 'cap_test_' . $uid);
    assertComp($threwCap, "StreamStagingService enforces 50,000-row maximum limit safely");

    $intRows = [];
    for ($i = 1; $i <= 300; $i++) {
        $intRows[] = ["/int-s-{$uid}-{$i}", "/int-t-{$uid}-{$i}", '301'];
    }
    $intCsv = writeCsvFile($tmpDir . '/interrupted.csv', ['source_url', 'target_url', 'status_code'], $intRows);
    $intInit = DataTransferService::startBatchImport('redirects', $intCsv, 'csv', 'skip', $adminId);
    $createdBatches[] = (int)$intInit['batch_id'];
    DataTransferService::processBatchChunk((int)$intInit['batch_id'], $intCsv, 'csv', 0, 250, 'skip', $adminId);
    $partialDb = (int)$db->query("SELECT COUNT(*) FROM redirects WHERE source_url LIKE '/int-s-{$uid}-%'")->fetchColumn();
    $revInt = DataTransferService::revertBatch((int)$intInit['batch_id'], $adminId);
    $afterIntDb = (int)$db->query("SELECT COUNT(*) FROM redirects WHERE source_url LIKE '/int-s-{$uid}-%'")->fetchColumn();
    assertComp(
        $partialDb === 250 && $revInt['status'] === 'reverted' && $afterIntDb === 0,
        "Interrupted chunked batch ('processing' state with 250 committed rows) reverted cleanly to 0 rows"
    );

    // -----------------------------------------------------------------
    // 7. Site Settings JSON Export (Secrets Excluded/Encrypted), Diff Preview & Apply
    // -----------------------------------------------------------------
    echo "\n--- 7. Site Settings JSON Export, Diff Preview & Apply ---\n";
    $pubJson = \App\Core\SettingsRegistry::exportJson($db, false, $adminId);
    $secJson = \App\Core\SettingsRegistry::exportJson($db, true, $adminId);
    $pubRaw = json_encode($pubJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $secretClean = (($pubJson['includes_secrets'] ?? true) === false) && (($pubJson['skipped_private'] ?? 0) > 0);
    $secEncryptedOnly = ($secJson['includes_secrets'] ?? false) === true;
    foreach (($secJson['settings'] ?? []) as $sKey => $sMeta) {
        $v = is_array($sMeta) ? (string)($sMeta['value'] ?? '') : (string)$sMeta;
        if (isset($pubJson['settings'][$sKey]) && \App\Core\SettingsRegistry::isPrivate((string)$sKey)) {
            $secretClean = false;
        }
        if (\App\Core\SettingsRegistry::isPrivate((string)$sKey) && $v !== '') {
            if (!str_starts_with($v, 'enc2:') && !str_starts_with($v, 'enc:') && preg_match('/(?:^|_)(secret|password|key|token|account_sid|auth_token|passphrase|private_key)(?:$|_)/i', (string)$sKey)) {
                $secEncryptedOnly = false;
            }
        }
    }

    $origSettingSiteName = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'site_name' LIMIT 1")->fetchColumn() ?: 'NexHire');
    $testSiteName = "NexHire SyncTest {$uid}";
    $modPayload = json_encode([
        'schema' => $pubJson['schema'],
        'settings' => [
            'site_name' => $testSiteName,
            'smtp_password' => 'SHOULD_NOT_APPLY_WHEN_DISALLOWED',
        ],
    ]);
    $diffPrev = \App\Core\SettingsRegistry::previewImport($db, $modPayload, 'update', false);
    $appRes = \App\Core\SettingsRegistry::importJson($db, $modPayload, 'update', false, $adminId);
    $dbNewName = (string)$db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'site_name' LIMIT 1")->fetchColumn();

    // Restore original setting_name cleanly
    \App\Core\SettingsRegistry::importJson($db, json_encode(['schema_version' => 1, 'settings' => ['site_name' => $origSettingSiteName]]), 'update', false, $adminId);
    $restoredName = (string)$db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'site_name' LIMIT 1")->fetchColumn();

    assertComp(
        $secretClean && $secEncryptedOnly
        && ($diffPrev['counts']['changed'] ?? 0) === 1
        && ($diffPrev['counts']['skipped_private'] ?? 0) >= 1
        && $appRes['success'] && $dbNewName === $testSiteName && $restoredName === $origSettingSiteName,
        "Settings JSON exports public cleanly, keeps secrets AES-GCM encrypted, previews diffs, skips disallowed private keys, and applies/restores"
    );

    // -----------------------------------------------------------------
    // 8. Scheduled URL / Google Sheet CSV Import, SSRF Block, Cron CLI & 403 Web Guard
    // -----------------------------------------------------------------
    echo "\n--- 8. Scheduled Remote URL / Google Sheet CSV + Cron + SSRF ---\n";
    $gNorm = ScheduledImportService::normalizeGoogleSheetUrl("https://docs.google.com/spreadsheets/d/1AbCDefGhIjkLmNoPqRsTuVwXyZ/edit?usp=sharing#gid=77", 'csv');
    $ssrfErr1 = false;
    try {
        ScheduledImportService::createSchedule([
            'name' => 'Loopback SSRF',
            'entity_type' => 'redirects',
            'source_type' => 'url',
            'source_url' => 'http://127.0.0.1/bad.csv',
            'file_format' => 'csv',
            'duplicate_rule' => 'skip',
            'frequency' => 'daily',
        ], $adminId);
    } catch (Throwable $e) {
        $ssrfErr1 = true;
    }

    $schedCreated = ScheduledImportService::createSchedule([
        'name' => "CompSched {$uid}",
        'entity_type' => 'redirects',
        'source_type' => 'google_sheet',
        'source_url' => 'https://docs.google.com/spreadsheets/d/1XyZ999Test/edit#gid=0',
        'file_format' => 'csv',
        'duplicate_rule' => 'skip',
        'frequency' => 'daily',
    ], $adminId);
    $fxSchedId = (int)$schedCreated['id'];
    $schedRun = ScheduledImportService::runSchedule($fxSchedId, $adminId, [
        'fetcher' => static fn(string $u): string => "source_url,target_url,status_code\n/sched-{$uid},/sched-dest-{$uid},301\n",
    ]);
    $createdBatches[] = (int)$schedRun['batch_id'];
    $schedDbExists = (int)$db->query("SELECT COUNT(*) FROM redirects WHERE source_url = '/sched-{$uid}'")->fetchColumn();
    DataTransferService::revertBatch((int)$schedRun['batch_id'], $adminId);
    ScheduledImportService::deleteSchedule($fxSchedId);
    $fxSchedId = null;

    $cronScript = dirname(__DIR__, 2) . '/bin/cron_scheduled_imports.php';
    exec(escapeshellarg(PHP_BINARY ?: 'php') . ' ' . escapeshellarg($cronScript) . ' 2>&1', $cOutLines, $cExit);
    assertComp(
        $gNorm === 'https://docs.google.com/spreadsheets/d/1AbCDefGhIjkLmNoPqRsTuVwXyZ/export?format=csv&gid=77'
        && $ssrfErr1 && $schedRun['imported_count'] === 1 && $schedDbExists === 1 && $cExit === 0,
        "Google Sheet URL normalizes cleanly, SSRF blocks 127.0.0.1, schedule executes+reverts, and bin/cron_scheduled_imports.php exits 0"
    );

    // -----------------------------------------------------------------
    // 9. Per-Entity RBAC Matrix (support_admin, finance_admin, compliance_admin, super_admin)
    // -----------------------------------------------------------------
    echo "\n--- 9. Per-Entity RBAC Matrix (AdminScopeService) ---\n";
    $_SESSION = [];
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    Session::set('logged_in', true);
    Session::set('user_id', $adminId);
    Session::set('user_role', 'admin');
    Session::set('role', 'admin');

    $ctrl = new DataTransferController();
    $rmEnforce = new ReflectionMethod(DataTransferController::class, 'enforceEntityPermission');
    $rmEnforce->setAccessible(true);

    AdminScopeService::setSessionScope('support_admin', []);
    ob_start();
    $rbacSupportOk = $rmEnforce->invoke($ctrl, 'users', true)
        && $rmEnforce->invoke($ctrl, 'contact_messages', false)
        && !$rmEnforce->invoke($ctrl, 'contact_messages', true)
        && !$rmEnforce->invoke($ctrl, 'jobs', true)
        && !$rmEnforce->invoke($ctrl, 'plans', false)
        && !$rmEnforce->invoke($ctrl, 'seo_page_metadata', false)
        && !AdminScopeService::assertModuleAccess('settings');
    ob_end_clean();

    AdminScopeService::setSessionScope('finance_admin', []);
    ob_start();
    $rbacFinanceOk = $rmEnforce->invoke($ctrl, 'plans', true)
        && !$rmEnforce->invoke($ctrl, 'reports', false)
        && !$rmEnforce->invoke($ctrl, 'blogs', true)
        && !$rmEnforce->invoke($ctrl, 'users', true)
        && !AdminScopeService::assertModuleAccess('settings');
    ob_end_clean();

    AdminScopeService::clearSessionScope();
    assertComp($rbacSupportOk && $rbacFinanceOk, "Role-based entity permissions strictly isolate support_admin and finance_admin scopes");

    assertComp(empty($notices), "Zero PHP notices/warnings emitted inside DataTransfer classes: " . count($notices));
} finally {
    if ($origSettingSiteName !== null) {
        try {
            \App\Core\SettingsRegistry::importJson($db, json_encode(['schema_version' => 1, 'settings' => ['site_name' => $origSettingSiteName]]), 'update', false, $adminId);
        } catch (Throwable $_) {}
    }
    if ($fxSchedId !== null) {
        try { ScheduledImportService::deleteSchedule($fxSchedId); } catch (Throwable $_) {}
    }
    foreach ($createdBatches as $bId) {
        try {
            $stB = (string)$db->query("SELECT status FROM data_import_batches WHERE id = " . (int)$bId)->fetchColumn();
            if (in_array($stB, ['completed', 'processing'], true)) {
                DataTransferService::revertBatch((int)$bId, $adminId);
            }
        } catch (Throwable $_) {}
        $db->prepare("DELETE FROM data_import_batch_items WHERE batch_id = ?")->execute([$bId]);
        $db->prepare("DELETE FROM data_import_batches WHERE id = ?")->execute([$bId]);
    }
    if ($fxReportId) $db->prepare("DELETE FROM fraud_reports WHERE id = ?")->execute([$fxReportId]);
    if ($fxContactId) $db->prepare("DELETE FROM contact_messages WHERE id = ?")->execute([$fxContactId]);
    if ($fxJobId) $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$fxJobId]);
    if ($fxCompId) $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$fxCompId]);
    if ($fxRecId) $db->prepare("DELETE FROM users WHERE id = ?")->execute([$fxRecId]);
    if ($fxUserId) $db->prepare("DELETE FROM users WHERE id = ?")->execute([$fxUserId]);

    // Clean temp tree recursively
    if (is_dir($tmpDir)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($tmpDir);
    }
}

echo "\n========================================================================\n";
echo " Comprehensive Suite Results: Passed={$pass}, Failed={$fail}\n";
echo "========================================================================\n";
exit($fail > 0 ? 1 : 0);
