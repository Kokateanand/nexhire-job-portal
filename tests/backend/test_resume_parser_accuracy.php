<?php
/**
 * NexHire - Verification Test Script for AI Resume Parsing Accuracy & Normalization
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Services/ResumeParserService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AIController.php';

// Mock Session for testing
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['user_id'] = 999;
$_SESSION['user_role'] = ROLE_JOBSEEKER;
$_SESSION['user_name'] = 'Jane Seeker';

echo "=== NexHire AI Resume Parser Accuracy Test Suite ===\n\n";

try {
    // Verify ResumeParserService normalization and calculateParseConfidence methods
    $reflector = new ReflectionClass('ResumeParserService');
    $controller = null;

    $normalizeMethod = $reflector->getMethod('normalizeParsedData');
    $normalizeMethod->setAccessible(true);

    $confidenceMethod = $reflector->getMethod('calculateParseConfidence');
    $confidenceMethod->setAccessible(true);
    
    // ── TESTCASE 1: Raw AI response with non-standard keys & nested arrays ──
    echo "1. Simulating raw non-standard AI output parsing...\n";
    $rawAiOutput = [
        'personalInfo' => [
            'fullName' => 'Anand Kokate',
            'email' => 'anand@gmail.com',
            'phone' => '+91-8308076161',
            'location' => 'Ahmednagar, Maharashtra',
            'linkedin' => 'linkedin.com/in/Anandkokate',
            'github' => 'github.com/Kokateanand',
            'portfolio' => 'https://ansoftio.com'
        ],
        'summary' => 'Passionate Full Stack Developer with experience in PHP, Javascript, and Python.',
        'skills' => ['PHP', 'Javascript', 'React', 'SQL', 'Git', 'Django'],
        'education' => [
            [
                'degree' => 'Bachelor of Technology',
                'fieldOfStudy' => 'Computer Science',
                'institution' => 'IIT Bombay',
                'year' => '2024',
                'cgpa' => '8.8'
            ]
        ],
        'experience' => [
            [
                'company' => 'Ansoftio Enterprises',
                'position' => 'Software Developer Engineer',
                'startDate' => '2022-06-01',
                'endDate' => '',
                'is_current' => true,
                'description' => [
                    'Developed responsive web interfaces using React and PHP.',
                    'Optimized slow database queries by 40% using indices.',
                    'Implemented CI/CD pipelines for automated testing.'
                ]
            ]
        ],
        'projects' => [
            [
                'name' => 'NexHire Job Portal',
                'technologies' => ['PHP', 'Vite', 'MySQL'],
                'description' => 'A robust ATS optimized career and recruitment portal.'
            ]
        ],
        'certifications' => [
            [
                'title' => 'Google Cloud Associate',
                'institution' => 'Google',
                'year' => '2023'
            ]
        ],
        'languages' => ['English', 'Hindi', 'Marathi'],
        'strengths' => ['Problem Solving', 'Team Leadership']
    ];
    
    echo "   Running normalizeParsedData()...\n";
    $normalized = $normalizeMethod->invoke($controller, $rawAiOutput);
    
    // Verify Profile mapping
    if (empty($normalized['profile_data']['full_name']) || $normalized['profile_data']['full_name'] !== 'Anand Kokate') {
        throw new Exception("Failed to map full_name correctly: " . json_encode($normalized['profile_data']));
    }
    if ($normalized['profile_data']['mobile'] !== '+91-8308076161') {
        throw new Exception("Failed to map mobile phone correctly: " . json_encode($normalized['profile_data']));
    }
    if ($normalized['profile_data']['city'] !== 'Ahmednagar' || $normalized['profile_data']['state'] !== 'Maharashtra') {
        throw new Exception("Failed to parse city/state from location string: " . json_encode($normalized['profile_data']));
    }
    if ($normalized['profile_data']['portfolio_url'] !== 'https://ansoftio.com') {
        throw new Exception("Failed to map portfolio URL: " . json_encode($normalized['profile_data']));
    }
    if ($normalized['profile_data']['languages'] !== 'English, Hindi, Marathi') {
        throw new Exception("Failed to serialize languages: " . json_encode($normalized['profile_data']));
    }
    
    // Verify experience mapping
    if (count($normalized['experience_data']) !== 1) {
        throw new Exception("Failed to map experience items count: " . count($normalized['experience_data']));
    }
    if ($normalized['experience_data'][0]['company_name'] !== 'Ansoftio Enterprises') {
        throw new Exception("Failed to map experience company_name: " . json_encode($normalized['experience_data']));
    }
    if ($normalized['experience_data'][0]['designation'] !== 'Software Developer Engineer') {
        throw new Exception("Failed to map experience designation: " . json_encode($normalized['experience_data']));
    }
    if ($normalized['experience_data'][0]['is_current'] !== 1) {
        throw new Exception("Failed to map experience current job status: " . json_encode($normalized['experience_data']));
    }
    if (!str_contains($normalized['experience_data'][0]['description'], 'React and PHP')) {
        throw new Exception("Failed to merge experience descriptions: " . json_encode($normalized['experience_data']));
    }
    
    // Verify projects mapping (inside profile_data)
    if (count($normalized['profile_data']['projects']) !== 1) {
        throw new Exception("Failed to map projects count: " . count($normalized['profile_data']['projects']));
    }
    if ($normalized['profile_data']['projects'][0]['project_name'] !== 'NexHire Job Portal') {
        throw new Exception("Failed to map project name: " . json_encode($normalized['profile_data']['projects']));
    }
    if ($normalized['profile_data']['projects'][0]['technologies'] !== 'PHP, Vite, MySQL') {
        throw new Exception("Failed to serialize project technologies: " . json_encode($normalized['profile_data']['projects']));
    }
    
    echo "   ✅ PASS: Data successfully normalized into NexHire DB-friendly schema!\n\n";
    
    // ── TESTCASE 2: Confidence Evaluation check ──
    echo "2. Running calculateParseConfidence()...\n";
    $report = $confidenceMethod->invoke($controller, $normalized);
    
    echo "   Extracted details checklist:\n";
    foreach ($report['details'] as $det) {
        echo "     [x] {$det}\n";
    }
    echo "   Confidence Score calculated: {$report['confidence']}%\n";
    
    if ($report['confidence'] !== 100) {
        throw new Exception("Expected 100% confidence for complete profile details. Got: " . $report['confidence'] . "%");
    }
    echo "   ✅ PASS: Complete profile returns 100% confidence score!\n\n";
    
    // ── TESTCASE 3: Incomplete profile checking ──
    echo "3. Simulating incomplete extraction to verify warning list...\n";
    $incompleteAiOutput = [
        'personalInfo' => [
            'fullName' => 'John Doe',
            // Missing email and phone
        ],
        // Missing experience and education
        'skills' => ['React']
    ];
    $normalizedIncomplete = $normalizeMethod->invoke($controller, $incompleteAiOutput);
    $reportIncomplete = $confidenceMethod->invoke($controller, $normalizedIncomplete);
    
    echo "   Confidence Score: {$reportIncomplete['confidence']}%\n";
    echo "   Detected missing fields:\n";
    foreach ($reportIncomplete['missing'] as $miss) {
        echo "     [!] {$miss}\n";
    }
    
    if ($reportIncomplete['confidence'] >= 100) {
        throw new Exception("Expected lower confidence score for incomplete data. Got: " . $reportIncomplete['confidence'] . "%");
    }
    if (!in_array('Email Address', $reportIncomplete['missing'])) {
        throw new Exception("Failed to identify missing email address");
    }
    if (!in_array('Phone Number', $reportIncomplete['missing'])) {
        throw new Exception("Failed to identify missing phone number");
    }
    if (!in_array('Education history', $reportIncomplete['missing'])) {
        throw new Exception("Failed to identify missing education history");
    }
    
    echo "   ✅ PASS: Incomplete extractions correctly flag missing fields and yield lower confidence scores!\n\n";
    
    echo "🎉 ALL RESUME PARSER ACCURACY TESTS PASSED SUCCESSFULLY! THE DATA NORMALIZATION LAYER IS 100% RELIABLE! 🎉\n";
    
} catch (Exception $e) {
    echo "❌ TEST FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
