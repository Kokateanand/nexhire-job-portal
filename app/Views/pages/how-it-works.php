<?php
$siteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', APP_NAME);
$contactEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', 'support@example.com');
$contactPhone = trim((string) getSetting('contact_phone', ''));
?>

<div class="page-shell-20">
    <div class="container">
        <!-- Semantic Visual Breadcrumb Navigation -->
        <nav aria-label="Breadcrumb" class="site-breadcrumbs hiw-breadcrumbs">
            <ol class="nh-d-flex nh-flex-wrap nh-ai-center nh-gap-8 nh-list-none nh-p-0 nh-m-0">
                <li><a href="<?= url('/') ?>" class="nh-c-muted nh-td-none"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
                <li aria-hidden="true" class="breadcrumbs-sep">/</li>
                <li aria-current="page" class="nh-c-text nh-fw-600">How It Works</li>
            </ol>
        </nav>

        <!-- Hero Section -->
        <header class="nh-maxw-800 hiw-hero">
            <div class="hiw-hero-pill">
                <i class="fas fa-compass" aria-hidden="true"></i> Platform Guide &amp; Process Overview
            </div>
            <h1 class="hiw-hero-title">
                How <?= e($siteName) ?> Works: Finding Jobs and Hiring Talent
            </h1>
            <p class="hiw-hero-sub">
                <?= e($siteName) ?> is a verified career network connecting job seekers directly with hiring managers and corporate employers across India and worldwide. Here is exactly how our platform works from discovery to hiring.
            </p>
        </header>

        <!-- Two Track Process: Job Seekers & Employers -->
        <div class="grid grid-2 hiw-tracks-grid">
            
            <!-- Track 1: Job Seekers -->
            <section class="glass-card hiw-card">
                <div class="nh-d-flex nh-ai-center nh-gap-14 nh-mb-24">
                    <div class="hiw-track-icon hiw-track-icon--seeker">
                        <i class="fas fa-user-graduate" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="hiw-track-title">For Job Seekers</h2>
                        <span class="nh-fs-13 nh-c-muted">Step-by-step career path</span>
                    </div>
                </div>

                <div class="nh-d-flex nh-flex-col nh-gap-24">
                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num">1</span>
                        <div>
                            <h3 class="hiw-step-h3">Search &amp; Filter Verified Vacancies</h3>
                            <p class="hiw-step-p">
                                Browse thousands of active job openings filtered by role, technology stack, experience level, salary range, city, or remote work preference.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num">2</span>
                        <div>
                            <h3 class="hiw-step-h3">Build Your ATS-Ready Profile &amp; Resume</h3>
                            <p class="hiw-step-p">
                                Create a standardized candidate profile with skills, education, experience, and certifications. Use our AI Resume Scorer to optimize your resume for automated screening systems.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num">3</span>
                        <div>
                            <h3 class="hiw-step-h3">One-Click Direct Application</h3>
                            <p class="hiw-step-p">
                                Apply directly to verified employers without third-party redirection or spam recruiters. Answer screening questions set by employers to highlight your qualifications.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num">4</span>
                        <div>
                            <h3 class="hiw-step-h3">Real-Time Status &amp; Interview Management</h3>
                            <p class="hiw-step-p">
                                Track whether your application has been viewed, shortlisted, or scheduled for an interview via real-time dashboard notifications and email alerts.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="hiw-card-footer">
                    <a href="<?= url('/jobs') ?>" class="btn btn-primary nh-d-iflex nh-ai-center nh-gap-8 nh-br-10 nh-fw-700">
                        <span>Explore Jobs</span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </section>

            <!-- Track 2: Employers & Recruiters -->
            <section class="glass-card hiw-card">
                <div class="nh-d-flex nh-ai-center nh-gap-14 nh-mb-24">
                    <div class="hiw-track-icon hiw-track-icon--employer">
                        <i class="fas fa-briefcase" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h2 class="hiw-track-title">For Employers &amp; Recruiters</h2>
                        <span class="nh-fs-13 nh-c-muted">High-efficiency talent acquisition</span>
                    </div>
                </div>

                <div class="nh-d-flex nh-flex-col nh-gap-24">
                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num hiw-step-num--green">1</span>
                        <div>
                            <h3 class="hiw-step-h3">Verify Company Identity &amp; KYC</h3>
                            <p class="hiw-step-p">
                                Register your company account, upload GST / business registration proof, and obtain a verified employer badge to build candidate trust.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num hiw-step-num--green">2</span>
                        <div>
                            <h3 class="hiw-step-h3">Post Vacancies with Structured Criteria</h3>
                            <p class="hiw-step-p">
                                Define job title, responsibilities, salary brackets, experience requirements, and custom screening questions to pre-qualify applicants.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num hiw-step-num--green">3</span>
                        <div>
                            <h3 class="hiw-step-h3">Review &amp; Manage Pipeline via Kanban</h3>
                            <p class="hiw-step-p">
                                Move candidates seamlessly through stages (Applied, Reviewed, Shortlisted, Interview Scheduled, Hired, Rejected) using intuitive recruiter boards.
                            </p>
                        </div>
                    </div>

                    <div class="nh-d-flex nh-gap-16">
                        <span class="hiw-step-num hiw-step-num--green">4</span>
                        <div>
                            <h3 class="hiw-step-h3">Real-Time Search Engine Push</h3>
                            <p class="hiw-step-p">
                                Every published job is formatted with Google for Jobs structured schema and automatically pushed to search engines via IndexNow for instant visibility.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="hiw-card-footer">
                    <a href="<?= url('/register/recruiter') ?>" class="btn btn-outline nh-d-iflex nh-ai-center nh-gap-8 nh-br-10 nh-fw-700">
                        <span>Post a Job Opening</span> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </section>
        </div>

        <!-- Trust, Verification & Security Guarantees -->
        <section class="glass-card mb-4 hiw-card hiw-card--spaced">
            <h2 class="hiw-sec-h2">
                Platform Security &amp; Trust Architecture
            </h2>
            <p class="nh-maxw-750 hiw-sec-lead">
                We maintain strict standards to ensure only legitimate employers and authentic candidates connect on <?= e($siteName) ?>.
            </p>

            <div class="grid grid-3 nh-gap-20">
                <div class="nh-p-20 nh-br-12 nh-bg-main nh-b-border">
                    <div class="nh-c-green nh-fs-20 nh-mb-8"><i class="fas fa-shield-alt" aria-hidden="true"></i></div>
                    <h3 class="hiw-trust-h3">Fraud Prevention</h3>
                    <p class="nh-fs-13 nh-c-sec nh-m-0 nh-lh-15">
                        Suspicious listings, fee-charging recruiters, and duplicate postings are actively monitored and banned by our compliance team.
                    </p>
                </div>

                <div class="nh-p-20 nh-br-12 nh-bg-main nh-b-border">
                    <div class="nh-c-primary nh-fs-20 nh-mb-8"><i class="fas fa-lock" aria-hidden="true"></i></div>
                    <h3 class="hiw-trust-h3">Privacy First</h3>
                    <p class="nh-fs-13 nh-c-sec nh-m-0 nh-lh-15">
                        Your contact information and resumes are never publicly crawled or sold. Uploaded documents are stored behind strict authorization gates.
                    </p>
                </div>

                <div class="nh-p-20 nh-br-12 nh-bg-main nh-b-border">
                    <div class="hiw-trust-bolt"><i class="fas fa-bolt" aria-hidden="true"></i></div>
                    <h3 class="hiw-trust-h3">Direct Communication</h3>
                    <p class="nh-fs-13 nh-c-sec nh-m-0 nh-lh-15">
                        Communicate directly through application feedback, scheduling interfaces, and email notifications without middlemen.
                    </p>
                </div>
            </div>
        </section>

        <!-- Frequently Answered Questions -->
        <section class="glass-card hiw-card hiw-card--spaced">
            <h2 class="hiw-sec-h2">
                Common Questions About How It Works
            </h2>
            <p class="hiw-sec-lead">
                Plain-English answers to common questions about using <?= e($siteName) ?>.
            </p>

            <div class="nh-d-flex nh-flex-col nh-gap-16">
                <details class="nh-p-16 nh-br-10 nh-bg-main nh-b-border">
                    <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-15">
                        Is creating an account and applying for jobs free for candidates?
                    </summary>
                    <p class="hiw-faq-ans">
                        Yes, 100% free. Job seekers can browse listings, upload resumes, receive job alerts, and apply for openings without paying any application fees. We prohibit employers from asking candidates for money.
                    </p>
                </details>

                <details class="nh-p-16 nh-br-10 nh-bg-main nh-b-border">
                    <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-15">
                        How quickly are new job listings indexed by Google and Bing?
                    </summary>
                    <p class="hiw-faq-ans">
                        Because <?= e($siteName) ?> utilizes the IndexNow real-time protocol and Google for Jobs schema, search engines typically discover and begin indexing new listings within minutes of publication.
                    </p>
                </details>

                <details class="nh-p-16 nh-br-10 nh-bg-main nh-b-border">
                    <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-15">
                        What happens when a job deadline passes or the position is closed?
                    </summary>
                    <p class="hiw-faq-ans">
                        Expired or closed jobs remain accessible to direct visitors with an explicit "Position Inactive / Closed" notice so bookmarked users are informed. To protect search quality, their Google JobPosting schema is instantly removed so candidates are not misdirected by search engines.
                    </p>
                </details>

                <details class="nh-p-16 nh-br-10 nh-bg-main nh-b-border">
                    <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-15">
                        How can I get help or report a suspicious listing?
                    </summary>
                    <p class="hiw-faq-ans">
                        Every job detail page includes a "Report" button to flag suspicious activity. You can also reach our support team directly at <a href="mailto:<?= e($contactEmail) ?>" class="nh-c-primary nh-fw-600"><?= e($contactEmail) ?></a> or by visiting our <a href="<?= url('/contact') ?>" class="nh-c-primary nh-fw-600">Contact Us</a> page.
                    </p>
                </details>
            </div>
        </section>
    </div>
</div>

<!-- Structured Data: FAQPage & HowTo Schema (Schema.org) -->
<script type="application/ld+json">
{
    "@context": "https://schema.org",
    "@type": "FAQPage",
    "mainEntity": [
        {
            "@type": "Question",
            "name": "Is creating an account and applying for jobs free for candidates?",
            "acceptedAnswer": {
                "@type": "Answer",
                "text": "Yes, 100% free. Job seekers can browse listings, upload resumes, receive job alerts, and apply for openings without paying any application fees."
            }
        },
        {
            "@type": "Question",
            "name": "How quickly are new job listings indexed by Google and Bing?",
            "acceptedAnswer": {
                "@type": "Answer",
                "text": <?= json_encode("Because " . getSetting('site_name', APP_NAME) . " utilizes the IndexNow real-time protocol and Google for Jobs schema, search engines discover and index new listings within minutes.") ?>
            }
        },
        {
            "@type": "Question",
            "name": "What happens when a job deadline passes or the position is closed?",
            "acceptedAnswer": {
                "@type": "Answer",
                "text": "Expired jobs display a clear notice that applications are closed, and their JobPosting structured data is removed to protect candidate experience."
            }
        }
    ]
}
</script>
