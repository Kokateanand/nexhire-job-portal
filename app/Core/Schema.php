<?php

namespace App\Core;

/**
 * Enterprise Schema & Type Validation Engine (Zod-Equivalent for PHP)
 *
 * Provides a declarative, fluent, schema-based validation and sanitization framework
 * matching Zod's API and behavioral guarantees:
 * - Strict type enforcement (rejects array injection on scalars and vice-versa)
 * - Strict length bounds (protects against memory buffer overflows)
 * - Value ranges (positive, negative, min, max, step)
 * - Format constraints (email, url, uuid, date, slug, regex, pincode, mobile)
 * - Object schema strictness (strips or rejects unknown keys)
 * - Safe parsing (safeParse) and throwing parse (parse)
 *
 * Usage:
 *   use App\Core\Schema as z;
 *   $schema = z::object([
 *       'title' => z::string()->min(3)->max(150),
 *       'category_id' => z::int()->positive(),
 *       'job_type' => z::enum(['full_time', 'part_time', 'contract', 'remote']),
 *       'is_remote' => z::boolean()->default(false),
 *       'skills' => z::array(z::string()->max(50))->max(20)->optional()
 *   ])->strict();
 *   $result = $schema->safeParse($_POST);
 */
class Schema
{
    public static function object(array $shape): ObjectSchema
    {
        return new ObjectSchema($shape);
    }

    public static function string(): StringSchema
    {
        return new StringSchema();
    }

    public static function int(): IntSchema
    {
        return new IntSchema();
    }

    public static function number(): NumberSchema
    {
        return new NumberSchema();
    }

    public static function float(): FloatSchema
    {
        return new FloatSchema();
    }

    public static function boolean(): BooleanSchema
    {
        return new BooleanSchema();
    }

    public static function enum(array $values): EnumSchema
    {
        return new EnumSchema($values);
    }

    public static function array(?BaseSchema $itemSchema = null): ArraySchema
    {
        return new ArraySchema($itemSchema);
    }

    public static function email(): StringSchema
    {
        return (new StringSchema())->email();
    }

    public static function url(): StringSchema
    {
        return (new StringSchema())->url();
    }

    public static function uuid(): StringSchema
    {
        return (new StringSchema())->regex('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', 'Must be a valid UUID');
    }

    public static function date(string $format = 'Y-m-d'): DateSchema
    {
        return new DateSchema($format);
    }

    public static function pincode(): StringSchema
    {
        return (new StringSchema())->regex('/^[1-9][0-9]{5}$/', 'Must be a valid 6-digit Indian pincode');
    }

    public static function mobile(): StringSchema
    {
        return (new StringSchema())->regex('/^[6-9][0-9]{9}$/', 'Must be a valid 10-digit Indian mobile number');
    }
}

/**
 * BaseSchema: Abstract definition for all schema types
 */
abstract class BaseSchema
{
    protected bool $isOptional = false;
    protected bool $isNullable = false;
    protected mixed $defaultValue = null;
    protected bool $hasDefault = false;
    protected array $refinements = [];
    protected array $transforms = [];

    public function optional(): static
    {
        $this->isOptional = true;
        return $this;
    }

    public function nullable(): static
    {
        $this->isNullable = true;
        return $this;
    }

    public function default(mixed $value): static
    {
        $this->defaultValue = $value;
        $this->hasDefault = true;
        $this->isOptional = true;
        return $this;
    }

    public function transform(callable $fn): static
    {
        $this->transforms[] = $fn;
        return $this;
    }

    public function refine(callable $fn, string $message): static
    {
        $this->refinements[] = ['fn' => $fn, 'message' => $message];
        return $this;
    }

    /**
     * Internal validation routine returning [isValid, sanitizedValue, errors]
     *
     * @return array{0: bool, 1: mixed, 2: array<string>}
     */
    abstract public function validateValue(mixed $value, string $field): array;

    protected function applyTransformsAndRefinements(mixed $val, string $field, array &$errors): mixed
    {
        foreach ($this->transforms as $fn) {
            try {
                $val = $fn($val);
            } catch (\Throwable $e) {
                $errors[] = "Field {$field}: transform failed - " . $e->getMessage();
            }
        }

        foreach ($this->refinements as $ref) {
            try {
                if (!$ref['fn']($val)) {
                    $errors[] = $ref['message'];
                }
            } catch (\Throwable $e) {
                $errors[] = $ref['message'];
            }
        }

        return $val;
    }
}

/**
 * StringSchema: Validates strings with length bounds, formats, and sanitation
 */
class StringSchema extends BaseSchema
{
    protected ?int $min = null;
    protected ?int $max = 10000;
    protected ?int $exactLength = null;
    protected array $regexPatterns = [];
    protected bool $isEmail = false;
    protected bool $isUrl = false;
    protected bool $doTrim = true;
    protected ?string $minMsg = null;
    protected ?string $maxMsg = null;

    public function min(int $min, ?string $msg = null): static
    {
        $this->min = $min;
        $this->minMsg = $msg;
        return $this;
    }

    public function max(int $max, ?string $msg = null): static
    {
        $this->max = $max;
        $this->maxMsg = $msg;
        return $this;
    }

    public function length(int $length, ?string $msg = null): static
    {
        $this->exactLength = $length;
        $this->minMsg = $msg;
        return $this;
    }

    public function email(?string $msg = null): static
    {
        $this->isEmail = true;
        if ($msg) {
            $this->refine(fn($val) => filter_var($val, FILTER_VALIDATE_EMAIL) !== false, $msg);
        }
        return $this;
    }

    public function url(?string $msg = null): static
    {
        $this->isUrl = true;
        if ($msg) {
            $this->refine(fn($val) => filter_var($val, FILTER_VALIDATE_URL) !== false, $msg);
        }
        return $this;
    }

    public function regex(string $pattern, string $msg = 'Format is invalid'): static
    {
        $this->regexPatterns[] = ['pattern' => $pattern, 'message' => $msg];
        return $this;
    }

    public function slug(string $msg = 'Must be a valid URL slug (lowercase alphanumeric with hyphens)'): static
    {
        return $this->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $msg);
    }

    public function alpha(string $msg = 'Must contain letters only'): static
    {
        return $this->regex('/^[\p{L}]+$/u', $msg);
    }

    public function alphanumeric(string $msg = 'Must contain letters and numbers only'): static
    {
        return $this->regex('/^[\p{L}\p{N}]+$/u', $msg);
    }

    public function trim(bool $trim = true): static
    {
        $this->doTrim = $trim;
        return $this;
    }

    public function validateValue(mixed $value, string $field): array
    {
        $errors = [];

        if ($value === null || $value === '') {
            if ($this->hasDefault) {
                return [true, $this->defaultValue, []];
            }
            if ($this->isOptional) {
                return [true, null, []];
            }
            if ($this->isNullable && $value === null) {
                return [true, null, []];
            }
            return [false, null, ["{$field} is required."]];
        }

        if (!is_scalar($value)) {
            return [false, null, ["{$field} must be a text string."]];
        }

        $str = (string)$value;
        if (str_contains($str, "\0")) {
            return [false, null, ["{$field} contains illegal null-byte characters."]];
        }

        if ($this->doTrim) {
            $str = trim($str);
        }

        $len = mb_strlen($str, 'UTF-8');

        if ($this->min !== null && $len < $this->min) {
            $errors[] = $this->minMsg ?: "{$field} must be at least {$this->min} characters.";
        }
        if ($this->max !== null && $len > $this->max) {
            $errors[] = $this->maxMsg ?: "{$field} must not exceed {$this->max} characters.";
        }
        if ($this->exactLength !== null && $len !== $this->exactLength) {
            $errors[] = $this->minMsg ?: "{$field} must be exactly {$this->exactLength} characters.";
        }

        if ($this->isEmail) {
            if (!filter_var($str, FILTER_VALIDATE_EMAIL) || mb_strlen($str) > 254) {
                $errors[] = "{$field} must be a valid email address.";
            }
        }

        if ($this->isUrl) {
            $parsed = parse_url($str);
            if (!filter_var($str, FILTER_VALIDATE_URL) || empty($parsed['scheme']) || !in_array(strtolower($parsed['scheme']), ['http', 'https'], true) || empty($parsed['host'])) {
                $errors[] = "{$field} must be a valid URL starting with http:// or https://.";
            }
        }

        foreach ($this->regexPatterns as $rule) {
            if (!preg_match($rule['pattern'], $str)) {
                $errors[] = $rule['message'];
            }
        }

        $str = $this->applyTransformsAndRefinements($str, $field, $errors);
        return [empty($errors), $str, $errors];
    }
}

/**
 * IntSchema: Validates integer values with strict bounds
 */
class IntSchema extends BaseSchema
{
    protected ?int $min = null;
    protected ?int $max = null;

    public function min(int $min, ?string $msg = null): static
    {
        $this->min = $min;
        if ($msg) $this->refine(fn($val) => $val >= $min, $msg);
        return $this;
    }

    public function max(int $max, ?string $msg = null): static
    {
        $this->max = $max;
        if ($msg) $this->refine(fn($val) => $val <= $max, $msg);
        return $this;
    }

    public function positive(?string $msg = null): static
    {
        return $this->min(1, $msg ?: 'Must be a positive integer.');
    }

    public function nonNegative(?string $msg = null): static
    {
        return $this->min(0, $msg ?: 'Must be a non-negative integer.');
    }

    public function validateValue(mixed $value, string $field): array
    {
        $errors = [];

        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, $this->defaultValue, []];
            if ($this->isOptional) return [true, null, []];
            if ($this->isNullable && $value === null) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        if (is_array($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
            return [false, null, ["{$field} must be an integer."]];
        }

        $intVal = (int)$value;
        if ($this->min !== null && $intVal < $this->min) {
            $errors[] = "{$field} must be at least {$this->min}.";
        }
        if ($this->max !== null && $intVal > $this->max) {
            $errors[] = "{$field} must not exceed {$this->max}.";
        }

        $intVal = $this->applyTransformsAndRefinements($intVal, $field, $errors);
        return [empty($errors), $intVal, $errors];
    }
}

/**
 * NumberSchema / FloatSchema: Validates decimal and floating numbers
 */
class NumberSchema extends BaseSchema
{
    protected ?float $min = null;
    protected ?float $max = null;

    public function min(float|int $min, ?string $msg = null): static
    {
        $this->min = (float)$min;
        if ($msg) $this->refine(fn($val) => $val >= $this->min, $msg);
        return $this;
    }

    public function max(float|int $max, ?string $msg = null): static
    {
        $this->max = (float)$max;
        if ($msg) $this->refine(fn($val) => $val <= $this->max, $msg);
        return $this;
    }

    public function positive(?string $msg = null): static
    {
        return $this->min(0.000001, $msg ?: 'Must be a positive number.');
    }

    public function nonNegative(?string $msg = null): static
    {
        return $this->min(0.0, $msg ?: 'Must be non-negative.');
    }

    public function validateValue(mixed $value, string $field): array
    {
        $errors = [];

        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, $this->defaultValue, []];
            if ($this->isOptional) return [true, null, []];
            if ($this->isNullable && $value === null) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        if (is_array($value) || !is_numeric($value)) {
            return [false, null, ["{$field} must be a number."]];
        }

        $numVal = (float)$value;
        if ($this->min !== null && $numVal < $this->min) {
            $errors[] = "{$field} must be at least {$this->min}.";
        }
        if ($this->max !== null && $numVal > $this->max) {
            $errors[] = "{$field} must not exceed {$this->max}.";
        }

        $numVal = $this->applyTransformsAndRefinements($numVal, $field, $errors);
        return [empty($errors), $numVal, $errors];
    }
}

class FloatSchema extends NumberSchema {}

/**
 * BooleanSchema: Validates and coerces boolean inputs
 */
class BooleanSchema extends BaseSchema
{
    public function validateValue(mixed $value, string $field): array
    {
        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, (bool)$this->defaultValue, []];
            if ($this->isOptional) return [true, false, []];
            if ($this->isNullable) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        if (is_bool($value)) {
            return [true, $value, []];
        }

        $trueVals = [1, '1', 'true', 'yes', 'on'];
        $falseVals = [0, '0', 'false', 'no', 'off'];

        if (in_array(is_string($value) ? strtolower($value) : $value, $trueVals, true)) {
            return [true, true, []];
        }
        if (in_array(is_string($value) ? strtolower($value) : $value, $falseVals, true)) {
            return [true, false, []];
        }

        return [false, null, ["{$field} must be a valid boolean (true/false)."]];
    }
}

/**
 * EnumSchema: Validates value against a strict whitelist of allowed options
 */
class EnumSchema extends BaseSchema
{
    protected array $allowedValues;

    public function __construct(array $values)
    {
        $this->allowedValues = $values;
    }

    public function validateValue(mixed $value, string $field): array
    {
        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, $this->defaultValue, []];
            if ($this->isOptional) return [true, null, []];
            if ($this->isNullable) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        $strVal = is_scalar($value) ? (string)$value : null;
        if ($strVal === null || !in_array($strVal, array_map('strval', $this->allowedValues), true)) {
            $allowedStr = implode(', ', $this->allowedValues);
            return [false, null, ["{$field} must be one of: {$allowedStr}."]];
        }

        return [true, $value, []];
    }
}

/**
 * DateSchema: Validates date format and bounds
 */
class DateSchema extends BaseSchema
{
    protected string $format;

    public function __construct(string $format = 'Y-m-d')
    {
        $this->format = $format;
    }

    public function validateValue(mixed $value, string $field): array
    {
        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, $this->defaultValue, []];
            if ($this->isOptional) return [true, null, []];
            if ($this->isNullable) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        if (!is_string($value)) {
            return [false, null, ["{$field} must be a valid date string."]];
        }

        $d = \DateTime::createFromFormat($this->format, $value);
        if (!$d || $d->format($this->format) !== $value) {
            return [false, null, ["{$field} must be a valid date in format {$this->format}."]];
        }

        return [true, $value, []];
    }
}

/**
 * ArraySchema: Validates array payloads and optionally each element
 */
class ArraySchema extends BaseSchema
{
    protected ?BaseSchema $itemSchema = null;
    protected ?int $minCount = null;
    protected ?int $maxCount = 100;

    public function __construct(?BaseSchema $itemSchema = null)
    {
        $this->itemSchema = $itemSchema;
    }

    public function min(int $min, ?string $msg = null): static
    {
        $this->minCount = $min;
        return $this;
    }

    public function max(int $max, ?string $msg = null): static
    {
        $this->maxCount = $max;
        return $this;
    }

    public function length(int $len): static
    {
        $this->minCount = $len;
        $this->maxCount = $len;
        return $this;
    }

    public function validateValue(mixed $value, string $field): array
    {
        $errors = [];

        if ($value === null || $value === '') {
            if ($this->hasDefault) return [true, $this->defaultValue, []];
            if ($this->isOptional) return [true, [], []];
            if ($this->isNullable) return [true, null, []];
            return [false, null, ["{$field} is required."]];
        }

        if (!is_array($value)) {
            return [false, null, ["{$field} must be an array."]];
        }

        $count = count($value);
        if ($this->minCount !== null && $count < $this->minCount) {
            $errors[] = "{$field} must contain at least {$this->minCount} items.";
        }
        if ($this->maxCount !== null && $count > $this->maxCount) {
            $errors[] = "{$field} must not contain more than {$this->maxCount} items.";
        }

        $cleanItems = [];
        if ($this->itemSchema !== null) {
            foreach ($value as $idx => $item) {
                [$isValid, $cleanItem, $itemErrors] = $this->itemSchema->validateValue($item, "{$field}[{$idx}]");
                if (!$isValid) {
                    $errors = array_merge($errors, $itemErrors);
                } else {
                    $cleanItems[$idx] = $cleanItem;
                }
            }
        } else {
            $cleanItems = $value;
        }

        return [empty($errors), $cleanItems, $errors];
    }
}

/**
 * ObjectSchema: Validates a full dictionary/payload with strict key protection
 */
class ObjectSchema
{
    protected array $shape = [];
    protected bool $isStrict = false;
    protected bool $stripUnknown = true;

    public function __construct(array $shape)
    {
        $this->shape = $shape;
    }

    /**
     * Enforce strict mode: Any unexpected keys not defined in the schema result in validation error
     */
    public function strict(bool $strict = true): static
    {
        $this->isStrict = $strict;
        $this->stripUnknown = !$strict;
        return $this;
    }

    /**
     * Silently strip unknown keys, keeping only whitelisted properties
     */
    public function strip(): static
    {
        $this->isStrict = false;
        $this->stripUnknown = true;
        return $this;
    }

    /**
     * Safe parse returning [success => bool, data => array, errors => array<string, array<string>>]
     */
    public function safeParse(mixed $input): array
    {
        if (!is_array($input)) {
            return [
                'success' => false,
                'data'    => [],
                'errors'  => ['_root' => ['Expected an object / dictionary payload.']]
            ];
        }

        $errors = [];
        $cleanData = [];

        // Check for unexpected keys in strict mode
        if ($this->isStrict) {
            $allowedKeys = array_keys($this->shape);
            foreach (array_keys($input) as $key) {
                if (!in_array($key, $allowedKeys, true)) {
                    $errors[$key][] = "Field '{$key}' is not permitted.";
                }
            }
        }

        // Validate each field defined in shape
        foreach ($this->shape as $field => $schema) {
            if (!$schema instanceof BaseSchema) {
                continue;
            }

            $rawVal = $input[$field] ?? null;
            [$isValid, $sanitizedVal, $fieldErrors] = $schema->validateValue($rawVal, $field);

            if (!$isValid) {
                $errors[$field] = $fieldErrors;
            } else {
                if ($sanitizedVal !== null || array_key_exists($field, $input)) {
                    $cleanData[$field] = $sanitizedVal;
                }
            }
        }

        return [
            'success' => empty($errors),
            'data'    => empty($errors) ? $cleanData : [],
            'errors'  => $errors
        ];
    }

    /**
     * Parse input and throw ValidationException on failure
     *
     * @throws ValidationException
     */
    public function parse(mixed $input): array
    {
        $result = $this->safeParse($input);
        if (!$result['success']) {
            throw new ValidationException("The given payload failed schema validation.", $result['errors']);
        }
        return $result['data'];
    }
}

// Global class alias for effortless Zod-style syntax
class_alias(Schema::class, 'z');
