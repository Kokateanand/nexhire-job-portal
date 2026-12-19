<?php
namespace Tests\Unit;

require_once dirname(__DIR__) . '/TestCase.php';

use Tests\TestCase;

class TransactionalIsolationTest extends TestCase {

    public function testActingAsAuthenticatesSession(): void {
        $this->actingAs(42, 'recruiter', ['company_id' => 7]);

        $this->assertEquals(42, $_SESSION['user_id']);
        $this->assertEquals('recruiter', $_SESSION['role']);
        $this->assertEquals(7, $_SESSION['user']['company_id']);
    }

    public function testEnvironmentSafetyGuardEnforcesTestingMode(): void {
        $this->assertEquals('testing', getenv('APP_ENV'));
        $this->assertTrue(defined('NEXHIRE_TEST_MODE'));
    }
}

TransactionalIsolationTest::runSuite();
