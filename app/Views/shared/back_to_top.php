<!-- Back To Top Button with Circular Scroll Progress Ring -->
<button type="button" id="backToTopBtn" class="back-to-top-btn" aria-label="Back to top" title="Scroll to top" data-scroll-top="1">
    <svg class="scroll-progress-ring" width="44" height="44" viewBox="0 0 44 44" aria-hidden="true">
        <circle class="progress-ring-bg" cx="22" cy="22" r="18" fill="none" stroke-width="2.5" />
        <circle id="scrollProgressCircle" class="progress-ring-circle" cx="22" cy="22" r="18" fill="none" stroke-width="2.5" stroke-dashoffset="113.097" />
    </svg>
    <i class="fas fa-arrow-up back-to-top-icon" aria-hidden="true"></i>
</button>


<script nonce="<?= cspNonce() ?>">
(function() {
    const CIRCLE_CIRCUMFERENCE = 113.097; // 2 * Math.PI * 18
    let ticking = false;

    window.scrollToTop = function() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    };

    function updateScrollProgress() {
        const btn = document.getElementById('backToTopBtn');
        const circle = document.getElementById('scrollProgressCircle');
        if (!btn) return;

        const scrollTop = window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
        const scrollHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;

        if (scrollTop > 260) {
            btn.classList.add('visible');
        } else {
            btn.classList.remove('visible');
        }

        if (circle && scrollHeight > 0) {
            const scrollFraction = Math.min(Math.max(scrollTop / scrollHeight, 0), 1);
            const offset = CIRCLE_CIRCUMFERENCE - (scrollFraction * CIRCLE_CIRCUMFERENCE);
            circle.style.strokeDashoffset = offset;
        }

        ticking = false;
    }

    window.addEventListener('scroll', function() {
        if (!ticking) {
            window.requestAnimationFrame(updateScrollProgress);
            ticking = true;
        }
    }, { passive: true });

    // Avoid forcing a synchronous full-document scrollHeight reflow on initial load when at scrollTop === 0
    if ((window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0) > 0) {
        updateScrollProgress();
    }
})();
</script>
