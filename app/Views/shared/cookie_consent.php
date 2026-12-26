<?php
// Central PageContext guard: Suppress cookie consent on internal dashboards and when accepted
if (function_exists('canShowWidget') && !canShowWidget('cookie_banner')) {
    return;
}
?>
<!-- Simple Cookie Consent Banner (GDPR, CCPA & Privacy Compliance) -->
<aside id="cookie-consent-banner" class="simple-cookie-banner cookie-banner-glass" role="region" aria-label="Cookie consent banner" aria-describedby="cookie-consent-desc" style="display: none;">
    <div class="cookie-container">
        <div class="cookie-content-simple">
            <span class="cookie-icon-simple" aria-hidden="true"><i class="fas fa-cookie-bite"></i></span>
            <p class="cookie-text-simple" id="cookie-consent-desc">
                We use essential cookies. <a href="<?= url('/privacy-policy') ?>" target="_blank" rel="noopener noreferrer" class="cookie-link">Privacy Policy</a>
            </p>
        </div>
        <div class="cookie-actions-simple cookie-actions">
            <button type="button" id="cookie-decline" data-csp-click="declineCookieConsent" class="cookie-btn cookie-btn-decline" aria-label="Decline optional cookies">Decline</button>
            <button type="button" id="cookie-accept-all" data-csp-click="acceptCookieConsent" class="cookie-btn cookie-btn-accept cookie-accept-btn" aria-label="Accept all cookies">Accept All</button>
        </div>
        <button type="button" class="cookie-close-btn" data-csp-click="closeCookieBanner" aria-label="Dismiss cookie notice"><i class="fas fa-times" aria-hidden="true"></i></button>
    </div>
</aside>


<script nonce="<?= cspNonce() ?>">
let lastCookieBannerHeight = 0;

function applyCookieBannerOffset(measuredHeight) {
    const banner = document.getElementById("cookie-consent-banner");
    const hasFloatingWidgets = Boolean(document.querySelector('#floatingContactWrapper, .floating-contact-wrapper, .chatbot-fab, #backToTopBtn, .back-to-top-btn'));
    if (!banner || banner.style.display === "none" || !hasFloatingWidgets) {
        document.body.classList.remove("cookie-banner-visible");
        document.documentElement.style.removeProperty("--cookie-banner-offset");
        return;
    }
    const defaultHeight = window.innerWidth <= 768 ? 114 : 66;
    const h = Math.round(measuredHeight || lastCookieBannerHeight || defaultHeight);
    if (h > 0 && h !== lastCookieBannerHeight) {
        lastCookieBannerHeight = h;
    }
    document.documentElement.style.setProperty("--cookie-banner-offset", (lastCookieBannerHeight || defaultHeight) + "px");
    document.body.classList.add("cookie-banner-visible");
}

function syncCookieBannerOffset() {
    const defaultHeight = window.innerWidth <= 768 ? 114 : 66;
    applyCookieBannerOffset(lastCookieBannerHeight || defaultHeight);
}

(function() {
    const consent = getConsentCookie("cookie_consent_accepted");
    if (!consent) {
        const banner = document.getElementById("cookie-consent-banner");
        if (banner) {
            const hasFloatingWidgets = Boolean(document.querySelector('#floatingContactWrapper, .floating-contact-wrapper, .chatbot-fab, #backToTopBtn, .back-to-top-btn'));
            if (typeof ResizeObserver === 'function') {
                const ro = new ResizeObserver(function (entries) {
                    const entry = entries[0];
                    const bSize = entry && entry.borderBoxSize && entry.borderBoxSize[0]
                        ? entry.borderBoxSize[0].blockSize
                        : (entry && entry.contentRect ? entry.contentRect.height : 0);
                    if (bSize > 0) {
                        requestAnimationFrame(function () { applyCookieBannerOffset(bSize); });
                    }
                });
                ro.observe(banner);
            }
            requestAnimationFrame(function () {
                if (hasFloatingWidgets) {
                    const initialOffset = window.innerWidth <= 768 ? "114px" : "66px";
                    document.documentElement.style.setProperty("--cookie-banner-offset", initialOffset);
                    document.body.classList.add("cookie-banner-visible");
                }
                banner.style.display = "block";
                banner.classList.add("show");
            });
        }
    }
})();

function getConsentCookie(name) {
    const value = `; ${document.cookie}`;
    const parts = value.split(`; ${name}=`);
    if (parts.length === 2) return parts.pop().split(';').shift();
    return null;
}

function setConsentCookie(name, value, days) {
    const date = new Date();
    date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
    const expires = "; expires=" + date.toUTCString();
    
    // Set cookie with strict security policies
    let cookieStr = `${name}=${value}${expires}; path=/; SameSite=Lax`;
    if (window.location.protocol === 'https:') {
        cookieStr += "; Secure";
    }
    document.cookie = cookieStr;
}

function acceptCookieConsent() {
    setConsentCookie("cookie_consent_accepted", "all", 365);
    closeCookieBanner();
    if (window.nexhireGaId && !window.gtagLoaded) {
        const s = document.createElement("script");
        s.async = true;
        s.setAttribute("nonce", "<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>");
        s.src = "https://www.googletagmanager.com/gtag/js?id=" + window.nexhireGaId;
        document.head.appendChild(s);
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag("js", new Date());
        gtag("config", window.nexhireGaId);
        window.gtagLoaded = true;
    }
}

function declineCookieConsent() {
    setConsentCookie("cookie_consent_accepted", "essential", 365);
    closeCookieBanner();
}

function closeCookieBanner() {
    const banner = document.getElementById("cookie-consent-banner");
    if (!banner) return;
    banner.classList.remove("show");
    document.body.classList.remove("cookie-banner-visible");
    document.documentElement.style.removeProperty("--cookie-banner-offset");
    setTimeout(() => {
        banner.style.display = "none";
    }, 300);
}
window.addEventListener('DOMContentLoaded', function() {
    if (window.NexHireActions) {
        window.NexHireActions.register({
            acceptCookieConsent: acceptCookieConsent,
            declineCookieConsent: declineCookieConsent,
            closeCookieBanner: closeCookieBanner
        });
    }
});
</script>
