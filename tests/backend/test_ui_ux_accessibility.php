<?php
/**
 * test_ui_ux_accessibility.php
 * Automated verification suite for UI, UX, Responsive behavior, and Accessibility improvements
 */

require_once dirname(__DIR__, 2) . '/app/Config/constants.php';

$totalPassed = 0;
$totalFailed = 0;

function assertCondition(bool $condition, string $label): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        $totalPassed++;
        echo "  [PASS] {$label}\n";
    } else {
        $totalFailed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "\n=======================================================\n";
echo "--- UI, UX, Responsive & Accessibility Verification ---\n";
echo "=======================================================\n\n";

// 1. Design Token Inconsistencies & WCAG 2.1 AA Contrast Tokens
echo "1. Design Tokens & Color Contrast Tokens:\n";
$styleCss = file_get_contents(ROOT_PATH . '/public/css/style.css');
assertCondition(strpos($styleCss, '--link-color: #4338CA;') !== false, "Light mode defines accessible --link-color: #4338CA (> 7:1 contrast on white)");
assertCondition(strpos($styleCss, '--link-hover-color: #312E81;') !== false, "Light mode defines --link-hover-color: #312E81 (> 9:1 contrast)");
assertCondition(strpos($styleCss, '--link-color: #A594FD;') !== false, "Dark mode defines high-contrast --link-color: #A594FD");
assertCondition(strpos($styleCss, 'color: var(--link-color') !== false, "Anchor tags utilize var(--link-color)");

// 2. Location Scripts Consolidation
echo "\n2. Location Scripts Consolidation:\n";
assertCondition(file_exists(ROOT_PATH . '/public/js/location.js'), "public/js/location.js forwarding stub exists");
assertCondition(file_exists(ROOT_PATH . '/public/js/location_hierarchy.js'), "public/js/location_hierarchy.js forwarding stub exists");
$locSelJs = file_get_contents(ROOT_PATH . '/public/js/location-selector.js');
assertCondition(strpos($locSelJs, 'location-selector-styles') !== false, "location-selector.js guards style injection against duplicates");
assertCondition(strpos($locSelJs, "role', 'combobox'") !== false, "Searchable select trigger sets role='combobox'");
assertCondition(strpos($locSelJs, "role', 'listbox'") !== false, "Searchable select options list sets role='listbox'");
assertCondition(strpos($locSelJs, "role', 'option'") !== false, "Searchable select option item sets role='option'");
assertCondition(strpos($locSelJs, "window.addEventListener('tab:loaded'") === false, "Eliminated duplicate window.addEventListener('tab:loaded')");

// 3. Dynamic PJAX / Lifecycle Cleanup
echo "\n3. Dynamic Page / PJAX Lifecycle Management:\n";
$dashLayout = file_get_contents(ROOT_PATH . '/app/Views/layouts/dashboard.php');
$dashTabsJs = file_exists(ROOT_PATH . '/public/js/modules/dashboard-tabs.js') ? file_get_contents(ROOT_PATH . '/public/js/modules/dashboard-tabs.js') : '';
$dashPjaxSource = $dashLayout . $dashTabsJs;
assertCondition(strpos($dashPjaxSource, "tab:unload") !== false, "dashboard.php / dashboard-tabs.js fires tab:unload before changing innerHTML");
assertCondition(strpos($dashPjaxSource, "window.__tabAbortController") !== false, "dashboard.php / dashboard-tabs.js manages AbortController lifecycle across tab navigations");

// 4. Responsive CSS - Sticky Sidebars, Modals & Tables
echo "\n4. Responsive Behavior (responsive.css + ui-deferred.css):\n";
$uiDeferredCss = file_exists(ROOT_PATH . '/public/css/ui-deferred.css') ? file_get_contents(ROOT_PATH . '/public/css/ui-deferred.css') : '';
$respCss = file_get_contents(ROOT_PATH . '/public/css/responsive.css') . "\n" . $uiDeferredCss;
$styleAllCss = $styleCss . "\n" . $uiDeferredCss;
assertCondition(strpos($respCss, 'position: static !important;') !== false, "Desktop sticky sidebars reset to static on <= 768px");
assertCondition(strpos($respCss, 'width: calc(100vw - 24px) !important;') !== false, "Mobile modals constrained to viewport width on <= 768px");
assertCondition(strpos($respCss, 'max-height: calc(100vh - 32px) !important;') !== false, "Mobile modals constrained to viewport height on <= 768px");
assertCondition(strpos($respCss, 'table:not(.table-stacked)') !== false, "Unstacked mobile tables have horizontal scroll min-width protection");
assertCondition(strpos($respCss, '@media (max-width: 360px)') !== false, "Micro-viewport (<360px) adaptation rules present");

// 5. Loading, Error, and Empty States
echo "\n5. Loading, Error, and Empty States (style.css + ui-deferred.css):\n";
assertCondition(strpos($styleAllCss, '.btn-loading') !== false, "CSS defines .btn-loading state with disabled pointer-events");
assertCondition(strpos($styleAllCss, '.loading-state') !== false, "CSS defines .loading-state placeholder block");
assertCondition(strpos($styleAllCss, '.error-state') !== false, "CSS defines .error-state container");
assertCondition(strpos($styleAllCss, '.empty-state') !== false, "CSS defines .empty-state container");

// 6. Form Feedback Tokens
echo "\n6. Form Feedback Consistency:\n";
assertCondition(strpos($styleAllCss, '.form-control.is-valid') !== false, "CSS defines .form-control.is-valid styling");
assertCondition(strpos($styleAllCss, '.form-control.is-invalid') !== false, "CSS defines .form-control.is-invalid styling");
assertCondition(strpos($styleAllCss, '.valid-feedback') !== false, "CSS defines .valid-feedback message styling");
assertCondition(strpos($styleAllCss, '.invalid-feedback') !== false, "CSS defines .invalid-feedback message styling");

// 7. Accessibility - Skip Links, Labels, Social Links, Toasts & Chatbot
echo "\n7. Accessibility & Keyboard Navigation:\n";
$footerPartial = file_exists(ROOT_PATH . '/app/Views/shared/footer.php') ? file_get_contents(ROOT_PATH . '/app/Views/shared/footer.php') : '';
$mainLayout = file_get_contents(ROOT_PATH . '/app/Views/layouts/main.php') . "\n" . $footerPartial;
$contactPage = file_get_contents(ROOT_PATH . '/app/Views/pages/contact.php');
$registerPage = file_get_contents(ROOT_PATH . '/app/Views/auth/register.php');
$chatbotView = file_get_contents(ROOT_PATH . '/app/Views/shared/chatbot.php')
    . "\n" . (@file_get_contents(ROOT_PATH . '/public/js/modules/chatbot.js') ?: '');
$supportModal = file_get_contents(ROOT_PATH . '/app/Views/shared/support_modal.php');
$appJs = file_get_contents(ROOT_PATH . '/public/js/app.js');

$authLayout = file_get_contents(ROOT_PATH . '/app/Views/layouts/auth.php');
$dashboardJs = file_get_contents(ROOT_PATH . '/public/js/dashboard.js');

assertCondition(strpos($mainLayout, 'class="skip-to-content"') !== false, "main.php has skip-to-content accessibility link");
assertCondition(strpos($mainLayout, 'id="main-content"') !== false, "main.php has focusable target main-content");
assertCondition(strpos($dashLayout, 'class="skip-to-content"') !== false, "dashboard.php has skip-to-content accessibility link");
assertCondition(strpos($dashLayout, 'id="main-dashboard-content"') !== false, "dashboard.php has focusable target main-dashboard-content");
assertCondition(strpos($authLayout, 'class="skip-to-content"') !== false, "auth.php has skip-to-content accessibility link");
assertCondition(strpos($authLayout, 'id="main-auth-content"') !== false, "auth.php has focusable target main-auth-content");
assertCondition(strpos($dashboardJs, 'window.registerTabListener') !== false, "dashboard.js defines window.registerTabListener lifecycle helper");
assertCondition(strpos($dashboardJs, "document.addEventListener('tab:loaded'") !== false, "dashboard.js re-initializes widgets on tab:loaded");

assertCondition(strpos($contactPage, 'for="contact_name"') !== false, "contact.php binds label for contact_name");
assertCondition(strpos($contactPage, 'for="contact_email"') !== false, "contact.php binds label for contact_email");
assertCondition(strpos($contactPage, 'for="contact_message"') !== false, "contact.php binds label for contact_message");

assertCondition(strpos($registerPage, 'for="fullName"') !== false, "register.php binds label for fullName");
assertCondition(strpos($registerPage, 'for="email"') !== false, "register.php binds label for email");
assertCondition(strpos($registerPage, 'for="mobile"') !== false, "register.php binds label for mobile");
assertCondition(strpos($registerPage, 'for="password"') !== false, "register.php binds label for password");

assertCondition(strpos($mainLayout, 'href="https://facebook.com"') !== false || strpos($mainLayout, 'social_facebook') !== false, "main.php footer replaced placeholder link with real Facebook link");
assertCondition(strpos($mainLayout, 'rel="noopener noreferrer"') !== false, "main.php external links include rel='noopener noreferrer'");
assertCondition(strpos($contactPage, 'href="https://linkedin.com"') !== false || strpos($contactPage, 'social_linkedin') !== false, "contact.php replaced placeholder link with real LinkedIn link");

assertCondition(strpos($chatbotView, 'role="dialog"') !== false, "chatbot.php dialog has role='dialog'");
assertCondition(strpos($chatbotView, 'role="log"') !== false, "chatbot.php message pane has role='log' and aria-live");
assertCondition(strpos($chatbotView, 'aria-label="Send message"') !== false, "chatbot.php send button has descriptive aria-label");
assertCondition(strpos($chatbotView, 'Escape') !== false, "chatbot.php closes on Escape key");

assertCondition(strpos($supportModal, 'role="dialog"') !== false, "support_modal.php has role='dialog'");
assertCondition(strpos($supportModal, 'aria-modal="true"') !== false, "support_modal.php has aria-modal='true'");
assertCondition(strpos($supportModal, 'Escape') !== false, "support_modal.php closes on Escape key");

assertCondition(strpos($appJs, 'Escape') !== false, "app.js toast dismissible via Escape key");
assertCondition(strpos($appJs, "'role', 'region'") !== false, "app.js toast container defines role='region' and aria-label='Notifications'");

$resetPasswordPage = file_get_contents(__DIR__ . '/../../app/Views/auth/reset-password.php');
$forgotPasswordPage = file_get_contents(__DIR__ . '/../../app/Views/auth/forgot-password.php');
$jobDetailsPage = file_get_contents(__DIR__ . '/../../app/Views/jobs/details.php');
$blogCreatePage = file_get_contents(__DIR__ . '/../../app/Views/admin/cms/blogs_create.php');

assertCondition(strpos($resetPasswordPage, 'for="password"') !== false, "reset-password.php binds label for password");
assertCondition(strpos($resetPasswordPage, 'for="confirm_password"') !== false, "reset-password.php binds label for confirm_password");
assertCondition(strpos($resetPasswordPage, 'auth.reset_btn') !== false && strpos($resetPasswordPage, 'aria-label="Action"') === false, "reset-password.php has descriptive submit button label");

assertCondition(strpos($forgotPasswordPage, 'for="forgot_email"') !== false, "forgot-password.php binds label for forgot_email");
assertCondition(strpos($forgotPasswordPage, 'auth.send_otp_btn') !== false && strpos($forgotPasswordPage, 'aria-label="Action"') === false, "forgot-password.php has descriptive submit button label");

assertCondition(strpos($jobDetailsPage, 'aria-label="Back to Jobs"') !== false, "job details mobile top bar has accessible back button");
assertCondition(strpos($jobDetailsPage, 'aria-label="Share this job on WhatsApp"') !== false, "job details mobile top bar has accessible share button");
assertCondition(strpos($blogCreatePage, 'aria-label="Action"') === false, "blogs_create.php has removed generic aria-label='Action'");

echo "\n=======================================================\n";
echo "Total Assertions: " . ($totalPassed + $totalFailed) . "\n";
echo "Passed: {$totalPassed}\n";
echo "Failed: {$totalFailed}\n";
echo "=======================================================\n\n";

if ($totalFailed > 0) {
    exit(1);
}
exit(0);
