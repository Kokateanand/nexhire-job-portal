<?php
/**
 * NexHire - Verification Test Script for Revamped Online Tools
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ToolsController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/InterviewQuestionsController.php';

echo "=== NexHire Online Tools Test Suite ===\n\n";

try {
    $db = getDB();
    
    // 1. Check Seeding for Companies
    echo "1. Checking database seeding records...\n";
    $companies = ['tcs', 'google', 'microsoft', 'amazon'];
    foreach ($companies as $slug) {
        $stmt = $db->prepare("SELECT id, name, industry FROM companies WHERE slug = :slug LIMIT 1");
        $stmt->execute(['slug' => $slug]);
        $comp = $stmt->fetch();
        if ($comp) {
            echo "   ✅ Found Company: {$comp['name']} (Industry: {$comp['industry']})\n";
        } else {
            throw new Exception("Seeded company with slug '{$slug}' not found in database.");
        }
    }
    
    // 2. Check Seeding for Interview Questions
    $qStmt = $db->query("SELECT COUNT(*) as cnt FROM interview_questions WHERE status = 'approved'");
    $qCount = $qStmt->fetch()['cnt'];
    echo "   ✅ Found total of {$qCount} approved interview questions seeded.\n";
    if ($qCount < 5) {
        throw new Exception("Seeded questions count is lower than expected. Found: {$qCount}");
    }
    
    // 3. Inspect Controller action availability via Reflection
    echo "\n2. Verifying Controller Action mapping capabilities...\n";
    
    $toolsRef = new ReflectionClass('ToolsController');
    $expectedToolsMethods = ['linkedinOptimizer', 'analyzeLinkedin'];
    foreach ($expectedToolsMethods as $m) {
        if ($toolsRef->hasMethod($m)) {
            echo "   ✅ ToolsController has method: {$m}()\n";
        } else {
            throw new Exception("ToolsController is missing expected action method: {$m}");
        }
    }
    
    $iqRef = new ReflectionClass('InterviewQuestionsController');
    if ($iqRef->hasMethod('company')) {
        echo "   ✅ InterviewQuestionsController has method: company()\n";
    } else {
        throw new Exception("InterviewQuestionsController is missing expected action method: company");
    }
    
    // 4. Test LinkedIn Profile Optimizer logic execution
    echo "\n3. Testing LinkedIn Profile Optimizer assessment engine...\n";
    $dummyText = "I am a passionate software engineer with 5 years experience. I developed and optimized scalable backend services using PHP, JavaScript, React, and SQL. I am detail-oriented.";
    
    $toolsInstance = new ToolsController();
    $method = new ReflectionMethod('ToolsController', 'getLinkedinAnalysis');
    $method->setAccessible(true);
    
    $result = $method->invoke($toolsInstance, $dummyText);
    
    echo "   Check Score: " . $result['score'] . "%\n";
    echo "   Detected Skills: " . implode(', ', $result['technical_skills']) . "\n";
    echo "   Recommendations Count: " . count($result['recommendations']) . "\n";
    
    if ($result['score'] < 10 || $result['score'] > 100) {
        throw new Exception("Calculated score is out of bounds: " . $result['score']);
    }
    if (empty($result['headline_suggestions']) || count($result['headline_suggestions']) < 3) {
        throw new Exception("Fewer headline suggestions returned than expected.");
    }
    if (empty($result['optimized_summary'])) {
        throw new Exception("Empty optimized summary recommended.");
    }
    
    echo "   ✅ Heuristics assessment returned recommendations: " . implode('; ', $result['recommendations']) . "\n";
    echo "   ✅ Heuristics assessment parsed skills successfully.\n";

    // 5. Test Mock Interview logic execution
    echo "\n4. Testing AI Mock Interview assessment engine...\n";
    $expectedMockMethods = ['mockInterview', 'startMockInterview'];
    foreach ($expectedMockMethods as $m) {
        if ($toolsRef->hasMethod($m)) {
            echo "   ✅ ToolsController has method: {$m}()\n";
        } else {
            throw new Exception("ToolsController is missing expected action method: {$m}");
        }
    }

    $evalMethod = new ReflectionMethod('ToolsController', 'evaluateAnswer');
    $evalMethod->setAccessible(true);
    
    $question = "Explain the Core Object-Oriented Programming (OOP) concepts.";
    $dummyAnswer = "I led the development of OOP structures. I optimized subclasses and designed encapsulation parameters using PHP.";
    $evalRes = $evalMethod->invoke($toolsInstance, $question, $dummyAnswer, "Software Engineer", "Google");
    
    echo "   Mock Answer Score: " . $evalRes['score'] . "/100\n";
    echo "   Strengths: " . implode('; ', $evalRes['strengths']) . "\n";
    echo "   Improvements: " . implode('; ', $evalRes['improvements']) . "\n";
    
    if ($evalRes['score'] < 10 || $evalRes['score'] > 100) {
        throw new Exception("Calculated mock score is out of bounds: " . $evalRes['score']);
    }
    if (empty($evalRes['strengths'])) {
        throw new Exception("Answer strengths list is empty.");
    }
    
    echo "\n🎉 ALL ONLINE TOOLS CONTROLLER AND DATABASE SEEDING TESTS PASSED SUCCESSFULLY! 🎉\n";

} catch (Exception $e) {
    echo "❌ TEST RUN FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
