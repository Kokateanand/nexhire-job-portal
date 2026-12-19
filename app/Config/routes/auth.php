<?php
/**
 * NexHire - Authentication & Onboarding Routes
 * Login, 2FA, register, OTP verification, password reset, admin login, and captcha.
 * @var Router $router
 */

// ============================================
// AUTHENTICATION
// ============================================
$router->get('/login', 'AuthController', 'showLogin', 'login');
$router->post('/login', 'AuthController', 'login', 'login.submit')->middleware(['throttle:30,1']);
$router->get('/login/2fa', 'AuthController', 'show2FA', 'login.2fa');
$router->post('/login/2fa', 'AuthController', 'verify2FA', 'login.2fa.submit')->middleware(['throttle:10,1']);
$router->get('/login/2fa/setup', 'AuthController', 'showMandatory2FASetup', 'login.2fa.setup');
$router->post('/login/2fa/setup', 'AuthController', 'completeMandatory2FASetup', 'login.2fa.setup.submit')->middleware(['throttle:10,1']);
$router->get('/login/otp', 'AuthController', 'showLoginOtp', 'login.otp');
$router->post('/login/otp', 'AuthController', 'verifyLoginOtp', 'login.otp.submit')->middleware(['throttle:15,1']);
$router->post('/login/otp/resend', 'AuthController', 'resendLoginOtp', 'login.otp.resend')->middleware(['throttle:10,1']);
$router->get('/register', 'AuthController', 'showRegister', 'register');
$router->post('/register', 'AuthController', 'register', 'register.submit')->middleware(['throttle:15,1']);
// Recruiter Registration — Naukri-style 2-step wizard
$router->get('/register/recruiter', 'AuthController', 'showRecruiterRegister', 'register.recruiter');
$router->post('/register/recruiter/step1', 'AuthController', 'recruiterStep1Submit', 'register.recruiter.step1')->middleware(['throttle:15,1']);
$router->get('/register/recruiter/step2', 'AuthController', 'showRecruiterStep2', 'register.recruiter.step2');
$router->post('/register/recruiter/step2', 'AuthController', 'recruiterStep2Submit', 'register.recruiter.step2.submit')->middleware(['throttle:15,1']);
$router->get('/verify-account', 'AuthController', 'showVerifyAccount', 'verify.account');
$router->post('/verify-account/submit', 'AuthController', 'verifyAccountSubmit', 'verify.account.submit')->middleware(['throttle:15,1']);
$router->post('/verify-account/resend', 'AuthController', 'resendAccountOtp', 'verify.account.resend')->middleware(['throttle:10,1']);
$router->post('/verify-account/update-mobile', 'AuthController', 'updatePendingMobile', 'verify.account.update_mobile')->middleware(['throttle:5,1']);
$router->get('/verify-otp', 'AuthController', 'showVerifyOtp', 'verify.otp');
$router->post('/verify-otp', 'AuthController', 'verifyOtp', 'verify.otp.submit')->middleware(['throttle:15,1']);
$router->post('/resend-otp', 'AuthController', 'resendOtp', 'resend.otp')->middleware(['throttle:10,1']);
$router->get('/forgot-password', 'AuthController', 'showForgotPassword', 'forgot.password');
$router->post('/forgot-password', 'AuthController', 'forgotPassword', 'forgot.password.submit')->middleware(['throttle:10,1']);
$router->get('/reset-password', 'AuthController', 'showResetPassword', 'reset.password');
$router->post('/reset-password', 'AuthController', 'resetPassword', 'reset.password.submit')->middleware(['throttle:10,1']);
$router->get('/logout', 'AuthController', 'logout', 'logout');
$router->post('/logout', 'AuthController', 'logout', 'logout.post');
$router->get('/api/captcha/challenge', 'AuthController', 'getCaptchaChallenge', 'api.captcha.challenge');
$router->post('/api/captcha/verify', 'AuthController', 'verifyCaptcha', 'api.captcha.verify')->middleware(['throttle:30,1']);
$router->post('/api/v1/captcha/verify', 'AuthController', 'verifyCaptcha', 'api.v1.captcha.verify')->middleware(['throttle:30,1']);

// Secure Customizable Admin Login Routes
$adminLoginPath = getSetting('admin_login_path', 'admin-login');

$router->get('/' . $adminLoginPath, 'AuthController', 'showAdminLogin', 'admin.login');
$router->post('/' . $adminLoginPath, 'AuthController', 'adminLogin', 'admin.login.submit')->middleware(['throttle:20,1']);

// Role login aliases
if ($adminLoginPath !== 'admin/login') {
    $router->get('/admin/login', 'AuthController', 'showAdminLogin', 'admin.login.alias');
    $router->post('/admin/login', 'AuthController', 'adminLogin', 'admin.login.alias.submit')->middleware(['throttle:20,1']);
}
$router->get('/seeker/login', 'AuthController', 'showLogin', 'seeker.login.alias');
$router->post('/seeker/login', 'AuthController', 'login', 'seeker.login.alias.submit')->middleware(['throttle:30,1']);
$router->get('/recruiter/login', 'AuthController', 'showLogin', 'recruiter.login.alias');
$router->post('/recruiter/login', 'AuthController', 'login', 'recruiter.login.alias.submit')->middleware(['throttle:30,1']);



