<?php
/**
 * NexHire - Public & General Routes
 * Marketing pages, job search, blogs, FAQs, legal, sitemaps, online tools, communities, interviews.
 * @var Router $router
 */

// ============================================
// PUBLIC PAGES
// ============================================
$router->get('/install', 'InstallController', 'index', 'install.index');
$router->post('/install/test-db', 'InstallController', 'testDb', 'install.test_db');
$router->post('/install/test-email', 'InstallController', 'testEmail', 'install.test_email');
$router->post('/install/setup', 'InstallController', 'setup', 'install.setup');
$router->get('/', 'PageController', 'home', 'home');
$router->get('/about', 'PageController', 'about', 'about');
$router->get('/contact', 'PageController', 'contact', 'contact');
$router->post('/contact', 'PageController', 'contactSubmit', 'contact.submit')->middleware(['throttle:5,1']);
$router->get('/privacy-policy', 'PageController', 'privacyPolicy', 'privacy');
$router->get('/privacy', 'PageController', 'privacyPolicy', 'privacy.alias');
$router->get('/terms-of-service', 'PageController', 'termsOfService', 'terms');
$router->get('/terms', 'PageController', 'termsOfService', 'terms.alias');
$router->get('/faqs', 'CMSController', 'faqs', 'faqs');
$router->get('/faq', 'CMSController', 'faqs', 'faq.alt');
$router->get('/help', 'CMSController', 'faqs', 'help.alt');
$router->get('/cookie-policy', 'PageController', 'cookiePolicy', 'cookie.policy');
$router->get('/cookies', 'PageController', 'cookiePolicy', 'cookies.alias');
$router->get('/pricing', 'PageController', 'pricing', 'pricing');
$router->get('/companies', 'PageController', 'companies', 'companies');
$router->get('/companies/{slug}', 'PageController', 'companyDetail', 'companies.detail');
$router->get('/company/{slug}', 'PageController', 'companyDetail', 'company.detail.alias');
$router->post('/companies/review/{id}', 'PageController', 'submitReview', 'companies.review')->middleware(['auth', 'throttle:10,1']);
$router->post('/companies/{id}/review', 'PageController', 'submitReview', 'companies.review.submit')->middleware(['auth', 'throttle:10,1']);
$router->post('/companies/report/{id}', 'PageController', 'reportCompany', 'companies.report')->middleware(['auth', 'throttle:5,1']);
$router->post('/companies/{id}/report', 'PageController', 'reportCompany', 'companies.report.submit')->middleware(['auth', 'throttle:5,1']);
$router->get('/salary-insights', 'PageController', 'salaryInsights', 'salary.insights');
$router->get('/govt-jobs', 'PageController', 'govtJobs', 'govt.jobs');
$router->get('/internships', 'PageController', 'internships', 'internships');
$router->get('/blogs', 'CMSController', 'blogs', 'blogs');
$router->get('/blog', 'CMSController', 'blogs', 'blog.alias');
$router->get('/blogs/{slug}', 'CMSController', 'blogDetail', 'blogs.detail');
$router->get('/blog/{slug}', 'CMSController', 'blogDetail', 'blog.detail.alias');
$router->post('/blogs/{slug}/comment', 'CMSController', 'submitComment', 'blogs.comment')->middleware(['throttle:10,1']);
$router->get('/how-it-works', 'PageController', 'howItWorks', 'how_it_works');
$router->get('/page/{slug}', 'PageController', 'showCustomPage', 'cms.page.show');
$router->get('/BingSiteAuth.xml', 'PageController', 'bingSiteAuthXml', 'seo.bing_site_auth');
$router->get('/google{hash}.html', 'PageController', 'googleVerificationFile', 'seo.google_verification_file');
$router->get('/sitemap.xml', 'PageController', 'sitemap', 'sitemap');
$router->get('/sitemap', 'PageController', 'sitemap', 'sitemap.alt');
$router->get('/sitemap-jobs.xml', 'PageController', 'sitemapJobs', 'sitemap.jobs');
$router->get('/sitemap-companies.xml', 'PageController', 'sitemapCompanies', 'sitemap.companies');
$router->get('/sitemap-blogs.xml', 'PageController', 'sitemapBlogs', 'sitemap.blogs');
$router->get('/sitemap-pages.xml', 'PageController', 'sitemapPages', 'sitemap.pages');
$router->get('/sitemap-tools.xml', 'PageController', 'sitemapTools', 'sitemap.tools');
$router->get('/sitemap-categories.xml', 'PageController', 'sitemapCategories', 'sitemap.categories');
$router->get('/sitemap-communities.xml', 'PageController', 'sitemapCommunities', 'sitemap.communities');
$router->get('/sitemap-interviews.xml', 'PageController', 'sitemapInterviews', 'sitemap.interviews');
$router->get('/robots.txt', 'PageController', 'robots', 'robots');
$router->get('/llms.txt', 'PageController', 'llmsTxt', 'llms.txt');
$router->get('/.well-known/llms.txt', 'PageController', 'llmsTxt', 'llms.txt.wellknown');
$router->get('/site.webmanifest', 'PageController', 'manifest', 'pwa.webmanifest');
$router->get('/manifest.json', 'PageController', 'manifest', 'pwa.manifest');
$router->get('/ads/click/{id}', 'JobController', 'redirectAdClick', 'ads.click.redirect');
$router->post('/api/ads/click/{id}', 'JobController', 'trackAdClick', 'api.ads.click');
$router->post('/api/ads/impression/{id}', 'JobController', 'trackAdImpression', 'api.ads.impression');

// GLOBAL SITE SEARCH
// ============================================
$router->get('/search', 'SearchController', 'index', 'site.search');



// JOB BROWSING (Public)
// ============================================
$router->get('/jobs', 'JobController', 'index', 'jobs');
$router->get('/jobs/search', 'JobController', 'search', 'jobs.search');
$router->get('/jobs/{slug}', 'JobController', 'show', 'jobs.show');
$router->get('/job/{slug}', 'JobController', 'show', 'job.show.singular');
$router->get('/jobs/id/{id}', 'JobController', 'showById', 'jobs.show.id');
$router->post('/jobs/report', 'JobController', 'reportJob', 'jobs.report')->middleware(['auth', 'throttle:5,1']);
$router->post('/jobs/{id}/report', 'JobController', 'reportJob', 'jobs.report.id')->middleware(['auth', 'throttle:5,1']);



// DASHBOARD (Role-based redirect)
// ============================================
$router->get('/dashboard', 'DashboardController', 'index', 'dashboard')->middleware(['auth']);


// ============================================
// SECURE FILE DOWNLOADS & SIGNED URLS
// ============================================
$router->get('/resume/download/{filename}', 'PageController', 'downloadResume', 'resume.download');
$router->get('/secure-document/{folder}/{filename}', 'PageController', 'downloadDocument', 'document.download');
$router->get('/secure-document/documents/{folder}/{filename}', 'PageController', 'downloadDocument', 'document.download.legacy');
$router->get('/files/signed-download', 'StorageController', 'downloadSigned', 'storage.signed.download');
$router->get('/storage/signed', 'StorageController', 'downloadSigned', 'storage.signed');
$router->get('/storage/private/download', 'StorageController', 'downloadSigned', 'storage.private.download');



// ONLINE TOOLS (Public)
// ============================================
$router->get('/tools', 'ToolsController', 'index', 'tools');
$router->get('/tools/pdf-compress', 'ToolsController', 'pdfCompress', 'tools.pdf');
$router->get('/tools/image-compress', 'ToolsController', 'imageCompress', 'tools.image');
$router->get('/tools/typing-test', 'ToolsController', 'typingTest', 'tools.typing');
$router->get('/tools/age-calculator', 'ToolsController', 'ageCalculator', 'tools.age');
$router->get('/tools/resume-checker', 'ToolsController', 'resumeChecker', 'tools.resume');
$router->post('/tools/resume-checker/analyze', 'ToolsController', 'analyzeResume', 'tools.resume.analyze')->middleware(['throttle:10,1']);
$router->get('/tools/linkedin-optimizer', 'ToolsController', 'linkedinOptimizer', 'tools.linkedin');
$router->post('/tools/linkedin-optimizer/analyze', 'ToolsController', 'analyzeLinkedin', 'tools.linkedin.analyze')->middleware(['throttle:10,1']);
$router->get('/tools/mock-interview', 'ToolsController', 'mockInterview', 'tools.mock_interview');
$router->post('/tools/mock-interview/start', 'ToolsController', 'startMockInterview', 'tools.mock_interview.start')->middleware(['throttle:10,1']);
// Legacy sitemap slug redirects (prevent 404s on historical URLs)
$router->get('/tools/pdf-compressor', 'PageController', 'redirectToolPdfCompressor', 'tools.legacy.pdf');
$router->get('/tools/image-compressor', 'PageController', 'redirectToolImageCompressor', 'tools.legacy.image');
$router->get('/tools/ats-checker', 'PageController', 'redirectToolAtsChecker', 'tools.legacy.ats');
$router->get('/tools/interview-practice', 'PageController', 'redirectToolInterviewPractice', 'tools.legacy.interview');
$router->get('/resume-builder', 'AIController', 'resumeBuilder', 'resume.builder.alias');

// API v1 Versioned Public Tools Routes
$router->post('/api/v1/tools/resume-checker/analyze', 'ToolsController', 'analyzeResume', 'api.v1.tools.resume.analyze')->middleware(['throttle:10,1']);
$router->post('/api/v1/tools/linkedin-optimizer/analyze', 'ToolsController', 'analyzeLinkedin', 'api.v1.tools.linkedin.analyze')->middleware(['throttle:10,1']);
$router->post('/api/v1/tools/mock-interview/start', 'ToolsController', 'startMockInterview', 'api.v1.tools.mock_interview.start')->middleware(['throttle:10,1']);



// PROFESSIONAL COMMUNITIES (Public + Auth)
// ============================================
$router->get('/communities', 'CommunityController', 'index', 'communities.index');
$router->get('/communities/{slug}', 'CommunityController', 'show', 'communities.show');
$router->post('/communities/join/{id}', 'CommunityController', 'join', 'communities.join')->middleware(['auth']);
$router->post('/communities/leave/{id}', 'CommunityController', 'leave', 'communities.leave')->middleware(['auth']);
$router->post('/communities/post', 'CommunityController', 'createPost', 'communities.post')->middleware(['auth']);
$router->post('/communities/reply', 'CommunityController', 'reply', 'communities.reply')->middleware(['auth']);
$router->post('/communities/like/{id}', 'CommunityController', 'likePost', 'communities.like')->middleware(['auth']);
$router->get('/communities/post/{id}', 'CommunityController', 'viewPost', 'communities.post.view');



// INTERVIEW QUESTIONS DATABASE (Public + Auth)
// ============================================
$router->get('/interview-questions', 'InterviewQuestionsController', 'index', 'interview.questions');
$router->post('/interview-questions/submit', 'InterviewQuestionsController', 'submit', 'interview.questions.submit')->middleware(['auth']);
$router->post('/interview-questions/upvote/{id}', 'InterviewQuestionsController', 'upvote', 'interview.questions.upvote')->middleware(['auth']);
$router->get('/interview-questions/company/{slug}', 'InterviewQuestionsController', 'company', 'interview.questions.company');



// IN-APP VIDEO CONFERENCE INTERVIEW CALLS (Multi-User)
// ============================================
$router->get('/interview/room/{token}', 'InterviewController', 'room', 'interview.room');
$router->get('/interview/room/{token}/ice-servers', 'InterviewController', 'iceServers', 'interview.ice_servers')->middleware(['throttle:60,1']);
$router->get('/interview/{token}/calendar.ics', 'InterviewController', 'downloadCalendar', 'interview.calendar.ics');
$router->get('/interview/room/{token}/calendar.ics', 'InterviewController', 'downloadCalendar', 'interview.room.calendar.ics');
$router->post('/interview/room/{token}/heartbeat', 'InterviewController', 'heartbeat', 'interview.heartbeat');
$router->post('/interview/room/{token}/leave', 'InterviewController', 'leave', 'interview.leave');
$router->post('/interview/room/{token}/notes', 'InterviewController', 'saveNotes', 'interview.save_notes');
$router->post('/interview/room/{token}/invite-panelist', 'InterviewController', 'invitePanelist', 'interview.invite_panelist');
$router->post('/interview/room/{token}/end-meeting', 'InterviewController', 'endMeeting', 'interview.end_meeting');
$router->post('/interview/feedback/{id}', 'InterviewController', 'saveFeedback', 'interview.feedback');
$router->post('/interview/feedback/{id}/submit', 'InterviewController', 'submitDetailedFeedback', 'interview.feedback.submit');
$router->get('/interview/feedback/{id}/data', 'InterviewController', 'viewFeedback', 'interview.feedback.view');
$router->post('/interview/feedback/{id}/delete', 'InterviewController', 'deleteFeedbackAction', 'interview.feedback.delete');



// HOSTINGER SHARED HOSTING CRON ENDPOINTS, CSP REPORTING & INVITE SHORTCUTS
// ============================================
$router->post('/csp-report', 'PageController', 'cspReport', 'security.csp_report')->middleware(['throttle:60,1']);
$router->get('/team/invite/accept/{token}', 'PageController', 'acceptTeamInvite', 'team.invite.accept');
$router->get('/cron/run', 'PageController', 'runHostingerCron', 'cron.run');
$router->get('/api/cron/run', 'PageController', 'runHostingerCron', 'api.cron.run');


