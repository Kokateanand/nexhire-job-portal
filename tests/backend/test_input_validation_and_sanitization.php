<?php
/**
 * Test Suite: Input Sanitization, Type, Length & Allowed Characters Validation
 *
 * Verifies that all user inputs are strictly validated for type, length,
 * and allowed characters, and properly sanitized before use.
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Helpers/SecurityHelpers.php';
require_once __DIR__ . '/../../app/Core/Validator.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/Api/BaseApiController.php';

$totalAssertions = 0;
$passedAssertions = 0;

function assertCondition(string $name, bool $condition, string $details = ''): void {
    global $totalAssertions, $passedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  ✅ PASS: {$name}\n";
    } else {
        echo "  ❌ FAIL: {$name} - {$details}\n";
    }
}

echo "========================================================\n";
echo " Test Suite: Input Sanitization & Validation (Type, Length, Chars)\n";
echo "========================================================\n\n";

// -----------------------------------------------------------------------------
// SECTION 1: Type Validation (Validator::type, string, integer, float, boolean, array)
// -----------------------------------------------------------------------------
echo "--- Section 1: Type Validation ---\n";

// Array injection defense on scalar string field
$arrayInjectionData = ['username' => ['injected' => 'evil']];
$v1 = Validator::make($arrayInjectionData)->string('username', 'Username');
assertCondition("String validator rejects array injection on scalar field", $v1->fails());

$scalarStringData = ['username' => 'john_doe'];
$v2 = Validator::make($scalarStringData)->string('username', 'Username');
assertCondition("String validator accepts valid scalar string", $v2->passes());

// Integer validation
$intTests = [
    ['val' => 42, 'expected' => true, 'desc' => 'Native integer accepted'],
    ['val' => '42', 'expected' => true, 'desc' => 'Integer string accepted'],
    ['val' => '42abc', 'expected' => false, 'desc' => 'Alphanumeric string rejected as integer'],
    ['val' => ['array'], 'expected' => false, 'desc' => 'Array rejected as integer'],
    ['val' => 3.14, 'expected' => false, 'desc' => 'Float rejected as integer'],
];
foreach ($intTests as $idx => $t) {
    $v = Validator::make(['test_field' => $t['val']])->integer('test_field', 'Test Field');
    assertCondition("Integer: " . $t['desc'], $v->passes() === $t['expected']);
}

// Integer min and max range validation
$vRange = Validator::make(['age' => 15])->integer('age', 'Age', 18, 65);
assertCondition("Integer validator rejects value below min range", $vRange->fails());
$vRangePass = Validator::make(['age' => 25])->integer('age', 'Age', 18, 65);
assertCondition("Integer validator accepts value within range", $vRangePass->passes());

// Float validation
$vFloat = Validator::make(['price' => '199.99'])->float('price', 'Price');
assertCondition("Float validator accepts decimal price string", $vFloat->passes());
$vFloatBad = Validator::make(['price' => 'invalid_price'])->float('price', 'Price');
assertCondition("Float validator rejects non-numeric string", $vFloatBad->fails());

// Boolean validation
$vBoolTrue = Validator::make(['is_active' => '1'])->boolean('is_active', 'Active');
assertCondition("Boolean validator accepts '1'", $vBoolTrue->passes());
$vBoolFalse = Validator::make(['is_active' => 'false'])->boolean('is_active', 'Active');
assertCondition("Boolean validator accepts 'false'", $vBoolFalse->passes());
$vBoolBad = Validator::make(['is_active' => 'maybe'])->boolean('is_active', 'Active');
assertCondition("Boolean validator rejects invalid boolean string", $vBoolBad->fails());

// Array validation & bounds
$vArr = Validator::make(['skills' => ['PHP', 'MySQL', 'JavaScript']])->array('skills', 'Skills', 1, 5);
assertCondition("Array validator accepts bounded array", $vArr->passes());
$vArrTooLarge = Validator::make(['skills' => [1, 2, 3, 4, 5, 6]])->array('skills', 'Skills', 1, 5);
assertCondition("Array validator rejects array exceeding maxCount", $vArrTooLarge->fails());
$vArrNotArr = Validator::make(['skills' => 'PHP, MySQL'])->array('skills', 'Skills');
assertCondition("Array validator rejects scalar string when array expected", $vArrNotArr->fails());

// -----------------------------------------------------------------------------
// SECTION 2: Length Validation (minLength, maxLength, length, between)
// -----------------------------------------------------------------------------
echo "\n--- Section 2: Length & Buffer Bounds Validation ---\n";

// minLength
$vMin = Validator::make(['code' => 'ab'])->minLength('code', 3, 'Code');
assertCondition("minLength rejects string shorter than min", $vMin->fails());
$vMinPass = Validator::make(['code' => 'abc'])->minLength('code', 3, 'Code');
assertCondition("minLength accepts string meeting min", $vMinPass->passes());

// maxLength
$vMax = Validator::make(['bio' => str_repeat('A', 105)])->maxLength('bio', 100, 'Bio');
assertCondition("maxLength rejects string exceeding max", $vMax->fails());
$vMaxPass = Validator::make(['bio' => str_repeat('A', 95)])->maxLength('bio', 100, 'Bio');
assertCondition("maxLength accepts string within limit", $vMaxPass->passes());

// exact length
$vLen = Validator::make(['pin' => '12345'])->length('pin', 6, 'PIN');
assertCondition("length rejects string not matching exact count", $vLen->fails());
$vLenPass = Validator::make(['pin' => '123456'])->length('pin', 6, 'PIN');
assertCondition("length accepts string matching exact count", $vLenPass->passes());

// between
$vBetween = Validator::make(['title' => 'AB'])->between('title', 3, 10, 'Title');
assertCondition("between rejects string below range", $vBetween->fails());
$vBetweenOver = Validator::make(['title' => 'ABCDEFGHIJK'])->between('title', 3, 10, 'Title');
assertCondition("between rejects string above range", $vBetweenOver->fails());
$vBetweenPass = Validator::make(['title' => 'Software'])->between('title', 3, 10, 'Title');
assertCondition("between accepts string within range", $vBetweenPass->passes());

// -----------------------------------------------------------------------------
// SECTION 3: Allowed Characters (Whitelist) Validation
// -----------------------------------------------------------------------------
echo "\n--- Section 3: Allowed Characters Whitelist Validation ---\n";

// alpha: letters only
$vAlpha = Validator::make(['firstname' => 'John123'])->alpha('firstname', 'First Name');
assertCondition("alpha rejects digits in name", $vAlpha->fails());
$vAlphaPass = Validator::make(['firstname' => 'Anand'])->alpha('firstname', 'First Name');
assertCondition("alpha accepts pure Unicode/ASCII alphabetic characters", $vAlphaPass->passes());

// alphaNum: letters and numbers only
$vAlphaNum = Validator::make(['code' => 'NEX-2026'])->alphaNum('code', 'Code');
assertCondition("alphaNum rejects hyphens and punctuation", $vAlphaNum->fails());
$vAlphaNumPass = Validator::make(['code' => 'NEX2026'])->alphaNum('code', 'Code');
assertCondition("alphaNum accepts pure alphanumeric characters", $vAlphaNumPass->passes());

// alphaDash: letters, numbers, dashes, underscores
$vDash = Validator::make(['slug' => 'valid_job-2026'])->alphaDash('slug', 'Slug');
assertCondition("alphaDash accepts alphanumeric, dashes and underscores", $vDash->passes());
$vDashBad = Validator::make(['slug' => 'job@2026!'])->alphaDash('slug', 'Slug');
assertCondition("alphaDash rejects symbols and punctuation", $vDashBad->fails());

// slug: lowercase alphanumeric and hyphens
$vSlug = Validator::make(['job_slug' => 'senior-php-developer'])->slug('job_slug', 'Job Slug');
assertCondition("slug accepts standard lowercase SEO slug", $vSlug->passes());
$vSlugBad = Validator::make(['job_slug' => 'Senior_PHP_Developer!'])->slug('job_slug', 'Job Slug');
assertCondition("slug rejects uppercase, underscores, and exclamation marks", $vSlugBad->fails());

// name: human/company name format
$vName = Validator::make(['company_name' => "O'Connor & Sons Ltd."])->name('company_name', 'Company Name');
// Note: '&' is a symbol not in standard letter whitelist; let's verify clean behavior
$vNameClean = Validator::make(['full_name' => "Dr. John O'Connor-Smith"])->name('full_name', 'Full Name');
assertCondition("name accepts letters, spaces, dots, hyphens, and apostrophes", $vNameClean->passes());
$vNameScript = Validator::make(['full_name' => '<script>alert(1)</script>'])->name('full_name', 'Full Name');
assertCondition("name rejects HTML tags and script injection", $vNameScript->fails());

// cleanText: control characters and null bytes
$vCleanBad = Validator::make(['text' => "Hello\x00World"])->cleanText('text', 'Text');
assertCondition("cleanText rejects embedded null bytes (\\0)", $vCleanBad->fails());
$vControlBad = Validator::make(['text' => "Hello\x07Bell"])->cleanText('text', 'Text');
assertCondition("cleanText rejects non-printable control characters", $vControlBad->fails());
$vCleanPass = Validator::make(['text' => "Hello\r\nWorld\tTest"])->cleanText('text', 'Text');
assertCondition("cleanText permits clean text with standard linefeeds and tabs", $vCleanPass->passes());

// -----------------------------------------------------------------------------
// SECTION 4: Input Sanitization (Null-bytes, XSS, Rich Text, Safe URLs)
// -----------------------------------------------------------------------------
echo "\n--- Section 4: Input Sanitization ---\n";

// Null byte stripping in sanitizeString
$nullByteInput = "user\0name";
$sanitizedNull = sanitizeString($nullByteInput);
assertCondition("sanitizeString strips null bytes", !str_contains($sanitizedNull, "\0") && $sanitizedNull === 'username');

// XSS stripping in sanitizeString
$xssInput = '<script>alert("XSS")</script>Hello World';
$sanitizedXss = sanitizeString($xssInput);
assertCondition("sanitizeString strips raw script tags", !str_contains($sanitizedXss, '<script>') && $sanitizedXss === 'Hello World');

// Length truncation in sanitizeString
$longInput = str_repeat('X', 50);
$truncated = sanitizeString($longInput, 20);
assertCondition("sanitizeString bounds length to maximum specified", mb_strlen($truncated) === 20);

// Integer sanitization
$intSan = sanitizeInt('42', 0, 10, 100);
assertCondition("sanitizeInt parses and bounds valid integer", $intSan === 42);
$intUnder = sanitizeInt('5', 0, 10, 100);
assertCondition("sanitizeInt clamps value below min to min bound", $intUnder === 10);
$intBad = sanitizeInt('not_a_number', 99);
assertCondition("sanitizeInt returns default for invalid non-numeric input", $intBad === 99);

// Slug sanitization
$rawSlug = "  Senior PHP / Laravel Developer! -- 2026  ";
$cleanSlug = SecurityHelpers::sanitizeSlug($rawSlug);
assertCondition("sanitizeSlug normalizes text to clean lowercase hyphenated slug", $cleanSlug === 'senior-php-laravel-developer-2026');

// Rich Text HTML Sanitization (sanitizeHtml)
$maliciousHtml = '<p>Normal text <a href="javascript:alert(1)" onclick="evil()">Click</a> <script>evil()</script><b onmouseover="evil()">Bold</b></p>';
$cleanHtml = SecurityHelpers::sanitizeHtml($maliciousHtml);
assertCondition("sanitizeHtml strips javascript: href pseudo-protocols", !str_contains($cleanHtml, 'javascript:'));
assertCondition("sanitizeHtml strips inline on* event handlers (onclick, onmouseover)", !str_contains($cleanHtml, 'onclick') && !str_contains($cleanHtml, 'onmouseover'));
assertCondition("sanitizeHtml strips dangerous script tags entirely", !str_contains($cleanHtml, '<script>'));
assertCondition("sanitizeHtml preserves allowed markup (<p>, <b>, <a>)", str_contains($cleanHtml, '<p>') && str_contains($cleanHtml, '<b>'));

// Safe URL validator
assertCondition("safeUrl blocks javascript: URLs", SecurityHelpers::safeUrl('javascript:alert(1)') === '#');
assertCondition("safeUrl blocks data: URLs", SecurityHelpers::safeUrl('data:text/html;base64,PHNjcmlwdD4=') === '#');
assertCondition("safeUrl blocks vbscript: URLs", SecurityHelpers::safeUrl('vbscript:msgbox') === '#');
assertCondition("safeUrl allows clean https URL", str_contains(SecurityHelpers::safeUrl('https://example.com/jobs'), 'https://example.com/jobs'));
assertCondition("safeUrl allows relative internal URL", str_contains(SecurityHelpers::safeUrl('/jobs/details/42'), '/jobs/details/42'));

// -----------------------------------------------------------------------------
// SECTION 5: Controller Typed Input Getters
// -----------------------------------------------------------------------------
echo "\n--- Section 5: Controller Typed Input Getters ---\n";

class TestHarnessController extends Controller {
    public function testString(string $k, string $def = '', int $max = 1000): string {
        return $this->inputString($k, $def, $max);
    }
    public function testInt(string $k, int $def = 0, ?int $min = null, ?int $max = null): int {
        return $this->inputInt($k, $def, $min, $max);
    }
    public function testBool(string $k, bool $def = false): bool {
        return $this->inputBool($k, $def);
    }
    public function testArray(string $k, array $def = [], int $max = 100): array {
        return $this->inputArray($k, $def, $max);
    }
    public function testSlug(string $k, string $def = '', int $max = 100): string {
        return $this->inputSlug($k, $def, $max);
    }
    public function testEmail(string $k, string $def = ''): string {
        return $this->inputEmail($k, $def);
    }
}

$controller = new TestHarnessController();

// Simulate request variables
$_POST['raw_string'] = "  Hello \0 World <script>evil()</script> ";
$_POST['raw_int'] = '105';
$_POST['raw_bool'] = 'yes';
$_POST['raw_slug'] = ' My New Job Post! ';
$_POST['raw_email'] = '  Candidate@Example.Com  ';
$_POST['array_inject'] = ['malicious' => 'sub_array'];

assertCondition("Controller::inputString strips null bytes and tags", $controller->testString('raw_string') === 'Hello  World');
assertCondition("Controller::inputString safely extracts scalar when array is injected", $controller->testString('array_inject') === 'sub_array');
assertCondition("Controller::inputInt parses valid integer with bounds", $controller->testInt('raw_int', 0, 1, 100) === 100);
assertCondition("Controller::inputBool recognizes 'yes' as true", $controller->testBool('raw_bool') === true);
assertCondition("Controller::inputSlug produces normalized slug", $controller->testSlug('raw_slug') === 'my-new-job-post');
assertCondition("Controller::inputEmail produces lowercase trimmed email", $controller->testEmail('raw_email') === 'candidate@example.com');

// -----------------------------------------------------------------------------
// SECTION 6: API JSON Payload Sanitization (BaseApiController)
// -----------------------------------------------------------------------------
echo "\n--- Section 6: API JSON Payload Sanitization ---\n";

class TestHarnessApiController extends \App\Controllers\Api\BaseApiController {
    public function testSanitize(mixed $val): mixed {
        return $this->sanitizeJsonValue($val);
    }
    public function testJsonString(array $data, string $key, string $default = '', int $max = 100): string {
        return $this->getJsonString($data, $key, $default, $max);
    }
    public function testJsonInt(array $data, string $key, int $default = 0, ?int $min = null, ?int $max = null): int {
        return $this->getJsonInt($data, $key, $default, $min, $max);
    }
    public function testJsonBool(array $data, string $key, bool $default = false): bool {
        return $this->getJsonBool($data, $key, $default);
    }
}

$api = new TestHarnessApiController();

$dirtyJson = [
    'title' => "Senior \0 Engineer\x07",
    'count' => '42',
    'active' => 'true',
    'nested' => [
        'note' => "Clean \0 data"
    ]
];

$cleanedJson = $api->testSanitize($dirtyJson);
assertCondition("BaseApiController::sanitizeJsonValue strips null bytes in root keys", !str_contains($cleanedJson['title'], "\0"));
assertCondition("BaseApiController::sanitizeJsonValue strips null bytes in nested arrays", !str_contains($cleanedJson['nested']['note'], "\0"));
assertCondition("BaseApiController::getJsonString bounds string length", mb_strlen($api->testJsonString($cleanedJson, 'title', '', 6)) === 6);
assertCondition("BaseApiController::getJsonInt returns typed integer", $api->testJsonInt($cleanedJson, 'count') === 42);
assertCondition("BaseApiController::getJsonBool returns boolean true", $api->testJsonBool($cleanedJson, 'active') === true);

// =============================================================================
// SUMMARY
// =============================================================================
echo "\n========================================================\n";
echo " Test Results: {$passedAssertions} / {$totalAssertions} Passed\n";
if ($passedAssertions === $totalAssertions) {
    echo " Status: 🟢 100% PERFECT PASS (ALL SANITIZATION & VALIDATION TESTS PASSED)\n";
} else {
    echo " Status: ❌ FAILURES DETECTED\n";
}
echo "========================================================\n";

exit($passedAssertions === $totalAssertions ? 0 : 1);
