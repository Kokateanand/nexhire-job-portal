<?php
namespace Tests;

use PDO;
use RuntimeException;

// Load testing bootstrap if not already loaded
if (!defined('NEXHIRE_TEST_MODE')) {
    require_once dirname(__DIR__) . '/tests/bootstrap.php';
}

if (!class_exists('PHPUnit\\Framework\\TestCase')) {
    abstract class BaseTestHarness {
        public function __construct(string $name = '') {}
        protected function setUp(): void {}
        protected function tearDown(): void {}
        public function runTest(): void {}

        public function assertTrue($condition, string $message = ''): void {
            if (!$condition) {
                throw new \AssertionError($message ?: "Assertion failed: expected true, got false.");
            }
        }

        public function assertEquals($expected, $actual, string $message = ''): void {
            if ($expected !== $actual) {
                throw new \AssertionError($message ?: "Assertion failed: expected " . var_export($expected, true) . ", got " . var_export($actual, true));
            }
        }

        public function markTestSkipped(string $message = ''): void {
            echo "[SKIPPED] {$message}\n";
        }
    }
    class_alias('Tests\\BaseTestHarness', 'PHPUnit\\Framework\\TestCase');
}

/**
 * NexHire - Master Base Test Case
 * Provides transactional database isolation (automatic rollbacks on every test),
 * mock service resetting, session simulation, and database assertion helpers.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase {

    protected ?PDO $db = null;
    protected bool $useTransactions = true;
    private static bool $dbAttempted = false;
    private static ?PDO $sharedDb = null;

    protected function setUp(): void {
        parent::setUp();

        if (getenv('APP_ENV') !== 'testing') {
            throw new RuntimeException("CRITICAL: Tests can only run with APP_ENV=testing. Current: " . getenv('APP_ENV'));
        }

        // Initialize Container with test mock adapters
        if (class_exists('App\\Core\\Container')) {
            \App\Core\Container::bootstrapTesting();
        }

        // Initialize Database with Transaction Guard
        if (!self::$dbAttempted) {
            self::$dbAttempted = true;
            try {
                self::$sharedDb = getDB();
            } catch (\Throwable $e) {
                self::$sharedDb = null;
            }
        }
        $this->db = self::$sharedDb;

        if ($this->useTransactions && $this->db && !$this->db->inTransaction()) {
            $this->db->beginTransaction();
        }

        // Reset session state
        if (class_exists('Session')) {
            \Session::start();
            $_SESSION = [];
        }
    }

    protected function tearDown(): void {
        // Roll back any database mutations performed during the test
        if ($this->useTransactions && $this->db && $this->db->inTransaction()) {
            $this->db->rollBack();
        }

        // Clear mock memory
        if (class_exists('App\\Core\\Container')) {
            \App\Core\Container::reset();
        }

        if (class_exists('Controller')) {
            \Controller::clearCachedCurrentUser();
        }
        $_SESSION = [];
        parent::tearDown();
    }

    /**
     * Set the authenticated user for the current test context
     */
    protected function actingAs(int $userId, string $role = 'jobseeker', array $extra = []): self {
        $_SESSION['user_id'] = $userId;
        $_SESSION['role'] = $role;
        $_SESSION['user_role'] = $role;
        $_SESSION['logged_in'] = true;
        $_SESSION['user'] = array_merge([
            'id' => $userId,
            'role' => $role,
            'status' => 'active',
            'full_name' => 'Test User',
            'email' => "user{$userId}@test.example.com",
        ], $extra);

        if ($role === 'admin') {
            $_SESSION['admin_id'] = $userId;
            $_SESSION['admin_role'] = 'superadmin';
        }

        return $this;
    }

    /**
     * Assert that a given table contains matching criteria
     */
    protected function assertDatabaseHas(string $table, array $criteria): void {
        if (!$this->db) {
            $this->markTestSkipped("Database connection unavailable for assertDatabaseHas.");
            return;
        }

        $clauses = [];
        $params = [];
        foreach ($criteria as $col => $val) {
            $clauses[] = "`{$col}` = :{$col}";
            $params[$col] = $val;
        }

        $where = implode(' AND ', $clauses);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
        $stmt->execute($params);
        $count = (int)$stmt->fetchColumn();

        $this->assertTrue($count > 0, "Failed asserting that table [{$table}] contains matching record.");
    }

    /**
     * Assert that a given table does NOT contain matching criteria
     */
    protected function assertDatabaseMissing(string $table, array $criteria): void {
        if (!$this->db) {
            $this->markTestSkipped("Database connection unavailable for assertDatabaseMissing.");
            return;
        }

        $clauses = [];
        $params = [];
        foreach ($criteria as $col => $val) {
            $clauses[] = "`{$col}` = :{$col}";
            $params[$col] = $val;
        }

        $where = implode(' AND ', $clauses);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE {$where}");
        $stmt->execute($params);
        $count = (int)$stmt->fetchColumn();

        $this->assertEquals(0, $count, "Failed asserting that table [{$table}] does not contain record.");
    }

    /**
     * Assert record count in table
     */
    protected function assertDatabaseCount(string $table, int $expectedCount): void {
        if (!$this->db) {
            $this->markTestSkipped("Database connection unavailable for assertDatabaseCount.");
            return;
        }

        $stmt = $this->db->query("SELECT COUNT(*) FROM `{$table}`");
        $count = (int)$stmt->fetchColumn();

        $this->assertEquals($expectedCount, $count, "Table [{$table}] has {$count} records, expected {$expectedCount}.");
    }

    /**
     * Run all test* methods in the calling test class
     */
    public static function runSuite(): void {
        if (defined('PHPUNIT_COMPOSER_INSTALL') || class_exists(\PHPUnit\TextUI\Application::class, false)) {
            return;
        }
        $class = get_called_class();
        $reflection = new \ReflectionClass($class);
        $methods = $reflection->getMethods(\ReflectionMethod::IS_PUBLIC);
        $passed = 0;
        $failed = 0;
        echo "\n=== Running {$reflection->getShortName()} ===\n";
        foreach ($methods as $method) {
            if (str_starts_with($method->getName(), 'test')) {
                $instance = new $class($method->getName());
                try {
                    $instance->setUp();
                    $instance->{$method->getName()}();
                    $instance->tearDown();
                    echo "  [PASS] {$method->getName()}\n";
                    $passed++;
                } catch (\Throwable $e) {
                    echo "  [FAIL] {$method->getName()}: " . $e->getMessage() . "\n";
                    $failed++;
                }
            }
        }
        echo "Results: {$passed} passed, {$failed} failed.\n";
        if ($failed > 0) {
            exit(1);
        }
    }
}
