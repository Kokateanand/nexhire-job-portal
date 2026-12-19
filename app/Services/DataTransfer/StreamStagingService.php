<?php

namespace App\Services\DataTransfer;

use RuntimeException;

/**
 * Streaming file staging, encoding normalization (UTF-8 / BOM / UTF-16 / Windows-1252),
 * header inspection & auto-mapping, and O(chunk)-seek indexed JSONL storage for
 * 20,000+ row Data Exchange imports on Hostinger shared hosting.
 */
class StreamStagingService {

    public const DEFAULT_MAX_FILE_BYTES = 26214400; // 25 MB
    public const DEFAULT_MAX_ROWS = 50000;

    /**
     * Common human column aliases mapped to canonical NexHire field names.
     *
     * @var array<string, string>
     */
    private const COMMON_HEADER_ALIASES = [
        'job_title' => 'title',
        'role_title' => 'title',
        'position' => 'title',
        'company' => 'company_name',
        'employer' => 'company_name',
        'organization' => 'company_name',
        'e_mail' => 'email',
        'email_address' => 'email',
        'user_email' => 'email',
        'phone_number' => 'mobile',
        'contact_number' => 'mobile',
        'mobile_number' => 'mobile',
        'name' => 'full_name',
        'applicant_email' => 'jobseeker_email',
        'candidate_email' => 'jobseeker_email',
        'pin_code' => 'pincode',
        'postal_code' => 'pincode',
        'zip_code' => 'pincode',
        'zip' => 'pincode',
        'state' => 'state_name',
        'district' => 'district_name',
        'city' => 'district_name',
        'taluka' => 'taluka_name',
        'subdistrict' => 'taluka_name',
        'village' => 'village_name',
        'country' => 'country_name',
        'cat_name' => 'category_name',
        'url' => 'page_url',
        'source' => 'source_url',
        'target' => 'target_url',
        'redirect_code' => 'status_code',
        'http_code' => 'status_code',
    ];

    /**
     * Inspect source file encoding, headers, first sample rows, and compute smart column mapping.
     *
     * @param array<int, string> $canonicalFields
     * @return array{
     *   encoding: string,
     *   delimiter: string,
     *   headers: array<int, string>,
     *   canonical_fields: array<int, string>,
     *   auto_mapping: array<string, string>,
     *   sample_rows: array<int, array<string, string>>,
     *   file_size_bytes: int
     * }
     */
    public static function inspectFile(
        string $filePath,
        string $format,
        array $canonicalFields,
        int $maxBytes = self::DEFAULT_MAX_FILE_BYTES
    ): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Source file is missing or unreadable.');
        }
        $fileSize = (int)filesize($filePath);
        if ($fileSize > $maxBytes) {
            throw new RuntimeException('File size exceeds maximum limit of ' . round($maxBytes / 1048576, 1) . ' MB.');
        }
        if ($fileSize === 0) {
            return [
                'encoding' => 'UTF-8',
                'delimiter' => ',',
                'headers' => [],
                'canonical_fields' => array_values($canonicalFields),
                'auto_mapping' => [],
                'sample_rows' => [],
                'file_size_bytes' => 0,
            ];
        }

        $format = strtolower(trim($format));
        $encoding = 'UTF-8';
        $delimiter = ',';
        $headers = [];
        $sampleRows = [];

        if ($format === 'csv') {
            $tmpNorm = tempnam(sys_get_temp_dir(), 'nxh_insp_');
            if ($tmpNorm === false) {
                throw new RuntimeException('Unable to allocate temporary inspection buffer.');
            }
            try {
                $encInfo = self::normalizeTextFileToUtf8($filePath, $tmpNorm);
                $encoding = $encInfo['encoding'];
                $delimiter = self::detectCsvDelimiter($tmpNorm);

                $handle = fopen($tmpNorm, 'rb');
                if ($handle) {
                    $rawHeaders = null;
                    while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                        if ($rawHeaders === null) {
                            if (self::isBlankRow($row)) {
                                continue;
                            }
                            $rawHeaders = array_map(static fn($h) => self::cleanHeaderName((string)$h), $row);
                            while (!empty($rawHeaders) && end($rawHeaders) === '') {
                                array_pop($rawHeaders);
                            }
                            $headers = $rawHeaders;
                            continue;
                        }
                        if (self::isBlankRow($row)) {
                            continue;
                        }
                        $assoc = [];
                        foreach ($headers as $i => $h) {
                            if ($h !== '') {
                                $assoc[$h] = isset($row[$i]) ? (string)$row[$i] : '';
                            }
                        }
                        $sampleRows[] = $assoc;
                        if (count($sampleRows) >= 3) {
                            break;
                        }
                    }
                    fclose($handle);
                }
            } finally {
                nhSafeUnlink($tmpNorm);
            }
        } elseif ($format === 'xlsx') {
            $encoding = 'UTF-8 (XLSX)';
            SpreadsheetXlsxService::streamParse(
                $filePath,
                static function (array $h) use (&$headers): void {
                    $headers = array_values(array_filter(array_map([self::class, 'cleanHeaderName'], $h), static fn($v) => $v !== ''));
                },
                static function (array $row) use (&$sampleRows): void {
                    if (count($sampleRows) < 3) {
                        unset($row['_line']);
                        $sampleRows[] = $row;
                    }
                },
                5 // stop after inspecting first 5 rows
            );
        } elseif ($format === 'json') {
            $tmpNorm = tempnam(sys_get_temp_dir(), 'nxh_jsi_');
            if ($tmpNorm === false) {
                throw new RuntimeException('Unable to allocate temporary JSON inspection buffer.');
            }
            try {
                $encInfo = self::normalizeTextFileToUtf8($filePath, $tmpNorm);
                $encoding = $encInfo['encoding'] . ' (JSON)';
                $rawJson = (string)file_get_contents($tmpNorm);
                $decoded = self::decodeJsonRecords($rawJson);
                $headerSet = [];
                foreach (array_slice($decoded, 0, 50) as $rec) {
                    if (!is_array($rec)) {
                        continue;
                    }
                    foreach (array_keys($rec) as $k) {
                        $ck = self::cleanHeaderName((string)$k);
                        if ($ck !== '' && !isset($headerSet[$ck])) {
                            $headerSet[$ck] = true;
                            $headers[] = $ck;
                        }
                    }
                }
                foreach (array_slice($decoded, 0, 3) as $rec) {
                    if (!is_array($rec)) {
                        continue;
                    }
                    $assoc = [];
                    foreach ($headers as $h) {
                        $val = $rec[$h] ?? '';
                        $assoc[$h] = is_scalar($val) ? (string)$val : (is_array($val) ? (string)json_encode($val, JSON_UNESCAPED_UNICODE) : '');
                    }
                    $sampleRows[] = $assoc;
                }
            } finally {
                nhSafeUnlink($tmpNorm);
            }
        } else {
            throw new RuntimeException("Unsupported file format '{$format}'. Allowed: csv, xlsx, json.");
        }

        return [
            'encoding' => $encoding,
            'delimiter' => $delimiter,
            'headers' => $headers,
            'canonical_fields' => array_values($canonicalFields),
            'auto_mapping' => self::suggestColumnMapping($headers, $canonicalFields),
            'sample_rows' => $sampleRows,
            'file_size_bytes' => $fileSize,
        ];
    }

    /**
     * Normalize & stream any CSV, XLSX, or JSON file into an indexed UTF-8 JSONL artifact for O(chunk) processing.
     *
     * @param array<string, string>|null $columnMapping Optional map of [sourceHeader => targetCanonicalField]
     * @return array{
     *   staging_key: string,
     *   jsonl_path: string,
     *   idx_path: string,
     *   meta_path: string,
     *   total_rows: int,
     *   headers: array<int, string>,
     *   encoding: string,
     *   delimiter: string,
     *   column_mapping: array<string, string>,
     *   truncated: bool
     * }
     */
    public static function stageFile(
        string $sourcePath,
        string $format,
        string $stagingDir,
        ?array $columnMapping = null,
        ?string $stagingKey = null,
        int $maxBytes = self::DEFAULT_MAX_FILE_BYTES,
        int $maxRows = self::DEFAULT_MAX_ROWS
    ): array {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('Import source file could not be read.');
        }
        $fileSize = (int)filesize($sourcePath);
        if ($fileSize > $maxBytes) {
            throw new RuntimeException('Import file exceeds maximum permitted size of ' . round($maxBytes / 1048576, 1) . ' MB.');
        }

        if (!nhEnsureDir($stagingDir, 0755)) {
            throw new RuntimeException('Unable to prepare staging directory for import processing.');
        }

        $key = $stagingKey ?: ('stg_' . bin2hex(random_bytes(10)));
        $jsonlPath = $stagingDir . '/' . $key . '.jsonl';
        $idxPath = $stagingDir . '/' . $key . '.idx';
        $metaPath = $stagingDir . '/' . $key . '.meta.json';

        $format = strtolower(trim($format));
        $encoding = 'UTF-8';
        $delimiter = ',';
        $headers = [];
        $totalRows = 0;
        $truncated = false;

        if ($fileSize === 0) {
            file_put_contents($jsonlPath, '');
            file_put_contents($idxPath, '');
            $meta = [
                'staging_key' => $key,
                'total_rows' => 0,
                'headers' => [],
                'encoding' => 'UTF-8',
                'delimiter' => ',',
                'column_mapping' => $columnMapping ?? [],
                'truncated' => false,
                'created_at' => gmdate('c'),
            ];
            file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return array_merge($meta, [
                'jsonl_path' => $jsonlPath,
                'idx_path' => $idxPath,
                'meta_path' => $metaPath,
            ]);
        }

        $jsonlFp = fopen($jsonlPath, 'wb');
        $idxFp = fopen($idxPath, 'wb');
        if (!$jsonlFp || !$idxFp) {
            if ($jsonlFp) fclose($jsonlFp);
            if ($idxFp) fclose($idxFp);
            throw new RuntimeException('Unable to open staging stream buffers.');
        }

        $byteOffset = 0;
        $writeRow = static function (array $assocRow) use ($jsonlFp, $idxFp, &$byteOffset, &$totalRows, $columnMapping): void {
            $mapped = self::applyColumnMapping($assocRow, $columnMapping);
            $encoded = json_encode($mapped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                $encoded = json_encode(['_line' => $assocRow['_line'] ?? 0, '_encoding_error' => true]);
            }
            $line = $encoded . "\n";
            fwrite($idxFp, pack('P', $byteOffset));
            fwrite($jsonlFp, $line);
            $byteOffset += strlen($line);
            $totalRows++;
        };

        try {
            if ($format === 'csv') {
                $tmpNorm = tempnam(sys_get_temp_dir(), 'nxh_csv_');
                if ($tmpNorm === false) {
                    throw new RuntimeException('Unable to allocate temporary CSV normalization file.');
                }
                try {
                    $encInfo = self::normalizeTextFileToUtf8($sourcePath, $tmpNorm);
                    $encoding = $encInfo['encoding'];
                    $delimiter = self::detectCsvDelimiter($tmpNorm);

                    $csvFp = fopen($tmpNorm, 'rb');
                    if (!$csvFp) {
                        throw new RuntimeException('Failed to read normalized CSV stream.');
                    }
                    $lineNo = 0;
                    $rawHeaders = null;
                    try {
                        while (($row = fgetcsv($csvFp, 0, $delimiter, '"', '\\')) !== false) {
                            $lineNo++;
                            if ($rawHeaders === null) {
                                if (self::isBlankRow($row)) {
                                    continue;
                                }
                                $rawHeaders = array_map(static fn($h) => self::cleanHeaderName((string)$h), $row);
                                while (!empty($rawHeaders) && end($rawHeaders) === '') {
                                    array_pop($rawHeaders);
                                }
                                $headers = $rawHeaders;
                                continue;
                            }
                            if (self::isBlankRow($row)) {
                                continue;
                            }
                            if ($totalRows >= $maxRows) {
                                $truncated = true;
                                break;
                            }
                            $assoc = [];
                            foreach ($headers as $idx => $hName) {
                                if ($hName !== '') {
                                    $assoc[$hName] = isset($row[$idx]) ? (string)$row[$idx] : '';
                                }
                            }
                            $assoc['_line'] = $lineNo;
                            $writeRow($assoc);
                        }
                    } finally {
                        fclose($csvFp);
                    }
                } finally {
                    nhSafeUnlink($tmpNorm);
                }
            } elseif ($format === 'xlsx') {
                $encoding = 'UTF-8 (XLSX)';
                $res = SpreadsheetXlsxService::streamParse(
                    $sourcePath,
                    static function (array $h) use (&$headers): void {
                        $headers = array_values(array_filter(array_map([self::class, 'cleanHeaderName'], $h), static fn($v) => $v !== ''));
                    },
                    static function (array $row) use ($writeRow): void {
                        $clean = [];
                        foreach ($row as $k => $v) {
                            if ($k === '_line') {
                                $clean['_line'] = (int)$v;
                            } else {
                                $ck = self::cleanHeaderName((string)$k);
                                if ($ck !== '') {
                                    $clean[$ck] = (string)$v;
                                }
                            }
                        }
                        $writeRow($clean);
                    },
                    $maxRows
                );
                $truncated = !empty($res['truncated']);
            } elseif ($format === 'json') {
                $tmpNorm = tempnam(sys_get_temp_dir(), 'nxh_js_');
                if ($tmpNorm === false) {
                    throw new RuntimeException('Unable to allocate temporary JSON buffer.');
                }
                try {
                    $encInfo = self::normalizeTextFileToUtf8($sourcePath, $tmpNorm);
                    $encoding = $encInfo['encoding'] . ' (JSON)';
                    $rawJson = (string)file_get_contents($tmpNorm);
                    $decoded = self::decodeJsonRecords($rawJson);
                    $headerSet = [];
                    foreach ($decoded as $i => $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        if ($totalRows >= $maxRows) {
                            $truncated = true;
                            break;
                        }
                        $assoc = [];
                        foreach ($item as $k => $v) {
                            $ck = self::cleanHeaderName((string)$k);
                            if ($ck === '' || $ck === '_line') {
                                continue;
                            }
                            if (!isset($headerSet[$ck])) {
                                $headerSet[$ck] = true;
                                $headers[] = $ck;
                            }
                            $assoc[$ck] = is_scalar($v) || $v === null
                                ? ($v === null ? '' : (is_bool($v) ? ($v ? '1' : '0') : (string)$v))
                                : (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        }
                        if (!empty($assoc)) {
                            $assoc['_line'] = $i + 1;
                            $writeRow($assoc);
                        }
                    }
                } finally {
                    nhSafeUnlink($tmpNorm);
                }
            } else {
                throw new RuntimeException("Unsupported import format '{$format}'. Allowed: csv, xlsx, json.");
            }
        } finally {
            fclose($jsonlFp);
            fclose($idxFp);
        }

        if ($truncated) {
            nhSafeUnlink($jsonlPath);
            nhSafeUnlink($idxPath);
            throw new RuntimeException("File exceeds maximum allowed row limit ({$maxRows} rows per import). Split the file cleanly into smaller parts.");
        }

        $meta = [
            'staging_key' => $key,
            'total_rows' => $totalRows,
            'headers' => $headers,
            'encoding' => $encoding,
            'delimiter' => $delimiter,
            'column_mapping' => $columnMapping ?? [],
            'truncated' => false,
            'created_at' => gmdate('c'),
        ];
        file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return array_merge($meta, [
            'jsonl_path' => $jsonlPath,
            'idx_path' => $idxPath,
            'meta_path' => $metaPath,
        ]);
    }

    /**
     * Read O(limit) chunk from indexed JSONL stage starting at 0-based row offset.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function readStagedChunk(string $stagingDir, string $stagingKey, int $offset, int $limit): array {
        if ($limit <= 0 || $offset < 0) {
            return [];
        }
        $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $stagingKey) ?? '';
        $jsonlPath = $stagingDir . '/' . $safeKey . '.jsonl';
        $idxPath = $stagingDir . '/' . $safeKey . '.idx';

        if (!is_file($jsonlPath) || !is_file($idxPath)) {
            throw new RuntimeException('Staged import buffer is missing or expired.');
        }

        $idxSize = (int)filesize($idxPath);
        $totalRows = intdiv($idxSize, 8);
        if ($offset >= $totalRows) {
            return [];
        }

        $idxFp = fopen($idxPath, 'rb');
        $jsonlFp = fopen($jsonlPath, 'rb');
        if (!$idxFp || !$jsonlFp) {
            if ($idxFp) fclose($idxFp);
            if ($jsonlFp) fclose($jsonlFp);
            throw new RuntimeException('Failed to open staged import index.');
        }

        $rows = [];
        try {
            fseek($idxFp, $offset * 8);
            $packedOffset = fread($idxFp, 8);
            if ($packedOffset === false || strlen($packedOffset) < 8) {
                return [];
            }
            $unpacked = unpack('Ppos', $packedOffset);
            $bytePos = (int)($unpacked['pos'] ?? 0);
            fseek($jsonlFp, $bytePos);

            $read = 0;
            while ($read < $limit && !feof($jsonlFp)) {
                $line = fgets($jsonlFp);
                if ($line === false) {
                    break;
                }
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $rows[] = $decoded;
                    $read++;
                }
            }
        } finally {
            fclose($idxFp);
            fclose($jsonlFp);
        }

        return $rows;
    }

    /**
     * Stream all rows from a staged JSONL file using an O(1)-RAM callback or generator.
     */
    public static function iterateStagedRows(string $stagingDir, string $stagingKey, callable $callback): int {
        $safeKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $stagingKey) ?? '';
        $jsonlPath = $stagingDir . '/' . $safeKey . '.jsonl';
        if (!is_file($jsonlPath)) {
            throw new RuntimeException('Staged import buffer is missing.');
        }
        $fp = fopen($jsonlPath, 'rb');
        if (!$fp) {
            throw new RuntimeException('Could not open staged import stream.');
        }
        $count = 0;
        try {
            while (!feof($fp)) {
                $line = fgets($fp);
                if ($line === false) {
                    break;
                }
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    $callback($decoded, $count);
                    $count++;
                }
            }
        } finally {
            fclose($fp);
        }
        return $count;
    }

    /**
     * Detect BOM / UTF-8 vs Windows-1252 and stream-write clean UTF-8 without BOM to $destPath.
     *
     * @return array{encoding: string, converted: bool}
     */
    public static function normalizeTextFileToUtf8(string $srcPath, string $destPath): array {
        $fpIn = fopen($srcPath, 'rb');
        if (!$fpIn) {
            throw new RuntimeException('Unable to open input text file for encoding check.');
        }

        $head = fread($fpIn, 4096);
        if ($head === false) {
            $head = '';
        }

        // Check UTF-16LE / UTF-16BE / UTF-8 BOM
        $bomType = null;
        $skipBytes = 0;
        if (str_starts_with($head, "\xEF\xBB\xBF")) {
            $bomType = 'UTF-8-BOM';
            $skipBytes = 3;
        } elseif (str_starts_with($head, "\xFF\xFE")) {
            $bomType = 'UTF-16LE';
            $skipBytes = 2;
        } elseif (str_starts_with($head, "\xFE\xFF")) {
            $bomType = 'UTF-16BE';
            $skipBytes = 2;
        } elseif (substr_count($head, "\x00") > max(10, intdiv(strlen($head), 5))) {
            fclose($fpIn);
            throw new RuntimeException('Uploaded file appears to contain binary content rather than UTF-8 or Windows-1252 text.');
        }

        if ($bomType === 'UTF-16LE' || $bomType === 'UTF-16BE') {
            fseek($fpIn, $skipBytes);
            $fpOut = fopen($destPath, 'wb');
            if (!$fpOut) {
                fclose($fpIn);
                throw new RuntimeException('Unable to write normalized UTF-8 buffer.');
            }
            try {
                // Process in even-byte chunks so UTF-16 surrogate pairs remain aligned safely
                $carry = '';
                while (!feof($fpIn)) {
                    $chunk = fread($fpIn, 65536);
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    $buf = $carry . $chunk;
                    if ((strlen($buf) % 2) === 1) {
                        $carry = substr($buf, -1);
                        $buf = substr($buf, 0, -1);
                    } else {
                        $carry = '';
                    }
                    if ($buf !== '') {
                        fwrite($fpOut, mb_convert_encoding($buf, 'UTF-8', $bomType));
                    }
                }
                if ($carry !== '') {
                    fwrite($fpOut, mb_convert_encoding($carry, 'UTF-8', $bomType));
                }
            } finally {
                fclose($fpIn);
                fclose($fpOut);
            }
            return ['encoding' => $bomType, 'converted' => true];
        }

        // First scan line-by-line to determine if valid UTF-8 or Windows-1252
        fseek($fpIn, $skipBytes);
        $validUtf8 = true;
        while (!feof($fpIn)) {
            $line = fgets($fpIn);
            if ($line === false) {
                break;
            }
            if (!mb_check_encoding($line, 'UTF-8')) {
                $validUtf8 = false;
                break;
            }
        }

        $fpOut = fopen($destPath, 'wb');
        if (!$fpOut) {
            fclose($fpIn);
            throw new RuntimeException('Unable to write UTF-8 normalized buffer.');
        }

        fseek($fpIn, $skipBytes);
        try {
            if ($validUtf8) {
                stream_copy_to_stream($fpIn, $fpOut);
                return ['encoding' => $bomType ?? 'UTF-8', 'converted' => ($bomType === 'UTF-8-BOM')];
            }
            // Windows-1252 transcoding line-by-line in O(1) RAM
            while (!feof($fpIn)) {
                $line = fgets($fpIn);
                if ($line === false) {
                    break;
                }
                if (mb_check_encoding($line, 'UTF-8')) {
                    fwrite($fpOut, $line);
                } else {
                    fwrite($fpOut, mb_convert_encoding($line, 'UTF-8', 'Windows-1252'));
                }
            }
            return ['encoding' => 'Windows-1252', 'converted' => true];
        } finally {
            fclose($fpIn);
            fclose($fpOut);
        }
    }

    public static function detectCsvDelimiter(string $utf8FilePath): string {
        $fp = fopen($utf8FilePath, 'rb');
        if (!$fp) {
            return ',';
        }
        $firstLine = '';
        while (!feof($fp)) {
            $line = fgets($fp);
            if ($line === false) {
                break;
            }
            if (trim($line) !== '') {
                $firstLine = $line;
                break;
            }
        }
        fclose($fp);

        if ($firstLine === '') {
            return ',';
        }

        $candidates = [',', ';', "\t", '|'];
        $bestDelimiter = ',';
        $bestScore = 0;
        foreach ($candidates as $delim) {
            $parsed = str_getcsv($firstLine, $delim, '"', '\\');
            $count = count($parsed);
            if ($count > $bestScore) {
                $bestScore = $count;
                $bestDelimiter = $delim;
            }
        }
        return $bestDelimiter;
    }

    /**
     * Suggest automatic sourceHeader => canonicalField mapping for UI mapping step.
     *
     * @param array<int, string> $sourceHeaders
     * @param array<int, string> $canonicalFields
     * @return array<string, string>
     */
    public static function suggestColumnMapping(array $sourceHeaders, array $canonicalFields): array {
        $canonicalLookup = [];
        foreach ($canonicalFields as $cf) {
            $canonicalLookup[strtolower($cf)] = $cf;
            $canonicalLookup[preg_replace('/[^a-z0-9]/', '', strtolower($cf)) ?? ''] = $cf;
        }

        $mapping = [];
        $usedTargets = [];
        foreach ($sourceHeaders as $rawHeader) {
            $norm = strtolower(trim($rawHeader));
            $slug = preg_replace('/[^a-z0-9]+/', '_', $norm) ?? '';
            $slug = trim($slug, '_');
            $compact = str_replace('_', '', $slug);

            $matched = '';
            if (isset($canonicalLookup[$slug])) {
                $matched = $canonicalLookup[$slug];
            } elseif (isset(self::COMMON_HEADER_ALIASES[$slug]) && in_array(self::COMMON_HEADER_ALIASES[$slug], $canonicalFields, true)) {
                $matched = self::COMMON_HEADER_ALIASES[$slug];
            } elseif (isset($canonicalLookup[$compact])) {
                $matched = $canonicalLookup[$compact];
            }

            if ($matched !== '' && !isset($usedTargets[$matched])) {
                $mapping[$rawHeader] = $matched;
                $usedTargets[$matched] = true;
            } else {
                $mapping[$rawHeader] = '';
            }
        }
        return $mapping;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string>|null $columnMapping
     * @return array<string, mixed>
     */
    public static function applyColumnMapping(array $row, ?array $columnMapping): array {
        if (empty($columnMapping)) {
            $normalized = [];
            foreach ($row as $k => $v) {
                if ($k === '_line') {
                    $normalized['_line'] = $v;
                    continue;
                }
                $ck = strtolower(str_replace([' ', '-'], '_', trim((string)$k)));
                if ($ck !== '') {
                    $normalized[$ck] = $v;
                }
            }
            return $normalized;
        }

        $mapped = [];
        if (isset($row['_line'])) {
            $mapped['_line'] = $row['_line'];
        }
        foreach ($row as $srcCol => $val) {
            if ($srcCol === '_line') {
                continue;
            }
            if (array_key_exists($srcCol, $columnMapping)) {
                $target = trim((string)$columnMapping[$srcCol]);
                if ($target === '' || $target === '__ignore__' || $target === '__skip__') {
                    continue;
                }
                $cleanTarget = strtolower(str_replace([' ', '-'], '_', $target));
                if ($cleanTarget !== '_line') {
                    $mapped[$cleanTarget] = $val;
                }
            } else {
                $ck = strtolower(str_replace([' ', '-'], '_', trim((string)$srcCol)));
                if ($ck !== '' && !isset($mapped[$ck])) {
                    $mapped[$ck] = $val;
                }
            }
        }
        return $mapped;
    }

    /**
     * @return array<int, mixed>
     */
    public static function decodeJsonRecords(string $rawJson): array {
        $trimmed = trim($rawJson);
        if ($trimmed === '') {
            return [];
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new RuntimeException('Invalid JSON structure: ' . json_last_error_msg());
        }
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            return array_values($decoded['data']);
        }
        if (isset($decoded['records']) && is_array($decoded['records'])) {
            return array_values($decoded['records']);
        }
        if (!array_is_list($decoded)) {
            return [$decoded];
        }
        return $decoded;
    }

    private static function cleanHeaderName(string $header): string {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        return trim($header);
    }

    private static function isBlankRow(array $row): bool {
        foreach ($row as $cell) {
            if (trim((string)$cell) !== '') {
                return false;
            }
        }
        return true;
    }
}
