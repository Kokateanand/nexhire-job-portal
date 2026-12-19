<?php
/**
 * NexHire — Skill Assessments Database Migration & Seeding
 */

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

echo "=== NexHire Skill Assessments Migration ===\n\n";

$db = getDB();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$statements = [
    // ── Skill Assessments Table ──
    "CREATE TABLE IF NOT EXISTS skill_assessments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL UNIQUE,
        description TEXT,
        duration_minutes INT DEFAULT 10,
        passing_score INT DEFAULT 80,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── Questions Table ──
    "CREATE TABLE IF NOT EXISTS assessment_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assessment_id INT NOT NULL,
        question_text TEXT NOT NULL,
        option_a VARCHAR(255) NOT NULL,
        option_b VARCHAR(255) NOT NULL,
        option_c VARCHAR(255) NOT NULL,
        option_d VARCHAR(255) NOT NULL,
        correct_option ENUM('A','B','C','D') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_aq_assessment (assessment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    // ── Attempts Table ──
    "CREATE TABLE IF NOT EXISTS assessment_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        assessment_id INT NOT NULL,
        score INT NOT NULL,
        passed TINYINT(1) NOT NULL,
        taken_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_aa_user (user_id),
        INDEX idx_aa_assessment (assessment_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

// Run table creations
foreach ($statements as $sql) {
    try {
        $db->exec($sql);
        preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m);
        echo "  ✅ {$m[1]} created.\n";
    } catch (PDOException $e) {
        echo "  ❌ Error: " . $e->getMessage() . "\n";
    }
}

// Seed basic assessments
$assessments = [
    [
        'title' => 'PHP Core Basics',
        'slug' => 'php-core-basics',
        'description' => 'Test your core understanding of PHP syntax, functions, arrays, and object-oriented programming concepts.',
        'duration_minutes' => 5,
        'passing_score' => 80
    ],
    [
        'title' => 'JavaScript fundamentals',
        'slug' => 'javascript-fundamentals',
        'description' => 'Assess your knowledge of ES6+ syntax, asynchronous programming, DOM manipulation, and closure logic.',
        'duration_minutes' => 5,
        'passing_score' => 80
    ],
    [
        'title' => 'SQL & Database Design',
        'slug' => 'sql-database-design',
        'description' => 'Verify your database skills in writing joins, aggregations, schemas, indexes, and optimizing queries.',
        'duration_minutes' => 5,
        'passing_score' => 80
    ]
];

foreach ($assessments as $a) {
    try {
        $stmt = $db->prepare("SELECT id FROM skill_assessments WHERE slug = ?");
        $stmt->execute([$a['slug']]);
        if (!$stmt->fetch()) {
            $ins = $db->prepare("INSERT INTO skill_assessments (title, slug, description, duration_minutes, passing_score) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$a['title'], $a['slug'], $a['description'], $a['duration_minutes'], $a['passing_score']]);
            $assessmentId = $db->lastInsertId();
            echo "  🌱 Seeded Assessment: {$a['title']}\n";
            
            // Seed questions
            if ($a['slug'] === 'php-core-basics') {
                $questions = [
                    [
                        'question' => 'Which of the following is correct to start a session in PHP?',
                        'a' => 'session_start();', 'b' => 'session_begin();', 'c' => 'start_session();', 'd' => '$session->start();',
                        'correct' => 'A'
                    ],
                    [
                        'question' => 'How do you define a constant in PHP?',
                        'a' => 'const PI = 3.14;', 'b' => 'define("PI", 3.14);', 'c' => 'constant PI = 3.14;', 'd' => 'Both A and B',
                        'correct' => 'D'
                    ],
                    [
                        'question' => 'Which PHP array function can be used to check if a key exists?',
                        'a' => 'in_array()', 'b' => 'array_key_exists()', 'c' => 'key_exists()', 'd' => 'Both B and C',
                        'correct' => 'D'
                    ],
                    [
                        'question' => 'What does PSR stand for in the PHP community?',
                        'a' => 'PHP Standard Recommendation', 'b' => 'PHP Syntax Rules', 'c' => 'PHP Style Requirement', 'd' => 'PHP Server Resource',
                        'correct' => 'A'
                    ],
                    [
                        'question' => 'Which function is used to convert a JSON string into a PHP associative array?',
                        'a' => 'json_encode($str)', 'b' => 'json_decode($str, true)', 'c' => 'json_decode($str)', 'd' => 'json_to_array($str)',
                        'correct' => 'B'
                    ]
                ];
            } elseif ($a['slug'] === 'javascript-fundamentals') {
                $questions = [
                    [
                        'question' => 'Which keyword is used to declare block-scoped variables in JS?',
                        'a' => 'var', 'b' => 'let', 'c' => 'const', 'd' => 'Both B and C',
                        'correct' => 'D'
                    ],
                    [
                        'question' => 'What is the output of console.log(typeof null) in JavaScript?',
                        'a' => '"null"', 'b' => '"object"', 'c' => '"undefined"', 'd' => '"function"',
                        'correct' => 'B'
                    ],
                    [
                        'question' => 'How do you create a promise in JavaScript?',
                        'a' => 'new Promise((resolve, reject) => { ... })', 'b' => 'Promise.create((resolve, reject) => { ... })', 'c' => 'Promise.new((resolve, reject) => { ... })', 'd' => 'new Promise(resolve, reject)',
                        'correct' => 'A'
                    ],
                    [
                        'question' => 'Which method is used to add one or more elements to the end of an array and return the new length?',
                        'a' => 'pop()', 'b' => 'push()', 'c' => 'shift()', 'd' => 'unshift()',
                        'correct' => 'B'
                    ],
                    [
                        'question' => 'Which operator is used to compare both value and type in JavaScript?',
                        'a' => '==', 'b' => '===', 'c' => '=', 'd' => '!=',
                        'correct' => 'B'
                    ]
                ];
            } else {
                $questions = [
                    [
                        'question' => 'Which SQL statement is used to retrieve data from a database?',
                        'a' => 'GET', 'b' => 'SELECT', 'c' => 'EXTRACT', 'd' => 'RETRIEVE',
                        'correct' => 'B'
                    ],
                    [
                        'question' => 'Which keyword is used to sort the result-set in SQL?',
                        'a' => 'SORT BY', 'b' => 'ORDER BY', 'c' => 'ARRANGE BY', 'd' => 'GROUP BY',
                        'correct' => 'B'
                    ],
                    [
                        'question' => 'Which constraint uniquely identifies each record in a database table?',
                        'a' => 'FOREIGN KEY', 'b' => 'UNIQUE', 'c' => 'PRIMARY KEY', 'd' => 'CHECK',
                        'correct' => 'C'
                    ],
                    [
                        'question' => 'What is the function of the GROUP BY clause in SQL?',
                        'a' => 'To filter records based on a list of values', 'b' => 'To combine rows that have duplicate values into summary rows', 'c' => 'To join two or more tables', 'd' => 'To sort rows by column value',
                        'correct' => 'B'
                    ],
                    [
                        'question' => 'Which type of JOIN returns all records when there is a match in either left or right table?',
                        'a' => 'INNER JOIN', 'b' => 'LEFT JOIN', 'c' => 'RIGHT JOIN', 'd' => 'FULL OUTER JOIN',
                        'correct' => 'D'
                    ]
                ];
            }
            
            $qIns = $db->prepare("INSERT INTO assessment_questions (assessment_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)");
            foreach ($questions as $q) {
                $qIns->execute([$assessmentId, $q['question'], $q['a'], $q['b'], $q['c'], $q['d'], $q['correct']]);
            }
            echo "    🔥 Seeded " . count($questions) . " questions for {$a['title']}\n";
        }
    } catch (PDOException $e) {
        echo "  ⚠️ Seed Error: " . $e->getMessage() . "\n";
    }
}

echo "\nMigration and seeding complete!\n";
