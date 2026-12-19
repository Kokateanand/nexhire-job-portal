<?php
/**
 * NexHire - Seeder for Company Categories & Interview Questions Hub
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    echo "=== Seeding Company & Interview Data ===\n\n";

    // 1. Ensure popular companies exist in database
    $seedCompanies = [
        ['TCS', 'tcs', 'IT Services', 'Tata Consultancy Services is a global leader in IT services, consulting, and business solutions.', '500,000+', 1968, 'Mumbai', 'Maharashtra', 1],
        ['Infosys', 'infosys', 'IT Services', 'Infosys is a global leader in next-generation digital services and consulting.', '300,000+', 1981, 'Bengaluru', 'Karnataka', 1],
        ['Wipro', 'wipro', 'IT Services', 'Wipro Limited is a leading technology services and consulting company.', '250,000+', 1945, 'Bengaluru', 'Karnataka', 1],
        ['Capgemini', 'capgemini', 'IT Services', 'Capgemini is a global leader in partnering with companies to transform and manage their business through technology.', '340,000+', 1967, 'Paris (India HQ: Mumbai)', 'Maharashtra', 1],
        ['Cognizant', 'cognizant', 'IT Services', 'Cognizant engineers modern businesses, helping clients modernize technology, reimagine processes and transform experiences.', '300,000+', 1994, 'Teaneck (India HQ: Chennai)', 'Tamil Nadu', 1],
        ['Google', 'google', 'Big Tech', 'Google is a global technology leader focused on improving the ways people connect with information.', '150,000+', 1998, 'Mountain View (India HQ: Bengaluru)', 'Karnataka', 1],
        ['Microsoft', 'microsoft', 'Big Tech', 'Microsoft enables digital transformation for the era of an intelligent cloud and an intelligent edge.', '220,000+', 1975, 'Redmond (India HQ: Hyderabad)', 'Telangana', 1],
        ['Amazon', 'amazon', 'Big Tech', 'Amazon is guided by four principles: customer obsession, passion for invention, commitment to operational excellence, and long-term thinking.', '1,500,000+', 1994, 'Seattle (India HQ: Hyderabad)', 'Telangana', 1],
        ['McKinsey & Company', 'mckinsey', 'Consulting', 'McKinsey & Company is a global management consulting firm that serves a broad mix of private, public, and social sector institutions.', '38,000+', 1926, 'New York (India HQ: Mumbai)', 'Maharashtra', 1],
        ['PwC', 'pwc', 'Consulting', 'PwC is a network of firms in 152 countries committed to delivering quality in assurance, advisory and tax services.', '328,000+', 1998, 'London (India HQ: Gurugram)', 'Haryana', 1],
        ['Paytm', 'paytm', 'Fintech', 'Paytm is India\'s leading financial services company, offering payments, banking, lending, and insurance.', '20,000+', 2010, 'Noida', 'Uttar Pradesh', 1],
        ['PhonePe', 'phonepe', 'Fintech', 'PhonePe is a mobile payments platform that allows users to transfer money, pay utility bills, invest in gold, and more.', '10,000+', 2015, 'Bengaluru', 'Karnataka', 1],
        ['Flipkart', 'flipkart', 'E-commerce', 'Flipkart is one of India\'s leading e-commerce marketplaces, offering millions of products across diverse categories.', '30,000+', 2007, 'Bengaluru', 'Karnataka', 1]
    ];

    $companyIdMap = [];

    foreach ($seedCompanies as $c) {
        // Check if company exists by slug
        $chk = $db->prepare("SELECT id FROM companies WHERE slug = :slug LIMIT 1");
        $chk->execute(['slug' => $c[1]]);
        $row = $chk->fetch();
        
        if (!$row) {
            $ins = $db->prepare("INSERT INTO companies (name, slug, industry, description, employee_count, founded_year, city, state, is_verified, status) 
                                 VALUES (:name, :slug, :ind, :desc, :emp, :founded, :city, :state, :verified, 'active')");
            $ins->execute([
                'name' => $c[0],
                'slug' => $c[1],
                'ind' => $c[2],
                'desc' => $c[3],
                'emp' => $c[4],
                'founded' => $c[5],
                'city' => $c[6],
                'state' => $c[7],
                'verified' => $c[8]
            ]);
            $companyIdMap[$c[1]] = $db->lastInsertId();
            echo "   Created company: {$c[0]} (ID: {$companyIdMap[$c[1]]})\n";
        } else {
            $companyIdMap[$c[1]] = $row['id'];
            // Update industry in case it was blank
            $up = $db->prepare("UPDATE companies SET industry = :ind WHERE id = :id");
            $up->execute(['ind' => $c[2], 'id' => $row['id']]);
            echo "   Company already exists: {$c[0]} (ID: {$row['id']})\n";
        }
    }

    // 2. Add sample interview questions for TCS, Google, Microsoft, and Amazon
    $questions = [
        // TCS Questions
        [
            'tcs',
            'Software Engineer',
            'Explain the Core Object-Oriented Programming (OOP) concepts with real-world analogies.',
            'OOPs stands for Object-Oriented Programming. The four main pillars are:
1. Inheritance: Child inheriting traits from a parent (e.g. Car class extending Vehicle).
2. Polymorphism: Performing a single action in different ways (e.g., sound() method behaving differently in Dog vs Cat).
3. Encapsulation: Binding data and code together and hiding internal implementation (e.g. private variables accessed via getters/setters).
4. Abstraction: Hiding complexity and showing only essential features (e.g., driving a car without knowing its detailed engine workings).',
            'easy',
            'technical'
        ],
        [
            'tcs',
            'Software Engineer',
            'What is the difference between an Abstract Class and an Interface in Java/C++?',
            'Key differences include:
- Multiple Inheritance: A class can implement multiple interfaces, but can extend only one abstract class.
- Variables: Abstract classes can have state variables, whereas interfaces can only have public static final constants.
- Methods: Abstract classes can have fully implemented methods. In older versions of Java, interfaces could only have abstract methods, though default/static methods are allowed now.
- Constructors: Abstract classes can have constructors, while interfaces cannot.',
            'medium',
            'technical'
        ],
        [
            'tcs',
            'Systems Engineer',
            'Why do you want to join TCS, and where do you see yourself in 5 years?',
            'A good answer highlights:
- TCS\'s massive global footprint, learning opportunities via platform certifications, and stability.
- Career path: Transitioning from an entry-level developer to a technical lead or project manager, specializing in high-demand technologies.',
            'easy',
            'hr'
        ],
        [
            'tcs',
            'Software Engineer',
            'Write a program to reverse a string without using built-in methods.',
            'PHP Example:
```php
function reverseString($str) {
    $len = strlen($str);
    $reversed = "";
    for ($i = $len - 1; $i >= 0; $i--) {
        $reversed .= $str[$i];
    }
    return $reversed;
}
```',
            'easy',
            'aptitude'
        ],

        // Google Questions
        [
            'google',
            'Software Engineer',
            'Given an array of integers, find the length of the longest consecutive elements sequence.',
            'Use a Hash Set to store all elements for O(1) lookups. Iterate through each element, check if it is the start of a sequence (i.e. num - 1 is not in the set). If so, count the consecutive elements (num + 1, num + 2, etc.) and update the maximum length. This achieves an O(n) time complexity.',
            'hard',
            'technical'
        ],
        [
            'google',
            'Site Reliability Engineer',
            'How does HTTPS work? Detail the TLS handshake mechanism.',
            'HTTPS is HTTP secured with TLS/SSL. Handshake steps:
1. Client Hello: Sends cipher suites and random bytes.
2. Server Hello: Returns certificate containing public key, chosen cipher suite, and server random bytes.
3. Key Exchange: Client verifies certificate, generates Pre-Master Secret, encrypts it with server\'s public key, and sends it.
4. Session Keys: Both derive Master Secret and symmetric session keys.
5. Finished: Secure encrypted communication begins.',
            'medium',
            'technical'
        ],
        [
            'google',
            'Product Manager',
            'Tell me about a time you took a significant product risk and failed. What did you learn?',
            'Structure with STAR methodology (Situation, Task, Action, Result):
- Highlight calculated risks based on signals.
- Describe the failure objectively without placing blame.
- Focus heavily on key learnings, data collection improvements, and how you applied those insights to later successes.',
            'hard',
            'behavioral'
        ],

        // Microsoft Questions
        [
            'microsoft',
            'Software Engineer',
            'Explain how to reverse a Singly Linked List in-place.',
            'Iterative approach:
- Keep track of three pointers: `prev` (initialized to null), `curr` (initialized to head), and `next`.
- Loop through the list. In each step: store `next = curr->next`, reverse link `curr->next = prev`, shift pointers `prev = curr`, `curr = next`.
- Finally, return `prev` as the new head.
- Time Complexity: O(n), Space Complexity: O(1).',
            'medium',
            'technical'
        ],
        [
            'microsoft',
            'Software Engineer',
            'What is a Deadlock in operating systems, and how can it be prevented?',
            'A deadlock is a situation where two or more processes are blocked forever, waiting for resource locks held by each other. Four Coffman conditions must hold: Mutual Exclusion, Hold & Wait, No Preemption, Circular Wait. Prevention involves breaking any of these conditions (e.g., ordering lock acquisition to prevent Circular Wait).',
            'medium',
            'technical'
        ],

        // Amazon Questions
        [
            'amazon',
            'Software Engineer',
            'Tell me about a time you had to make a quick decision without having all the required data.',
            'This evaluates the "Bias for Action" leadership principle.
- Discuss how you assessed the risks of waiting vs moving forward.
- Explain the logic behind your decision and how you mitigated potential downsides.
- Detail the outcome and how you gathered data post-decision to iterate.',
            'medium',
            'behavioral'
        ],
        [
            'amazon',
            'Support Engineer',
            'Give an example of a situation where you went above and beyond for a customer.',
            'Evaluates the "Customer Obsession" principle.
- Detail a customer issue that had serious business consequences.
- Explain how you took personal ownership, worked outside your role, and communicated clearly to resolve it.
- Show how you fixed the root cause to prevent future issues.',
            'easy',
            'behavioral'
        ]
    ];

    foreach ($questions as $q) {
        $compId = $companyIdMap[$q[0]] ?? null;
        
        // Check if question already exists for this role and text
        $chkQ = $db->prepare("SELECT id FROM interview_questions WHERE role_title = :role AND question = :q LIMIT 1");
        $chkQ->execute(['role' => $q[1], 'q' => $q[2]]);
        
        if (!$chkQ->fetch()) {
            $insQ = $db->prepare("INSERT INTO interview_questions (company_id, role_title, question, answer_hint, difficulty, question_type, status, upvotes) 
                                 VALUES (:cid, :role, :q, :hint, :diff, :qtype, 'approved', :upvotes)");
            $insQ->execute([
                'cid' => $compId,
                'role' => $q[1],
                'q' => $q[2],
                'hint' => $q[3],
                'diff' => $q[4],
                'qtype' => $q[5],
                'upvotes' => rand(5, 50)
            ]);
            echo "   Seeded question for {$q[0]} ({$q[1]})\n";
        }
    }

    echo "\n🎉 Database seeding completed successfully! All top companies and questions loaded. 🎉\n";

} catch (Exception $e) {
    echo "❌ Error during seeding: " . $e->getMessage() . "\n";
    exit(1);
}
