<?php
/**
 * NexHire - Document Parsing Service
 * High-fidelity text extraction from PDF and DOCX files with native stream layout reconstruction and CMap /ToUnicode support.
 */

class DocumentParserService {
    /**
     * Convert integer character code to UTF-8 string
     */
    public static function codeToUtf8(int $num): string {
        if ($num < 128) return chr($num);
        if ($num < 2048) return chr(($num >> 6) + 192) . chr(($num & 63) + 128);
        if ($num < 65536) return chr(($num >> 12) + 224) . chr((($num >> 6) & 63) + 128) . chr(($num & 63) + 128);
        if ($num < 2097152) return chr(($num >> 18) + 240) . chr((($num >> 12) & 63) + 128) . chr((($num >> 6) & 63) + 128) . chr(($num & 63) + 128);
        return '';
    }

    /**
     * Check whether extracted text appears readable rather than binary/CID-shifted garbage.
     */
    private static function isNonGarbageText(string $text): bool {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return false;
        }
        if (class_exists('ResumeParserService', false)) {
            return !ResumeParserService::isGarbageText($trimmed);
        }
        if (preg_match('/[\x{0900}-\x{097F}]/u', $trimmed)) {
            return true;
        }
        $totalLen = strlen($trimmed);
        $alphanumericCount = preg_match_all('/[a-zA-Z0-9]/', $trimmed);
        if (($alphanumericCount / $totalLen) < 0.40) {
            return false;
        }
        if ($totalLen > 150) {
            $textLower = strtolower($trimmed);
            $commonWords = ['and', 'for', 'with', 'from', 'education', 'experience', 'skills', 'projects', 'summary', 'the', 'that'];
            $wordCount = 0;
            foreach ($commonWords as $word) {
                if (str_contains($textLower, $word)) {
                    $wordCount++;
                }
            }
            if ($wordCount < 2) {
                return false;
            }
        }
        return true;
    }

    /**
     * Extract text from PDF using multi-strategy layout preservation
     */
    public static function pdfToText(string $filename): string {
        $pdftotextOut = "";
        
        // Strategy 1: pdftotext CLI (Layout Preserved) - guarded against disabled functions in shared hosting
        $disabledFns = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        if (function_exists('exec') && !in_array('exec', $disabledFns, true)) {
            $output = [];
            $returnVar = -1;
            $escaped = escapeshellarg($filename);
            $execErr = null;
            if (function_exists('nhStreamCall')) {
                nhStreamCall(static function () use ($escaped, &$output, &$returnVar): void {
                    exec("pdftotext -layout {$escaped} -", $output, $returnVar);
                }, $execErr);
            } else {
                exec("pdftotext -layout {$escaped} -", $output, $returnVar);
            }
            if ($returnVar === 0 && !empty($output)) {
                $pdftotextOut = implode("\n", $output);
            }
        }
        
        // Strategy 2: Enhanced Native Stream Parser with CMap /ToUnicode support
        // Always run when pdftotext is empty or potentially clipped (e.g. single-line MediaBox overflow)
        $streamText = "";
        {
            $content = function_exists('nhReadFile') ? nhReadFile($filename) : (is_readable($filename) ? file_get_contents($filename) : false);
            if ($content) {
                $cmap = [];
                $pos = 0;
                
                // First phase: Extract all /ToUnicode CMaps from PDF content
                while (($start = strpos($content, "stream", $pos)) !== false) {
                    $streamDataStart = $start + 6;
                    if (substr($content, $streamDataStart, 2) === "\r\n") {
                        $streamDataStart += 2;
                    } elseif (substr($content, $streamDataStart, 1) === "\n") {
                        $streamDataStart += 1;
                    }
                    $end = strpos($content, "endstream", $streamDataStart);
                    if ($end === false) break;
                    
                    $streamData = substr($content, $streamDataStart, $end - $streamDataStart);
                    $decompressed = function_exists('nhStreamCall') ? nhStreamCall(static fn () => gzuncompress($streamData), $_) : @gzuncompress($streamData);
                    if ($decompressed === false) {
                        $decompressed = function_exists('nhStreamCall') ? nhStreamCall(static fn () => gzinflate(substr($streamData, 2)), $_) : @gzinflate(substr($streamData, 2));
                    }
                    
                    if ($decompressed !== false && strpos($decompressed, "begincmap") !== false) {
                        // Parse bfchar entries
                        if (preg_match_all("/beginbfchar(.*?)endbfchar/s", $decompressed, $bfcharBlocks)) {
                            foreach ($bfcharBlocks[1] as $block) {
                                preg_match_all("/<([a-fA-F0-9]+)>\s+<([a-fA-F0-9]+)>/i", $block, $matches, PREG_SET_ORDER);
                                foreach ($matches as $m) {
                                    $src = strtolower($m[1]);
                                    $dst = $m[2];
                                    $unicodeStr = "";
                                    for ($j = 0; $j < strlen($dst); $j += 4) {
                                        $code = hexdec(substr($dst, $j, 4));
                                        $unicodeStr .= self::codeToUtf8($code);
                                    }
                                    $cmap[$src] = $unicodeStr;
                                }
                            }
                        }
                        
                        // Parse bfrange entries
                        if (preg_match_all("/beginbfrange(.*?)endbfrange/s", $decompressed, $bfrangeBlocks)) {
                            foreach ($bfrangeBlocks[1] as $block) {
                                preg_match_all("/<([a-fA-F0-9]+)>\s+<([a-fA-F0-9]+)>\s+<([a-fA-F0-9]+)>/i", $block, $matchesA, PREG_SET_ORDER);
                                foreach ($matchesA as $m) {
                                    $startHex = $m[1];
                                    $endHex = $m[2];
                                    $startUni = $m[3];
                                    
                                    $startVal = hexdec($startHex);
                                    $endVal = hexdec($endHex);
                                    $uniVal = hexdec($startUni);
                                    $len = strlen($startHex);
                                    
                                    for ($val = $startVal; $val <= $endVal; $val++) {
                                        $currHex = str_pad(dechex($val), $len, '0', STR_PAD_LEFT);
                                        $currUni = $uniVal + ($val - $startVal);
                                        $cmap[strtolower($currHex)] = self::codeToUtf8($currUni);
                                    }
                                }
                                
                                preg_match_all("/<([a-fA-F0-9]+)>\s+<([a-fA-F0-9]+)>\s+\[([^\]]+)\]/i", $block, $matchesB, PREG_SET_ORDER);
                                foreach ($matchesB as $m) {
                                    $startHex = $m[1];
                                    $endHex = $m[2];
                                    $list = trim($m[3]);
                                    
                                    preg_match_all("/<([a-fA-F0-9]+)>/i", $list, $listItems);
                                    $items = $listItems[1];
                                    
                                    $startVal = hexdec($startHex);
                                    $endVal = hexdec($endHex);
                                    $len = strlen($startHex);
                                    
                                    for ($val = $startVal; $val <= $endVal; $val++) {
                                        $idx = $val - $startVal;
                                        if (isset($items[$idx])) {
                                            $dst = $items[$idx];
                                            $unicodeStr = "";
                                            for ($j = 0; $j < strlen($dst); $j += 4) {
                                                $code = hexdec(substr($dst, $j, 4));
                                                $unicodeStr .= self::codeToUtf8($code);
                                            }
                                            $currHex = str_pad(dechex($val), $len, '0', STR_PAD_LEFT);
                                            $cmap[strtolower($currHex)] = $unicodeStr;
                                        }
                                    }
                                }
                            }
                        }
                    }
                    $pos = $end + 9;
                }
                
                // Helper closure to decode string inside Tj/TJ
                $decodePdfString = function(string $item) use ($cmap): string {
                    if (substr($item, 0, 1) === '(' && substr($item, -1) === ')') {
                        return substr($item, 1, -1);
                    } elseif (substr($item, 0, 1) === '<' && substr($item, -1) === '>') {
                        $hex = substr($item, 1, -1);
                        $hexClean = preg_replace('/\s+/', '', $hex);
                        $resText = "";
                        for ($j = 0; $j < strlen($hexClean); $j += 4) {
                            $charHex = strtolower(substr($hexClean, $j, 4));
                            if (isset($cmap[$charHex])) {
                                $resText .= $cmap[$charHex];
                            } else {
                                $charHex2 = strtolower(substr($hexClean, $j, 2));
                                if (isset($cmap[$charHex2])) {
                                    $resText .= $cmap[$charHex2];
                                    $j -= 2;
                                } else {
                                    $resText .= pack("H*", substr($hexClean, $j, 4));
                                }
                            }
                        }
                        return $resText;
                    }
                    return "";
                };
                
                // Second phase: Process streams one-by-one
                $pos = 0;
                $parsedText = "";
                while (($start = strpos($content, "stream", $pos)) !== false) {
                    $streamDataStart = $start + 6;
                    if (substr($content, $streamDataStart, 2) === "\r\n") {
                        $streamDataStart += 2;
                    } elseif (substr($content, $streamDataStart, 1) === "\n") {
                        $streamDataStart += 1;
                    }
                    
                    $end = strpos($content, "endstream", $streamDataStart);
                    if ($end === false) break;
                    
                    $streamData = substr($content, $streamDataStart, $end - $streamDataStart);
                    
                    $dictStart = max(0, $start - 150);
                    $dict = substr($content, $dictStart, $start - $dictStart);
                    
                    $decompressed = false;
                    if (strpos($dict, "/FlateDecode") !== false) {
                        $decompressed = function_exists('nhStreamCall') ? nhStreamCall(static fn () => gzuncompress($streamData), $_) : @gzuncompress($streamData);
                        if ($decompressed === false) {
                            $decompressed = function_exists('nhStreamCall') ? nhStreamCall(static fn () => gzinflate(substr($streamData, 2)), $_) : @gzinflate(substr($streamData, 2));
                        }
                    } else {
                        $decompressed = $streamData;
                    }
                    
                    if ($decompressed !== false) {
                        $blocks = [];
                        
                        if (preg_match_all("/BT(.*?)ET/s", $decompressed, $m)) {
                            foreach ($m[1] as $textBlock) {
                                preg_match_all("/\((?:[^()\\\]|\\.)*\)|<[a-fA-F0-9\s]+>|\[|\]|-?(?:\d+\.\d+|\.\d+|\d+)|[a-zA-Z*'\"]+/", $textBlock, $tokens);
                                $tokens = $tokens[0];
                                
                                $cx = 0.0;
                                $cy = 0.0;
                                $numBuffer = [];
                                $fontSize = 12.0;
                                
                                $inArray = false;
                                $arrayContent = [];
                                $arrayStartX = 0.0;
                                $arrayStartY = 0.0;
                                
                                for ($i = 0; $i < count($tokens); $i++) {
                                    $token = $tokens[$i];
                                    
                                    if (is_numeric($token)) {
                                        $numBuffer[] = floatval($token);
                                        if (count($numBuffer) > 6) {
                                            array_shift($numBuffer);
                                        }
                                    }
                                    
                                    if ($token === '[') {
                                        $inArray = true;
                                        $arrayContent = [];
                                        $arrayStartX = $cx;
                                        $arrayStartY = $cy;
                                    } elseif ($token === ']') {
                                        $inArray = false;
                                    } elseif ($inArray) {
                                        if (substr($token, 0, 1) === '(' || substr($token, 0, 1) === '<') {
                                            $arrayContent[] = $token;
                                        } elseif (is_numeric($token)) {
                                            $offset = floatval($token);
                                            if ($offset <= -150) {
                                                $arrayContent[] = " ";
                                            }
                                        }
                                    } elseif ($token === 'TJ') {
                                        $jointText = "";
                                        foreach ($arrayContent as $item) {
                                            if ($item === " ") {
                                                $jointText .= " ";
                                            } else {
                                                $jointText .= $decodePdfString($item);
                                            }
                                        }
                                        if (!empty(trim($jointText))) {
                                            $blocks[] = [
                                                'text' => $jointText,
                                                'x' => $arrayStartX,
                                                'y' => $arrayStartY,
                                                'font_size' => $fontSize
                                            ];
                                        }
                                    } elseif ($token === 'Tj' || $token === "'") {
                                        $prev = isset($tokens[$i - 1]) ? $tokens[$i - 1] : '';
                                        $decoded = $decodePdfString($prev);
                                        if (!empty(trim($decoded))) {
                                            $blocks[] = [
                                                'text' => $decoded,
                                                'x' => $cx,
                                                'y' => $cy,
                                                'font_size' => $fontSize
                                            ];
                                        }
                                        if ($token === "'") {
                                            $cy -= 12.0;
                                        }
                                    } elseif ($token === '"') {
                                        $prev = isset($tokens[$i - 1]) ? $tokens[$i - 1] : '';
                                        $decoded = $decodePdfString($prev);
                                        if (!empty(trim($decoded))) {
                                            $blocks[] = [
                                                'text' => $decoded,
                                                'x' => $cx,
                                                'y' => $cy,
                                                'font_size' => $fontSize
                                            ];
                                        }
                                        $cy -= 12.0;
                                    } elseif ($token === 'Td' || $token === 'TD') {
                                        $dy = array_pop($numBuffer) ?? 0.0;
                                        $dx = array_pop($numBuffer) ?? 0.0;
                                        $cx += $dx;
                                        $cy += $dy;
                                    } elseif ($token === 'Tm') {
                                        $f = array_pop($numBuffer) ?? 0.0;
                                        $e = array_pop($numBuffer) ?? 0.0;
                                        array_pop($numBuffer); array_pop($numBuffer); array_pop($numBuffer); array_pop($numBuffer);
                                        $cx = $e;
                                        $cy = $f;
                                    } elseif ($token === 'Tf') {
                                        $fontSize = array_pop($numBuffer) ?? 12.0;
                                    } elseif ($token === 'T*') {
                                        $cy -= 12.0;
                                    } elseif (in_array($token, ['Tc', 'Tw', 'Tz', 'TL', 'Ts', 'Tr'])) {
                                        array_pop($numBuffer);
                                    } elseif (in_array($token, ['g', 'G'])) {
                                        array_pop($numBuffer);
                                    } elseif (in_array($token, ['rg', 'RG'])) {
                                        array_pop($numBuffer); array_pop($numBuffer); array_pop($numBuffer);
                                    } elseif (in_array($token, ['k', 'K'])) {
                                        array_pop($numBuffer); array_pop($numBuffer); array_pop($numBuffer); array_pop($numBuffer);
                                    }
                                }
                            }
                        }
                        
                        if (!empty($blocks)) {
                            $sortAscending = true;
                            if (count($blocks) > 4) {
                                $firstChunkCount = max(1, intval(count($blocks) * 0.25));
                                $lastChunkCount = max(1, intval(count($blocks) * 0.25));
                                
                                $firstYSum = 0;
                                for ($i = 0; $i < $firstChunkCount; $i++) {
                                    $firstYSum += $blocks[$i]['y'];
                                }
                                $avgFirstY = $firstYSum / $firstChunkCount;
                                
                                $lastYSum = 0;
                                $totalCount = count($blocks);
                                for ($i = $totalCount - $lastChunkCount; $i < $totalCount; $i++) {
                                    $lastYSum += $blocks[$i]['y'];
                                }
                                $avgLastY = $lastYSum / $lastChunkCount;
                                
                                if ($avgFirstY > $avgLastY) {
                                    $sortAscending = false;
                                }
                            }
                            
                            usort($blocks, function($a, $b) use ($sortAscending) {
                                if (abs($a['y'] - $b['y']) < 8) {
                                    return $a['x'] <=> $b['x'];
                                }
                                return $sortAscending ? ($a['y'] <=> $b['y']) : ($b['y'] <=> $a['y']);
                            });
                            
                            $lastY = null;
                            $lastX = null;
                            $lastText = "";
                            $lastFontSize = 12.0;
                            $streamText = "";
                            foreach ($blocks as $b) {
                                if ($lastY === null) {
                                    $streamText .= $b['text'];
                                } else {
                                    if (abs($b['y'] - $lastY) >= 8) {
                                        $streamText .= "\n" . $b['text'];
                                    } else {
                                        $estimatedWidth = strlen($lastText) * 0.5 * $lastFontSize;
                                        $gap = $b['x'] - ($lastX + $estimatedWidth);
                                        $spaceThreshold = 0.3 * $lastFontSize;
                                        
                                        $needsSpace = false;
                                        if (str_starts_with($b['text'], ' ') || str_ends_with($lastText, ' ')) {
                                            $needsSpace = false;
                                        } elseif ($gap > $spaceThreshold) {
                                            $needsSpace = true;
                                        }
                                        
                                        if ($needsSpace) {
                                            $streamText .= " " . $b['text'];
                                        } else {
                                            $streamText .= $b['text'];
                                        }
                                    }
                                }
                                $lastY = $b['y'];
                                $lastX = $b['x'];
                                $lastText = $b['text'];
                                $lastFontSize = $b['font_size'];
                            }
                            $parsedText .= $streamText . "\n\n";
                        }
                    }
                    $pos = $end + 9;
                }
                
                $parsedText = str_replace(
                    array('\\(', '\\)', '\\\\', '\\n', '\\r', '\\t'),
                    array('(', ')', '\\', "\n", "\r", "\t"),
                    $parsedText
                );
                
                $parsedText = preg_replace('/[ \t]+/', ' ', $parsedText);
                $parsedText = preg_replace('/[\r\n]+/', "\n", $parsedText);
                $parsedText = trim($parsedText);
                
                $oldText = "";
                while ($parsedText !== $oldText) {
                    $oldText = $parsedText;
                    $parsedText = preg_replace('/(?<=^|\s)([a-zA-Z0-9,.:;()|#+\-])\s(?=[a-zA-Z0-9,.:;()|#+\-](?:\s|$))/i', '$1', $parsedText);
                }
                
                $streamText = $parsedText;
            }
        }

        $pdftotextNormLen = strlen((string)preg_replace('/\s+/', ' ', trim($pdftotextOut)));
        $streamNormLen = strlen((string)preg_replace('/\s+/', ' ', trim($streamText)));
        if ($pdftotextNormLen === 0) {
            $text = $streamText;
        } elseif ($streamNormLen > $pdftotextNormLen && self::isNonGarbageText($streamText)) {
            $text = $streamText;
        } else {
            $text = $pdftotextOut;
        }
        
        // Strategy 3: Gemini OCR Fallback (for scanned or zero-extracted text PDFs)
        if (empty(trim($text)) || strlen(trim($text)) < 150) {
            $geminiKey = function_exists('getSetting') ? getSetting('gemini_api_key') : '';
            if (empty($geminiKey) && defined('GEMINI_API_KEY')) {
                $geminiKey = GEMINI_API_KEY;
            }
            if (!empty($geminiKey)) {
                $contentBytes = function_exists('nhReadFile') ? nhReadFile($filename) : (is_readable($filename) ? file_get_contents($filename) : false);
                if ($contentBytes) {
                    $base64Data = base64_encode($contentBytes);
                    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent";
                    
                    $data = [
                        'contents' => [
                            [
                                'parts' => [
                                    [
                                        'inlineData' => [
                                            'mimeType' => 'application/pdf',
                                            'data' => $base64Data
                                        ]
                                    ],
                                    [
                                        'text' => "Please extract all text content from this PDF resume/document. Extract it with high accuracy, preserving sections, formatting, and structural headings exactly as they are. Do not add any commentary."
                                    ]
                                ]
                            ]
                        ],
                        'generationConfig' => [
                            'temperature' => 0.1,
                            'maxOutputTokens' => 2048
                        ]
                    ];
                    
                    $options = [
                        'http' => [
                            'header'  => "Content-Type: application/json\r\n" . "x-goog-api-key: " . $geminiKey . "\r\n",
                            'method'  => 'POST',
                            'content' => json_encode($data),
                            'ignore_errors' => true,
                            'timeout' => 15
                        ]
                    ];
                    
                    try {
                        $context  = stream_context_create($options);
                        $httpErr = null;
                        $response = function_exists('nhStreamCall')
                            ? nhStreamCall(static fn () => file_get_contents($url, false, $context), $httpErr)
                            : file_get_contents($url, false, $context);
                        if ($response === false && $httpErr !== null) {
                            error_log("[DocumentParserService] Gemini API request failed: {$httpErr}");
                        }
                        if ($response !== false) {
                            $resData = json_decode($response, true);
                            if (isset($resData['candidates'][0]['content']['parts'][0]['text'])) {
                                $reply = trim($resData['candidates'][0]['content']['parts'][0]['text']);
                                if (!empty($reply)) {
                                    $text = $reply;
                                }
                            }
                        }
                    } catch (Exception $e) {
                        error_log("DocumentParserService: Gemini OCR call exception: " . $e->getMessage());
                    }
                }
            }
        }
        
        return $text;
    }

    /**
     * Extract text from DOCX archive
     */
    public static function docxToText(string $filename): string {
        if (!class_exists('ZipArchive')) return "";
        $zip = new ZipArchive();
        if ($zip->open($filename) === true) {
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml) {
                $xml = str_replace(['</w:p>', '</w:tr>'], "\n", $xml);
                $text = strip_tags($xml);
                $text = preg_replace('/[ \t]+/', ' ', $text);
                $text = preg_replace('/[\r\n]+/', "\n", $text);
                return trim($text);
            }
        }
        return "";
    }
}
