<?php
/**
 * Shared Left Benefit Card for Auth Flows
 * Expects: $benefitVariant ('candidate'|'recruiter'|'login'), $benefitTitle (string), $benefitItems (string[])
 */
$benefitVariant = $benefitVariant ?? 'candidate';
$benefitTitle   = $benefitTitle ?? 'On registering, you can';
$benefitItems   = $benefitItems ?? [];
?>
<aside class="auth-side-card" aria-label="Platform benefits">
    <div class="auth-side-illus" aria-hidden="true">
        <?php if ($benefitVariant === 'recruiter'): ?>
            <svg width="112" height="112" viewBox="0 0 112 112" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="56" cy="56" r="52" fill="#F3F5FA"/>
                <circle cx="24" cy="24" r="7" stroke="#F97316" stroke-width="5"/>
                <rect x="33" y="42" width="46" height="36" rx="7" fill="#FFFFFF" stroke="#1E293B" stroke-width="2.2"/>
                <path d="M46 42V36C46 33.7909 47.7909 32 50 32H62C64.2091 32 66 33.7909 66 36V42" stroke="#1E293B" stroke-width="2.2" stroke-linecap="round"/>
                <path d="M33 56C46 61.5 66 61.5 79 56" stroke="#1E293B" stroke-width="2" stroke-linecap="round"/>
                <circle cx="56" cy="58" r="3" fill="#4F46E5"/>
                <path d="M77 27L83 22M83 22L85 29" stroke="#64748B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        <?php elseif ($benefitVariant === 'login'): ?>
            <svg width="112" height="112" viewBox="0 0 112 112" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="56" cy="56" r="52" fill="#F3F5FA"/>
                <circle cx="88" cy="26" r="6" fill="#E0E7FF" stroke="#4F46E5" stroke-width="2"/>
                <rect x="29" y="34" width="54" height="46" rx="8" fill="#FFFFFF" stroke="#1E293B" stroke-width="2.2"/>
                <circle cx="46" cy="51" r="7" stroke="#1E293B" stroke-width="2"/>
                <path d="M37 68C39.2 63.6 42.3 61.5 46 61.5C49.7 61.5 52.8 63.6 55 68" stroke="#1E293B" stroke-width="2" stroke-linecap="round"/>
                <line x1="61" y1="49" x2="75" y2="49" stroke="#94A3B8" stroke-width="2.2" stroke-linecap="round"/>
                <line x1="61" y1="57" x2="72" y2="57" stroke="#CBD5E1" stroke-width="2.2" stroke-linecap="round"/>
                <circle cx="24" cy="78" r="5" stroke="#F97316" stroke-width="3.5"/>
            </svg>
        <?php else: ?>
            <svg width="112" height="112" viewBox="0 0 112 112" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="56" cy="56" r="52" fill="#F3F5FA"/>
                <path d="M22 28C22 22.4772 26.4772 18 32 18" stroke="#F97316" stroke-width="6" stroke-linecap="round"/>
                <circle cx="54" cy="44" r="10.5" fill="#FFFFFF" stroke="#1E293B" stroke-width="2.2"/>
                <path d="M47 40C49 36 56 35 61 38" stroke="#1E293B" stroke-width="2.2" stroke-linecap="round"/>
                <circle cx="50" cy="44" r="1.4" fill="#1E293B"/>
                <circle cx="57" cy="44" r="1.4" fill="#1E293B"/>
                <path d="M35 88V69C35 61.8203 40.8203 56 48 56H60C66.5 56 71.5 59.8 73.2 66L80 57C81.8 54.6 85.4 55.3 86.2 58.2L88 64L74 88" fill="#FFFFFF" stroke="#1E293B" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                <line x1="54" y1="63" x2="54" y2="87" stroke="#1E293B" stroke-width="1.8" stroke-linecap="round"/>
                <path d="M77 25L81 21L83 26L77 25Z" stroke="#1E293B" stroke-width="1.6" stroke-linejoin="round"/>
            </svg>
        <?php endif; ?>
    </div>

    <h2 class="auth-side-title"><?= e($benefitTitle) ?></h2>

    <ul class="auth-side-list">
        <?php foreach ($benefitItems as $item): ?>
        <li>
            <i class="fas fa-check-circle" aria-hidden="true"></i>
            <span><?= e($item) ?></span>
        </li>
        <?php endforeach; ?>
    </ul>
</aside>
