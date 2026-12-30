<?php
/**
 * NexHire - Version 1 Auth API Controller
 * Stateless authentication, token issuance, user profile, and token revocation.
 */

namespace App\Controllers\Api\v1;

use App\Controllers\Api\BaseApiController;
use ApiToken;
use User;
use Throwable;

class AuthApiController extends BaseApiController {

    /**
     * Issue an API token with credentials
     * POST /api/v1/auth/token
     */
    public function issueToken(): void {
        if (!\RateLimiter::acquireConcurrencySlot('auth', 8)) {
            \RateLimiter::respond503(3, 'Authentication service is temporarily busy. Please retry.');
            return;
        }
        $body = $this->getJsonBody();
        $email = trim($body['email'] ?? '');
        $password = $body['password'] ?? '';
        $tokenName = trim($body['token_name'] ?? 'API Client');
        $requestedExpiresIn = isset($body['expires_in']) ? (int)$body['expires_in'] : null;

        $errors = [];
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'A valid email address is required.';
        }
        if (empty($password) || !is_string($password)) {
            $errors['password'] = 'Password is required.';
        }

        if (!empty($errors)) {
            $this->respondValidationError($errors);
        }

        // Check Login Rate Limiting (per user and per IP)
        if (!\RateLimiter::checkLogin($email, 10, 900, 30, 900)) {
            \App\Services\AuditService::logFailedLogin($email, 'api_rate_limited', null, ['ip' => \RateLimiter::getClientIp()]);
            $this->respondRateLimited('Too many authentication attempts. Please wait 15 minutes before trying again.', 900);
            return;
        }

        try {
            $userModel = new User();
            $user = $userModel->findByEmail($email);

            if (!$user) {
                User::verifyDummyPassword($password);
                \App\Services\AuditService::logFailedLogin($email, 'user_not_found', null);
                $this->respondUnauthorized('Invalid credentials provided.', 'INVALID_CREDENTIALS');
                return;
            }
            if (!$userModel->verifyPassword($password, $user['password_hash'])) {
                \App\Services\AuditService::logFailedLogin($email, 'invalid_password', (int)$user['id']);
                $this->respondUnauthorized('Invalid credentials provided.', 'INVALID_CREDENTIALS');
                return;
            }

            // Automatic password rehash on API token issuance
            if (User::needsRehash($user['password_hash'])) {
                $newHash = User::hashPassword($password);
                $userModel->update($user['id'], ['password_hash' => $newHash]);
                $user['password_hash'] = $newHash;
                logActivity('api_password_rehash', "Password hash upgraded to latest algorithm via API for user #{$user['id']}");
            }

            // Mandatory MFA guard for Administrator API authentication
            if (($user['role'] ?? '') === ROLE_ADMIN && (empty($user['two_factor_enabled']) || empty($user['two_factor_secret']))) {
                $this->respondForbidden('Two-Factor Authentication is mandatory for administrator accounts. Enroll 2FA via the web admin portal first.', 'MFA_SETUP_REQUIRED', [
                    'mfa_setup_required' => true,
                ]);
                return;
            }

            // Multi-Factor Authentication (MFA/TOTP) enforcement for API clients
            if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
                $mfaCode = trim((string)($body['totp_code'] ?? $body['code'] ?? $body['otp'] ?? ''));
                if (empty($mfaCode)) {
                    $this->respondForbidden('Multi-factor authentication (MFA/TOTP) code is required.', 'MFA_REQUIRED', [
                        'mfa_required' => true,
                        'mfa_type'     => 'totp',
                    ]);
                    return;
                }

                $matchedSlice = \TwoFactorService::verifyCodeWithSlice($user['two_factor_secret'], $mfaCode);
                $usedBackup = false;
                $newBackupCodes = null;

                if ($matchedSlice === null && !empty($user['two_factor_recovery_codes'])) {
                    $newBackupCodes = \TwoFactorService::verifyBackupCode($mfaCode, $user['two_factor_recovery_codes']);
                    if ($newBackupCodes !== null) {
                        $usedBackup = true;
                    }
                }

                if ($matchedSlice === null && !$usedBackup) {
                    $this->respondUnauthorized('Invalid MFA security code or recovery code provided.', 'INVALID_MFA_CODE');
                    return;
                }

                if (!$usedBackup && !empty($user['last_2fa_slice']) && $matchedSlice <= (int)$user['last_2fa_slice']) {
                    $this->respondUnauthorized('MFA security code has already been used. Please provide a new code.', 'REPLAYED_MFA_CODE');
                    return;
                }

                // Update last_2fa_slice or burn backup recovery code
                $apiUpdate = [];
                if (!$usedBackup) {
                    $apiUpdate['last_2fa_slice'] = $matchedSlice;
                } else {
                    $apiUpdate['two_factor_recovery_codes'] = json_encode($newBackupCodes);
                    logActivity('api_2fa_backup_code_used', "API authentication used backup recovery code for user #{$user['id']}");
                }
                $userModel->update($user['id'], $apiUpdate);
            }

            if ($user['status'] !== 'active') {
                $this->respondForbidden('Your account is not active. Please contact support.', 'ACCOUNT_INACTIVE');
            }

            \RateLimiter::clearLogin($email);

            $apiTokenModel = new ApiToken();
            $allowedAbilities = ['*', 'jobs:read', 'jobs:write', 'jobs:delete', 'applications:read', 'applications:write'];
            $abilities = ['*'];
            if (!empty($body['abilities']) && is_array($body['abilities'])) {
                $filtered = array_values(array_unique(array_intersect(
                    array_filter($body['abilities'], 'is_string'),
                    $allowedAbilities
                )));
                $abilities = !empty($filtered) ? $filtered : ['jobs:read'];
            }

            require_once APP_PATH . '/Core/JWTService.php';
            $accessTtl = \App\Core\JWTService::clampAccessTtl($requestedExpiresIn);
            $refreshTtl = \App\Core\JWTService::getRefreshTtl(isset($body['refresh_expires_in']) ? (int)$body['refresh_expires_in'] : null);

            $format = strtolower(trim((string)($body['token_format'] ?? $body['format'] ?? 'jwt')));
            if ($format !== 'opaque') {
                $accessJti = bin2hex(random_bytes(16));
                $familyId = bin2hex(random_bytes(12));

                $jwtPayload = [
                    'sub'       => (int)$user['id'],
                    'role'      => $user['role'],
                    'email'     => $user['email'],
                    'full_name' => $user['full_name'],
                    'abilities' => $abilities,
                    'sv'        => (int)($user['session_version'] ?? 1),
                    'jti'       => $accessJti,
                    'token_use' => 'access',
                ];
                $jwtToken = \App\Core\JWTService::generate($jwtPayload, $accessTtl);
                $refreshData = $apiTokenModel->createRefreshToken((int)$user['id'], $familyId, $abilities, $refreshTtl, $accessJti);
                $this->respondIssuedTokenPair(
                    'nexhire_jwt',
                    $jwtToken,
                    time() + $accessTtl,
                    'jwt',
                    $tokenName,
                    $abilities,
                    $accessTtl,
                    date('Y-m-d H:i:s', time() + $accessTtl),
                    $refreshData,
                    $refreshTtl,
                    $user,
                    'Short-lived JWT access token and refresh token issued successfully'
                );
                return;
            }

            $tokenData = $apiTokenModel->createToken($user['id'], $tokenName, $abilities, $accessTtl);
            $familyId = bin2hex(random_bytes(12));
            $refreshData = $apiTokenModel->createRefreshToken((int)$user['id'], $familyId, $abilities, $refreshTtl, 'opq_' . (string)($tokenData['id'] ?? '0'));

            $this->respondIssuedTokenPair(
                'nexhire_token',
                $tokenData['token'],
                strtotime($tokenData['expires_at']),
                'opaque',
                $tokenData['name'],
                $tokenData['abilities'],
                $accessTtl,
                $tokenData['expires_at'],
                $refreshData,
                $refreshTtl,
                $user,
                'Short-lived API token and refresh token issued successfully'
            );

        } catch (Throwable $e) {
            $this->respondServerError('Failed to issue API token', $e);
        }
    }

    private function resolveSecureCookieFlag(): bool {
        return (function_exists('isHttps') && isHttps())
            || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (defined('COOKIE_SECURE') && COOKIE_SECURE === true);
    }

    /**
     * Issue HttpOnly access/refresh cookies and respond cleanly with token metadata.
     */
    private function respondIssuedTokenPair(
        string $accessCookieName,
        string $accessToken,
        int $accessCookieExpires,
        string $format,
        string $tokenName,
        array $abilities,
        int $accessTtl,
        string $expiresAt,
        array $refreshData,
        int $refreshTtl,
        array $user,
        string $message
    ): void {
        $isSecure = $this->resolveSecureCookieFlag();
        if (!headers_sent()) {
            setcookie($accessCookieName, $accessToken, [
                'expires'  => $accessCookieExpires,
                'path'     => '/api/',
                'domain'   => '',
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            setcookie('nexhire_refresh_token', $refreshData['token'], [
                'expires'  => time() + $refreshTtl,
                'path'     => '/api/v1/auth/',
                'domain'   => '',
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $this->respondCreated([
            'token'              => $accessToken,
            'access_token'       => $accessToken,
            'token_type'         => 'Bearer',
            'token_format'       => $format,
            'name'               => $tokenName,
            'abilities'          => $abilities,
            'expires_in'         => $accessTtl,
            'expires_at'         => $expiresAt,
            'refresh_token'      => $refreshData['token'],
            'refresh_expires_in' => $refreshTtl,
            'refresh_expires_at' => $refreshData['expires_at'],
            'user'               => [
                'id'        => (int)$user['id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ],
        ], $message);
    }

    /**
     * Get authenticated user profile
     * GET /api/v1/auth/me
     */
    public function me(): void {
        $user = $this->requireAuthenticatedUser();

        try {
            $userModel = new User();
            $profile = $userModel->find($user['id']);

            if (!$profile) {
                $this->respondNotFound('User profile not found');
            }

            // Exclude sensitive credentials and token secrets from payload
            $safeFields = ['id', 'full_name', 'email', 'role', 'status', 'email_verified', 'mobile', 'mobile_verified', 'profile_photo', 'created_at', 'updated_at'];
            $safeProfile = array_intersect_key($profile, array_flip($safeFields));

            $this->respondSuccess($safeProfile, 'Authenticated user profile retrieved');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to fetch profile', $e);
        }
    }

    /**
     * Exchange a valid refresh token for a fresh short-lived JWT access token and rotated refresh token.
     * POST /api/v1/auth/refresh
     */
    public function refreshToken(): void {
        $body = $this->getJsonBody();
        $rawRefresh = trim((string)($body['refresh_token'] ?? $_POST['refresh_token'] ?? $_COOKIE['nexhire_refresh_token'] ?? ''));

        if ($rawRefresh === '') {
            $this->respondUnauthorized('Refresh token is required.', 'MISSING_REFRESH_TOKEN');
            return;
        }

        if (!\RateLimiter::check('api_refresh_ip_' . \RateLimiter::getClientIp(), 30, 60)) {
            $this->respondRateLimited('Too many token refresh attempts. Please wait a minute.', 60);
            return;
        }

        try {
            require_once APP_PATH . '/Core/JWTService.php';
            $accessTtl = \App\Core\JWTService::clampAccessTtl(isset($body['expires_in']) ? (int)$body['expires_in'] : null);
            $refreshTtl = \App\Core\JWTService::getRefreshTtl(isset($body['refresh_expires_in']) ? (int)$body['refresh_expires_in'] : null);
            $newAccessJti = bin2hex(random_bytes(16));

            $apiTokenModel = new ApiToken();
            $rotated = $apiTokenModel->rotateRefreshToken($rawRefresh, $newAccessJti, $refreshTtl);

            if (!$rotated || empty($rotated['user'])) {
                $this->respondUnauthorized('Invalid, expired, or revoked refresh token.', 'INVALID_REFRESH_TOKEN');
                return;
            }

            $user = $rotated['user'];
            if (($user['role'] ?? '') === ROLE_ADMIN && (empty($user['two_factor_enabled']) || empty($user['two_factor_secret']))) {
                $apiTokenModel->revokeAllRefreshTokens((int)$user['id']);
                $this->respondForbidden('Two-Factor Authentication must be active for administrator API access.', 'MFA_SETUP_REQUIRED');
                return;
            }

            $jwtPayload = [
                'sub'       => (int)$user['id'],
                'role'      => $user['role'],
                'email'     => $user['email'],
                'full_name' => $user['full_name'],
                'abilities' => $rotated['abilities'],
                'sv'        => (int)($user['session_version'] ?? 1),
                'jti'       => $newAccessJti,
                'token_use' => 'access',
            ];
            $newJwt = \App\Core\JWTService::generate($jwtPayload, $accessTtl);
            $newRefresh = $rotated['refresh'];
            $isSecure = $this->resolveSecureCookieFlag();

            if (!headers_sent()) {
                setcookie('nexhire_jwt', $newJwt, [
                    'expires'  => time() + $accessTtl,
                    'path'     => '/api/',
                    'domain'   => '',
                    'secure'   => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
                setcookie('nexhire_refresh_token', $newRefresh['token'], [
                    'expires'  => time() + $refreshTtl,
                    'path'     => '/api/v1/auth/',
                    'domain'   => '',
                    'secure'   => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }

            $this->respondSuccess([
                'token'              => $newJwt,
                'access_token'       => $newJwt,
                'token_type'         => 'Bearer',
                'token_format'       => 'jwt',
                'abilities'          => $rotated['abilities'],
                'expires_in'         => $accessTtl,
                'expires_at'         => date('Y-m-d H:i:s', time() + $accessTtl),
                'refresh_token'      => $newRefresh['token'],
                'refresh_expires_in' => $refreshTtl,
                'refresh_expires_at' => $newRefresh['expires_at'],
                'user'               => [
                    'id'        => (int)$user['id'],
                    'full_name' => $user['full_name'],
                    'email'     => $user['email'],
                    'role'      => $user['role'],
                ],
            ], 'Access token refreshed successfully');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to refresh API token', $e);
        }
    }

    /**
     * Revoke the current Bearer token (and optionally accompanying refresh token(s))
     * DELETE /api/v1/auth/token
     */
    public function revokeToken(): void {
        $token = $this->getBearerToken();
        if (!$token) {
            if ($this->getAuthenticatedUser() !== null) {
                $this->respondError('No Bearer or API token provided to revoke', 400, [], 'MISSING_TOKEN');
                return;
            }
            $this->respondUnauthorized('No Bearer token provided in request');
            return;
        }

        try {
            $body = $this->getJsonBody();
            $refreshToRevoke = trim((string)($body['refresh_token'] ?? $_COOKIE['nexhire_refresh_token'] ?? ''));
            $revokeAllRefresh = !empty($body['revoke_all']);
            $apiTokenModel = new ApiToken();

            if (str_starts_with($token, 'eyJ') && substr_count($token, '.') === 2) {
                require_once APP_PATH . '/Core/JWTService.php';
                $verified = \App\Core\JWTService::verify($token);
                \App\Core\JWTService::revoke($token);
                if ($refreshToRevoke !== '') {
                    $apiTokenModel->revokeRefreshToken($refreshToRevoke);
                }
                if ($revokeAllRefresh && !empty($verified['payload']['sub'])) {
                    $apiTokenModel->revokeAllRefreshTokens((int)$verified['payload']['sub']);
                }
                if (!headers_sent()) {
                    $sec = $this->resolveSecureCookieFlag();
                    setcookie('nexhire_token', '', ['expires' => time() - 3600, 'path' => '/api/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
                    setcookie('nexhire_jwt', '', ['expires' => time() - 3600, 'path' => '/api/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
                    setcookie('nexhire_refresh_token', '', ['expires' => time() - 3600, 'path' => '/api/v1/auth/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
                }
                $this->respondSuccess(null, 'JWT token revoked successfully');
                return;
            }

            $apiTokenModel->revokeToken($token);
            if ($refreshToRevoke !== '') {
                $apiTokenModel->revokeRefreshToken($refreshToRevoke);
            }

            // Clear HttpOnly authentication cookies
            if (!headers_sent()) {
                $sec = $this->resolveSecureCookieFlag();
                setcookie('nexhire_token', '', ['expires' => time() - 3600, 'path' => '/api/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
                setcookie('nexhire_jwt', '', ['expires' => time() - 3600, 'path' => '/api/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
                setcookie('nexhire_refresh_token', '', ['expires' => time() - 3600, 'path' => '/api/v1/auth/', 'secure' => $sec, 'httponly' => true, 'samesite' => 'Lax']);
            }

            $this->respondSuccess(null, 'API token revoked successfully');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to revoke API token', $e);
        }
    }

    /**
     * List all active tokens for current authenticated user
     * GET /api/v1/auth/tokens
     */
    public function listTokens(): void {
        $user = $this->requireAuthenticatedUser();

        try {
            $apiTokenModel = new ApiToken();
            $tokens = $apiTokenModel->getUserTokens($user['id']);

            $this->respondSuccess($tokens, 'User API tokens retrieved');
        } catch (Throwable $e) {
            $this->respondServerError('Failed to retrieve API tokens', $e);
        }
    }
}
