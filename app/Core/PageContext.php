<?php
namespace App\Core;

/**
 * Central PageContext & Widget Visibility Engine
 * 
 * Determines the active architectural page context:
 * - 'public': Guest / public-facing directory & marketing pages
 * - 'user': Job seeker authenticated portal (/seeker/*)
 * - 'recruiter': Employer / Recruiter management workspace (/recruiter/*)
 * - 'admin': System administration & governance dashboard (/admin/*)
 * - 'auth': Identity & authentication flows (/login, /register, /verify-otp, etc.)
 * - 'print': Printer-friendly views and document export layouts
 * 
 * Enforces a strict, centralized visibility map governing global widgets,
 * floating actions, analytics tags, cookie banners, and navigation bars.
 * 
 * DEFAULT RULE: Hidden unless explicitly allowed in the visibility map.
 */
class PageContext {

    public const CONTEXT_PUBLIC    = 'public';
    public const CONTEXT_USER      = 'user';
    public const CONTEXT_RECRUITER = 'recruiter';
    public const CONTEXT_ADMIN     = 'admin';
    public const CONTEXT_AUTH      = 'auth';
    public const CONTEXT_PRINT     = 'print';

    private static ?self $instance = null;
    private ?string $currentContext = null;

    /**
     * Central Widget Visibility Map
     * Key: Widget identifier
     * Value: Context allowlist matrix (true = allowed, false = hidden)
     * Rule: Hidden by default for any unspecified widget or context
     */
    private const VISIBILITY_MAP = [
        // Floating Contact Button: Allowed on public, user, and recruiter pages.
        // NEVER in admin pages, login/register (auth), or print views.
        'floating_contact' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => true,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // AI Chatbot FAB: Allowed on public and job seeker pages.
        // NEVER in admin, recruiter dashboards, auth, or print views.
        'chatbot' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Cookie Consent Banner: Allowed only on public and auth pages for unauthenticated visitors.
        // NEVER inside authenticated internal workspaces (admin, recruiter, user) or print views.
        'cookie_banner' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => true,
            self::CONTEXT_PRINT     => false,
        ],

        // Analytics & Tracking Tags (GA4, Microsoft Clarity):
        // Allowed ONLY on public pages, strictly subject to affirmative consent ('all').
        // NEVER on internal administrative workspaces, user dashboards, auth, or print views.
        'analytics' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Popups, Promos, and Newsletter Modals: Public only.
        'popups' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],
        'newsletter' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Mobile Bottom Navigation Bar:
        // Role-specific navigation across operational surfaces; disabled on auth and print.
        'mobile_bottom_nav' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => true,
            self::CONTEXT_ADMIN     => true,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Site Search Modal (Ctrl+K):
        'site_search_modal' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => true,
            self::CONTEXT_ADMIN     => true,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Support & Ticket Modal:
        'support_modal' => [
            self::CONTEXT_PUBLIC    => false,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => true,
            self::CONTEXT_ADMIN     => true,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Back to Top Button:
        'back_to_top' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => true,
            self::CONTEXT_RECRUITER => true,
            self::CONTEXT_ADMIN     => true,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],

        // Public Header & Footer Navigation Links:
        'public_header_nav' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],
        'public_footer' => [
            self::CONTEXT_PUBLIC    => true,
            self::CONTEXT_USER      => false,
            self::CONTEXT_RECRUITER => false,
            self::CONTEXT_ADMIN     => false,
            self::CONTEXT_AUTH      => false,
            self::CONTEXT_PRINT     => false,
        ],
    ];

    /**
     * Singleton instance accessor
     */
    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->currentContext = $this->detectContext();
    }

    /**
     * Explicitly override or set page context (e.g. for print or auth views)
     */
    public function setContext(string $context): void {
        $allowed = [
            self::CONTEXT_PUBLIC,
            self::CONTEXT_USER,
            self::CONTEXT_RECRUITER,
            self::CONTEXT_ADMIN,
            self::CONTEXT_AUTH,
            self::CONTEXT_PRINT
        ];
        if (in_array($context, $allowed, true)) {
            $this->currentContext = $context;
        }
    }

    /**
     * Retrieve the current page context
     */
    public function getContext(): string {
        return $this->currentContext ?? self::CONTEXT_PUBLIC;
    }

    /**
     * Check if the active context matches a specific context identifier
     */
    public function isContext(string $context): bool {
        return $this->getContext() === $context;
    }

    /**
     * Evaluates whether a widget is permitted to render in the current page context.
     * Enforces strict business guardrails and cookie consent requirements.
     */
    public function canShow(string $widget): bool {
        $context = $this->getContext();

        // 1. Matrix lookup: default = false (hidden unless explicitly allowed)
        if (!isset(self::VISIBILITY_MAP[$widget][$context])) {
            return false;
        }
        if (self::VISIBILITY_MAP[$widget][$context] !== true) {
            return false;
        }

        // 2. Widget-specific dynamic conditions

        // Floating Contact Button: Never in print or admin
        if ($widget === 'floating_contact') {
            if ($context === self::CONTEXT_ADMIN || $context === self::CONTEXT_AUTH || $context === self::CONTEXT_PRINT) {
                return false;
            }
        }

        // AI Chatbot: Suppress if disabled globally in site settings
        if ($widget === 'chatbot') {
            if (function_exists('isModuleEnabled') && !isModuleEnabled('module_chatbot_enabled')) {
                return false;
            }
            if (function_exists('getSetting') && getSetting('chatbot_enabled', '1') !== '1') {
                return false;
            }
        }

        // Cookie Consent Banner:
        // Only show if the user is not logged in and has not already accepted/declined cookies
        if ($widget === 'cookie_banner') {
            if (class_exists('\\Session') && \Session::isLoggedIn()) {
                return false;
            }
            if (!empty($_COOKIE['cookie_consent_accepted'])) {
                return false;
            }
        }

        // Analytics (GA4, Clarity, etc.):
        // Allowed ONLY on public pages, NEVER for logged-in admins (even on public pages),
        // and strictly requires affirmative cookie consent ('all')
        if ($widget === 'analytics') {
            if (class_exists('\\Session') && \Session::isLoggedIn()) {
                $userRole = strtolower((string)(\Session::get('user_role') ?? \Session::get('role') ?? ''));
                if (in_array($userRole, ['admin', 'superadmin', 'administrator'], true)) {
                    return false;
                }
            }
            $consent = $_COOKIE['cookie_consent_accepted'] ?? '';
            if ($consent !== 'all') {
                return false;
            }
        }

        return true;
    }

    /**
     * Automatically detects context from the HTTP request URI and parameters
     */
    private function detectContext(): string {
        // 1. Check for print mode
        if ((isset($_GET['print']) && $_GET['print'] === '1') ||
            (isset($_GET['view']) && $_GET['view'] === 'print')) {
            return self::CONTEXT_PRINT;
        }

        $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($rawUri, PHP_URL_PATH) ?? '/';

        // Check if print URL path
        if (str_ends_with($path, '/print')) {
            return self::CONTEXT_PRINT;
        }

        // 2. Admin Workspace
        if (str_starts_with($path, '/admin/') || $path === '/admin') {
            return self::CONTEXT_ADMIN;
        }

        // 3. Recruiter Workspace
        if (str_starts_with($path, '/recruiter/') || $path === '/recruiter') {
            return self::CONTEXT_RECRUITER;
        }

        // 4. Seeker / User Workspace (including /jobseeker/* alias routes)
        if (str_starts_with($path, '/seeker/') || $path === '/seeker' ||
            str_starts_with($path, '/jobseeker/') || $path === '/jobseeker' ||
            str_starts_with($path, '/user/') || $path === '/user') {
            return self::CONTEXT_USER;
        }

        // 5. Authentication Routes
        $authRoutes = [
            '/login',
            '/seeker/login',
            '/recruiter/login',
            '/register',
            '/register/recruiter',
            '/forgot-password',
            '/reset-password',
            '/verify-otp',
            '/verify-account',
            '/resend-otp',
            '/login/otp',
            '/login/2fa',
            '/2fa',
            '/admin-login',
            '/logout-confirm',
        ];
        if (in_array($path, $authRoutes, true)) {
            return self::CONTEXT_AUTH;
        }

        // Also check if admin login path setting matches
        if (function_exists('getSetting')) {
            $adminLoginPath = '/' . ltrim(getSetting('admin_login_path', 'admin-login'), '/');
            if ($path === $adminLoginPath) {
                return self::CONTEXT_AUTH;
            }
        }

        // 6. Generic authenticated dashboard & cross-role tool routes: resolve via session role
        if ($path === '/dashboard' || $path === '/resume-builder' ||
            $path === '/messages' || str_starts_with($path, '/messages/') ||
            $path === '/notifications' || str_starts_with($path, '/notifications/')) {
            if (class_exists('\\Session') && \Session::isLoggedIn()) {
                $role = \Session::userRole();
                if ($role === ROLE_ADMIN) return self::CONTEXT_ADMIN;
                if ($role === ROLE_RECRUITER) return self::CONTEXT_RECRUITER;
                if ($role === ROLE_JOBSEEKER) return self::CONTEXT_USER;
            }
        }

        // Default to public
        return self::CONTEXT_PUBLIC;
    }
}

// Global class alias
if (!class_exists('PageContext')) {
    class_alias(PageContext::class, 'PageContext');
}
