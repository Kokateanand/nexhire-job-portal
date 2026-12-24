<?php

namespace App\Services\DataTransfer;

use RuntimeException;
use XMLReader;
use XMLWriter;
use ZipArchive;

/**
 * Pure-PHP streaming XLSX reader & writer built on ZipArchive + XMLReader/XMLWriter.
 * Requires no external packages (Hostinger shared hosting friendly), neutralizes
 * CSV/spreadsheet formula injection (CWE-1236) on export, guards against Zip bombs
 * & XXE on import, and operates in O(1) memory for 20,000+ rows.
 */
class SpreadsheetXlsxService {

    /**
     * Maximum uncompressed XML stream size per archive member (64 MB) to block zip bombs.
     */
    private const MAX_XML_ENTRY_BYTES = 67108864;

    /**
     * Maximum archive member count inside an uploaded XLSX file.
     */
    private const MAX_ZIP_ENTRIES = 250;

    /**
     * Write headers + rows cleanly to a destination .xlsx file using streaming XMLWriter.
     *
     * @param array<int, string> $headers
     * @param iterable<int, array<int|string, mixed>> $rows Each row indexed sequentially or keyed by header name
     */
    public static function writeToFile(string $targetPath, array $headers, iterable $rows, string $sheetTitle = 'Export'): int {
        $writer = self::openWriter($targetPath, $headers, $sheetTitle);
        $count = 0;
        try {
            foreach ($rows as $row) {
                $ordered = self::alignRowToHeaders($row, $headers);
                $writer->appendRow($ordered);
                $count++;
            }
            $writer->close();
        } catch (\Throwable $e) {
            $writer->abort();
            throw $e;
        }
        return $count;
    }

    /**
     * Open an incremental streaming XLSX writer for O(1)-RAM database cursor exports.
     *
     * @param array<int, string> $headers
     */
    public static function openWriter(string $targetPath, array $headers, string $sheetTitle = 'Export'): XlsxStreamWriter {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLWriter::class)) {
            throw new RuntimeException('PHP zip and xmlwriter extensions are required for XLSX operations.');
        }
        return new XlsxStreamWriter($targetPath, $headers, $sheetTitle);
    }

    /**
     * Stream-parse an XLSX file row-by-row, calling $onHeader($headers) and $onRow($rowAssoc, $excelRowNum).
     *
     * @return array{headers: array<int, string>, total_rows: int, truncated: bool}
     */
    public static function streamParse(
        string $xlsxPath,
        callable $onHeader,
        callable $onRow,
        int $maxRows = 50000
    ): array {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLReader::class)) {
            throw new RuntimeException('PHP zip and xmlreader extensions are required for XLSX imports.');
        }
        if (!is_file($xlsxPath) || !is_readable($xlsxPath)) {
            throw new RuntimeException('Uploaded XLSX file could not be read.');
        }

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new RuntimeException('Invalid or corrupted XLSX archive.');
        }

        $tmpFiles = [];
        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new RuntimeException('XLSX archive exceeds maximum permitted internal entry limit.');
            }

            $sheetEntry = self::resolveFirstSheetPath($zip);
            if ($sheetEntry === null || $zip->locateName($sheetEntry) === false) {
                throw new RuntimeException('No readable worksheet found inside XLSX file.');
            }

            $sharedStrings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $ssTmp = self::extractEntryToTemp($zip, 'xl/sharedStrings.xml');
                $tmpFiles[] = $ssTmp;
                $sharedStrings = self::readSharedStrings($ssTmp);
            }

            $sheetTmp = self::extractEntryToTemp($zip, $sheetEntry);
            $tmpFiles[] = $sheetTmp;
            $zip->close();
            $zip = null;

            return self::iterateSheetXml($sheetTmp, $sharedStrings, $onHeader, $onRow, $maxRows);
        } finally {
            if ($zip instanceof ZipArchive) {
                nhStreamCall(static fn (): bool => $zip->close());
            }
            foreach ($tmpFiles as $tf) {
                nhSafeUnlink($tf);
            }
        }
    }

    /**
     * Align an associative or sequential row array into positional columns matching $headers.
     *
     * @param array<int|string, mixed> $row
     * @param array<int, string> $headers
     * @return array<int, string>
     */
    public static function alignRowToHeaders(array $row, array $headers): array {
        if (array_is_list($row)) {
            $out = [];
            foreach ($headers as $idx => $_h) {
                $out[] = self::scalarToSafeString($row[$idx] ?? '');
            }
            return $out;
        }
        $out = [];
        foreach ($headers as $h) {
            $out[] = self::scalarToSafeString($row[$h] ?? '');
        }
        return $out;
    }

    /**
     * Neutralize spreadsheet formula triggers and strip invalid XML control bytes.
     */
    public static function sanitizeCellString(mixed $val): string {
        $str = self::scalarToSafeString($val);
        // Strip XML-forbidden control characters except tab, LF, CR
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str) ?? $str;
        $trimmed = ltrim($str, " \t\r\n\0\x0B");
        if ((isset($str[0]) && in_array($str[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true))
            || (isset($trimmed[0]) && in_array($trimmed[0], ['=', '+', '-', '@'], true))
        ) {
            return "'" . $str;
        }
        return $str;
    }

    private static function scalarToSafeString(mixed $val): string {
        if ($val === null) {
            return '';
        }
        if (is_bool($val)) {
            return $val ? '1' : '0';
        }
        if (is_scalar($val)) {
            return (string)$val;
        }
        $encoded = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : '';
    }

    private static function resolveFirstSheetPath(ZipArchive $zip): ?string {
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            // Still check workbook.xml in case first sheet has custom target name
            if ($zip->locateName('xl/workbook.xml') === false || $zip->locateName('xl/_rels/workbook.xml.rels') === false) {
                return 'xl/worksheets/sheet1.xml';
            }
        }

        $wbXml = $zip->getFromName('xl/workbook.xml', 1048576);
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels', 1048576);
        if (is_string($wbXml) && is_string($relsXml)) {
            $prevErrors = libxml_use_internal_errors(true);
            $wb = simplexml_load_string($wbXml, 'SimpleXMLElement', LIBXML_NONET);
            $rels = simplexml_load_string($relsXml, 'SimpleXMLElement', LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);

            if ($wb && $rels) {
                $relMap = [];
                foreach ($rels->Relationship as $rel) {
                    $id = (string)($rel['Id'] ?? '');
                    $target = (string)($rel['Target'] ?? '');
                    if ($id !== '' && $target !== '') {
                        $relMap[$id] = $target;
                    }
                }
                $wb->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $sheets = $wb->xpath('//s:sheets/s:sheet') ?: [];
                foreach ($sheets as $sheet) {
                    $rAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid = (string)($rAttrs['id'] ?? '');
                    if ($rid !== '' && isset($relMap[$rid])) {
                        $target = ltrim(str_replace('\\', '/', $relMap[$rid]), '/');
                        if (!str_starts_with($target, 'xl/')) {
                            $target = 'xl/' . $target;
                        }
                        if (!str_contains($target, '..')) {
                            return $target;
                        }
                    }
                }
            }
        }

        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }
        return null;
    }

    private static function extractEntryToTemp(ZipArchive $zip, string $entryName): string {
        $stat = $zip->statName($entryName);
        if (is_array($stat) && (int)$stat['size'] > self::MAX_XML_ENTRY_BYTES) {
            throw new RuntimeException("XLSX member '{$entryName}' exceeds maximum allowed uncompressed size.");
        }

        $stream = $zip->getStream($entryName);
        if (!$stream) {
            throw new RuntimeException("Failed to extract '{$entryName}' from XLSX archive.");
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'nxh_xlsx_');
        if ($tmpPath === false) {
            fclose($stream);
            throw new RuntimeException('Unable to allocate temporary staging file for XLSX parsing.');
        }

        $out = fopen($tmpPath, 'wb');
        if (!$out) {
            fclose($stream);
            nhSafeUnlink($tmpPath);
            throw new RuntimeException('Unable to write temporary XLSX stream.');
        }

        $written = 0;
        while (!feof($stream)) {
            $chunk = fread($stream, 65536);
            if ($chunk === false) {
                break;
            }
            $written += strlen($chunk);
            if ($written > self::MAX_XML_ENTRY_BYTES) {
                fclose($stream);
                fclose($out);
                nhSafeUnlink($tmpPath);
                throw new RuntimeException("XLSX stream exceeded decompressed safety limit ({$entryName}).");
            }
            fwrite($out, $chunk);
        }
        fclose($stream);
        fclose($out);
        return $tmpPath;
    }

    /**
     * @return array<int, string>
     */
    private static function readSharedStrings(string $ssPath): array {
        $strings = [];
        $reader = new XMLReader();
        if (!$reader->open($ssPath, null, LIBXML_NONET | LIBXML_NOCDATA)) {
            return [];
        }
        $inSi = false;
        $inT = false;
        $buffer = '';
        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    if ($reader->localName === 'si') {
                        $inSi = true;
                        $buffer = '';
                    } elseif ($inSi && $reader->localName === 't') {
                        $inT = true;
                    } elseif ($inSi && $reader->localName === 'rPh') {
                        // Skip phonetic furigana ruby guides inside sharedStrings
                        $reader->next();
                    }
                } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::SIGNIFICANT_WHITESPACE || $reader->nodeType === XMLReader::CDATA) {
                    if ($inSi && $inT) {
                        $buffer .= $reader->value;
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                    if ($reader->localName === 't') {
                        $inT = false;
                    } elseif ($reader->localName === 'si') {
                        $strings[] = $buffer;
                        $inSi = false;
                        $inT = false;
                        $buffer = '';
                    }
                }
            }
        } finally {
            $reader->close();
        }
        return $strings;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array{headers: array<int, string>, total_rows: int, truncated: bool}
     */
    private static function iterateSheetXml(
        string $sheetPath,
        array $sharedStrings,
        callable $onHeader,
        callable $onRow,
        int $maxRows
    ): array {
        $reader = new XMLReader();
        if (!$reader->open($sheetPath, null, LIBXML_NONET | LIBXML_NOCDATA)) {
            throw new RuntimeException('Unable to parse XLSX worksheet XML stream.');
        }

        $headers = [];
        $headersSeen = false;
        $dataRows = 0;
        $truncated = false;

        $inRow = false;
        $currentRowNum = 0;
        $currentCells = [];
        $maxColSeen = -1;

        $inCell = false;
        $cellType = '';
        $cellColIdx = 0;
        $inValue = false;
        $inInlineT = false;
        $cellBuffer = '';

        try {
            while ($reader->read()) {
                $type = $reader->nodeType;
                $name = $reader->localName;

                if ($type === XMLReader::ELEMENT) {
                    if ($name === 'row') {
                        $inRow = true;
                        $rAttr = $reader->getAttribute('r');
                        $currentRowNum = ($rAttr !== null && ctype_digit($rAttr)) ? (int)$rAttr : ($currentRowNum + 1);
                        $currentCells = [];
                        $maxColSeen = -1;
                    } elseif ($inRow && $name === 'c') {
                        $inCell = true;
                        $cellType = (string)($reader->getAttribute('t') ?? '');
                        $ref = (string)($reader->getAttribute('r') ?? '');
                        $cellColIdx = $ref !== '' ? self::colRefToIndex($ref) : ($maxColSeen + 1);
                        if ($cellColIdx > $maxColSeen) {
                            $maxColSeen = $cellColIdx;
                        }
                        $cellBuffer = '';
                        $inValue = false;
                        $inInlineT = false;
                        if ($reader->isEmptyElement) {
                            $inCell = false;
                        }
                    } elseif ($inCell && $name === 'v') {
                        $inValue = true;
                    } elseif ($inCell && $cellType === 'inlineStr' && $name === 't') {
                        $inInlineT = true;
                    }
                } elseif ($type === XMLReader::TEXT || $type === XMLReader::SIGNIFICANT_WHITESPACE || $type === XMLReader::CDATA) {
                    if ($inCell && ($inValue || $inInlineT)) {
                        $cellBuffer .= $reader->value;
                    }
                } elseif ($type === XMLReader::END_ELEMENT) {
                    if ($inCell && $name === 'v') {
                        $inValue = false;
                    } elseif ($inCell && $name === 't') {
                        $inInlineT = false;
                    } elseif ($inCell && $name === 'c') {
                        $val = $cellBuffer;
                        if ($cellType === 's') {
                            $idx = is_numeric($val) ? (int)$val : -1;
                            $val = $sharedStrings[$idx] ?? '';
                        } elseif ($cellType === 'b') {
                            $val = ((string)$val === '1' || strtolower((string)$val) === 'true') ? '1' : '0';
                        } elseif ($cellType === 'e') {
                            $val = '';
                        }
                        $currentCells[$cellColIdx] = $val;
                        $inCell = false;
                        $inValue = false;
                        $inInlineT = false;
                        $cellBuffer = '';
                    } elseif ($inRow && $name === 'row') {
                        $inRow = false;
                        if (!$headersSeen) {
                            if ($maxColSeen >= 0) {
                                for ($ci = 0; $ci <= $maxColSeen; $ci++) {
                                    $rawH = trim((string)($currentCells[$ci] ?? ''));
                                    $rawH = preg_replace('/^\xEF\xBB\xBF/', '', $rawH) ?? $rawH;
                                    $headers[$ci] = $rawH;
                                }
                                // Trim trailing blank header columns
                                while (!empty($headers) && end($headers) === '') {
                                    array_pop($headers);
                                }
                                if (!empty($headers)) {
                                    $headersSeen = true;
                                    $onHeader($headers);
                                }
                            }
                            continue;
                        }

                        // Skip completely empty worksheet rows
                        $hasAnyContent = false;
                        $assoc = [];
                        foreach ($headers as $ci => $hName) {
                            if ($hName === '') {
                                continue;
                            }
                            $cellVal = isset($currentCells[$ci]) ? (string)$currentCells[$ci] : '';
                            if (trim($cellVal) !== '') {
                                $hasAnyContent = true;
                            }
                            $assoc[$hName] = $cellVal;
                        }
                        if (!$hasAnyContent) {
                            continue;
                        }

                        $dataRows++;
                        if ($dataRows > $maxRows) {
                            $truncated = true;
                            break;
                        }
                        $assoc['_line'] = $currentRowNum;
                        $onRow($assoc, $currentRowNum);
                    }
                }
            }
        } finally {
            $reader->close();
        }

        return [
            'headers' => $headers,
            'total_rows' => $dataRows,
            'truncated' => $truncated,
        ];
    }

    /**
     * Convert Excel coordinate like 'A1' or 'AB12' into 0-based column index.
     */
    private static function colRefToIndex(string $ref): int {
        $letters = preg_replace('/[^A-Za-z]/', '', $ref) ?? '';
        $letters = strtoupper($letters);
        if ($letters === '') {
            return 0;
        }
        $idx = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $idx - 1);
    }

    /**
     * Convert 0-based column index into Excel column label (0 => A, 26 => AA).
     */
    public static function indexToColRef(int $index): string {
        $label = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $label = chr(65 + $rem) . $label;
            $n = intdiv($n - 1, 26);
        }
        return $label;
    }
}

/**
 * Incremental O(1)-RAM streaming XLSX writer backed by temporary XML file + ZipArchive.
 */
class XlsxStreamWriter {
    private string $targetPath;
    private string $sheetTmpPath;
    /** @var array<int, string> */
    private array $headers;
    private string $sheetTitle;
    private XMLWriter $xml;
    private int $rowIndex = 1;
    private int $pendingFlush = 0;
    private bool $closed = false;

    /**
     * @param array<int, string> $headers
     */
    public function __construct(string $targetPath, array $headers, string $sheetTitle = 'Export') {
        $this->targetPath = $targetPath;
        $this->headers = array_values($headers);
        $cleanTitle = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetTitle) ?? 'Export';
        $cleanTitle = mb_substr(trim($cleanTitle) ?: 'Export', 0, 31);
        $this->sheetTitle = $cleanTitle;

        $tmp = tempnam(sys_get_temp_dir(), 'nxh_xws_');
        if ($tmp === false) {
            throw new RuntimeException('Could not create temporary worksheet buffer for XLSX export.');
        }
        $this->sheetTmpPath = $tmp;

        $this->xml = new XMLWriter();
        if (!$this->xml->openURI($this->sheetTmpPath)) {
            nhSafeUnlink($this->sheetTmpPath);
            throw new RuntimeException('Could not initialize XMLWriter for XLSX export.');
        }

        $this->xml->startDocument('1.0', 'UTF-8', 'yes');
        $this->xml->startElement('worksheet');
        $this->xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $this->xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $this->xml->startElement('sheetViews');
        $this->xml->startElement('sheetView');
        $this->xml->writeAttribute('tabSelected', '1');
        $this->xml->writeAttribute('workbookViewId', '0');
        $this->xml->startElement('pane');
        $this->xml->writeAttribute('ySplit', '1');
        $this->xml->writeAttribute('topLeftCell', 'A2');
        $this->xml->writeAttribute('activePane', 'bottomLeft');
        $this->xml->writeAttribute('state', 'frozen');
        $this->xml->endElement();
        $this->xml->endElement();
        $this->xml->endElement();
        $this->xml->startElement('sheetData');

        // Header row (bold style s="1")
        $this->writeRowInternal($this->headers, true);
    }

    /**
     * @param array<int|string, mixed> $row
     */
    public function appendRow(array $row): void {
        if ($this->closed) {
            throw new RuntimeException('Cannot append to closed XlsxStreamWriter.');
        }
        $ordered = SpreadsheetXlsxService::alignRowToHeaders($row, $this->headers);
        $this->writeRowInternal($ordered, false);
        $this->pendingFlush++;
        if ($this->pendingFlush >= 250) {
            $this->xml->flush();
            $this->pendingFlush = 0;
        }
    }

    public function close(): void {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        $this->xml->endElement(); // sheetData
        $this->xml->endElement(); // worksheet
        $this->xml->endDocument();
        $this->xml->flush();
        unset($this->xml);

        $dir = dirname($this->targetPath);
        nhEnsureDir($dir, 0755);

        $zip = new ZipArchive();
        if ($zip->open($this->targetPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->cleanup();
            throw new RuntimeException('Failed to create output XLSX zip archive.');
        }

        try {
            $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
            $zip->addFromString('_rels/.rels', self::rootRelsXml());
            $zip->addFromString('xl/workbook.xml', self::workbookXml($this->sheetTitle));
            $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
            $zip->addFromString('xl/styles.xml', self::stylesXml());
            $zip->addFile($this->sheetTmpPath, 'xl/worksheets/sheet1.xml');
            $zip->close();
        } finally {
            $this->cleanup();
        }
    }

    public function abort(): void {
        $this->closed = true;
        $this->cleanup();
    }

    private function cleanup(): void {
        nhSafeUnlink($this->sheetTmpPath);
    }

    /**
     * @param array<int, string> $cells
     */
    private function writeRowInternal(array $cells, bool $isHeader): void {
        $r = $this->rowIndex++;
        $this->xml->startElement('row');
        $this->xml->writeAttribute('r', (string)$r);
        foreach ($cells as $colIdx => $rawVal) {
            $safe = $isHeader ? preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$rawVal) : SpreadsheetXlsxService::sanitizeCellString($rawVal);
            if ($safe === '') {
                continue;
            }
            $coord = SpreadsheetXlsxService::indexToColRef((int)$colIdx) . $r;
            $this->xml->startElement('c');
            $this->xml->writeAttribute('r', $coord);
            $this->xml->writeAttribute('t', 'inlineStr');
            if ($isHeader) {
                $this->xml->writeAttribute('s', '1');
            }
            $this->xml->startElement('is');
            $this->xml->startElement('t');
            $this->xml->writeAttribute('xml:space', 'preserve');
            $this->xml->text((string)$safe);
            $this->xml->endElement(); // t
            $this->xml->endElement(); // is
            $this->xml->endElement(); // c
        }
        $this->xml->endElement(); // row
    }

    private static function contentTypesXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetTitle): string {
        $escaped = htmlspecialchars($sheetTitle, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }
}
