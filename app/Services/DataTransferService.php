<?php

namespace App\Services;

use PDO;
use Exception;
use Throwable;
use InvalidArgumentException;

/**
 * NexHire - Production Data Import & Export Service
 * Supports Jobs, Recruiters, and Users with dry-run validation, configurable duplicate policies,
 * chunked atomic transactions, AJAX progress bar support, full undo rollback, and memory-safe streaming exports.
 * 
 * Strict Hostinger Premium Shared Hosting constraints respected:
 * - Pure PHP 8.x + standard PDO prepared statements.
 * - Memory-safe chunked streaming (php://output).
 * - UTF-8 BOM for full Hindi/Marathi/Unicode Excel compatibility.
 * - CSV formula injection protection (CWE-1236).
 * - Zero security compromise: admin accounts cannot be created or altered via bulk imports.
 */
require_once __DIR__ . '/DataTransfer/EntityRegistryTrait.php';
require_once __DIR__ . '/DataTransfer/ExtendedPersistenceTrait.php';
require_once __DIR__ . '/DataTransfer/SpreadsheetXlsxService.php';
require_once __DIR__ . '/DataTransfer/StreamStagingService.php';
require_once __DIR__ . '/DataTransfer/DataTransferPersistenceTrait.php';
require_once __DIR__ . '/DataTransfer/DataTransferBatchRevertTrait.php';
require_once __DIR__ . '/DataTransfer/DataTransferExportTrait.php';

class DataTransferService {

    use DataTransfer\DataTransferPersistenceTrait;
    use DataTransfer\DataTransferBatchRevertTrait;
    use DataTransfer\DataTransferExportTrait;
    use DataTransfer\EntityRegistryTrait;
    use DataTransfer\ExtendedPersistenceTrait;

    /**
     * Resolve and secure private writable staging directory for chunked imports.
     */
    public static function getImportStagingDir(): string {
        $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $dir = $base . '/writable/imports';
        if (!is_dir($dir)) {
            nhEnsureDir($dir, 0750);
        }
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) {
            $htErr = null;
            if (nhStreamCall(static fn (): int|false => file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\nOptions -Indexes\n"), $htErr) === false && $htErr !== null) {
                self::logNonFatal("Failed writing import staging .htaccess: {$htErr}");
            }
        }
        $idx = $dir . '/index.html';
        if (!is_file($idx)) {
            $idxErr = null;
            if (nhStreamCall(static fn (): int|false => file_put_contents($idx, ''), $idxErr) === false && $idxErr !== null) {
                self::logNonFatal("Failed writing import staging index.html: {$idxErr}");
            }
        }
        return $dir;
    }

    /**
     * Remove all staging artifacts (.jsonl, .idx, .meta.json, .sigs) for a staging key.
     */
    public static function cleanupStagedArtifacts(string $stagingDir, ?string $stagingKey): void {
        if (empty($stagingKey)) {
            return;
        }
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $stagingKey) ?? '';
        if ($safe === '') {
            return;
        }
        foreach (['.jsonl', '.idx', '.meta.json', '.sigs'] as $ext) {
            $p = $stagingDir . '/' . $safe . $ext;
            if (is_file($p)) {
                nhSafeUnlink($p);
            }
        }
    }

    /**
     * Garbage-collect expired staging artifacts older than $maxAgeSeconds (default 24h).
     */
    public static function purgeExpiredStagingFiles(int $maxAgeSeconds = 86400): void {
        $dir = self::getImportStagingDir();
        if (!is_dir($dir)) {
            return;
        }
        $cutoff = time() - max(300, $maxAgeSeconds);
        $scanErr = null;
        $entries = nhStreamCall(static fn (): array|false => scandir($dir), $scanErr);
        if (!is_array($entries)) {
            if ($scanErr !== null) {
                self::logNonFatal("Failed scanning import staging dir '{$dir}': {$scanErr}");
            }
            return;
        }
        foreach ($entries as $f) {
            if ($f === '.' || $f === '..' || $f === '.htaccess' || $f === 'index.html') {
                continue;
            }
            $p = $dir . '/' . $f;
            $mtimeErr = null;
            $mtime = is_file($p) ? nhStreamCall(static fn (): int|false => filemtime($p), $mtimeErr) : false;
            if ($mtime !== false && (int)$mtime < $cutoff) {
                nhSafeUnlink($p);
            }
        }
    }

    /**
     * Get Sample Template Headers & Sample Data for an entity
     */
    public static function getSampleTemplate(string $entity, string $format = 'csv'): string {
        $curSym  = function_exists('currencySymbol') ? currencySymbol() : '₹';
        $curCode = function_exists('currencyCode') ? currencyCode() : 'INR';
        $isInr   = ($curCode === 'INR');
        $s1Min   = $isInr ? '1200000' : '90000';
        $s1Max   = $isInr ? '1800000' : '130000';
        $s1Disp  = $isInr ? ($curSym . '12L - ' . $curSym . '18L PA') : ($curSym . '90K - ' . $curSym . '130K / yr');
        $s2Min   = $isInr ? '600000'  : '55000';
        $s2Max   = $isInr ? '900000'  : '80000';
        $s2Disp  = $isInr ? ($curSym . '6L - ' . $curSym . '9L PA')   : ($curSym . '55K - ' . $curSym . '80K / yr');
        $s3Min   = $isInr ? '800000'  : '70000';
        $s3Max   = $isInr ? '1200000' : '105000';
        $s3Disp  = $isInr ? ($curSym . '8L - ' . $curSym . '12L PA')  : ($curSym . '70K - ' . $curSym . '105K / yr');

        $data = match ($entity) {
            'jobs' => [
                'headers' => [
                    'external_id', 'title', 'company_name', 'recruiter_email', 'location', 'city', 'state',
                    'category', 'salary_min', 'salary_max', 'salary_display', 'experience_min',
                    'experience_max', 'work_type', 'job_type', 'skills', 'vacancies', 'status',
                    'description', 'requirements'
                ],
                'rows' => [
                    [
                        'JOB-2026-001', 'Senior Full Stack Engineer', 'Acme Technologies Pvt Ltd', 'hr@acmetech.com',
                        'Bangalore, Karnataka', 'Bangalore', 'Karnataka', 'IT & Software',
                        $s1Min, $s1Max, $s1Disp, '3', '6', 'hybrid', 'full_time',
                        'PHP, Laravel, Vue.js, MySQL, REST API', '3', 'active',
                        'We are looking for an experienced Senior Full Stack Engineer to lead web platform development.',
                        'B.Tech/MCA with 3+ years in PHP/MySQL development, solid MVC patterns and clean code.'
                    ],
                    [
                        'JOB-2026-002', 'Digital Marketing Specialist', 'GrowthSphere Media', 'careers@growthsphere.in',
                        'Mumbai, Maharashtra', 'Mumbai', 'Maharashtra', 'Marketing & Sales',
                        $s2Min, $s2Max, $s2Disp, '2', '4', 'remote', 'full_time',
                        'SEO, Google Ads, Content Strategy, Analytics', '2', 'active',
                        'Drive inbound organic traffic and run optimized search marketing campaigns for top brands.',
                        'Proven track record in running ROI-positive paid search campaigns and technical SEO optimization.'
                    ],
                    [
                        'JOB-2026-003', 'सॉफ्टवेअर इंजिनिअर (Software Engineer)', 'पुणे टेक सोल्यूशन्स (Pune Tech)', 'jobs@punetech.in',
                        'पुणे, महाराष्ट्र', 'Pune', 'Maharashtra', 'IT & Software',
                        $s3Min, $s3Max, $s3Disp, '2', '5', 'onsite', 'full_time',
                        'PHP, JavaScript, MySQL, API Development', '2', 'active',
                        'उत्कृष्ट वेब ॲप्लिकेशन्स तयार करण्यासाठी अनुभवी सॉफ्टवेअर इंजिनिअर आवश्यक.',
                        'PHP आणि MySQL चा चांगला अनुभव असणे आवश्यक.'
                    ]
                ]
            ],
            'recruiters' => [
                'headers' => [
                    'full_name', 'email', 'mobile', 'company_name', 'designation', 'industry',
                    'website', 'official_email', 'phone', 'city', 'state', 'country', 'address', 'status', 'bio'
                ],
                'rows' => [
                    [
                        'Priya Sharma', 'priya.sharma@innovatecorp.com', '9876543210', 'InnovateCorp Solutions',
                        'Talent Acquisition Lead', 'Information Technology', 'https://innovatecorp.com',
                        'contact@innovatecorp.com', '+91 22 45678900', 'Pune', 'Maharashtra', 'India',
                        'Tech Park, Phase 1, Hinjawadi', 'active', 'Hiring top technology talent across India.'
                    ],
                    [
                        'Rahul Verma', 'rahul@fintechventures.in', '9823012345', 'FinTech Ventures India',
                        'HR Director', 'Banking & Financial Services', 'https://fintechventures.in',
                        'info@fintechventures.in', '+91 80 23456789', 'Bangalore', 'Karnataka', 'India',
                        'Koramangala 4th Block', 'active', 'Building high performance financial technology teams.'
                    ],
                    [
                        'सचिन कुलकर्णी (Sachin Kulkarni)', 'sachin.k@maharashtrajobs.org', '9850123456', 'महाराष्ट्र टॅलेंट सोल्युशन्स',
                        'Senior HR Partner', 'Human Resources', 'https://maharashtrajobs.org',
                        'info@maharashtrajobs.org', '+91 20 25678900', 'Pune', 'Maharashtra', 'India',
                        'Shivajinagar, Pune', 'active', 'महाराष्ट्रभरातील कुशल उमेदवारांची निवड.'
                    ]
                ]
            ],
            'users' => [
                'headers' => [
                    'full_name', 'email', 'mobile', 'role', 'status', 'job_title', 'bio', 'preferred_language'
                ],
                'rows' => [
                    [
                        'Ananya Deshmukh', 'ananya.deshmukh@gmail.com', '9123456780', 'jobseeker',
                        'active', 'UI/UX Product Designer', 'Product designer with 4 years crafting mobile apps.', 'en'
                    ],
                    [
                        'Vikram Malhotra', 'vikram.malhotra@outlook.com', '9890123456', 'jobseeker',
                        'active', 'DevOps & Cloud Engineer', 'AWS certified cloud architect specializing in CI/CD.', 'en'
                    ],
                    [
                        'गणेश पाटील (Ganesh Patil)', 'ganesh.patil@rediffmail.com', '9765432109', 'jobseeker',
                        'active', 'Full Stack Developer', 'वेब ॲप्लिकेशन डेव्हलपमेंटमध्ये ३ वर्षांचा अनुभव.', 'mr'
                    ]
                ]
            ],
            default => self::isSupportedEntity($entity)
                ? [
                    'headers' => self::getEntityHeaders($entity),
                    'rows'    => self::getExtendedSampleRows($entity),
                ]
                : throw new InvalidArgumentException("Unsupported entity: {$entity}"),
        };

        $fmt = strtolower(trim($format));
        if ($fmt === 'xlsx') {
            $tmpXlsx = sys_get_temp_dir() . '/nxh_tpl_' . bin2hex(random_bytes(8)) . '.xlsx';
            try {
                $def = self::getEntityDefinition($entity);
                $sheetTitle = (string)($def['label'] ?? ucfirst($entity));
                DataTransfer\SpreadsheetXlsxService::writeToFile($tmpXlsx, $data['headers'], $data['rows'], $sheetTitle);
                $bin = file_get_contents($tmpXlsx);
                if ($bin === false) {
                    throw new Exception('Failed to read generated XLSX template.');
                }
                return $bin;
            } finally {
                if (is_file($tmpXlsx)) {
                    nhSafeUnlink($tmpXlsx);
                }
            }
        }

        if ($fmt === 'json') {
            $formatted = [];
            foreach ($data['rows'] as $row) {
                $item = [];
                foreach ($data['headers'] as $idx => $h) {
                    $item[$h] = $row[$idx] ?? '';
                }
                $formatted[] = $item;
            }
            return json_encode(['entity' => $entity, 'data' => $formatted], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        // CSV output with Excel-friendly UTF-8 BOM and CWE-1236 formula guard
        $out = "\xEF\xBB\xBF";
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $data['headers']);
        foreach ($data['rows'] as $r) {
            fputcsv($fp, array_map([self::class, 'sanitizeCsvCell'], $r));
        }
        rewind($fp);
        $out .= stream_get_contents($fp);
        fclose($fp);
        return $out;
    }

    /**
     * Inspect an uploaded file before staging: detects encoding, delimiter, headers, auto-mapping, and sample preview rows.
     */
    public static function inspectUpload(string $entity, string $filePath, string $format = 'csv'): array {
        if (!self::isImportableEntity($entity)) {
            throw new InvalidArgumentException("Entity '{$entity}' is either unsupported or export-only.");
        }
        $headers = self::getEntityHeaders($entity);
        $info = DataTransfer\StreamStagingService::inspectFile($filePath, $format, $headers);
        $info['entity'] = $entity;
        $info['entity_meta'] = self::getEntityDefinition($entity);
        return $info;
    }

    /**
     * Parse uploaded CSV, XLSX, or JSON file into normalized array (stream-backed for memory safety).
     */
    public static function parseFile(string $filePath, string $format = 'csv', ?array $columnMapping = null): array {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new Exception("Import file could not be read: {$filePath}");
        }

        $fileSize = (int)filesize($filePath);
        if ($fileSize === 0) {
            throw new Exception("Import file is empty (0 bytes).");
        }

        $fmt = strtolower(trim($format));
        if ($fmt === '' && str_ends_with(strtolower($filePath), '.json')) {
            $fmt = 'json';
        } elseif ($fmt === '' && str_ends_with(strtolower($filePath), '.xlsx')) {
            $fmt = 'xlsx';
        }

        $stagingDir = self::getImportStagingDir();
        $stageKey = 'parse_' . bin2hex(random_bytes(8));
        $rows = [];
        try {
            $meta = DataTransfer\StreamStagingService::stageFile($filePath, $fmt, $stagingDir, $columnMapping, $stageKey);
            if ((int)$meta['total_rows'] === 0) {
                throw new Exception($fmt === 'json' ? "Import file contains no records." : "Import file contains headers but no data rows.");
            }
            DataTransfer\StreamStagingService::iterateStagedRows($stagingDir, $stageKey, static function (array $row) use (&$rows): void {
                $rows[] = $row;
            });
        } finally {
            self::cleanupStagedArtifacts($stagingDir, $stageKey);
        }

        return $rows;
    }

    /**
     * Validate an individual row for schema, field types, normalization, and business rules
     */
    public static function validateRow(string $entity, array $row, int $rowNum): array {
        $errors = [];
        $clean = [];

        foreach ($row as $k => $v) {
            if ($k === '_line') {
                $clean['_line'] = $v;
                continue;
            }
            $clean[$k] = is_string($v) ? trim($v) : $v;
        }

        switch ($entity) {
            case 'jobs':
                if (empty($clean['title'])) {
                    $errors[] = "Row {$rowNum}: 'title' is required.";
                } elseif (mb_strlen($clean['title']) > 200) {
                    $errors[] = "Row {$rowNum}: 'title' exceeds maximum length of 200 characters.";
                }

                if (empty($clean['company_name']) && empty($clean['company_id'])) {
                    $errors[] = "Row {$rowNum}: 'company_name' is required.";
                }

                if (!empty($clean['recruiter_email'])) {
                    $clean['recruiter_email'] = strtolower(trim($clean['recruiter_email']));
                    if (!filter_var($clean['recruiter_email'], FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "Row {$rowNum}: Invalid recruiter email format '{$clean['recruiter_email']}'.";
                    }
                }

                if (!empty($clean['salary_min'])) {
                    if (!is_numeric($clean['salary_min']) || (float)$clean['salary_min'] < 0) {
                        $errors[] = "Row {$rowNum}: 'salary_min' must be a non-negative number.";
                    }
                }
                if (!empty($clean['salary_max'])) {
                    if (!is_numeric($clean['salary_max']) || (float)$clean['salary_max'] < 0) {
                        $errors[] = "Row {$rowNum}: 'salary_max' must be a non-negative number.";
                    }
                }
                if (isset($clean['salary_min'], $clean['salary_max']) && is_numeric($clean['salary_min']) && is_numeric($clean['salary_max'])) {
                    if ((float)$clean['salary_max'] < (float)$clean['salary_min']) {
                        $errors[] = "Row {$rowNum}: 'salary_max' (" . (float)$clean['salary_max'] . ") cannot be less than 'salary_min' (" . (float)$clean['salary_min'] . ").";
                    }
                }

                if (!empty($clean['experience_min']) && (!is_numeric($clean['experience_min']) || (float)$clean['experience_min'] < 0)) {
                    $errors[] = "Row {$rowNum}: 'experience_min' must be a non-negative number.";
                }
                if (!empty($clean['experience_max']) && (!is_numeric($clean['experience_max']) || (float)$clean['experience_max'] < 0)) {
                    $errors[] = "Row {$rowNum}: 'experience_max' must be a non-negative number.";
                }
                if (isset($clean['experience_min'], $clean['experience_max']) && is_numeric($clean['experience_min']) && is_numeric($clean['experience_max'])) {
                    if ((float)$clean['experience_max'] < (float)$clean['experience_min']) {
                        $errors[] = "Row {$rowNum}: 'experience_max' cannot be less than 'experience_min'.";
                    }
                }

                if (!empty($clean['work_type']) && !in_array(strtolower($clean['work_type']), ['onsite', 'remote', 'hybrid'], true)) {
                    $errors[] = "Row {$rowNum}: 'work_type' must be 'onsite', 'remote', or 'hybrid'. Got: '{$clean['work_type']}'.";
                }
                if (!empty($clean['job_type']) && !in_array(strtolower($clean['job_type']), ['full_time', 'part_time', 'contract', 'internship', 'freelance'], true)) {
                    $errors[] = "Row {$rowNum}: 'job_type' must be full_time, part_time, contract, internship, or freelance. Got: '{$clean['job_type']}'.";
                }
                if (!empty($clean['status']) && !in_array(strtolower($clean['status']), ['active', 'draft', 'pending_review', 'paused', 'closed', 'expired'], true)) {
                    $errors[] = "Row {$rowNum}: Invalid status '{$clean['status']}'. Allowed: active, draft, pending_review, paused, closed, expired.";
                }
                if (!empty($clean['vacancies']) && (!ctype_digit((string)$clean['vacancies']) || (int)$clean['vacancies'] < 1)) {
                    $errors[] = "Row {$rowNum}: 'vacancies' must be a positive integer.";
                }
                break;

            case 'recruiters':
                if (empty($clean['full_name'])) {
                    $errors[] = "Row {$rowNum}: 'full_name' is required.";
                } elseif (mb_strlen($clean['full_name']) > 100) {
                    $errors[] = "Row {$rowNum}: 'full_name' exceeds maximum length of 100 characters.";
                }

                if (empty($clean['email'])) {
                    $errors[] = "Row {$rowNum}: 'email' is required.";
                } else {
                    $clean['email'] = strtolower(trim($clean['email']));
                    if (!filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "Row {$rowNum}: Invalid recruiter email format '{$clean['email']}'.";
                    } elseif (strlen($clean['email']) > 150) {
                        $errors[] = "Row {$rowNum}: 'email' exceeds maximum length of 150 characters.";
                    }
                }

                if (empty($clean['company_name'])) {
                    $errors[] = "Row {$rowNum}: 'company_name' is required.";
                } elseif (mb_strlen($clean['company_name']) > 200) {
                    $errors[] = "Row {$rowNum}: 'company_name' exceeds maximum length of 200 characters.";
                }

                if (!empty($clean['official_email'])) {
                    $clean['official_email'] = strtolower(trim($clean['official_email']));
                    if (!filter_var($clean['official_email'], FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "Row {$rowNum}: Invalid official company email format '{$clean['official_email']}'.";
                    }
                }

                if (!empty($clean['mobile'])) {
                    $cleanPhone = preg_replace('/[^0-9+]/', '', (string)$clean['mobile']);
                    $digitsOnly = preg_replace('/[^0-9]/', '', $cleanPhone);
                    if (strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) {
                        $errors[] = "Row {$rowNum}: 'mobile' must contain 10 to 15 digits.";
                    }
                    $clean['mobile'] = $cleanPhone;
                }

                if (!empty($clean['status']) && !in_array(strtolower($clean['status']), ['active', 'pending', 'pending_verification', 'suspended'], true)) {
                    $errors[] = "Row {$rowNum}: Invalid recruiter status '{$clean['status']}'. Allowed: active, pending, suspended.";
                }
                break;

            case 'users':
                if (empty($clean['full_name'])) {
                    $errors[] = "Row {$rowNum}: 'full_name' is required.";
                } elseif (mb_strlen($clean['full_name']) > 100) {
                    $errors[] = "Row {$rowNum}: 'full_name' exceeds maximum length of 100 characters.";
                }

                if (empty($clean['email'])) {
                    $errors[] = "Row {$rowNum}: 'email' is required.";
                } else {
                    $clean['email'] = strtolower(trim($clean['email']));
                    if (!filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "Row {$rowNum}: Invalid user email format '{$clean['email']}'.";
                    } elseif (strlen($clean['email']) > 150) {
                        $errors[] = "Row {$rowNum}: 'email' exceeds maximum length of 150 characters.";
                    }
                }

                // STRICT SECURITY: Bulk imports CANNOT create admin accounts or raise roles
                if (!empty($clean['role'])) {
                    $reqRole = strtolower($clean['role']);
                    if ($reqRole === 'admin') {
                        $errors[] = "Row {$rowNum}: Security violation — bulk imports cannot create or elevate accounts to 'admin' role.";
                    } elseif (!in_array($reqRole, ['jobseeker', 'recruiter'], true)) {
                        $errors[] = "Row {$rowNum}: 'role' must be 'jobseeker' or 'recruiter'. Got: '{$clean['role']}'.";
                    }
                } else {
                    $clean['role'] = 'jobseeker';
                }

                if (!empty($clean['mobile'])) {
                    $cleanPhone = preg_replace('/[^0-9+]/', '', (string)$clean['mobile']);
                    $digitsOnly = preg_replace('/[^0-9]/', '', $cleanPhone);
                    if (strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) {
                        $errors[] = "Row {$rowNum}: 'mobile' must contain 10 to 15 digits.";
                    }
                    $clean['mobile'] = $cleanPhone;
                }

                if (!empty($clean['status']) && !in_array(strtolower($clean['status']), ['active', 'pending', 'pending_verification', 'unverified', 'suspended'], true)) {
                    $errors[] = "Row {$rowNum}: Invalid user status '{$clean['status']}'. Allowed: active, pending, unverified, suspended.";
                }
                if (!empty($clean['preferred_language']) && !in_array(strtolower($clean['preferred_language']), ['en', 'hi', 'mr'], true)) {
                    $errors[] = "Row {$rowNum}: 'preferred_language' must be 'en', 'hi', or 'mr'.";
                }
                break;

            default:
                if (self::isSupportedEntity($entity)) {
                    return self::validateExtendedRow($entity, $clean, $rowNum);
                }
                $errors[] = "Unsupported entity type '{$entity}'.";
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'data' => $clean
        ];
    }

    /**
     * Escape a cell value against spreadsheet CSV formula injection (CWE-1236).
     */
    public static function sanitizeCsvCell($val): string {
        if ($val === null) {
            return '';
        }
        $str = is_scalar($val) ? (string)$val : json_encode($val, JSON_UNESCAPED_UNICODE);
        if ($str === false) {
            return '';
        }
        $trimmed = ltrim($str, " \t\r\n\0\x0B");
        if ((isset($str[0]) && in_array($str[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true))
            || (isset($trimmed[0]) && in_array($trimmed[0], ['=', '+', '-', '@'], true))
        ) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Prefetch database duplicate lookup tables in batches so 20k-row previews & chunks run in O(N) queries.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function prefetchDuplicateLookups(string $entity, array $rows, PDO $db): array {
        if (!in_array($entity, ['jobs', 'recruiters', 'users'], true) && self::isSupportedEntity($entity)) {
            return self::prefetchExtendedLookups($entity, $rows, $db);
        }

        $cache = [
            'by_external_id'   => [],
            'by_slug'          => [],
            'companies'        => [],
            'by_company_title' => [],
            'by_email'         => [],
            'by_mobile'        => [],
        ];

        if ($entity === 'jobs') {
            $extIds = [];
            $slugs = [];
            $compNames = [];
            $titleByCompKey = [];

            foreach ($rows as $r) {
                $ext = trim((string)($r['external_id'] ?? ''));
                if ($ext !== '') {
                    $extIds[$ext] = true;
                }
                $title = trim((string)($r['title'] ?? ''));
                if ($title !== '') {
                    $slug = slugify($title);
                    if ($slug !== '' && $slug !== 'n-a') {
                        $slugs[$slug] = true;
                    }
                }
                $comp = trim((string)($r['company_name'] ?? ''));
                if ($comp !== '') {
                    $ck = strtolower($comp);
                    $compNames[$ck] = $comp;
                    if ($title !== '') {
                        $titleByCompKey[$ck][$title] = true;
                    }
                }
            }

            foreach (array_chunk(array_keys($extIds), 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '?'));
                $st = $db->prepare("SELECT id, title, slug, company_id, status, external_id FROM jobs WHERE external_id IN ({$ph})");
                $st->execute($chunk);
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $k = trim((string)($row['external_id'] ?? ''));
                    if ($k !== '' && !isset($cache['by_external_id'][$k])) {
                        $cache['by_external_id'][$k] = $row;
                    }
                }
            }

            foreach (array_chunk(array_keys($slugs), 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '?'));
                $st = $db->prepare("SELECT id, title, slug, company_id, status FROM jobs WHERE slug IN ({$ph})");
                $st->execute($chunk);
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $k = trim((string)($row['slug'] ?? ''));
                    if ($k !== '' && !isset($cache['by_slug'][$k])) {
                        $cache['by_slug'][$k] = $row;
                    }
                }
            }

            foreach (array_chunk(array_values($compNames), 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '?'));
                $st = $db->prepare("SELECT id, name FROM companies WHERE name IN ({$ph})");
                $st->execute($chunk);
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $k = strtolower(trim((string)($row['name'] ?? '')));
                    if ($k !== '' && !isset($cache['companies'][$k])) {
                        $cache['companies'][$k] = ['id' => (int)$row['id'], 'name' => (string)$row['name']];
                    }
                }
            }

            if (!empty($cache['companies'])) {
                $matchedCids = [];
                $matchedTitles = [];
                foreach ($cache['companies'] as $ck => $cInfo) {
                    $matchedCids[$cInfo['id']] = true;
                    if (!empty($titleByCompKey[$ck])) {
                        foreach ($titleByCompKey[$ck] as $t => $_unused) {
                            $matchedTitles[$t] = true;
                        }
                    }
                }
                $cidList = array_keys($matchedCids);
                $titleList = array_keys($matchedTitles);
                if ($titleList !== []) {
                    $cidPh = implode(',', array_fill(0, count($cidList), '?'));
                    foreach (array_chunk($titleList, 300) as $tChunk) {
                        $tPh = implode(',', array_fill(0, count($tChunk), '?'));
                        $st = $db->prepare("SELECT id, title, slug, company_id, status, city, location_text FROM jobs WHERE company_id IN ({$cidPh}) AND title IN ({$tPh})");
                        $st->execute(array_merge($cidList, $tChunk));
                        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                            $bKey = ((int)$row['company_id']) . '|' . mb_strtolower(trim((string)$row['title']), 'UTF-8');
                            $cache['by_company_title'][$bKey][] = $row;
                        }
                    }
                }
            }
        } elseif ($entity === 'recruiters' || $entity === 'users') {
            $emails = [];
            $mobiles = [];

            foreach ($rows as $r) {
                $em = strtolower(trim((string)($r['email'] ?? '')));
                if ($em !== '') {
                    $emails[$em] = true;
                }
                $mob = preg_replace('/[^0-9+]/', '', (string)($r['mobile'] ?? ''));
                if ($mob !== '') {
                    $mobiles[$mob] = true;
                }
            }

            foreach (array_chunk(array_keys($emails), 500) as $chunk) {
                $ph = implode(',', array_fill(0, count($chunk), '?'));
                $st = $db->prepare("SELECT id, full_name, email, role, status FROM users WHERE email IN ({$ph})");
                $st->execute($chunk);
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $k = strtolower(trim((string)($row['email'] ?? '')));
                    if ($k !== '' && !isset($cache['by_email'][$k])) {
                        $cache['by_email'][$k] = $row;
                    }
                }
            }

            $mobileHashes = [];
            foreach (array_keys($mobiles) as $rawMob) {
                $h = \App\Core\Crypto::blindIndex((string)$rawMob, 'users.mobile', true);
                if ($h !== null) {
                    $mobileHashes[$h] = (string)$rawMob;
                }
            }

            foreach (array_chunk(array_keys($mobileHashes), 500) as $chunkHashes) {
                $ph = implode(',', array_fill(0, count($chunkHashes), '?'));
                $st = $db->prepare("SELECT id, full_name, email, role, status, mobile, mobile_hash FROM users WHERE mobile_hash IN ({$ph})");
                $st->execute($chunkHashes);
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $decMob = !empty($row['mobile']) ? \App\Core\Crypto::decryptField((string)$row['mobile'], 'users.mobile', false) : '';
                    $row['mobile'] = $decMob;
                    $hashKey = (string)($row['mobile_hash'] ?? '');
                    if ($hashKey !== '' && isset($mobileHashes[$hashKey])) {
                        $origKey = $mobileHashes[$hashKey];
                        $cache['by_mobile'][$origKey] = $row;
                    }
                    if ($decMob !== '' && !isset($cache['by_mobile'][$decMob])) {
                        $cache['by_mobile'][$decMob] = $row;
                    }
                    if ($hashKey !== '' && !isset($cache['by_mobile'][$hashKey])) {
                        $cache['by_mobile'][$hashKey] = $row;
                    }
                }
            }
        }

        return $cache;
    }

    /**
     * Check duplicate existence in database (uses indexed equality and optional batch prefetch cache).
     */
    public static function checkDuplicate(string $entity, array $row, PDO $db, ?array $prefetch = null): ?array {
        switch ($entity) {
            case 'jobs':
                // 1. Match by external_id if present
                $externalId = trim((string)($row['external_id'] ?? ''));
                if ($externalId !== '') {
                    if ($prefetch !== null) {
                        if (isset($prefetch['by_external_id'][$externalId])) {
                            return $prefetch['by_external_id'][$externalId];
                        }
                    } else {
                        $stmt = $db->prepare("SELECT id, title, slug, company_id, status, external_id FROM jobs WHERE external_id = ? LIMIT 1");
                        $stmt->execute([$externalId]);
                        $found = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($found) return $found;
                    }
                }

                $title = trim((string)($row['title'] ?? ''));
                $companyName = trim((string)($row['company_name'] ?? ''));
                $city = trim((string)($row['city'] ?? ($row['location'] ?? '')));

                if ($title !== '') {
                    // 2. Match by company_id + title + city via indexes (no LOWER() full-table scan)
                    if ($companyName !== '') {
                        $compRow = null;
                        $compKey = strtolower($companyName);
                        if ($prefetch !== null) {
                            $compRow = $prefetch['companies'][$compKey] ?? null;
                        } else {
                            $cStmt = $db->prepare("SELECT id, name FROM companies WHERE name = ? LIMIT 1");
                            $cStmt->execute([$companyName]);
                            $compRow = $cStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                        }

                        if ($compRow) {
                            $companyId = (int)$compRow['id'];
                            if ($prefetch !== null) {
                                $bKey = $companyId . '|' . mb_strtolower($title, 'UTF-8');
                                $candidates = $prefetch['by_company_title'][$bKey] ?? [];
                                foreach ($candidates as $cand) {
                                    if ($city === ''
                                        || strcasecmp(trim((string)($cand['city'] ?? '')), $city) === 0
                                        || (!empty($cand['location_text']) && stripos((string)$cand['location_text'], $city) !== false)
                                    ) {
                                        $cand['company_name'] = $compRow['name'];
                                        return $cand;
                                    }
                                }
                            } else {
                                $stmt = $db->prepare("
                                    SELECT j.id, j.title, j.slug, j.company_id, j.status
                                    FROM jobs j
                                    WHERE j.company_id = ? AND j.title = ?
                                    " . ($city !== '' ? " AND (j.city = ? OR j.location_text LIKE ?)" : "") . "
                                    LIMIT 1
                                ");
                                $params = [$companyId, $title];
                                if ($city !== '') {
                                    $params[] = $city;
                                    $params[] = '%' . $city . '%';
                                }
                                $stmt->execute($params);
                                $found = $stmt->fetch(PDO::FETCH_ASSOC);
                                if ($found) {
                                    $found['company_name'] = $compRow['name'];
                                    return $found;
                                }
                            }
                        }
                    }

                    // 3. Match by exact slug (skip 'n-a' fallback to avoid false collisions on non-Latin titles)
                    $slug = slugify($title);
                    if ($slug !== '' && $slug !== 'n-a') {
                        if ($prefetch !== null) {
                            if (isset($prefetch['by_slug'][$slug])) {
                                return $prefetch['by_slug'][$slug];
                            }
                        } else {
                            $stmt = $db->prepare("SELECT id, title, slug, company_id, status FROM jobs WHERE slug = ? LIMIT 1");
                            $stmt->execute([$slug]);
                            $found = $stmt->fetch(PDO::FETCH_ASSOC);
                            if ($found) return $found;
                        }
                    }
                }
                return null;

            case 'recruiters':
            case 'users':
                $email = strtolower(trim((string)($row['email'] ?? '')));
                if ($email !== '') {
                    if ($prefetch !== null) {
                        if (isset($prefetch['by_email'][$email])) {
                            return $prefetch['by_email'][$email];
                        }
                    } else {
                        $stmt = $db->prepare("SELECT id, full_name, email, role, status FROM users WHERE email = ? LIMIT 1");
                        $stmt->execute([$email]);
                        $found = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($found) return $found;
                    }
                }

                // Match by unique mobile if provided
                $mobile = trim((string)($row['mobile'] ?? ''));
                if ($mobile !== '') {
                    $mobHash = \App\Core\Crypto::blindIndex($mobile, 'users.mobile', true);
                    if ($prefetch !== null) {
                        if (isset($prefetch['by_mobile'][$mobile])) {
                            return $prefetch['by_mobile'][$mobile];
                        }
                        if ($mobHash !== null && isset($prefetch['by_mobile'][$mobHash])) {
                            return $prefetch['by_mobile'][$mobHash];
                        }
                    } else {
                        $stmt = $db->prepare("SELECT id, full_name, email, role, status FROM users WHERE mobile_hash = ? OR (mobile_hash IS NULL AND mobile = ?) LIMIT 1");
                        $stmt->execute([$mobHash, $mobile]);
                        $found = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($found) return $found;
                    }
                }

                return null;

            default:
                return self::isSupportedEntity($entity)
                    ? self::checkExtendedDuplicate($entity, $row, $db, $prefetch)
                    : null;
        }
    }

    /**
     * Compute stable entity signature for in-file duplicate detection
     */
    public static function getRowSignature(string $entity, array $data): string {
        return match ($entity) {
            'jobs' => !empty($data['external_id']) 
                ? 'ext:' . strtolower(trim($data['external_id'])) 
                : 'sig:' . strtolower(trim($data['company_name'] ?? '')) . '|' . strtolower(trim($data['title'] ?? '')) . '|' . strtolower(trim($data['city'] ?? ($data['location'] ?? ''))),
            'recruiters', 'users' => 'email:' . strtolower(trim($data['email'] ?? '')),
            default => self::isImportableEntity($entity)
                ? self::getExtendedRowSignature($entity, $data)
                : throw new \InvalidArgumentException("Unsupported import entity: {$entity}"),
        };
    }

    /**
     * Resolve display label & secondary identifier for preview & batch item logs across all 20 entities.
     *
     * @return array{title: string, identifier: string}
     */
    private static function resolveDisplayIdentity(array $data, int|string $line, ?int $recordId = null): array {
        $titleDisplay = (string)($data['title']
            ?? $data['name']
            ?? $data['full_name']
            ?? $data['question']
            ?? $data['label']
            ?? $data['page_url']
            ?? $data['source_url']
            ?? $data['village_name']
            ?? $data['keywords']
            ?? ($recordId ? "Record #{$recordId}" : "Row #{$line}"));
        if (mb_strlen($titleDisplay, 'UTF-8') > 120) {
            $titleDisplay = mb_substr($titleDisplay, 0, 117, 'UTF-8') . '...';
        }
        $identDisplay = (string)($data['email']
            ?? $data['jobseeker_email']
            ?? $data['user_email']
            ?? $data['slug']
            ?? $data['pincode']
            ?? $data['page_url']
            ?? $data['source_url']
            ?? $data['external_id']
            ?? $data['company_name']
            ?? ($recordId ? "ID #{$recordId}" : ''));
        if (mb_strlen($identDisplay, 'UTF-8') > 120) {
            $identDisplay = mb_substr($identDisplay, 0, 117, 'UTF-8') . '...';
        }
        return ['title' => $titleDisplay, 'identifier' => $identDisplay];
    }

    /**
     * Dry-Run Preview Mode with streaming chunk verification, encoding/delimiter detection, and column mapping.
     */
    public static function preview(string $entity, string $filePath, string $format = 'csv', string $duplicateRule = 'skip', ?array $columnMapping = null): array {
        if (!self::isImportableEntity($entity)) {
            throw new InvalidArgumentException("Entity '{$entity}' is unsupported or export-only.");
        }
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new Exception("Import file could not be read: {$filePath}");
        }
        if ((int)filesize($filePath) === 0) {
            throw new Exception("Import file is empty (0 bytes).");
        }

        $db = getDB();
        $stagingDir = self::getImportStagingDir();
        $previewKey = 'prev_' . bin2hex(random_bytes(8));

        try {
            $stageMeta = DataTransfer\StreamStagingService::stageFile($filePath, $format, $stagingDir, $columnMapping, $previewKey);
            $totalRows = (int)$stageMeta['total_rows'];
            if ($totalRows === 0) {
                throw new Exception(strtolower($format) === 'json' ? "Import file contains no records." : "Import file contains headers but no data rows.");
            }

            $validCount = 0;
            $duplicateDbCount = 0;
            $duplicateFileCount = 0;
            $invalidCount = 0;
            $previewRows = [];
            $allErrors = [];

            $seenSignatures = [];
            $seenMobiles = [];
            $prefetchChunk = 1000;

            for ($off = 0; $off < $totalRows; $off += $prefetchChunk) {
                $chunkRows = DataTransfer\StreamStagingService::readStagedChunk($stagingDir, $previewKey, $off, $prefetchChunk);
                if (empty($chunkRows)) {
                    break;
                }
                $prefetch = self::prefetchDuplicateLookups($entity, $chunkRows, $db);

                foreach ($chunkRows as $idx => $rawRow) {
                    $line = $rawRow['_line'] ?? ($off + $idx + 1);
                    $validation = self::validateRow($entity, $rawRow, $line);
                    $data = $validation['data'];

                    $isDuplicateFile = false;
                    $inFileDetail = null;

                    if ($validation['valid']) {
                        $sig = self::getRowSignature($entity, $data);
                        if (isset($seenSignatures[$sig])) {
                            $isDuplicateFile = true;
                            $inFileDetail = "Duplicate inside file: identical to row #{$seenSignatures[$sig]}";
                            $duplicateFileCount++;
                        } else {
                            $seenSignatures[$sig] = $line;
                        }

                        if (!empty($data['mobile']) && in_array($entity, ['recruiters', 'users'], true)) {
                            if (isset($seenMobiles[$data['mobile']])) {
                                if (!$isDuplicateFile) {
                                    $isDuplicateFile = true;
                                    $inFileDetail = "Duplicate inside file: mobile '{$data['mobile']}' already in row #{$seenMobiles[$data['mobile']]}";
                                    $duplicateFileCount++;
                                }
                            } else {
                                $seenMobiles[$data['mobile']] = $line;
                            }
                        }
                    }

                    $duplicateDb = null;
                    if ($validation['valid'] && !$isDuplicateFile) {
                        $duplicateDb = self::checkDuplicate($entity, $data, $db, $prefetch);
                        if ($duplicateDb) {
                            $duplicateDbCount++;
                        } else {
                            $validCount++;
                        }
                    } elseif (!$validation['valid']) {
                        $invalidCount++;
                        if (count($allErrors) < 50) {
                            $allErrors = array_merge($allErrors, $validation['errors']);
                        }
                    }

                    if (count($previewRows) < 50) {
                        $status = 'valid';
                        $statusNote = null;
                        if (!$validation['valid']) {
                            $status = 'invalid';
                            $statusNote = implode('; ', $validation['errors']);
                        } elseif ($isDuplicateFile) {
                            $status = 'duplicate_file';
                            $statusNote = $inFileDetail;
                        } elseif ($duplicateDb) {
                            $status = 'duplicate_db';
                            $dupName = $duplicateDb['title']
                                ?? $duplicateDb['name']
                                ?? $duplicateDb['full_name']
                                ?? $duplicateDb['slug']
                                ?? $duplicateDb['page_url']
                                ?? $duplicateDb['source_url']
                                ?? '';
                            $statusNote = "Matches existing database record #{$duplicateDb['id']}" . ($dupName !== '' ? " ({$dupName})" : '');
                        }

                        $ident = self::resolveDisplayIdentity($data, $line);
                        $previewRows[] = [
                            'line' => $line,
                            'title' => $ident['title'],
                            'identifier' => $ident['identifier'],
                            'status' => $status,
                            'status_note' => $statusNote,
                            'duplicate_id' => $duplicateDb['id'] ?? null,
                            'errors' => $validation['errors']
                        ];
                    }
                }
            }

            $totalDuplicates = $duplicateDbCount + $duplicateFileCount;
            $canExecute = true;
            if ($duplicateRule === 'reject' && $totalDuplicates > 0) {
                $canExecute = false;
            }
            if ($validCount === 0 && $duplicateDbCount === 0) {
                $canExecute = false;
            }

            return [
                'entity' => $entity,
                'format' => $format,
                'encoding' => $stageMeta['encoding'],
                'delimiter' => $stageMeta['delimiter'],
                'headers' => $stageMeta['headers'],
                'column_mapping' => $stageMeta['column_mapping'],
                'duplicate_rule' => $duplicateRule,
                'total_rows' => $totalRows,
                'valid_count' => $validCount,
                'duplicate_count' => $totalDuplicates,
                'duplicate_db_count' => $duplicateDbCount,
                'duplicate_file_count' => $duplicateFileCount,
                'invalid_count' => $invalidCount,
                'can_execute' => $canExecute,
                'preview_rows' => $previewRows,
                'error_summary' => array_slice($allErrors, 0, 20),
                'has_invalid_rows' => $invalidCount > 0,
                'invalid_rows_count' => $invalidCount
            ];
        } finally {
            self::cleanupStagedArtifacts($stagingDir, $previewKey);
        }
    }

    /**
     * Start a Chunked Batch Import Execution (stream-staged into indexed UTF-8 JSONL for O(chunk) execution)
     * Initializes batch record in database and returns batch_id for AJAX worker progression
     */
    public static function startBatchImport(string $entity, string $filePath, string $format, string $duplicateRule, int $userId, array $options = []): array {
        if (!self::isImportableEntity($entity)) {
            throw new InvalidArgumentException("Entity '{$entity}' is unsupported or export-only.");
        }
        $db = getDB();
        $stagingDir = self::getImportStagingDir();
        self::purgeExpiredStagingFiles();

        $cmOpt = $options['column_mapping'] ?? null;
        $columnMapping = is_string($cmOpt) ? (json_decode($cmOpt, true) ?: null) : (is_array($cmOpt) ? $cmOpt : null);

        $stagingKey = 'batch_' . bin2hex(random_bytes(8));
        $stageMeta = DataTransfer\StreamStagingService::stageFile($filePath, $format, $stagingDir, $columnMapping, $stagingKey);
        $totalRows = (int)$stageMeta['total_rows'];

        if ($totalRows === 0) {
            self::cleanupStagedArtifacts($stagingDir, $stagingKey);
            throw new Exception("No records found in import file.");
        }

        $batchCode = 'IMP-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $fileName = basename($filePath);
        $sendWelcome = !empty($options['send_welcome_email']) ? 1 : 0;
        $allowedFields = !empty($options['allowed_update_fields']) && is_array($options['allowed_update_fields'])
            ? implode(',', $options['allowed_update_fields'])
            : null;
        $sourceUrl = !empty($options['source_url']) ? mb_substr((string)$options['source_url'], 0, 1000, 'UTF-8') : null;
        $scheduleId = !empty($options['schedule_id']) ? (int)$options['schedule_id'] : null;
        $encoding = mb_substr((string)$stageMeta['encoding'], 0, 32, 'UTF-8');
        $mappingJson = !empty($stageMeta['column_mapping']) ? json_encode($stageMeta['column_mapping'], JSON_UNESCAPED_UNICODE) : null;

        try {
            $stmt = $db->prepare("
                INSERT INTO data_import_batches
                (batch_code, staging_key, entity_type, file_name, source_url, file_format, source_encoding, duplicate_rule, is_dry_run, send_welcome_email, allowed_update_fields, column_mapping, total_rows, status, created_by, schedule_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 'processing', ?, ?, NOW())
            ");
            $stmt->execute([
                $batchCode,
                $stagingKey,
                $entity,
                $fileName,
                $sourceUrl,
                strtolower(trim($format)),
                $encoding,
                $duplicateRule,
                $sendWelcome,
                $allowedFields,
                $mappingJson,
                $totalRows,
                $userId,
                $scheduleId,
            ]);
            $batchId = (int)$db->lastInsertId();
            // Defend against stale orphan items if historical batch rows were removed without cascade
            $db->prepare("DELETE FROM data_import_batch_items WHERE batch_id = ?")->execute([$batchId]);
        } catch (Throwable $e) {
            self::cleanupStagedArtifacts($stagingDir, $stagingKey);
            throw $e;
        }

        $chunkSize = 250; // Optimized chunk size for shared hosting memory & time limits
        $totalChunks = (int)ceil($totalRows / $chunkSize);

        return [
            'batch_id' => $batchId,
            'batch_code' => $batchCode,
            'staging_key' => $stagingKey,
            'entity' => $entity,
            'encoding' => $encoding,
            'total_rows' => $totalRows,
            'chunk_size' => $chunkSize,
            'total_chunks' => $totalChunks
        ];
    }

    /**
     * Process a Single Chunk of an Import Batch inside an Atomic Transaction (O(limit) seek via StreamStagingService)
     */
    public static function processBatchChunk(int $batchId, string $filePath, string $format, int $offset, int $limit, string $duplicateRule, int $userId, array $options = []): array {
        $db = getDB();

        // Verify batch exists and is processing
        $bStmt = $db->prepare("SELECT * FROM data_import_batches WHERE id = ?");
        $bStmt->execute([$batchId]);
        $batch = $bStmt->fetch(PDO::FETCH_ASSOC);
        if (!$batch) {
            throw new Exception("Batch #{$batchId} not found.");
        }
        if ($batch['status'] !== 'processing') {
            throw new Exception("Batch #{$batchId} is not in processing state (current: {$batch['status']}).");
        }

        $entity = $batch['entity_type'];
        $totalRows = (int)$batch['total_rows'];
        $stagingDir = self::getImportStagingDir();
        $stagingKey = (string)($batch['staging_key'] ?? '');

        if ($stagingKey === '' || !is_file($stagingDir . '/' . $stagingKey . '.jsonl')) {
            // Backward-compatible fallback: stage on demand if batch predates staging_key
            $cmFallback = !empty($batch['column_mapping']) ? (json_decode((string)$batch['column_mapping'], true) ?: null) : null;
            $stagingKey = 'batch_' . $batchId . '_' . bin2hex(random_bytes(4));
            $stageMeta = DataTransfer\StreamStagingService::stageFile($filePath, $format, $stagingDir, $cmFallback, $stagingKey);
            $totalRows = (int)$stageMeta['total_rows'];
            $db->prepare("UPDATE data_import_batches SET staging_key = ? WHERE id = ?")->execute([$stagingKey, $batchId]);
        }

        $chunkRows = DataTransfer\StreamStagingService::readStagedChunk($stagingDir, $stagingKey, $offset, $limit);
        if (empty($chunkRows)) {
            return [
                'batch_id' => $batchId,
                'offset' => $offset,
                'next_offset' => $offset,
                'processed' => 0,
                'is_done' => true
            ];
        }

        $prefetch = self::prefetchDuplicateLookups($entity, $chunkRows, $db);

        $allowedFields = [];
        if (!empty($batch['allowed_update_fields'])) {
            $allowedFields = array_map('trim', explode(',', $batch['allowed_update_fields']));
        }

        $sigsPath = $stagingDir . '/' . $stagingKey . '.sigs';
        if ($offset === 0) {
            $sigInitErr = null;
            if (nhStreamCall(static fn (): int|false => file_put_contents($sigsPath, ''), $sigInitErr) === false && $sigInitErr !== null) {
                self::logNonFatal("Failed initializing '{$sigsPath}': {$sigInitErr}");
            }
        }
        $seenEarlier = [];
        if (is_file($sigsPath)) {
            $sfp = fopen($sigsPath, 'rb');
            if ($sfp) {
                while (($sline = fgets($sfp)) !== false) {
                    $sline = trim($sline);
                    if ($sline === '') continue;
                    $parts = explode("\t", $sline, 2);
                    if (count($parts) === 2) {
                        $seenEarlier[$parts[0]] = (int)$parts[1];
                    }
                }
                fclose($sfp);
            }
        }
        $newChunkSigs = [];

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $runtimeCache = ['companies' => [], 'recruiters' => [], 'categories' => []];

        $db->beginTransaction();

        try {
            $itemStmt = $db->prepare("
                INSERT INTO data_import_batch_items
                (batch_id, entity_type, record_id, action, identifier, row_number, row_data, original_data, error_message, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");

            foreach ($chunkRows as $rIdx => $rawRow) {
                $line = $rawRow['_line'] ?? ($offset + $rIdx + 1);
                $validation = self::validateRow($entity, $rawRow, $line);
                $rowDataJson = json_encode($rawRow, JSON_UNESCAPED_UNICODE);

                if (!$validation['valid']) {
                    $failed++;
                    $disp = self::resolveDisplayIdentity($rawRow, $line);
                    $itemStmt->execute([$batchId, $entity, null, 'failed', $disp['identifier'] ?: $disp['title'], $line, $rowDataJson, null, implode('; ', $validation['errors'])]);
                    continue;
                }

                $data = $validation['data'];
                $sig = self::getRowSignature($entity, $data);
                $disp = self::resolveDisplayIdentity($data, $line);

                // Check in-file duplicate against earlier rows (including prior chunks)
                if (isset($seenEarlier[$sig])) {
                    if ($duplicateRule === 'reject') {
                        throw new Exception("Batch rejected: duplicate inside file at row {$line} (matches row {$seenEarlier[$sig]}).");
                    }
                    $skipped++;
                    $itemStmt->execute([$batchId, $entity, null, 'skipped', $disp['identifier'] ?: $disp['title'], $line, $rowDataJson, null, "Skipped: in-file duplicate of row {$seenEarlier[$sig]}"]);
                    continue;
                }
                $seenEarlier[$sig] = $line;
                $newChunkSigs[] = $sig . "\t" . $line;

                if (!empty($data['mobile']) && in_array($entity, ['recruiters', 'users'], true)) {
                    $mobKey = 'mob:' . $data['mobile'];
                    if (isset($seenEarlier[$mobKey])) {
                        if ($duplicateRule === 'reject') {
                            throw new Exception("Batch rejected: duplicate mobile inside file at row {$line} (matches row {$seenEarlier[$mobKey]}).");
                        }
                        $skipped++;
                        $itemStmt->execute([$batchId, $entity, null, 'skipped', $disp['identifier'] ?: $disp['title'], $line, $rowDataJson, null, "Skipped: duplicate mobile of row {$seenEarlier[$mobKey]}"]);
                        continue;
                    }
                    $seenEarlier[$mobKey] = $line;
                    $newChunkSigs[] = $mobKey . "\t" . $line;
                }

                // Check database duplicate
                $duplicate = self::checkDuplicate($entity, $data, $db, $prefetch);

                if ($duplicate) {
                    if ($duplicateRule === 'reject') {
                        throw new Exception("Batch rejected: duplicate record encountered at row {$line} matching existing ID #{$duplicate['id']} with policy 'reject'.");
                    }

                    if ($duplicateRule === 'skip') {
                        $skipped++;
                        $itemStmt->execute([$batchId, $entity, (int)$duplicate['id'], 'skipped', $disp['identifier'] ?: "ID #{$duplicate['id']}", $line, $rowDataJson, null, "Skipped existing record #{$duplicate['id']}"]);
                        continue;
                    }

                    if ($duplicateRule === 'update') {
                        $recordId = (int)$duplicate['id'];

                        // Check security: Cannot overwrite admin accounts
                        if ($entity === 'users' && ($duplicate['role'] ?? '') === 'admin') {
                            $failed++;
                            $itemStmt->execute([$batchId, $entity, $recordId, 'failed', $data['email'], $line, $rowDataJson, null, "Security: Administrator account #{$recordId} cannot be overwritten via bulk import."]);
                            continue;
                        }

                        try {
                            $originalSnapshot = self::captureEntitySnapshot($entity, $recordId, $db);
                            self::updateEntityRecord($entity, $recordId, $data, $db, $allowedFields);

                            $updated++;
                            $itemStmt->execute([$batchId, $entity, $recordId, 'updated', $disp['identifier'] ?: "ID #{$recordId}", $line, $rowDataJson, json_encode($originalSnapshot), null]);
                        } catch (\RuntimeException $rowEx) {
                            $failed++;
                            $itemStmt->execute([$batchId, $entity, $recordId, 'failed', $disp['identifier'] ?: "ID #{$recordId}", $line, $rowDataJson, null, $rowEx->getMessage()]);
                        }
                        continue;
                    }
                }

                // Create new record
                $createdMeta = [];
                try {
                    $newRecordId = self::createEntityRecord($entity, $data, $userId, $db, !empty($batch['send_welcome_email']), $createdMeta, $runtimeCache);
                    $imported++;
                    $metaJson = !empty($createdMeta) ? json_encode($createdMeta) : null;
                    $itemStmt->execute([$batchId, $entity, $newRecordId, 'created', $disp['identifier'] ?: "ID #{$newRecordId}", $line, $rowDataJson, $metaJson, null]);
                } catch (\RuntimeException $rowEx) {
                    if ($duplicateRule === 'reject') {
                        throw $rowEx;
                    }
                    $failed++;
                    $itemStmt->execute([$batchId, $entity, null, 'failed', $disp['identifier'] ?: $disp['title'], $line, $rowDataJson, null, $rowEx->getMessage()]);
                }
            }

            // Increment batch counts
            $updBatch = $db->prepare("
                UPDATE data_import_batches
                SET imported_count = imported_count + ?,
                    updated_count = updated_count + ?,
                    skipped_count = skipped_count + ?,
                    failed_count = failed_count + ?
                WHERE id = ?
            ");
            $updBatch->execute([$imported, $updated, $skipped, $failed, $batchId]);

            $db->commit();

            if (!empty($newChunkSigs)) {
                $sigAppendErr = null;
                if (nhStreamCall(static fn (): int|false => file_put_contents($sigsPath, implode("\n", $newChunkSigs) . "\n", FILE_APPEND | LOCK_EX), $sigAppendErr) === false && $sigAppendErr !== null) {
                    self::logNonFatal("Failed appending chunk signatures '{$sigsPath}': {$sigAppendErr}");
                }
            }

            $nextOffset = $offset + count($chunkRows);
            $isDone = $nextOffset >= $totalRows;

            return [
                'batch_id' => $batchId,
                'offset' => $offset,
                'next_offset' => $nextOffset,
                'processed_in_chunk' => count($chunkRows),
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
                'failed' => $failed,
                'is_done' => $isDone
            ];

        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($duplicateRule === 'reject') {
                try {
                    self::revertBatch($batchId, $userId, [
                        'target_status'  => 'failed',
                        'summary_report' => 'Batch rejected and rolled back: ' . $e->getMessage(),
                    ]);
                } catch (Throwable $rbErr) {
                    error_log("[DataTransferService] Reject rollback failed for batch #{$batchId}: " . $rbErr->getMessage());
                    self::finalizeBatchImport($batchId, false, $e->getMessage());
                }
            } else {
                self::finalizeBatchImport($batchId, false, $e->getMessage());
            }
            throw $e;
        }
    }

    /**
     * Finalize Batch Import State & Clean Up Staging File
     */
    public static function finalizeBatchImport(int $batchId, bool $success = true, ?string $errorMessage = null, ?string $stagingPath = null): array {
        $db = getDB();

        $status = $success ? 'completed' : 'failed';
        $uStmt = $db->prepare("
            UPDATE data_import_batches 
            SET status = ?, completed_at = NOW(), summary_report = ?
            WHERE id = ?
        ");
        $uStmt->execute([$status, $errorMessage, $batchId]);

        // Clean up staged temp file and indexed stage artifacts safely
        if ($stagingPath && file_exists($stagingPath)) {
            $realStaged = str_replace('\\', '/', (string)realpath($stagingPath));
            if (
                str_contains($realStaged, '/writable/imports/')
                || str_contains($realStaged, '/storage/imports/')
                || str_contains($realStaged, 'storage/imports')
            ) {
                nhSafeUnlink($stagingPath);
            }
        }

        $stmt = $db->prepare("SELECT * FROM data_import_batches WHERE id = ?");
        $stmt->execute([$batchId]);
        $batch = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!empty($batch['staging_key'])) {
            self::cleanupStagedArtifacts(self::getImportStagingDir(), (string)$batch['staging_key']);
        }

        if (class_exists('App\Services\AuditService')) {
            AuditService::log('data_import.completed', "Import batch #{$batch['batch_code']} completed ({$batch['entity_type']}): +{$batch['imported_count']} new, ~{$batch['updated_count']} updated, ={$batch['skipped_count']} skipped, !{$batch['failed_count']} failed", 'data_import_batches', $batchId);
        }

        return $batch ?: [];
    }

    /**
     * Single-Shot Live Import Execution (backward compatible for CLI/tests and smaller files)
     */
    public static function executeImport(string $entity, string $filePath, string $format = 'csv', string $duplicateRule = 'skip', int $userId = 1, array $options = []): array {
        $init = self::startBatchImport($entity, $filePath, $format, $duplicateRule, $userId, $options);
        $batchId = $init['batch_id'];
        $totalRows = $init['total_rows'];
        $chunkSize = 300;

        $offset = 0;
        try {
            while ($offset < $totalRows) {
                $res = self::processBatchChunk($batchId, $filePath, $format, $offset, $chunkSize, $duplicateRule, $userId, $options);
                $offset = $res['next_offset'];
                if ($res['is_done']) break;
            }

            $summary = self::finalizeBatchImport($batchId, true, null, $filePath);

            return [
                'success' => true,
                'batch_id' => $batchId,
                'batch_code' => $summary['batch_code'],
                'entity' => $entity,
                'total_rows' => $totalRows,
                'imported_count' => (int)$summary['imported_count'],
                'updated_count' => (int)$summary['updated_count'],
                'skipped_count' => (int)$summary['skipped_count'],
                'failed_count' => (int)$summary['failed_count'],
                'status' => 'completed'
            ];
        } catch (Exception $e) {
            self::finalizeBatchImport($batchId, false, $e->getMessage(), $filePath);
            throw $e;
        }
    }

    // Batch revert & streaming export pipelines extracted to DataTransfer\DataTransferBatchRevertTrait & DataTransfer\DataTransferExportTrait.

    // Entity persistence & export query helpers extracted to App\Services\DataTransfer\DataTransferPersistenceTrait.


    /**
     * Fetch dashboard summary counts across all 20 entities, recent import batches, schedules, and category names.
     */
    public static function getDashboardOverview(): array {
        $db = getDB();
        $batches = $db->query("
            SELECT b.*, u.full_name as creator_name
            FROM data_import_batches b
            LEFT JOIN users u ON u.id = b.created_by
            ORDER BY b.id DESC
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);

        $safeCount = static function (string $sql) use ($db): int {
            try {
                return (int)$db->query($sql)->fetchColumn();
            } catch (Throwable $_) {
                DataTransferService::logNonFatalThrowable($_, 'DataTransferService::getDashboardOverview count query');
                return 0;
            }
        };

        $counts = [
            'jobs'              => $safeCount("SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL"),
            'recruiters'        => $safeCount("SELECT COUNT(*) FROM users WHERE role = 'recruiter' AND deleted_at IS NULL"),
            'users'             => $safeCount("SELECT COUNT(*) FROM users WHERE role = 'jobseeker' AND deleted_at IS NULL"),
            'companies'         => $safeCount("SELECT COUNT(*) FROM companies WHERE deleted_at IS NULL"),
            'applications'      => $safeCount("SELECT COUNT(*) FROM job_applications WHERE deleted_at IS NULL"),
            'job_alerts'        => $safeCount("SELECT COUNT(*) FROM job_alerts"),
            'categories'        => $safeCount("SELECT COUNT(*) FROM job_categories"),
            'locations'         => $safeCount("SELECT COUNT(*) FROM villages"),
            'blogs'             => $safeCount("SELECT COUNT(*) FROM blogs"),
            'blog_categories'   => $safeCount("SELECT COUNT(*) FROM blog_categories"),
            'faqs'              => $safeCount("SELECT COUNT(*) FROM faqs"),
            'faq_categories'    => $safeCount("SELECT COUNT(*) FROM faq_categories"),
            'pages'             => $safeCount("SELECT COUNT(*) FROM pages"),
            'menus'             => $safeCount("SELECT COUNT(*) FROM menus"),
            'plans'             => $safeCount("SELECT COUNT(*) FROM subscription_plans WHERE deleted_at IS NULL"),
            'email_templates'   => $safeCount("SELECT COUNT(*) FROM email_templates"),
            'seo_page_metadata' => $safeCount("SELECT COUNT(*) FROM seo_page_metadata"),
            'redirects'         => $safeCount("SELECT COUNT(*) FROM redirects"),
            'contact_messages'  => $safeCount("SELECT COUNT(*) FROM contact_messages"),
            'reports'           => $safeCount("SELECT COUNT(*) FROM fraud_reports"),
            'total_batches'     => count($batches),
        ];

        $categories = $db->query("SELECT name FROM job_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);

        $schedules = [];
        try {
            $schedules = $db->query("
                SELECT s.*, u.full_name as creator_name
                FROM data_import_schedules s
                LEFT JOIN users u ON u.id = s.created_by
                ORDER BY s.id DESC
                LIMIT 50
            ")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $_) {
            self::logNonFatalThrowable($_, 'DataTransferService::getDashboardOverview schedules query');
            $schedules = [];
        }

        return [
            'batches'    => $batches,
            'counts'     => $counts,
            'entities'   => self::getAllEntities(),
            'categories' => $categories,
            'schedules'  => $schedules,
        ];
    }

    /**
     * Fetch basic batch metadata needed for chunking, permissions, revert, and error exports.
     *
     * @return array{entity_type: string, file_format: string, staging_key: ?string, duplicate_rule: string}|null
     */
    public static function findBatchMeta(int $batchId): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT entity_type, file_format, staging_key, duplicate_rule FROM data_import_batches WHERE id = ? LIMIT 1");
        $stmt->execute([$batchId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Log non-fatal DataTransfer filesystem or fallback DB warnings cleanly.
     */
    private static function logNonFatal(string $message): void {
        if (class_exists(\App\Core\ErrorHandler::class)) {
            \App\Core\ErrorHandler::logMessage('WARNING', $message);
        } else {
            error_log('[DataTransferService] ' . $message);
        }
    }

    /**
     * Log non-fatal exceptions caught in cleanup or optional dashboard summary queries.
     */
    public static function logNonFatalThrowable(Throwable $e, string $context): void {
        if (class_exists(\App\Core\ErrorHandler::class)) {
            \App\Core\ErrorHandler::logWarningThrowable($e, $context);
        } else {
            error_log("[{$context}] " . $e->getMessage());
        }
    }
}
