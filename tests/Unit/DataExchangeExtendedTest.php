<?php

use PHPUnit\Framework\TestCase;
use App\Services\DataTransferService;
use App\Services\DataTransfer\SpreadsheetXlsxService;
use App\Services\DataTransfer\StreamStagingService;
use App\Services\DataTransfer\ScheduledImportService;

require_once dirname(__DIR__, 2) . '/app/Core/Crypto.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransferService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransfer/ScheduledImportService.php';

class DataExchangeExtendedTest extends TestCase {

    public function testCatalogContainsAll20EntitiesAndSeparatesExportOnly(): void {
        $all = DataTransferService::getAllEntities(true);
        $importable = DataTransferService::getAllEntities(false);

        $this->assertCount(20, $all);
        $this->assertCount(18, $importable);
        $this->assertTrue(DataTransferService::isSupportedEntity('contact_messages'));
        $this->assertFalse(DataTransferService::isImportableEntity('contact_messages'));
        $this->assertFalse(DataTransferService::isImportableEntity('reports'));
    }

    public function testXlsxRoundtripSanitizesFormulas(): void {
        $tmp = sys_get_temp_dir() . '/nxh_xt_' . bin2hex(random_bytes(8)) . '.xlsx';
        try {
            SpreadsheetXlsxService::writeToFile(
                $tmp,
                ['name', 'note'],
                [
                    ['Alice', '=CMD|calc!A0'],
                    ['हिंदी 🚀', '+1+2'],
                ],
                'TestSheet'
            );
            $rows = [];
            SpreadsheetXlsxService::streamParse(
                $tmp,
                static function (array $h): void {},
                static function (array $r) use (&$rows): void {
                    $rows[] = $r;
                }
            );
            $this->assertCount(2, $rows);
            $this->assertSame("'=CMD|calc!A0", $rows[0]['note']);
            $this->assertSame('हिंदी 🚀', $rows[1]['name']);
            $this->assertSame("'+1+2", $rows[1]['note']);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function testWindows1252DetectionAndColumnMapping(): void {
        $tmpCsv = sys_get_temp_dir() . '/nxh_w1252_' . bin2hex(random_bytes(8)) . '.csv';
        $stageDir = sys_get_temp_dir() . '/nxh_u_stage_' . bin2hex(random_bytes(4));
        mkdir($stageDir, 0777, true);
        try {
            $content = "Raw Name;Raw Slug\r\n" . mb_convert_encoding("Résumé €99;res-99\r\n", 'Windows-1252', 'UTF-8');
            file_put_contents($tmpCsv, $content);

            $ins = StreamStagingService::inspectFile($tmpCsv, 'csv', ['name', 'slug']);
            $this->assertSame('Windows-1252', $ins['encoding']);
            $this->assertSame(';', $ins['delimiter']);

            $meta = StreamStagingService::stageFile($tmpCsv, 'csv', $stageDir, [
                'Raw Name' => 'name',
                'Raw Slug' => 'slug',
            ], 'utest1');
            $this->assertSame(1, $meta['total_rows']);

            $chunk = StreamStagingService::readStagedChunk($stageDir, 'utest1', 0, 10);
            $this->assertSame('Résumé €99', $chunk[0]['name']);
            $this->assertSame('res-99', $chunk[0]['slug']);
        } finally {
            @unlink($tmpCsv);
            foreach (glob($stageDir . '/*') ?: [] as $f) @unlink($f);
            @rmdir($stageDir);
        }
    }

    public function testGoogleSheetNormalization(): void {
        $out = ScheduledImportService::normalizeGoogleSheetUrl('https://docs.google.com/spreadsheets/d/SHEET_ABC_123/edit?usp=sharing#gid=909', 'csv');
        $this->assertSame('https://docs.google.com/spreadsheets/d/SHEET_ABC_123/export?format=csv&gid=909', $out);
    }
}
