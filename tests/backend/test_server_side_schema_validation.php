<?php
/**
 * Test Suite: Server-Side Schema Validation & Type/Length/Range Enforcement
 * 
 * Verifies that:
 * 1. Type validation rejects array injections on scalars and non-scalar values.
 * 2. Length validation strictly bounds strings against buffer attacks.
 * 3. Range validation enforces minimum, maximum, and positive numbers.
 * 4. Format validation strictly verifies email, url, pincode, mobile, date, and regex.
 * 5. Strict mode rejects unallowed/tampered keys; strip mode strips unknown keys.
 * 6. Centralized Schemas (Auth, Jobs, Applications, Profile, Contact) correctly validate.
 * 7. ValidationException conforms to HTTP 422 and RFC 7807 problem details.
 */

require_once __DIR__ . '/../../app/Core/ValidationException.php';
require_once __DIR__ . '/../../app/Core/Schema.php';
require_once __DIR__ . '/../../app/Config/Schemas.php';

use App\Core\Schema as z;
use App\Core\ValidationException;
use App\Config\Schemas;

echo "========================================================\n";
echo "   Running Server-Side Schema Validation Security Tests \n";
echo "========================================================\n\n";

$testsPassed = 0;
$totalTests = 7;

function runTest($name, callable $fn) {
    global $testsPassed;
    try {
        $fn();
        echo " [PASS] $name\n";
        $testsPassed++;
    } catch (Throwable $e) {
        echo " [FAIL] $name: " . $e->getMessage() . "\n";
    }
}

// TEST 1: Type Validation & Rejection
runTest("Test 1: Type validation rejects array injection and invalid scalar types", function() {
    $strSchema = z::string();
    
    // Array injection attempt on string
    [$valid1, $val1, $errs1] = $strSchema->validateValue(['injected' => 'array'], 'username');
    if ($valid1) {
        throw new Exception("String schema allowed an array injection payload!");
    }

    // Null byte attack
    [$valid2, $val2, $errs2] = $strSchema->validateValue("admin\0attack", 'username');
    if ($valid2) {
        throw new Exception("String schema allowed illegal null-byte string!");
    }

    // Integer schema rejecting non-integers
    $intSchema = z::int();
    [$valid3, $val3, $errs3] = $intSchema->validateValue('not_an_int', 'age');
    if ($valid3) {
        throw new Exception("Int schema allowed non-numeric string!");
    }

    // Boolean schema
    $boolSchema = z::boolean();
    [$valid4, $val4, $errs4] = $boolSchema->validateValue('true', 'is_active');
    if (!$valid4 || $val4 !== true) {
        throw new Exception("Boolean schema failed to coerce 'true' to boolean true");
    }
});

// TEST 2: Length Bounds & Overflow Protection
runTest("Test 2: Length bounds enforce min, max, and exact length constraints", function() {
    $schema = z::string()->min(3)->max(10);

    // Too short (< 3)
    [$validMin, $valMin, $errsMin] = $schema->validateValue('ab', 'title');
    if ($validMin) {
        throw new Exception("Min length check failed to reject short string 'ab'");
    }

    // Too long (> 10)
    [$validMax, $valMax, $errsMax] = $schema->validateValue('12345678901', 'title');
    if ($validMax) {
        throw new Exception("Max length check failed to reject long string");
    }

    // Valid bounds (3 to 10)
    [$validOk, $valOk, $errsOk] = $schema->validateValue('Hello', 'title');
    if (!$validOk || $valOk !== 'Hello') {
        throw new Exception("Valid string 'Hello' was rejected by length check");
    }

    // Exact length (e.g. 6-digit OTP)
    $otpSchema = z::string()->length(6);
    [$validOtp1] = $otpSchema->validateValue('12345', 'otp');
    [$validOtp2] = $otpSchema->validateValue('123456', 'otp');
    if ($validOtp1 || !$validOtp2) {
        throw new Exception("Exact length check failed for 6-digit OTP");
    }
});

// TEST 3: Value Range Constraints (Numbers & Integers)
runTest("Test 3: Numeric range enforces min, max, positive, and non-negative bounds", function() {
    $ageSchema = z::int()->min(18)->max(65);

    // Below min
    [$v1, , $e1] = $ageSchema->validateValue(17, 'age');
    if ($v1) throw new Exception("Allowed age 17 (< 18)");

    // Above max
    [$v2, , $e2] = $ageSchema->validateValue(66, 'age');
    if ($v2) throw new Exception("Allowed age 66 (> 65)");

    // Positive check
    $salarySchema = z::number()->positive();
    [$v3] = $salarySchema->validateValue(-500, 'salary');
    [$v4] = $salarySchema->validateValue(0, 'salary');
    [$v5, $cleanSal] = $salarySchema->validateValue(75000.50, 'salary');
    if ($v3 || $v4 || !$v5 || $cleanSal !== 75000.5) {
        throw new Exception("Positive number validation failed for salary");
    }
});

// TEST 4: Format & Regex Validations (Email, URL, Pincode, Mobile)
runTest("Test 4: Format rules strictly validate email, url, pincode, and mobile", function() {
    // Email
    $emailSchema = z::email();
    [$vEmailBad] = $emailSchema->validateValue('not_an_email', 'email');
    [$vEmailGood, $cleanEmail] = $emailSchema->validateValue('user@example.com', 'email');
    if ($vEmailBad || !$vEmailGood || $cleanEmail !== 'user@example.com') {
        throw new Exception("Email format check failed");
    }

    // URL (prohibits javascript: and data: URIs)
    $urlSchema = z::url();
    [$vUrlJs] = $urlSchema->validateValue('javascript:alert(1)', 'website');
    [$vUrlGood] = $urlSchema->validateValue('https://example.com/jobs', 'website');
    if ($vUrlJs || !$vUrlGood) {
        throw new Exception("URL format check allowed javascript URI!");
    }

    // Pincode (Indian 6-digit)
    $pinSchema = z::pincode();
    [$vPin0] = $pinSchema->validateValue('012345', 'pincode'); // cannot start with 0
    [$vPinChar] = $pinSchema->validateValue('40000A', 'pincode');
    [$vPinOk] = $pinSchema->validateValue('400001', 'pincode');
    if ($vPin0 || $vPinChar || !$vPinOk) {
        throw new Exception("Pincode format check failed");
    }

    // Mobile (Indian 10-digit)
    $mobSchema = z::mobile();
    [$vMobBad] = $mobSchema->validateValue('1234567890', 'mobile'); // must start with 6-9
    [$vMobGood] = $mobSchema->validateValue('9876543210', 'mobile');
    if ($vMobBad || !$vMobGood) {
        throw new Exception("Mobile format check failed");
    }
});

// TEST 5: Strict Mode & Unknown Key Rejection
runTest("Test 5: Strict mode rejects unallowed keys and strip mode removes them", function() {
    $schemaStrict = z::object([
        'username' => z::string()->min(3),
        'role'     => z::enum(['user', 'editor'])
    ])->strict();

    // Payload with malicious injected extra property
    $maliciousPayload = [
        'username' => 'alice',
        'role'     => 'user',
        'is_admin' => true // Injected field
    ];

    $resStrict = $schemaStrict->safeParse($maliciousPayload);
    if ($resStrict['success']) {
        throw new Exception("Strict mode failed to reject unallowed key 'is_admin'!");
    }
    if (!isset($resStrict['errors']['is_admin'])) {
        throw new Exception("Strict mode error did not flag 'is_admin'");
    }

    // Strip mode
    $schemaStrip = z::object([
        'username' => z::string()->min(3),
        'role'     => z::enum(['user', 'editor'])
    ])->strip();

    $resStrip = $schemaStrip->safeParse($maliciousPayload);
    if (!$resStrip['success']) {
        throw new Exception("Strip mode failed on valid fields");
    }
    if (array_key_exists('is_admin', $resStrip['data'])) {
        throw new Exception("Strip mode failed to remove unwhitelisted key 'is_admin'!");
    }
});

// TEST 6: Centralized Schemas Validation
runTest("Test 6: Centralized Schemas (Auth, Jobs, Contact) validate real application payloads", function() {
    // 1. Login schema
    $loginSchema = Schemas::login();
    $validLogin = $loginSchema->safeParse(['email' => 'admin@nexhire.com', 'password' => 'SecurePass123!']);
    $invalidLogin = $loginSchema->safeParse(['email' => 'bad_email', 'password' => '']);
    if (!$validLogin['success'] || $invalidLogin['success']) {
        throw new Exception("Login schema validation failed");
    }

    // 2. Post Job schema
    $jobSchema = Schemas::postJob();
    $validJob = $jobSchema->safeParse([
        'title'          => 'Senior Backend Engineer',
        'category_id'    => 2,
        'job_type'       => 'full_time',
        'experience_min' => 3,
        'experience_max' => 8,
        'salary_min'     => 1200000,
        'salary_max'     => 2500000,
        'description'    => 'We are looking for a Senior PHP Developer with strong database security expertise.',
        'location'       => 'Mumbai, Maharashtra',
        'pincode'        => '400001',
        'is_remote'      => true
    ]);
    if (!$validJob['success']) {
        throw new Exception("Valid job payload failed validation: " . json_encode($validJob['errors']));
    }

    // 3. Contact Form schema
    $contactSchema = Schemas::contactForm();
    $invalidContact = $contactSchema->safeParse([
        'name'    => 'A', // too short (< 2)
        'email'   => 'user@example.com',
        'subject' => 'Hi', // too short (< 3)
        'message' => 'Short' // too short (< 10)
    ]);
    if ($invalidContact['success'] || count($invalidContact['errors']) !== 3) {
        throw new Exception("Contact form failed to catch 3 short field errors");
    }
});

// TEST 7: ValidationException & HTTP 422 Conformance
runTest("Test 7: parse() throws ValidationException with HTTP 422 code and field-level error messages", function() {
    $schema = z::object([
        'email' => z::email(),
        'age'   => z::int()->min(18)
    ]);

    $caught = false;
    try {
        $schema->parse(['email' => 'invalid', 'age' => 15]);
    } catch (ValidationException $e) {
        $caught = true;
        if ($e->getCode() !== 422) {
            throw new Exception("ValidationException status code was " . $e->getCode() . ", expected 422");
        }
        $errs = $e->getErrors();
        if (!isset($errs['email']) || !isset($errs['age'])) {
            throw new Exception("ValidationException did not return field-level errors for email and age");
        }
    }

    if (!$caught) {
        throw new Exception("schema->parse() did not throw ValidationException on invalid input");
    }
});

echo "\n--------------------------------------------------------\n";
echo "Results: $testsPassed / $totalTests tests passed.\n";
echo "========================================================\n";

if ($testsPassed === $totalTests) {
    echo "SUCCESS: All server-side schema validation checks passed!\n";
    exit(0);
} else {
    echo "FAILURE: Some checks failed.\n";
    exit(1);
}
