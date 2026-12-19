<?php
/**
 * Tools Index — Clean, spacious, uncrowded tool cards matching classic design
 */

$toolMeta = [
    '/tools/pdf-compress' => [
        'bg'     => 'linear-gradient(135deg, #eb4d4b, #e74c3c)',
        'shadow' => 'rgba(235, 77, 75, 0.3)',
        'icon'   => 'fas fa-file-pdf',
        'desc'   => 'Reduce PDF file size without losing quality. Upload, compress, download.',
    ],
    '/tools/image-compress' => [
        'bg'     => 'linear-gradient(135deg, #2e86de, #3498db)',
        'shadow' => 'rgba(46, 134, 222, 0.3)',
        'icon'   => 'fas fa-image',
        'desc'   => 'Resize & compress images (JPG, PNG, WebP). Perfect for passport-size photos.',
    ],
    '/tools/typing-test' => [
        'bg'     => 'linear-gradient(135deg, #8e44ad, #9b59b6)',
        'shadow' => 'rgba(142, 68, 173, 0.3)',
        'icon'   => 'fas fa-keyboard',
        'desc'   => 'Test your typing speed (WPM) and accuracy. Practice for data entry & govt exams.',
    ],
    '/tools/age-calculator' => [
        'bg'     => 'linear-gradient(135deg, #f39c12, #e67e22)',
        'shadow' => 'rgba(243, 156, 18, 0.3)',
        'icon'   => 'fas fa-calculator',
        'desc'   => 'Calculate exact age, next birthday countdown & eligibility for govt/bank exams.',
    ],
    '/tools/resume-checker' => [
        'bg'     => 'linear-gradient(135deg, #00b894, #00cec9)',
        'shadow' => 'rgba(0, 184, 148, 0.3)',
        'icon'   => 'fas fa-file-alt',
        'desc'   => 'Scan your resume against ATS algorithms. Get instant match score & keyword suggestions.',
    ],
    '/tools/linkedin-optimizer' => [
        'bg'     => 'linear-gradient(135deg, #0077b5, #005c8d)',
        'shadow' => 'rgba(0, 119, 181, 0.3)',
        'icon'   => 'fab fa-linkedin-in',
        'desc'   => 'Analyze & optimize your LinkedIn profile to attract top recruiters & rank higher in searches.',
    ],
    '/tools/mock-interview' => [
        'bg'     => 'linear-gradient(135deg, #6c63ff, #5348e8)',
        'shadow' => 'rgba(108, 99, 255, 0.3)',
        'icon'   => 'fas fa-comments',
        'desc'   => 'Practice realistic role-specific job interviews with AI questions and instant feedback.',
    ],
];

$tools = getMenusByGroup('public_tools');
?>

<div style="padding-top:calc(var(--header-height) + 40px); padding-bottom:90px">
<div class="container">
    
    <!-- Hero Header -->
    <div style="text-align:center; margin-bottom:50px" class="fade-in-up">
        <h1 style="font-family:var(--font-heading); font-size:2.6rem; font-weight:800; color:var(--text-primary); margin-bottom:12px; display:flex; align-items:center; justify-content:center; gap:12px">
            <span>🛠️</span> Free Online Tools
        </h1>
        <p class="nh-maxw-620" style="color:var(--text-secondary); font-size:16px; margin:0 auto; line-height:1.6">
            Boost your productivity with our free career tools — compress files, test your speed, check your resume.
        </p>
    </div>

    <?php if (empty($tools)): ?>
        <div class="glass-card" style="text-align:center; padding:60px 20px; border-radius:20px">
            <div style="width:80px; height:80px; border-radius:50%; background:rgba(108,99,255,0.1); color:var(--primary); display:flex; align-items:center; justify-content:center; margin:0 auto 20px; font-size:32px">
                <i class="fas fa-tools"></i>
            </div>
            <h2 style="font-size:1.5rem; margin-bottom:10px; color:var(--text-primary)">No Active Tools Available</h2>
            <p class="nh-maxw-400" style="color:var(--text-muted); margin:0 auto">There are currently no active online tools published in the portal.</p>
        </div>
    <?php else: ?>
        <!-- Clean, Spacious 3-Column Grid -->
        <div class="tools-clean-grid">
            <?php foreach ($tools as $tool):
                $path = $tool['link_path'];
                $meta = $toolMeta[$path] ?? [
                    'bg'     => 'linear-gradient(135deg, var(--primary), var(--primary-dark))',
                    'shadow' => 'rgba(108, 99, 255, 0.3)',
                    'icon'   => $tool['icon_class'] ?: 'fas fa-tools',
                    'desc'   => 'Free online tool to optimize your career workflow and documents.',
                ];
                $iconClass = !empty($meta['icon']) ? $meta['icon'] : (!empty($tool['icon_class']) ? $tool['icon_class'] : 'fas fa-tools');
            ?>
                <a href="<?= e(url($path)) ?>" class="tool-clean-card fade-in-up">
                    <div class="tool-clean-icon-wrap" style="background: <?= e($meta['bg']) ?>; box-shadow: 0 8px 24px <?= e($meta['shadow']) ?>;">
                        <i class="<?= e($iconClass) ?>"></i>
                    </div>
                    <h2 class="tool-clean-title">
                        <?= e($tool['label']) ?>
                    </h2>
                    <p class="tool-clean-desc">
                        <?= e($meta['desc']) ?>
                    </p>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>
</div>

<link rel="stylesheet" href="<?= asset('css/tools/index.css') ?>">
