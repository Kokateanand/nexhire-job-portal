<?php
/**
 * NexHire - Input Validator & Sanitizer Engine
 * Server-side type, length, allowed characters, and format validation for all user inputs.
 * Strictly enforces whitelisting, bounds lengths against buffer attacks, and strips null bytes.
 */

class Validator {
    private array $errors = [];
    private array $data;
    
    private static array $oldInput = [];
    private static array $validationErrors = [];
    private static bool $initialized = false;
    
    /**
     * Initialize request-local validation and old input arrays
     */
    public static function init(): void {
        if (self::$initialized) return;
        self::$oldInput = Session::get('_old_input', []);
        self::$validationErrors = Session::get('_validation_errors', []);
        
        // Remove from session so they act as flash data and don't persist
        Session::remove('_old_input');
        Session::remove('_validation_errors');
        
        self::$initialized = true;
    }
    
    public function __construct(array $data) {
        $this->data = $data;
    }
    
    /**
     * Static factory
     */
    public static function make(array $data): self {
        return new self($data);
    }

    // =========================================================================
    // 1. TYPE VALIDATION RULES
    // =========================================================================

    /**
     * Validate variable type strictly (rejects array injection on scalar inputs)
     * Allowed types: 'string', 'int', 'integer', 'float', 'numeric', 'bool', 'boolean', 'array', 'scalar'
     */
    public function type(string $field, string $expectedType, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $val = $this->data[$field];
        $valid = match(strtolower($expectedType)) {
            'string'  => is_string($val),
            'int', 'integer' => is_int($val) || (is_string($val) && filter_var($val, FILTER_VALIDATE_INT) !== false),
            'float'   => is_float($val) || (is_string($val) && filter_var($val, FILTER_VALIDATE_FLOAT) !== false),
            'numeric' => is_numeric($val),
            'bool', 'boolean' => is_bool($val) || in_array($val, [0, 1, '0', '1', 'true', 'false', 'yes', 'no', 'on'], true),
            'array'   => is_array($val),
            'scalar'  => is_scalar($val),
            default   => true,
        };

        if (!$valid) {
            $this->errors[$field][] = "{$label} must be of type {$expectedType}.";
        }
        return $this;
    }

    /**
     * Validate field is a scalar string (rejects arrays/objects), strips null bytes, and bounds length
     */
    public function string(string $field, string $label = '', int $min = 0, int $max = 10000): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $val = $this->data[$field];
        if (!is_string($val)) {
            $this->errors[$field][] = "{$label} must be a valid text string.";
            return $this;
        }

        if (str_contains($val, "\0")) {
            $this->errors[$field][] = "{$label} contains illegal null-byte characters.";
            return $this;
        }

        $len = mb_strlen(trim($val));
        if ($min > 0 && $len < $min) {
            $this->errors[$field][] = "{$label} must be at least {$min} characters.";
        }
        if ($max > 0 && $len > $max) {
            $this->errors[$field][] = "{$label} must not exceed {$max} characters.";
        }
        return $this;
    }

    /**
     * Validate field is an integer with optional min and max value range
     */
    public function integer(string $field, string $label = '', ?int $min = null, ?int $max = null): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field]) || $this->data[$field] === '') {
            return $this;
        }

        $val = $this->data[$field];
        if (is_array($val) || filter_var($val, FILTER_VALIDATE_INT) === false) {
            $this->errors[$field][] = "{$label} must be an integer.";
            return $this;
        }

        $intVal = (int)$val;
        if ($min !== null && $intVal < $min) {
            $this->errors[$field][] = "{$label} must be at least {$min}.";
        }
        if ($max !== null && $intVal > $max) {
            $this->errors[$field][] = "{$label} must not exceed {$max}.";
        }
        return $this;
    }

    /**
     * Validate field is a float/decimal number with optional min and max range
     */
    public function float(string $field, string $label = '', ?float $min = null, ?float $max = null): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field]) || $this->data[$field] === '') {
            return $this;
        }

        $val = $this->data[$field];
        if (is_array($val) || filter_var($val, FILTER_VALIDATE_FLOAT) === false) {
            $this->errors[$field][] = "{$label} must be a valid number.";
            return $this;
        }

        $floatVal = (float)$val;
        if ($min !== null && $floatVal < $min) {
            $this->errors[$field][] = "{$label} must be at least {$min}.";
        }
        if ($max !== null && $floatVal > $max) {
            $this->errors[$field][] = "{$label} must not exceed {$max}.";
        }
        return $this;
    }

    /**
     * Validate field is a valid boolean representation
     */
    public function boolean(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $val = $this->data[$field];
        if (is_array($val) || !in_array($val, [true, false, 1, 0, '1', '0', 'true', 'false', 'yes', 'no', 'on'], true)) {
            $this->errors[$field][] = "{$label} must be a boolean (true/false).";
        }
        return $this;
    }

    /**
     * Validate field is a native array with optional item count bounds
     */
    public function array(string $field, string $label = '', ?int $minCount = null, ?int $maxCount = null): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $val = $this->data[$field];
        if (!is_array($val)) {
            $this->errors[$field][] = "{$label} must be a list or array.";
            return $this;
        }

        $count = count($val);
        if ($minCount !== null && $count < $minCount) {
            $this->errors[$field][] = "{$label} must contain at least {$minCount} items.";
        }
        if ($maxCount !== null && $count > $maxCount) {
            $this->errors[$field][] = "{$label} must not contain more than {$maxCount} items.";
        }
        return $this;
    }

    // =========================================================================
    // 2. LENGTH & RANGE VALIDATION RULES
    // =========================================================================
    
    /**
     * Validate required field (supports strings, numbers, arrays)
     */
    public function required(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            $this->errors[$field][] = "{$label} is required.";
            return $this;
        }

        $val = $this->data[$field];
        if (is_array($val)) {
            if (empty($val)) {
                $this->errors[$field][] = "{$label} is required.";
            }
        } elseif (trim((string)$val) === '') {
            $this->errors[$field][] = "{$label} is required.";
        }
        return $this;
    }
    
    /**
     * Validate minimum string length
     */
    public function minLength(string $field, int $min, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        if ($val !== '' && mb_strlen($val) < $min) {
            $this->errors[$field][] = "{$label} must be at least {$min} characters.";
        }
        return $this;
    }
    
    /**
     * Validate maximum string length (protects against buffer/memory overflow attacks)
     */
    public function maxLength(string $field, int $max, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        if ($val !== '' && mb_strlen($val) > $max) {
            $this->errors[$field][] = "{$label} must not exceed {$max} characters.";
        }
        return $this;
    }

    /**
     * Validate string length is between min and max inclusive
     */
    public function between(string $field, int $min, int $max, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        $len = mb_strlen($val);
        if ($val !== '' && ($len < $min || $len > $max)) {
            $this->errors[$field][] = "{$label} must be between {$min} and {$max} characters.";
        }
        return $this;
    }

    /**
     * Validate exact character length
     */
    public function length(string $field, int $exactLength, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        if ($val !== '' && mb_strlen($val) !== $exactLength) {
            $this->errors[$field][] = "{$label} must be exactly {$exactLength} characters.";
        }
        return $this;
    }

    // =========================================================================
    // 3. ALLOWED CHARACTERS (WHITELIST) & FORMAT RULES
    // =========================================================================

    /**
     * Generic Allowed Characters Whitelist Validator
     * Validates that field string strictly matches the permitted whitelist regex.
     */
    public function allowedChars(string $field, string $regexPattern, string $label = '', string $example = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        if ($val !== '') {
            if (str_contains($val, "\0")) {
                $this->errors[$field][] = "{$label} contains illegal characters.";
                return $this;
            }
            if (!preg_match($regexPattern, $val)) {
                $msg = "{$label} contains invalid characters.";
                if ($example) {
                    $msg .= " (Allowed: {$example})";
                }
                $this->errors[$field][] = $msg;
            }
        }
        return $this;
    }

    /**
     * Validate Unicode / ASCII alphabetic characters only (including combining marks/diacritics/matras)
     */
    public function alpha(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        return $this->allowedChars($field, '/^[\p{L}\p{M}]+$/u', $label, 'letters only');
    }

    /**
     * Validate alphanumeric characters only (including Unicode combining marks/diacritics/matras)
     */
    public function alphaNum(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        return $this->allowedChars($field, '/^[\p{L}\p{M}\p{N}]+$/u', $label, 'letters and numbers only');
    }

    /**
     * Validate alphanumeric, dash, and underscore characters only (including Unicode combining marks/diacritics/matras)
     */
    public function alphaDash(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        return $this->allowedChars($field, '/^[\p{L}\p{M}\p{N}_\-]+$/u', $label, 'letters, numbers, hyphens and underscores');
    }

    /**
     * Validate SEO URL slug format (lowercase alphanumeric and hyphens)
     */
    public function slug(string $field, string $label = 'Slug'): self {
        return $this->allowedChars($field, '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $label, 'lowercase alphanumeric with single hyphens, e.g. software-engineer');
    }

    /**
     * Validate person or company name (letters, spaces, periods, hyphens, apostrophes, including Unicode marks/matras)
     * Prohibits script tags, angle brackets, control characters, and numbers if desired.
     */
    public function name(string $field, string $label = 'Name'): self {
        return $this->allowedChars($field, '/^[\p{L}\p{M}\s\.\'\-]+$/u', $label, 'letters, spaces, dots, hyphens, and apostrophes');
    }

    /**
     * Validate clean text: rejects non-printable ASCII control characters and null bytes
     */
    public function cleanText(string $field, string $label = 'Text', int $maxLength = 10000): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }

        $val = is_array($this->data[$field]) ? '' : (string)$this->data[$field];
        if (str_contains($val, "\0")) {
            $this->errors[$field][] = "{$label} contains illegal null characters.";
            return $this;
        }

        // Check for non-printable control characters except line feeds and tabs (\r, \n, \t)
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $val)) {
            $this->errors[$field][] = "{$label} contains illegal non-printable control characters.";
            return $this;
        }

        if (mb_strlen($val) > $maxLength) {
            $this->errors[$field][] = "{$label} exceeds maximum allowed length of {$maxLength} characters.";
        }
        return $this;
    }

    /**
     * Validate machine identifiers, tokens, and keys
     */
    public function identifier(string $field, string $label = 'Identifier', int $maxLength = 64): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        $this->maxLength($field, $maxLength, $label);
        return $this->allowedChars($field, '/^[a-zA-Z0-9_\-\.]+$/', $label, 'alphanumeric, dashes, underscores, and dots');
    }

    /**
     * Validate custom regular expression pattern
     */
    public function regex(string $field, string $pattern, string $label = '', string $customMessage = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!isset($this->data[$field])) {
            return $this;
        }
        $val = is_array($this->data[$field]) ? '' : trim((string)$this->data[$field]);
        if ($val !== '' && !preg_match($pattern, $val)) {
            $this->errors[$field][] = $customMessage ?: "{$label} format is invalid.";
        }
        return $this;
    }
    
    /**
     * Validate email format
     */
    public function email(string $field, string $label = 'Email'): self {
        $val = isset($this->data[$field]) && !is_array($this->data[$field]) ? trim((string)$this->data[$field]) : '';
        if ($val !== '' && (!filter_var($val, FILTER_VALIDATE_EMAIL) || mb_strlen($val) > 254 || str_contains($val, "\0"))) {
            $this->errors[$field][] = "{$label} must be a valid email address.";
        }
        return $this;
    }
    
    /**
     * Validate password strength and complexity
     */
    public function password(string $field, string $label = 'Password'): self {
        if (!empty($this->data[$field]) && is_string($this->data[$field])) {
            $val = $this->data[$field];
            if (mb_strlen($val) < 8) {
                $this->errors[$field][] = "{$label} must be at least 8 characters.";
            }
            if (!preg_match('/[A-Z]/', $val)) {
                $this->errors[$field][] = "{$label} must contain at least one uppercase letter.";
            }
            if (!preg_match('/[a-z]/', $val)) {
                $this->errors[$field][] = "{$label} must contain at least one lowercase letter.";
            }
            if (!preg_match('/[0-9]/', $val)) {
                $this->errors[$field][] = "{$label} must contain at least one number.";
            }
            if (!preg_match('/[\W_]/', $val)) {
                $this->errors[$field][] = "{$label} must contain at least one special character.";
            }

            // Check against commonly cracked / weak passwords
            $valLower = strtolower($val);
            $commonList = [
                'password', 'password123', 'admin123', '12345678', '123456789',
                'qwerty123', 'letmein123', 'welcome123', 'nexhire123', 'jobportal123',
                'p@ssword', 'p@ssw0rd', 'password@123', 'admin@123', 'admin@1234'
            ];
            if (in_array($valLower, $commonList, true)) {
                $this->errors[$field][] = "{$label} is too common and easily guessed. Please choose a more secure password.";
            }
        }
        return $this;
    }
    
    /**
     * Validate fields match (e.g., password confirmation)
     */
    public function matches(string $field1, string $field2, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field2));
        if (($this->data[$field1] ?? '') !== ($this->data[$field2] ?? '')) {
            $this->errors[$field2][] = "{$label} does not match.";
        }
        return $this;
    }
    
    /**
     * Validate mobile number (Indian format)
     */
    public function mobile(string $field, string $label = 'Mobile number'): self {
        if (!empty($this->data[$field])) {
            $val = is_array($this->data[$field]) ? '' : (string)$this->data[$field];
            $mobile = preg_replace('/[^0-9]/', '', $val);
            if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
                $this->errors[$field][] = "{$label} must be a valid 10-digit Indian mobile number.";
            }
        }
        return $this;
    }
    
    /**
     * Validate Pincode and its mapping to state, district, taluka, and village (offline JSON validator)
     */
    public function pincode(string $field, string $label = 'Pincode', string $prefix = ''): self {
        if (!empty($this->data[$field])) {
            $val = is_array($this->data[$field]) ? '' : (string)$this->data[$field];
            $pincode = preg_replace('/[^0-9]/', '', $val);
            if (!preg_match('/^[1-9]\d{5}$/', $pincode)) {
                $this->errors[$field][] = "{$label} must be a valid 6-digit pincode starting with 1-9.";
                return $this;
            }

            require_once dirname(__DIR__) . '/Core/LocationService.php';
            
            // Check existence
            $pinData = LocationService::resolvePincode($pincode);
            if (!$pinData) {
                return $this;
            }

            // Detect matching location fields (with optional prefix, e.g. "company_")
            $stateKey = $prefix . 'state_id';
            $districtKey = $prefix . 'district_id';
            $talukaKey = $prefix . 'taluka_id';
            $villageKey = $prefix . 'village_id';

            $stateId = (int)($this->data[$stateKey] ?? 0);
            $districtId = (int)($this->data[$districtKey] ?? 0);
            $talukaId = (int)($this->data[$talukaKey] ?? 0);
            $villageId = (int)($this->data[$villageKey] ?? 0);

            // If state or district is selected, verify they map correctly
            if ($stateId > 0 || $districtId > 0) {
                $errorMsg = LocationService::verifyLocationMapping($stateId, $districtId, $talukaId, $villageId, $pincode);
                if ($errorMsg) {
                    $this->errors[$field][] = $errorMsg;
                }
            }
        }
        return $this;
    }
    
    /**
     * Validate numeric value
     */
    public function numeric(string $field, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!empty($this->data[$field]) && !is_numeric($this->data[$field])) {
            $this->errors[$field][] = "{$label} must be a number.";
        }
        return $this;
    }
    
    /**
     * Validate value is in allowed list
     */
    public function in(string $field, array $allowed, string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (isset($this->data[$field]) && !in_array($this->data[$field], $allowed, true)) {
            $this->errors[$field][] = "{$label} has an invalid value.";
        }
        return $this;
    }
    
    /**
     * Validate date format
     */
    public function date(string $field, string $format = 'Y-m-d', string $label = ''): self {
        $label = $label ?: ucfirst(str_replace('_', ' ', $field));
        if (!empty($this->data[$field])) {
            $val = is_array($this->data[$field]) ? '' : (string)$this->data[$field];
            $d = DateTime::createFromFormat($format, $val);
            if (!$d || $d->format($format) !== $val) {
                $this->errors[$field][] = "{$label} must be a valid date in format {$format}.";
            }
        }
        return $this;
    }
    
    /**
     * Validate file upload
     */
    public function file(string $field, array $allowedTypes, int $maxSize, string $label = 'File'): self {
        if (isset($_FILES[$field]) && $_FILES[$field]['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES[$field];
            
            // Check MIME type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mimeType, $allowedTypes)) {
                $this->errors[$field][] = "{$label} type is not allowed.";
            }
            
            // Check size
            if ($file['size'] > $maxSize) {
                $sizeMB = round($maxSize / 1024 / 1024, 1);
                $this->errors[$field][] = "{$label} must not exceed {$sizeMB}MB.";
            }
        }
        return $this;
    }
    
    /**
     * Validate email is not from disposable/temporary provider
     */
    public function notDisposable(string $field, string $label = 'Email'): self {
        $email = isset($this->data[$field]) && !is_array($this->data[$field]) ? strtolower(trim((string)$this->data[$field])) : '';
        if ($email && str_contains($email, '@')) {
            $domain = substr(strrchr($email, "@"), 1);
            $disposableDomains = [
                'mailinator.com', 'tempmail.com', '10minutemail.com', 'guerrillamail.com',
                'yopmail.com', 'throwawaymail.com', 'trashmail.com', 'sharklasers.com',
                'dispostable.com', 'getairmail.com', 'temp-mail.org', 'fakeinbox.com',
                'tempail.com', 'mohmal.com', 'mytemp.email', 'disposablemail.com'
            ];
            if (in_array($domain, $disposableDomains, true)) {
                $this->errors[$field][] = "{$label} cannot be a disposable or temporary email address. Please use your official or business email.";
            }
        }
        return $this;
    }

    /**
     * Validate URL format (http/https only, strictly no javascript: or data: URIs)
     */
    public function url(string $field, string $label = 'URL'): self {
        $val = isset($this->data[$field]) && !is_array($this->data[$field]) ? trim((string)$this->data[$field]) : '';
        if ($val !== '') {
            $parsed = parse_url($val);
            if (!filter_var($val, FILTER_VALIDATE_URL) || empty($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'], true) || empty($parsed['host'])) {
                $this->errors[$field][] = "{$label} must be a valid website URL starting with http:// or https://.";
            }
        }
        return $this;
    }

    /**
     * Validate Indian Permanent Account Number (PAN) format
     */
    public function pan(string $field, string $label = 'PAN'): self {
        $val = isset($this->data[$field]) && !is_array($this->data[$field]) ? strtoupper(trim((string)$this->data[$field])) : '';
        if ($val !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $val)) {
            $this->errors[$field][] = "{$label} must be a valid 10-character Indian PAN (e.g. ABCDE1234F).";
        }
        return $this;
    }

    /**
     * Validate Indian Goods and Services Tax Identification Number (GSTIN) format
     */
    public function gst(string $field, string $label = 'GSTIN'): self {
        $val = isset($this->data[$field]) && !is_array($this->data[$field]) ? strtoupper(trim((string)$this->data[$field])) : '';
        if ($val !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $val)) {
            $this->errors[$field][] = "{$label} must be a valid 15-character GSTIN (e.g. 27ABCDE1234F1Z5).";
        }
        return $this;
    }

    /**
     * Custom validation rule
     */
    public function custom(string $field, callable $callback, string $message): self {
        $value = $this->data[$field] ?? null;
        if (!$callback($value, $this->data)) {
            $this->errors[$field][] = $message;
        }
        return $this;
    }

    /**
     * Attach a field-level validation error manually (e.g. duplicate email/mobile or policy error)
     */
    public function addError(string $field, string $message): self {
        $this->errors[$field][] = $message;
        return $this;
    }
    
    /**
     * Check if validation passed
     */
    public function passes(): bool {
        return empty($this->errors);
    }
    
    /**
     * Check if validation failed
     */
    public function fails(): bool {
        return !empty($this->errors);
    }
    
    /**
     * Get all errors
     */
    public function errors(): array {
        return $this->errors;
    }
    
    /**
     * Get first error for a field
     */
    public function firstError(string $field): string {
        return $this->errors[$field][0] ?? '';
    }
    
    /**
     * Get all errors as flat array
     */
    public function allErrors(): array {
        $flat = [];
        foreach ($this->errors as $fieldErrors) {
            foreach ($fieldErrors as $error) {
                $flat[] = $error;
            }
        }
        return $flat;
    }

    /**
     * Return safely sanitized array of data
     */
    public function validated(): array {
        $clean = [];
        foreach ($this->data as $k => $v) {
            if (isset($this->errors[$k])) {
                continue;
            }
            if (is_string($v)) {
                $clean[$k] = str_replace("\0", '', trim($v));
            } elseif (is_array($v)) {
                $clean[$k] = $v;
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    /**
     * Safely get a sanitized input field
     */
    public function safe(string $field, mixed $default = null): mixed {
        if (!isset($this->data[$field])) {
            return $default;
        }
        $val = $this->data[$field];
        if (is_string($val)) {
            return str_replace("\0", '', trim($val));
        }
        return $val;
    }
    
    /**
     * Store errors in session for display (sanitizing sensitive credentials)
     */
    public function flashErrors(): void {
        Session::set('_validation_errors', $this->errors);
        $safeData = [];
        $sensitivePattern = '/(password|passwd|confirm_password|password_confirmation|otp|token|secret|cvv|credit_card|card_number|card_num|card_pin|atm_pin|ssn|\bpin\b)/i';
        foreach ($this->data as $key => $value) {
            if (is_string($key) && preg_match($sensitivePattern, $key)) {
                continue;
            }
            $safeData[$key] = $value;
        }
        Session::set('_old_input', $safeData);
        
        // Ensure high-visibility error notification toast is active
        if (!Session::hasFlash('error') && !empty($this->errors)) {
            $first = $this->allErrors()[0] ?? 'Please correct the highlighted form errors.';
            Session::flash('error', $first);
        }
    }
    
    /**
     * Get old input from session
     */
    public static function old(string $field, mixed $default = ''): string {
        self::init();
        $value = self::$oldInput[$field] ?? ($default ?? '');
        if (!is_scalar($value)) {
            $value = '';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Get validation errors from session
     */
    public static function getSessionErrors(): array {
        self::init();
        return self::$validationErrors;
    }
    
    /**
     * Check if a field has error in session
     */
    public static function hasError(string $field): bool {
        self::init();
        return !empty(self::$validationErrors[$field]);
    }
    
    /**
     * Get field error from session
     */
    public static function getError(string $field): string {
        self::init();
        return self::$validationErrors[$field][0] ?? '';
    }
}
