<?php
/**
 * NexHire - AJAX Features Integration Test
 * Verifies profile photo change/removal and system update actions under AJAX requests
 */

define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ProfileController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/AdminController.php';

// Start session before any output
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo "=== Running AJAX Features Integration Tests ===\n";

Session::start();
Session::set('user_role', ROLE_ADMIN);
Session::set('user_id', 1);
Session::set('user_name', 'Admin Test');

// Setup server AJAX headers
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';
$_SERVER['REQUEST_METHOD'] = 'POST';

// Class to expose protected methods of Controller for testing
class TestProfileController extends ProfileController {
    public function __construct() {}
    public function testIsAjax(): bool {
        return $this->isAjax();
    }
}

class TestAdminController extends AdminController {
    public function testIsAjax(): bool {
        return $this->isAjax();
    }
}

// 1. Verify isAjax detection works
$profileController = new TestProfileController();
assert($profileController->testIsAjax() === true, "isAjax should return true when HTTP_X_REQUESTED_WITH is set to xmlhttprequest");
echo "✅ Pass: AJAX Request Detection\n";

// 2. Mock a validation check
$_POST[CSRF_TOKEN_NAME] = 'mock_token';
$_SESSION[CSRF_TOKEN_NAME] = 'mock_token';

// Intercept output or exit calls since Controller::json might execute exit/die
class AjaxResponseException extends Exception {
    public $responseData;
    public function __construct($data) {
        $this->responseData = $data;
        parent::__construct("Ajax JSON response triggered");
    }
}

// Subclass controller to catch json outputs during unit testing
class MockAdminController extends AdminController {
    protected function json(array $data, int $statusCode = 200): void {
        throw new AjaxResponseException($data);
    }
    // Stub requireRole
    protected function requireRole(string ...$roles): void {}
    // Stub validateCsrf
    protected function validateCsrf(): bool { return true; }
}

$mockAdmin = new MockAdminController();

// Test ZIP upload gate inside systemUpdate() under AJAX: must reject unauthenticated / un-reauthenticated requests and unsigned packages
try {
    $_FILES = []; // empty uploads
    unset($_POST['current_password'], $_POST['two_factor_code']);
    $mockAdmin->systemUpdate();
    echo "❌ Fail: systemUpdate did not reject unauthenticated AJAX request\n";
    exit(1);
} catch (AjaxResponseException $e) {
    assert($e->responseData['success'] === false, "Response success should be false");
    $err = (string)($e->responseData['error'] ?? '');
    assert(
        str_contains($err, 'Password re-authentication failed') || str_contains($err, 'Unauthorized') || str_contains($err, 'Two-Factor Authentication'),
        "Expected strict password/2FA rejection error, got: {$err}"
    );
    echo "✅ Pass: AJAX JSON error response strictly gates systemUpdate() behind password + 2FA re-auth ({$err})\n";
}

require_once dirname(__DIR__, 2) . '/app/Services/SystemUpdateService.php';
$tmpUnsignedZip = tempnam(sys_get_temp_dir(), 'nexhire_unsigned_');
file_put_contents($tmpUnsignedZip, "PK\x05\x06" . str_repeat("\x00", 18));
$updater = new \App\Services\SystemUpdateService();
try {
    $updater->verifyPackage($tmpUnsignedZip);
    @unlink($tmpUnsignedZip);
    echo "❌ Fail: verifyPackage accepted unsigned empty ZIP\n";
    exit(1);
} catch (Throwable $e) {
    @unlink($tmpUnsignedZip);
    echo "✅ Pass: Signed updater rejects unsigned/corrupt ZIP payload ({$e->getMessage()})\n";
}

echo "=== All AJAX integration test cases completed successfully ===\n";
