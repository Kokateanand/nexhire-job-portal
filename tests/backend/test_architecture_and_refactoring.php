<?php
/**
 * NexHire - Architecture and Refactoring Verification Suite
 * Validates the Service Layer, Split Admin Controllers, Router Middleware Pipeline,
 * Model Whitelisting, View Cleanliness, and Modular Helpers.
 */

// Load configurations and bootstrap cleanly on isolated throwaway or test DB
require_once dirname(__DIR__) . '/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once APP_PATH . '/Config/database.php';
require_once APP_PATH . '/Core/Container.php';
require_once APP_PATH . '/Core/Session.php';
require_once APP_PATH . '/Core/helpers.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once APP_PATH . '/Core/RateLimiter.php';
require_once APP_PATH . '/Core/Router.php';
require_once APP_PATH . '/Core/Controller.php';
require_once APP_PATH . '/Core/Model.php';
require_once APP_PATH . '/Core/Mailer.php';

// Autoload services
foreach (glob(APP_PATH . '/Services/*.php') as $sf) {
    require_once $sf;
}
// Autoload models
foreach (glob(APP_PATH . '/Models/*.php') as $mf) {
    require_once $mf;
}
// Autoload controllers
foreach (glob(APP_PATH . '/Controllers/*.php') as $cf) {
    require_once $cf;
}

$totalAssertions = 0;
$passedAssertions = 0;

function assertCustom(bool $condition, string $testName, string $details = ''): void {
    global $totalAssertions, $passedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo "  [PASS] {$testName}\n";
    } else {
        echo "  [FAIL] {$testName} - {$details}\n";
    }
}

echo "====================================================================\n";
echo "       NexHire Architecture & Code Quality Refactoring Suite        \n";
echo "====================================================================\n\n";

// -------------------------------------------------------------------------
// SECTION 1: Service Layer Verification (9 Focused Services)
// -------------------------------------------------------------------------
echo "--- Section 1: Service Layer Architecture ---\n";

// 1.1 ApplicationService
assertCustom(class_exists('ApplicationService'), "ApplicationService class exists");
$appService = new ApplicationService();
assertCustom(method_exists($appService, 'apply'), "ApplicationService::apply method exists");
assertCustom(method_exists($appService, 'withdraw'), "ApplicationService::withdraw method exists");
assertCustom(method_exists($appService, 'updateStatus'), "ApplicationService::updateStatus method exists");

// Test apply validation with nonexistent job
$applyRes = $appService->apply(99999999, 1);
assertCustom($applyRes['success'] === false, "ApplicationService::apply rejects inactive/missing jobs", $applyRes['error'] ?? '');

// 1.2 PaymentService
assertCustom(class_exists('PaymentService'), "PaymentService class exists");
$payService = new PaymentService();
assertCustom(method_exists($payService, 'verifySignature'), "PaymentService::verifySignature method exists");
assertCustom(method_exists($payService, 'recordTransaction'), "PaymentService::recordTransaction method exists");
assertCustom(method_exists($payService, 'refund'), "PaymentService::refund method exists");

// Test signature verification
$secret = 'test_secret_key_12345';
$orderId = 'order_abc123';
$paymentId = 'pay_xyz789';
$validSig = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
$invalidSig = 'tampered_signature_hex';

assertCustom($payService->verifySignature($orderId, $paymentId, $validSig, $secret) === true, "PaymentService validates authentic HMAC signature");
assertCustom($payService->verifySignature($orderId, $paymentId, $invalidSig, $secret) === false, "PaymentService rejects forged/tampered signature");

// 1.3 SubscriptionService
assertCustom(class_exists('SubscriptionService'), "SubscriptionService class exists");
$subService = new SubscriptionService();
assertCustom(method_exists($subService, 'getQuota'), "SubscriptionService::getQuota method exists");
assertCustom(method_exists($subService, 'canPostJob'), "SubscriptionService::canPostJob method exists");
assertCustom(method_exists($subService, 'canViewResume'), "SubscriptionService::canViewResume method exists");
assertCustom(method_exists($subService, 'getActivePlans'), "SubscriptionService::getActivePlans method exists");

// 1.4 KycService
assertCustom(class_exists('KycService'), "KycService class exists");
$kycService = new KycService();
assertCustom(method_exists($kycService, 'toggleCompanyVerification'), "KycService::toggleCompanyVerification method exists");
assertCustom(method_exists($kycService, 'verifyCompanyDocument'), "KycService::verifyCompanyDocument method exists");
assertCustom(method_exists($kycService, 'rejectCompanyDocument'), "KycService::rejectCompanyDocument method exists");
assertCustom(method_exists($kycService, 'approveRecruiter'), "KycService::approveRecruiter method exists");

// 1.5 InterviewService
assertCustom(class_exists('InterviewService'), "InterviewService class exists");
$ivService = new InterviewService();
assertCustom(method_exists($ivService, 'generateRoomToken'), "InterviewService::generateRoomToken method exists");
assertCustom(method_exists($ivService, 'lookupPanelToken'), "InterviewService::lookupPanelToken method exists");
assertCustom(method_exists($ivService, 'invitePanelist'), "InterviewService::invitePanelist method exists");
assertCustom(method_exists($ivService, 'schedule'), "InterviewService::schedule method exists");
assertCustom(method_exists($ivService, 'saveFeedback'), "InterviewService::saveFeedback method exists");

$roomToken = $ivService->generateRoomToken(1, 1);
assertCustom(is_string($roomToken) && strlen($roomToken) >= 32, "InterviewService generates high-entropy room token");

// 1.6 NotificationService
assertCustom(class_exists('NotificationService'), "NotificationService class exists");
$notifService = new NotificationService();
assertCustom(method_exists($notifService, 'send'), "NotificationService::send method exists");
assertCustom(method_exists($notifService, 'markAsRead'), "NotificationService::markAsRead method exists");
assertCustom(method_exists($notifService, 'getUnreadCount'), "NotificationService::getUnreadCount method exists");
assertCustom(method_exists($notifService, 'isPreferenceEnabled'), "NotificationService::isPreferenceEnabled method exists");

// 1.7 EmailService
assertCustom(class_exists('EmailService'), "EmailService class exists");
$emailService = new EmailService();
assertCustom(method_exists($emailService, 'sendWelcomeEmail'), "EmailService::sendWelcomeEmail method exists");
assertCustom(method_exists($emailService, 'sendOtpEmail'), "EmailService::sendOtpEmail method exists");
assertCustom(method_exists($emailService, 'sendApplicationStatusEmail'), "EmailService::sendApplicationStatusEmail method exists");
assertCustom(method_exists($emailService, 'sendInterviewInvitationEmail'), "EmailService::sendInterviewInvitationEmail method exists");
assertCustom(method_exists($emailService, 'sendPaymentReceiptEmail'), "EmailService::sendPaymentReceiptEmail method exists");

// 1.8 AiService
assertCustom(class_exists('AiService'), "AiService class exists");
$aiService = new AiService();
assertCustom(method_exists($aiService, 'generateCoverLetter'), "AiService::generateCoverLetter method exists");
assertCustom(method_exists($aiService, 'parseResume'), "AiService::parseResume method exists");
assertCustom(method_exists($aiService, 'tailorResume'), "AiService::tailorResume method exists");
assertCustom(method_exists($aiService, 'generateJobDescription'), "AiService::generateJobDescription method exists");
assertCustom(method_exists($aiService, 'generateInterviewQuestions'), "AiService::generateInterviewQuestions method exists");

$jd = $aiService->generateJobDescription('PHP Architect', 'Technology', ['PHP', 'MySQL', 'Architecture']);
assertCustom(!empty($jd) && str_contains($jd, 'PHP Architect'), "AiService generates structured job description");

$questions = $aiService->generateInterviewQuestions('Senior Software Engineer');
assertCustom(is_array($questions) && count($questions) >= 3, "AiService produces structured interview questions");

// 1.9 FileUploadService
assertCustom(class_exists('FileUploadService'), "FileUploadService class exists");
$fileService = new FileUploadService();
assertCustom(method_exists($fileService, 'uploadResume'), "FileUploadService::uploadResume method exists");
assertCustom(method_exists($fileService, 'uploadKycDocument'), "FileUploadService::uploadKycDocument method exists");
assertCustom(method_exists($fileService, 'uploadCompanyLogo'), "FileUploadService::uploadCompanyLogo method exists");
assertCustom(method_exists($fileService, 'uploadAvatar'), "FileUploadService::uploadAvatar method exists");

// Reject empty/tampered file uploads gracefully
$fakeFile = ['error' => UPLOAD_ERR_NO_FILE, 'name' => 'bad.exe', 'size' => 100, 'tmp_name' => ''];
$uploadRes = $fileService->uploadResume($fakeFile);
assertCustom($uploadRes['success'] === false, "FileUploadService rejects invalid file structures gracefully");

echo "\n--- Section 2: Split AdminController Verification ---\n";

// 2.1 Concrete Domain Controllers
assertCustom(class_exists('AdminJobController'), "AdminJobController exists as independent domain controller");
assertCustom(class_exists('AdminUserController'), "AdminUserController exists as independent domain controller");
assertCustom(class_exists('AdminBillingController'), "AdminBillingController exists as independent domain controller");
assertCustom(class_exists('AdminSystemController'), "AdminSystemController exists as independent domain controller");
assertCustom(class_exists('AdminCmsController'), "AdminCmsController exists as independent domain controller");

// Verify inheritance from base Controller
assertCustom(is_subclass_of('AdminJobController', 'Controller'), "AdminJobController extends Controller");
assertCustom(is_subclass_of('AdminUserController', 'Controller'), "AdminUserController extends Controller");
assertCustom(is_subclass_of('AdminBillingController', 'Controller'), "AdminBillingController extends Controller");
assertCustom(is_subclass_of('AdminSystemController', 'Controller'), "AdminSystemController extends Controller");
assertCustom(is_subclass_of('AdminCmsController', 'Controller'), "AdminCmsController extends Controller");

// Verify specific domain methods are callable on split controllers
assertCustom(method_exists('AdminJobController', 'jobs'), "AdminJobController::jobs method exists");
assertCustom(method_exists('AdminJobController', 'createJob'), "AdminJobController::createJob method exists");
assertCustom(method_exists('AdminUserController', 'users'), "AdminUserController::users method exists");
assertCustom(method_exists('AdminUserController', 'verifyCompany'), "AdminUserController::verifyCompany method exists");
assertCustom(method_exists('AdminBillingController', 'subscriptions'), "AdminBillingController::subscriptions method exists");
assertCustom(method_exists('AdminSystemController', 'maintenance'), "AdminSystemController::maintenance method exists");
assertCustom(method_exists('AdminCmsController', 'blogsList'), "AdminCmsController::blogsList method exists");

// 2.2 AdminController Facade Backward Compatibility
assertCustom(class_exists('AdminController'), "AdminController facade exists");
assertCustom(method_exists('AdminController', 'dashboard'), "AdminController::dashboard exists");
assertCustom(method_exists('AdminController', 'jobs'), "AdminController retains AdminJobTrait::jobs for backward compatibility");
assertCustom(method_exists('AdminController', 'users'), "AdminController retains AdminUserTrait::users for backward compatibility");
assertCustom(method_exists('AdminController', 'subscriptions'), "AdminController retains AdminBillingTrait::subscriptions for backward compatibility");
assertCustom(method_exists('AdminController', 'maintenance'), "AdminController retains AdminSystemTrait::maintenance for backward compatibility");
assertCustom(method_exists('AdminController', 'blogsList'), "AdminController retains AdminCmsTrait::blogsList for backward compatibility");

echo "\n--- Section 3: Router Middleware Pipeline Enhancement ---\n";

$router = new Router();
assertCustom(method_exists($router, 'middleware'), "Router::middleware chaining method exists");
assertCustom(method_exists('Router', 'registerMiddleware'), "Router::registerMiddleware static registry exists");

// Test custom middleware registration
$customExecuted = false;
Router::registerMiddleware('test_custom_mw', function($arg) use (&$customExecuted) {
    $customExecuted = true;
    return true;
});

// Use reflection to test runMiddlewarePipeline
$refl = new ReflectionClass('Router');
$pipelineMethod = $refl->getMethod('runMiddlewarePipeline');
$pipelineMethod->setAccessible(true);

$resCustom = $pipelineMethod->invoke($router, ['test_custom_mw:arg1']);
assertCustom($resCustom === true && $customExecuted === true, "Router executes registered custom middleware correctly");

// Test throttle middleware integration
$throttleSuccess = $pipelineMethod->invoke($router, ['throttle:100,60']);
assertCustom($throttleSuccess === true, "Router throttle middleware allows requests within limit");

echo "\n--- Section 4: Model Field Whitelisting (\$fillable) Verification ---\n";

$modelsToVerify = [
    'User', 'Profile', 'Job', 'Application', 'Company',
    'Category', 'SavedJob', 'Notification', 'OTP', 'LoginAttempt'
];

foreach ($modelsToVerify as $modelName) {
    assertCustom(class_exists($modelName), "Model {$modelName} exists");
    $instance = new $modelName();
    $fillable = $instance->getFillable();
    assertCustom(is_array($fillable) && !empty($fillable), "Model {$modelName} has non-empty protected \$fillable", "Count: " . count($fillable));
}

// Verify unwhitelisted field stripping in Model
$userModel = new User();
$reflModel = new ReflectionClass('Model');
$fillableProp = $reflModel->getProperty('fillable');
$fillableProp->setAccessible(true);
$userFillable = $fillableProp->getValue($userModel);

$testInput = [
    'email' => 'test_audit@example.com',
    'password' => 'secret123',
    'role' => 'admin',
    'malicious_column' => 'DROP TABLE users',
    'is_superadmin' => 1
];

$sanitized = array_intersect_key($testInput, array_flip($userFillable));
assertCustom(!isset($sanitized['malicious_column']), "Model mass-assignment strips unwhitelisted malicious_column");
assertCustom(!isset($sanitized['is_superadmin']), "Model mass-assignment strips unwhitelisted is_superadmin");

echo "\n--- Section 5: View Database Purity Verification ---\n";

$rawDbHits = 0;
$directModelInstantiations = 0;
$forbiddenModels = ['user', 'job', 'application', 'company', 'profile'];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(VIEWS_PATH));
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $toks = token_get_all((string)file_get_contents($file->getPathname()));
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $tk = $toks[$i];
        if (is_array($tk) && $tk[0] === T_STRING && strtolower($tk[1]) === 'getdb') {
            $j = $i + 1;
            while ($j < $n && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j < $n && $toks[$j] === '(') {
                $rawDbHits++;
            }
        } elseif (is_array($tk) && $tk[0] === T_NEW) {
            $j = $i + 1;
            while ($j < $n && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) {
                $j++;
            }
            if ($j < $n && is_array($toks[$j]) && $toks[$j][0] === T_STRING && in_array(strtolower($toks[$j][1]), $forbiddenModels, true)) {
                $directModelInstantiations++;
            }
        }
    }
}

assertCustom($rawDbHits === 0, "All views have 0 executable getDB() calls via PHP tokenizer AST (Actual: {$rawDbHits})");
assertCustom($directModelInstantiations === 0, "All views have 0 direct model instantiations via PHP tokenizer AST (Actual: {$directModelInstantiations})");

echo "\n--- Section 6: Modular Helpers Verification ---\n";

assertCustom(function_exists('isSafeUrl'), "isSafeUrl function is available globally");
assertCustom(function_exists('safeHttpRequest'), "safeHttpRequest function is available globally");
assertCustom(function_exists('cspNonce'), "cspNonce function is available globally");
assertCustom(function_exists('formatCurrency'), "formatCurrency function is available globally");
assertCustom(function_exists('formatDate'), "formatDate function is available globally");
assertCustom(function_exists('statusBadgeClass'), "statusBadgeClass function is available globally");
assertCustom(function_exists('statusLabel'), "statusLabel function is available globally");
assertCustom(function_exists('callAI'), "callAI function is available globally");

// Test security helper SSRF prevention
assertCustom(isSafeUrl('http://127.0.0.1/admin') === false, "SecurityHelpers blocks 127.0.0.1 loopback SSRF");
assertCustom(isSafeUrl('http://169.254.169.254/latest/meta-data/') === false, "SecurityHelpers blocks cloud metadata SSRF");
assertCustom(isSafeUrl('https://example.com/api/test') === true, "SecurityHelpers permits public safe URL");

// Test formatting helpers
assertCustom(formatCurrency(1500) === '₹1,500.00', "ViewHelpers formats Indian Rupee currency correctly");
assertCustom(statusBadgeClass('applied') === 'badge-info', "ViewHelpers returns correct badge CSS class");
assertCustom(statusLabel('under_review') === 'Under Review', "ViewHelpers converts status snake_case to Title Case");

echo "\n--- Section 7: Dependency Injection Container & Service Locator ---\n";
assertCustom(class_exists('Container'), "Container class exists");
$c = Container::getInstance();
assertCustom($c instanceof Container, "Container::getInstance returns Container instance");
assertCustom(function_exists('app'), "app() helper function exists");
assertCustom(app() instanceof Container, "app() returns Container instance");
$resolvedIv = app(InterviewService::class);
assertCustom($resolvedIv instanceof InterviewService, "app(InterviewService::class) resolves service instance");
$resolvedApp = app(ApplicationService::class);
assertCustom($resolvedApp instanceof ApplicationService, "app(ApplicationService::class) resolves service instance");

// Test singleton registration
$c->singleton('custom_test_singleton', function() {
    return (object)['time' => microtime(true), 'token' => bin2hex(random_bytes(8))];
});
$inst1 = app('custom_test_singleton');
$inst2 = app('custom_test_singleton');
assertCustom($inst1 === $inst2 && $inst1->token === $inst2->token, "Container::singleton returns identical instance across resolutions");

echo "\n====================================================================\n";
echo "Summary: {$passedAssertions} / {$totalAssertions} assertions passed.\n";
echo "====================================================================\n";

exit($passedAssertions === $totalAssertions ? 0 : 1);
