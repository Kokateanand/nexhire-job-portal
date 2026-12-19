<?php

namespace App\Services\DataTransfer;

use PDO;
use Throwable;
use InvalidArgumentException;

/**
 * Streaming CSV, XLSX, and JSON export formatting and output pipelines for DataTransferService.
 */
trait DataTransferExportTrait {

    /**
     * Format an exported row across core and extended entities: decrypt authorized fields,
     * expand skills/JSON if appropriate, and strip EVERY sensitive secret/token/hash column.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected static function prepareExportRow(string $entity, array $row): array {
        if (!in_array($entity, ['jobs', 'recruiters', 'users'], true) && self::isSupportedEntity($entity)) {
            return self::formatExtendedExportRow($entity, $row);
        }

        $row = \App\Core\Crypto::decryptRow($row, [
            'mobile'  => 'users.mobile',
            'phone'   => 'companies.phone',
            'address' => 'companies.address',
        ], false);
        $row = \App\Core\Crypto::stripSensitiveExportFields($row);

        if ($entity === 'jobs' && isset($row['skills']) && !empty($row['skills'])) {
            $dec = json_decode((string)$row['skills'], true);
            if (is_array($dec)) {
                $row['skills'] = implode(', ', $dec);
            }
        }

        return $row;
    }

    /**
     * Memory-safe streaming data export to CSV, XLSX, or JSON for all 20 entities.
     *
     * @param array<string, mixed> $filters
     */
    public static function export(string $entity, string $format = 'csv', array $filters = []): void {
        if (!self::isSupportedEntity($entity)) {
            throw new InvalidArgumentException("Unknown export entity: {$entity}");
        }

        $fmt = strtolower(trim($format));
        if (!in_array($fmt, ['csv', 'xlsx', 'json'], true)) {
            throw new InvalidArgumentException("Unsupported export format: {$format}");
        }

        $db = getDB();
        $queryInfo = self::buildExportQuery($entity, $filters);

        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $filename = "{$brandSlug}_{$entity}_export_" . date('Ymd_His') . '.' . $fmt;

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-Description: File Transfer');
            if ($fmt === 'json') {
                header('Content-Type: application/json; charset=utf-8');
            } elseif ($fmt === 'xlsx') {
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            } else {
                header('Content-Type: text/csv; charset=utf-8');
            }
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
            header('Content-Transfer-Encoding: binary');
        }

        $wasBuffered = true;
        try {
            $wasBuffered = (bool)$db->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        } catch (Throwable $_) {
            $wasBuffered = true;
        }

        $stmt = null;
        try {
            $stmt = $db->prepare($queryInfo['sql']);
            $stmt->execute($queryInfo['params']);

            if ($fmt === 'xlsx') {
                $tmpXlsx = self::getImportStagingDir() . '/nxh_exp_' . bin2hex(random_bytes(8)) . '.xlsx';
                $writer = null;
                try {
                    $def = self::getEntityDefinition($entity);
                    $sheetTitle = (string)($def['label'] ?? ucfirst($entity));
                    $firstRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($firstRow !== false) {
                        $firstRow = self::prepareExportRow($entity, $firstRow);
                        $headers = array_keys($firstRow);
                        $writer = SpreadsheetXlsxService::openWriter($tmpXlsx, $headers, $sheetTitle);
                        $writer->appendRow(array_values($firstRow));
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            $row = self::prepareExportRow($entity, $row);
                            $aligned = [];
                            foreach ($headers as $hk) {
                                $aligned[] = $row[$hk] ?? '';
                            }
                            $writer->appendRow($aligned);
                        }
                    } else {
                        $headers = self::getEntityHeaders($entity) ?: ['id'];
                        $writer = SpreadsheetXlsxService::openWriter($tmpXlsx, $headers, $sheetTitle);
                    }
                    $writer->close();
                    $writer = null;

                    $fpX = fopen($tmpXlsx, 'rb');
                    if ($fpX) {
                        while (!feof($fpX)) {
                            $buf = fread($fpX, 65536);
                            if ($buf !== false && $buf !== '') {
                                echo $buf;
                            }
                        }
                        fclose($fpX);
                    }
                } finally {
                    if ($writer !== null) {
                        $writer->abort();
                    }
                    if (is_file($tmpXlsx)) {
                        nhSafeUnlink($tmpXlsx);
                    }
                }

                if (PHP_SAPI !== 'cli') {
                    exit;
                }
                return;
            }

            $out = fopen('php://output', 'w');

            if ($fmt === 'json') {
                fwrite($out, "[\n");
                $first = true;
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $row = self::prepareExportRow($entity, $row);
                    if (!$first) fwrite($out, ",\n");
                    $first = false;
                    fwrite($out, "  " . json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
                }
                fwrite($out, "\n]\n");
                fclose($out);
                if (PHP_SAPI !== 'cli') {
                    exit;
                }
                return;
            }

            // CSV: Emit UTF-8 BOM for Microsoft Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            $headersEmitted = false;
            $rowCount = 0;

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $row = self::prepareExportRow($entity, $row);
                if (!$headersEmitted) {
                    fputcsv($out, array_keys($row));
                    $headersEmitted = true;
                }

                // CSV Formula Injection Guard (CWE-1236)
                $safeRow = array_map([self::class, 'sanitizeCsvCell'], $row);

                fputcsv($out, $safeRow);
                $rowCount++;

                if ($rowCount % 500 === 0 && PHP_SAPI !== 'cli') {
                    if (ob_get_level() > 0) ob_flush();
                    flush();
                }
            }

            if (!$headersEmitted) {
                $dummyHeaders = self::getEntityHeaders($entity) ?: ['id'];
                fputcsv($out, $dummyHeaders);
            }

            fclose($out);
            if (PHP_SAPI !== 'cli') {
                exit;
            }
        } finally {
            if ($stmt instanceof \PDOStatement) {
                try {
                    $stmt->closeCursor();
                } catch (Throwable $_) {
                    self::logNonFatalThrowable($_, 'DataTransferService::exportEntityStream closeCursor');
                }
            }
            if ($wasBuffered) {
                try {
                    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                } catch (Throwable $_) {
                    self::logNonFatalThrowable($_, 'DataTransferService::exportEntityStream restore buffered query');
                }
            }
        }
    }
}
