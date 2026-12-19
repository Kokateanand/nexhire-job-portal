<?php
/**
 * NexHire - View & Presentation Helpers
 * UI formatting, currency, salary labels, date representation, and status badges.
 */

if (!function_exists('formatDate')) {
    function formatDate(string|int|null $date, ?string $format = null): string {
        if ($date === null || $date === '') {
            return '';
        }
        $ts = is_int($date) || ctype_digit((string)$date) ? (int)$date : strtotime((string)$date);
        if ($ts === false || $ts <= 0) {
            return (string)$date;
        }
        $fmt = $format;
        if ($fmt === null || $fmt === '') {
            $configured = function_exists('getSetting') ? trim((string)getSetting('date_format', 'd M Y')) : 'd M Y';
            $allowed = class_exists(\App\Core\SettingsRegistry::class)
                ? array_keys(\App\Core\SettingsRegistry::DATE_FORMATS)
                : ['d M Y', 'M d, Y', 'd/m/Y', 'm/d/Y', 'Y-m-d', 'j F Y'];
            $fmt = in_array($configured, $allowed, true) ? $configured : 'd M Y';
        }
        return date($fmt, $ts);
    }
}

if (!function_exists('formatTime')) {
    function formatTime(string|int|null $datetime, ?string $format = null): string {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = is_int($datetime) || ctype_digit((string)$datetime) ? (int)$datetime : strtotime((string)$datetime);
        if ($ts === false || $ts <= 0) {
            return (string)$datetime;
        }
        $fmt = $format;
        if ($fmt === null || $fmt === '') {
            $configured = function_exists('getSetting') ? trim((string)getSetting('time_format', 'g:i A')) : 'g:i A';
            $allowed = class_exists(\App\Core\SettingsRegistry::class)
                ? array_keys(\App\Core\SettingsRegistry::TIME_FORMATS)
                : ['g:i A', 'h:i A', 'H:i'];
            $fmt = in_array($configured, $allowed, true) ? $configured : 'g:i A';
        }
        return date($fmt, $ts);
    }
}

if (!function_exists('formatDateTime')) {
    function formatDateTime(string|int|null $datetime, ?string $dateFormat = null, ?string $timeFormat = null): string {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $ts = is_int($datetime) || ctype_digit((string)$datetime) ? (int)$datetime : strtotime((string)$datetime);
        if ($ts === false || $ts <= 0) {
            return (string)$datetime;
        }
        return formatDate($ts, $dateFormat) . ' ' . formatTime($ts, $timeFormat);
    }
}

if (!function_exists('timeAgo')) {
    function timeAgo(string|int|null $datetime): string {
        if ($datetime === null || $datetime === '') {
            return '';
        }
        $time = is_int($datetime) || ctype_digit((string)$datetime) ? (int)$datetime : strtotime((string)$datetime);
        if ($time === false || $time <= 0) return '';
        $diff = time() - $time;
        
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        if ($diff < 2592000) return floor($diff / 604800) . 'w ago';
        
        return formatDate($datetime);
    }
}

if (!function_exists('formatNumberForCurrencyLocale')) {
    function formatNumberForCurrencyLocale(float $absVal, int $decimals, ?string $locale = null): string {
        $loc = $locale ?: (function_exists('currencyLocale') ? currencyLocale() : 'en-IN');
        $dec = max(0, min(4, $decimals));
        $fixed = number_format($absVal, $dec, '.', '');
        [$intPart, $fracPart] = array_pad(explode('.', $fixed, 2), 2, '');

        $thousandsSep = ',';
        $decSep = '.';
        if (str_starts_with($loc, 'de-') || str_starts_with($loc, 'es-')) {
            $thousandsSep = '.';
            $decSep = ',';
        } elseif (str_starts_with($loc, 'fr-')) {
            $thousandsSep = ' ';
            $decSep = ',';
        }

        if ($loc === 'en-IN' && strlen($intPart) > 3) {
            $lastThree = substr($intPart, -3);
            $rest = substr($intPart, 0, -3);
            $restFormatted = implode(',', str_split(strrev($rest), 2));
            $intFormatted = strrev($restFormatted) . ',' . $lastThree;
        } else {
            $intFormatted = number_format((float)$intPart, 0, '.', $thousandsSep);
        }

        return $dec > 0 ? ($intFormatted . $decSep . $fracPart) : $intFormatted;
    }
}

if (!function_exists('applyCurrencySymbolPosition')) {
    function applyCurrencySymbolPosition(string $symbol, string $formattedNum, bool $isNegative = false): string {
        $pos = function_exists('getSetting') ? trim((string)getSetting('currency_position', 'before')) : 'before';
        $core = match ($pos) {
            'before_space' => trim($symbol) . ' ' . $formattedNum,
            'after'        => $formattedNum . trim($symbol),
            'after_space'  => $formattedNum . ' ' . trim($symbol),
            default        => $symbol . $formattedNum,
        };
        return ($isNegative ? '-' : '') . $core;
    }
}

if (!function_exists('formatCurrency')) {
    function formatCurrency(float|int|string|null $amount, ?int $decimals = null, ?string $currency = null): string {
        $val = (float) ($amount ?? 0);
        $isNeg = $val < 0;
        if ($decimals === null) {
            $cfgDec = function_exists('getSetting') ? trim((string)getSetting('currency_decimals', '2')) : '2';
            $decimals = ($cfgDec === '0') ? 0 : 2;
        }
        if ($currency !== null) {
            if (function_exists('currencySymbolFor')) {
                $symbol = currencySymbolFor($currency);
            } else {
                $symbol = match (strtoupper($currency)) {
                    'INR'   => '₹',
                    'USD'   => '$',
                    'EUR'   => '€',
                    'GBP'   => '£',
                    'AED'   => 'د.إ',
                    'SGD'   => 'S$',
                    'CAD'   => 'C$',
                    'AUD'   => 'A$',
                    'JPY'   => '¥',
                    default => $currency . ' ',
                };
            }
        } else {
            $symbol = function_exists('currencySymbol') ? currencySymbol() : '₹';
        }
        $num = formatNumberForCurrencyLocale(abs($val), $decimals);
        return applyCurrencySymbolPosition($symbol, $num, $isNeg);
    }
}

if (!function_exists('formatSalary')) {
    function formatSalary(?float $amount): string {
        if ($amount === null) return 'Not Disclosed';
        $sym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        $code = function_exists('currencyCode') ? currencyCode() : 'INR';
        if ($code === 'INR') {
            if ($amount >= 10000000) return applyCurrencySymbolPosition($sym, formatNumberForCurrencyLocale($amount / 10000000, 2) . ' Cr');
            if ($amount >= 100000) return applyCurrencySymbolPosition($sym, formatNumberForCurrencyLocale($amount / 100000, 2) . ' LPA');
        }
        return applyCurrencySymbolPosition($sym, formatNumberForCurrencyLocale((float)$amount, 0));
    }
}

if (!function_exists('formatSalaryRange')) {
    function formatSalaryRange(?float $min, ?float $max): string {
        if ($min === null && $max === null) return 'Not Disclosed';
        if ($min !== null && $max !== null) return formatSalary($min) . ' - ' . formatSalary($max);
        if ($min !== null) return formatSalary($min) . '+';
        return 'Up to ' . formatSalary($max);
    }
}

if (!function_exists('formatExperience')) {
    function formatExperience(?float $min, ?float $max): string {
        if ($min === null && $max === null) return 'Any';
        if ($min !== null && $max !== null) return $min . ' - ' . $max . ' years';
        if ($min !== null) return $min . '+ years';
        return '0 - ' . $max . ' years';
    }
}

if (!function_exists('slugify')) {
    function slugify(string $text): string {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text) ?? $text;
        if (function_exists('iconv')) {
            $trans = function_exists('nhStreamCall')
                ? nhStreamCall(static fn () => iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text), $_)
                : iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($trans)) {
                $text = $trans;
            }
        }
        $text = preg_replace('~[^-\w]+~', '', $text) ?? '';
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text) ?? '';
        $text = strtolower($text);
        return empty($text) ? 'n-a' : $text;
    }
}

if (!function_exists('truncate')) {
    function truncate(?string $text, int $length = 100, string $suffix = '...'): string {
        if ($text === null || $text === '') return '';
        if (mb_strlen($text) <= $length) return $text;
        return mb_substr($text, 0, $length) . $suffix;
    }
}

if (!function_exists('cleanSnippet')) {
    function cleanSnippet(?string $text, int $length = 160, string $suffix = '...'): string {
        if (empty($text)) return '';
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $decoded);
        $stripped = strip_tags($decoded);
        $stripped = preg_replace('/&lt;[^&gt;]+&gt;/i', '', $stripped);
        $stripped = preg_replace('/<[^>]+>/i', '', $stripped);
        $cleaned = preg_replace('/\s+/', ' ', trim($stripped));
        return truncate($cleaned, $length, $suffix);
    }
}

if (!function_exists('renderRichContent')) {
    function renderRichContent(?string $content): string {
        if (empty($content)) return '';
        if (function_exists('sanitizeHtml')) {
            return sanitizeHtml($content);
        }
        $decoded = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return nl2br(htmlspecialchars($decoded, ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('getInitials')) {
    function getInitials(string $name): string {
        $words = explode(' ', trim($name));
        $initials = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }
        return $initials;
    }
}

if (!function_exists('statusBadgeClass')) {
    function statusBadgeClass(string $status): string {
        return match ($status) {
            'applied'      => 'badge-info',
            'under_review' => 'badge-warning',
            'shortlisted'  => 'badge-primary',
            'interview'    => 'badge-purple',
            'offered'      => 'badge-teal',
            'selected'     => 'badge-success',
            'hired'        => 'badge-success',
            'joined'       => 'badge-success',
            'rejected'     => 'badge-danger',
            'withdrawn'    => 'badge-secondary',
            'active'       => 'badge-success',
            'expired'      => 'badge-danger',
            'draft'        => 'badge-secondary',
            'paused'       => 'badge-warning',
            'pending'      => 'badge-warning',
            default        => 'badge-secondary',
        };
    }
}

if (!function_exists('statusLabel')) {
    function statusLabel(string $status): string {
        return ucwords(str_replace('_', ' ', $status));
    }
}

if (!function_exists('component')) {
    /**
     * Render a modular UI component view partial
     *
     * @param string $name Component name (e.g. 'stat-card', 'dashboard-header', 'empty-state')
     * @param array $data Variables to extract into component scope
     * @param bool $return If true, returns HTML; if false, echoes directly
     * @return string
     */
    function component(string $name, array $data = [], bool $return = true): string {
        $cleanName = str_replace(['.', '/'], DIRECTORY_SEPARATOR, trim($name, '/\\'));
        $baseDir = dirname(__DIR__, 2) . '/Views';
        $file = $baseDir . '/components/' . $cleanName . '.php';

        if (!file_exists($file)) {
            // Also check snake_case vs kebab-case variation
            $altName = str_contains($cleanName, '-') ? str_replace('-', '_', $cleanName) : str_replace('_', '-', $cleanName);
            if (file_exists($baseDir . '/components/' . $altName . '.php')) {
                $file = $baseDir . '/components/' . $altName . '.php';
            } elseif (file_exists($baseDir . '/shared/' . $cleanName . '.php')) {
                $file = $baseDir . '/shared/' . $cleanName . '.php';
            } elseif (file_exists($baseDir . '/shared/' . $altName . '.php')) {
                $file = $baseDir . '/shared/' . $altName . '.php';
            } else {
                $msg = "<!-- Component [{$name}] not found -->";
                if ($return) return $msg;
                echo $msg;
                return '';
            }
        }

        extract($data, EXTR_SKIP);
        ob_start();
        include $file;
        $html = ob_get_clean();

        if ($return) {
            return $html;
        }
        echo $html;
        return '';
    }
}

if (!function_exists('renderComponent')) {
    /**
     * Alias for component with explicit string return
     */
    function renderComponent(string $name, array $data = []): string {
        return component($name, $data, true);
    }
}

if (!function_exists('state')) {
    /**
     * Retrieve a value from application state using dot notation
     */
    function state(string $key, mixed $default = null): mixed {
        if (class_exists('App\\Core\\StateManager')) {
            return \App\Core\StateManager::get($key, $default);
        }
        return $default;
    }
}

if (!function_exists('setState')) {
    /**
     * Store a value into application state
     */
    function setState(string $key, mixed $value): void {
        if (class_exists('App\\Core\\StateManager')) {
            \App\Core\StateManager::set($key, $value);
        }
    }
}

if (!function_exists('renderInitialStateScript')) {
    /**
     * Render the dehydrated state script for front-end store hydration
     */
    function renderInitialStateScript(): string {
        if (class_exists('App\\Core\\StateManager')) {
            return \App\Core\StateManager::renderHydrationScript();
        }
        return '';
    }
}

if (!function_exists('renderCriticalCssStyleTag')) {
    /**
     * Render the nonced inline critical CSS style element from critical.min.css/critical.css.
     */
    function renderCriticalCssStyleTag(): string {
        static $cachedCss = null;
        if ($cachedCss === null) {
            $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
            $critBase = defined('PUBLIC_PATH') ? PUBLIC_PATH : ($rootPath . '/public');
            $critMin = $critBase . '/css/critical.min.css';
            $critRaw = $critBase . '/css/critical.css';
            $critFile = is_file($critMin) ? $critMin : (is_file($critRaw) ? $critRaw : '');
            $cachedCss = $critFile !== ''
                ? (string)nhReadFile($critFile)
                : '.hiring-banner-section,main>section.section,.premium-job-card:nth-child(n+5){content-visibility:auto;contain-intrinsic-size:auto 480px}';
        }
        $nonce = function_exists('cspNonce') ? cspNonce() : '';
        return '<style id="critical-css" nonce="' . e($nonce) . '">' . $cachedCss . '</style>';
    }
}

if (!function_exists('resolveSecureDocumentParts')) {
    /**
     * Normalize stored document paths into validated (folder, filename, disk_path) parts
     */
    function resolveSecureDocumentParts(?string $rawPath, string $defaultFolder = 'owner'): ?array {
        $clean = str_replace('\\', '/', trim((string)$rawPath));
        if ($clean === '') {
            return null;
        }
        $clean = ltrim($clean, '/');
        foreach (['writable/uploads/documents/', 'writable/uploads/', 'documents/'] as $prefix) {
            if (str_starts_with($clean, $prefix)) {
                $clean = substr($clean, strlen($prefix));
            }
        }
        $parts = explode('/', $clean);
        $allowedFolders = ['owner', 'company', 'proofs', 'screenshots'];
        if (count($parts) >= 2 && in_array($parts[0], $allowedFolders, true)) {
            $folder = $parts[0];
        } else {
            $folder = in_array($defaultFolder, $allowedFolders, true) ? $defaultFolder : 'owner';
        }
        $filename = basename($clean);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }
        $root = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 3);
        if ($folder === 'screenshots') {
            $diskPath = $root . '/writable/uploads/screenshots/' . $filename;
        } elseif ($folder === 'proofs') {
            $diskPath = $root . '/writable/uploads/reports/proofs/' . $filename;
        } else {
            $diskPath = $root . '/writable/uploads/documents/' . $folder . '/' . $filename;
        }
        return [
            'folder'    => $folder,
            'filename'  => $filename,
            'disk_path' => $diskPath,
        ];
    }
}

if (!function_exists('secureDocumentUrl')) {
    /**
     * Build a canonical /secure-document/{folder}/{filename} URL without exposing storage prefixes
     */
    function secureDocumentUrl(?string $rawPath, string $defaultFolder = 'owner'): string {
        $parts = resolveSecureDocumentParts($rawPath, $defaultFolder);
        if (!$parts) {
            return '';
        }
        $rel = '/secure-document/' . rawurlencode($parts['folder']) . '/' . rawurlencode($parts['filename']);
        return function_exists('url') ? url($rel) : $rel;
    }
}

if (!function_exists('secureDocumentExists')) {
    /**
     * Verify whether a stored secure document exists on private disk storage
     */
    function secureDocumentExists(?string $rawPath, string $defaultFolder = 'owner'): bool {
        $parts = resolveSecureDocumentParts($rawPath, $defaultFolder);
        return $parts !== null && is_file($parts['disk_path']);
    }
}
