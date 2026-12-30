<?php
/**
 * NexHire - Job Seeker Routes
 * Seeker dashboard, profile management, applications, saved jobs, settings, skill assessments, AI tools, alerts.
 * @var Router $router
 */

// ============================================
// JOB SEEKER ROUTES (Guarded by Route-Level Auth & Role:Jobseeker Middleware)
// ============================================
$router->group(['middleware' => ['auth', 'role:jobseeker']], function(Router $router) {
$router->get('/seeker/dashboard', 'JobSeekerController', 'dashboard', 'seeker.dashboard');
$router->get('/seeker/preferences', 'JobSeekerController', 'preferences', 'seeker.preferences');
$router->post('/seeker/preferences', 'JobSeekerController', 'savePreferences', 'seeker.preferences.save');
$router->post('/seeker/preferences/skip', 'JobSeekerController', 'skipPreferences', 'seeker.preferences.skip');
$router->get('/seeker/profile', 'ProfileController', 'show', 'seeker.profile');
$router->post('/seeker/profile/personal', 'ProfileController', 'updatePersonal', 'seeker.profile.personal');
$router->post('/seeker/profile/education', 'ProfileController', 'updateEducation', 'seeker.profile.education');
$router->post('/seeker/profile/education/delete/{id}', 'ProfileController', 'deleteEducation', 'seeker.profile.education.delete');
$router->post('/seeker/profile/skills', 'ProfileController', 'updateSkills', 'seeker.profile.skills');
$router->post('/seeker/profile/experience', 'ProfileController', 'updateExperience', 'seeker.profile.experience');
$router->post('/seeker/profile/experience/delete/{id}', 'ProfileController', 'deleteExperience', 'seeker.profile.experience.delete');
$router->post('/seeker/profile/projects', 'ProfileController', 'updateProject', 'seeker.profile.projects');
$router->post('/seeker/profile/projects/delete/{id}', 'ProfileController', 'deleteProject', 'seeker.profile.projects.delete');
$router->post('/seeker/profile/certifications', 'ProfileController', 'updateCertification', 'seeker.profile.certifications');
$router->post('/seeker/profile/certifications/delete/{id}', 'ProfileController', 'deleteCertification', 'seeker.profile.certifications.delete');
$router->post('/seeker/profile/languages', 'ProfileController', 'updateLanguages', 'seeker.profile.languages');
$router->post('/seeker/profile/languages/delete/{id}', 'ProfileController', 'deleteLanguage', 'seeker.profile.languages.delete');
$router->post('/seeker/profile/achievements', 'ProfileController', 'updateAchievement', 'seeker.profile.achievements');
$router->post('/seeker/profile/achievements/delete/{id}', 'ProfileController', 'deleteAchievement', 'seeker.profile.achievements.delete');
$router->post('/seeker/profile/career-preferences', 'ProfileController', 'updateCareerPreferences', 'seeker.profile.career-preferences');
$router->post('/seeker/profile/privacy', 'ProfileController', 'updatePrivacy', 'seeker.profile.privacy');
$router->post('/seeker/profile/resume', 'ProfileController', 'uploadResume', 'seeker.profile.resume');
$router->post('/seeker/profile/resume/remove', 'ProfileController', 'removeResume', 'seeker.profile.resume.remove');
$router->post('/seeker/profile/photo', 'ProfileController', 'uploadPhoto', 'seeker.profile.photo');
$router->post('/seeker/profile/photo/remove', 'ProfileController', 'removePhoto', 'seeker.profile.photo.remove');
$router->get('/seeker/applications', 'JobSeekerController', 'applications', 'seeker.applications');
$router->post('/seeker/apply/{id}', 'JobSeekerController', 'applyJob', 'seeker.apply');
$router->get('/seeker/apply-external/{id}', 'JobSeekerController', 'applyExternal', 'seeker.apply-external');
$router->post('/seeker/applications/screenshot', 'JobSeekerController', 'uploadScreenshot', 'seeker.applications.screenshot');
$router->post('/seeker/applications/withdraw/{id}', 'JobSeekerController', 'withdrawApplication', 'seeker.applications.withdraw');
$router->get('/seeker/saved-jobs', 'JobSeekerController', 'savedJobs', 'seeker.saved');
$router->post('/seeker/save-job/{id}', 'JobSeekerController', 'saveJob', 'seeker.save.job');
$router->post('/seeker/unsave-job/{id}', 'JobSeekerController', 'unsaveJob', 'seeker.unsave.job');
$router->get('/seeker/settings', 'JobSeekerController', 'settings', 'seeker.settings');
$router->post('/seeker/settings/2fa/enable', 'JobSeekerController', 'enable2FA', 'seeker.settings.2fa.enable');
$router->post('/seeker/settings/2fa/disable', 'JobSeekerController', 'disable2FA', 'seeker.settings.2fa.disable');
$router->post('/seeker/settings/password/send-otp', 'JobSeekerController', 'sendPasswordOtp', 'seeker.settings.password.send-otp')->middleware(['throttle:10,1']);
$router->post('/seeker/settings/password', 'JobSeekerController', 'changePassword', 'seeker.settings.password')->middleware(['throttle:10,1']);
$router->post('/seeker/settings/notifications', 'JobSeekerController', 'updateNotifications', 'seeker.settings.notifications');
$router->post('/seeker/settings/delete', 'JobSeekerController', 'deleteAccount', 'seeker.settings.delete');
$router->get('/seeker/fraud-reports', 'JobSeekerController', 'fraudReports', 'seeker.fraud_reports');
$router->get('/seeker/interviews', 'JobSeekerController', 'interviews', 'seeker.interviews');
$router->get('/seeker/boost-profile', 'JobSeekerController', 'boostProfile', 'seeker.boost_profile');
$router->post('/seeker/boost-profile/hold', 'JobSeekerController', 'holdBoostProfile', 'seeker.boost_profile.hold')->middleware(['throttle:10,1']);
$router->get('/seeker/boost-profile/checkout/{ref}', 'JobSeekerController', 'checkoutBoostProfile', 'seeker.boost_profile.checkout');
$router->post('/seeker/boost-profile/confirm', 'JobSeekerController', 'confirmBoostProfile', 'seeker.boost_profile.confirm')->middleware(['throttle:10,1']);
$router->get('/seeker/boost-profile/phonepe-return', 'JobSeekerController', 'phonepeBoostReturn', 'seeker.boost_profile.phonepe_return')->middleware(['throttle:15,1']);
$router->get('/seeker/boost-profile/invoice/{id}', 'JobSeekerController', 'boostInvoice', 'seeker.boost_profile.invoice');
$router->post('/seeker/billing/verify-payment', 'JobSeekerController', 'verifyPendingPayments', 'seeker.billing.verify_payment')->middleware(['throttle:10,1']);



// ============================================
// JOB SEEKER — SKILL ASSESSMENTS (Phase 4.9)
// ============================================
$router->get('/seeker/assessments', 'AssessmentController', 'index', 'seeker.assessments');
$router->get('/seeker/assessments/take/{slug}', 'AssessmentController', 'take', 'seeker.assessments.take');
$router->post('/seeker/assessments/submit/{slug}', 'AssessmentController', 'submit', 'seeker.assessments.submit');



// ============================================
// AI CAREER SUITE & RESUME BUILDER
// ============================================
$router->get('/seeker/ai-tools', 'AIController', 'index', 'seeker.ai-tools');
$router->post('/seeker/ai-tools/generate-cover-letter', 'AIController', 'generateCoverLetter', 'seeker.ai.coverletter')->middleware(['throttle:15,1']);
$router->post('/seeker/ai-tools/generate-interview-prep', 'AIController', 'generateInterviewPrep', 'seeker.ai.interview')->middleware(['throttle:15,1']);
$router->post('/seeker/ai-tools/tailor-resume', 'AIController', 'tailorResume', 'seeker.ai.tailor')->middleware(['throttle:15,1']);
$router->post('/seeker/ai-tools/tailor-for-job', 'AIController', 'tailorForJob', 'seeker.ai.tailor-for-job')->middleware(['throttle:15,1']);
$router->post('/seeker/ai-tools/import-url', 'AIController', 'importUrl', 'seeker.ai.import-url')->middleware(['throttle:15,1']);
$router->get('/seeker/ai-tailor-wizard', 'AIController', 'tailorWizard', 'seeker.ai.tailor-wizard');
$router->get('/seeker/resume-builder', 'AIController', 'resumeBuilder', 'seeker.resume.builder');
$router->get('/resume-builder', 'AIController', 'resumeBuilder', 'resume.builder.alias');
$router->get('/seeker/resumes/list', 'AIController', 'listResumes', 'seeker.resumes.list');
$router->get('/seeker/resumes/get/{id}', 'AIController', 'getResume', 'seeker.resumes.get');
$router->post('/seeker/resumes/save', 'AIController', 'saveResume', 'seeker.resumes.save');
$router->post('/seeker/resumes/set-primary/{id}', 'AIController', 'setPrimaryResume', 'seeker.resumes.set-primary');
$router->post('/seeker/resumes/delete/{id}', 'AIController', 'deleteResume', 'seeker.resumes.delete');
$router->get('/seeker/resumes/fetch-profile', 'AIController', 'fetchProfile', 'seeker.resumes.fetch-profile');
$router->post('/seeker/resumes/upload-parse', 'AIController', 'uploadParseResume', 'seeker.resumes.upload-parse')->middleware(['throttle:15,1']);
$router->get('/seeker/resumes/parse-status/{id}', 'AIController', 'parseStatus', 'seeker.resumes.parse-status');
$router->get('/api/resumes/parse-status/{id}', 'AIController', 'parseStatus', 'api.resumes.parse-status');

// API v1 Versioned Seeker Routes
$router->post('/api/v1/seeker/ai-tools/generate-cover-letter', 'AIController', 'generateCoverLetter', 'api.v1.seeker.ai.coverletter')->middleware(['throttle:15,1']);
$router->post('/api/v1/seeker/ai-tools/generate-interview-prep', 'AIController', 'generateInterviewPrep', 'api.v1.seeker.ai.interview')->middleware(['throttle:15,1']);
$router->post('/api/v1/seeker/ai-tools/tailor-resume', 'AIController', 'tailorResume', 'api.v1.seeker.ai.tailor')->middleware(['throttle:15,1']);
$router->post('/api/v1/seeker/ai-tools/tailor-for-job', 'AIController', 'tailorForJob', 'api.v1.seeker.ai.tailor-for-job')->middleware(['throttle:15,1']);
$router->post('/api/v1/seeker/ai-tools/import-url', 'AIController', 'importUrl', 'api.v1.seeker.ai.import-url')->middleware(['throttle:15,1']);
$router->get('/api/v1/seeker/resumes/list', 'AIController', 'listResumes', 'api.v1.seeker.resumes.list');
$router->get('/api/v1/seeker/resumes/get/{id}', 'AIController', 'getResume', 'api.v1.seeker.resumes.get');
$router->post('/api/v1/seeker/resumes/save', 'AIController', 'saveResume', 'api.v1.seeker.resumes.save');
$router->post('/api/v1/seeker/resumes/set-primary/{id}', 'AIController', 'setPrimaryResume', 'api.v1.seeker.resumes.set-primary');
$router->post('/api/v1/seeker/resumes/delete/{id}', 'AIController', 'deleteResume', 'api.v1.seeker.resumes.delete');
$router->get('/api/v1/seeker/resumes/fetch-profile', 'AIController', 'fetchProfile', 'api.v1.seeker.resumes.fetch-profile');
$router->post('/api/v1/seeker/resumes/upload-parse', 'AIController', 'uploadParseResume', 'api.v1.seeker.resumes.upload-parse')->middleware(['throttle:15,1']);
$router->get('/api/v1/seeker/resumes/parse-status/{id}', 'AIController', 'parseStatus', 'api.v1.seeker.resumes.parse-status');
// A04-BUG-05: save-gemini-key is an admin-only action; removed from role:jobseeker route group.



// ============================================
// JOB SEEKER — NEW PHASE 1-3 FEATURES
// ============================================
$router->post('/seeker/visibility/toggle', 'JobSeekerController', 'toggleVisibility', 'seeker.visibility.toggle');
$router->get('/seeker/job-alerts', 'JobSeekerController', 'jobAlerts', 'seeker.job.alerts');
$router->post('/seeker/job-alerts/create', 'JobSeekerController', 'createAlert', 'seeker.job.alerts.create');
$router->post('/seeker/job-alerts/update/{id}', 'JobSeekerController', 'updateAlert', 'seeker.job.alerts.update');
$router->post('/seeker/job-alerts/toggle/{id}', 'JobSeekerController', 'toggleAlert', 'seeker.job.alerts.toggle');
$router->post('/seeker/job-alerts/toggle-email', 'JobSeekerController', 'toggleEmailAlerts', 'seeker.job.alerts.toggle-email');
$router->post('/seeker/job-alerts/delete/{id}', 'JobSeekerController', 'deleteAlert', 'seeker.job.alerts.delete');
$router->post('/seeker/block-company/{id}', 'JobSeekerController', 'blockCompany', 'seeker.company.block');
$router->post('/seeker/unblock-company/{id}', 'JobSeekerController', 'unblockCompany', 'seeker.company.unblock');
$router->get('/seeker/blocked-companies', 'JobSeekerController', 'blockedCompanies', 'seeker.company.blocked');



// WHO VIEWED MY PROFILE (Job Seeker)
// ============================================
$router->get('/seeker/profile-views', 'JobSeekerController', 'profileViews', 'seeker.profile.views');
$router->get('/api/seeker/profile-views', 'JobSeekerController', 'apiProfileViews', 'api.seeker.profile.views');
$router->get('/api/v1/seeker/profile-views', 'JobSeekerController', 'apiProfileViews', 'api.v1.seeker.profile.views');
$router->get('/seeker/export-data', 'JobSeekerController', 'exportMyData', 'seeker.export-data');

// ============================================
// JOB SEEKER ALIAS / BACKWARD-COMPATIBILITY ROUTES
// ============================================
$router->get('/jobseeker', 'JobSeekerController', 'dashboard', 'jobseeker.index.alias');
$router->get('/jobseeker/dashboard', 'JobSeekerController', 'dashboard', 'jobseeker.dashboard.alias');
$router->get('/jobseeker/profile', 'ProfileController', 'show', 'jobseeker.profile.alias');
$router->get('/jobseeker/applications', 'JobSeekerController', 'applications', 'jobseeker.applications.alias');
$router->get('/jobseeker/saved-jobs', 'JobSeekerController', 'savedJobs', 'jobseeker.saved-jobs.alias');
$router->get('/jobseeker/job-alerts', 'JobSeekerController', 'jobAlerts', 'jobseeker.job-alerts.alias');
$router->get('/jobseeker/alerts', 'JobSeekerController', 'jobAlerts', 'jobseeker.alerts.alias');
$router->get('/jobseeker/settings', 'JobSeekerController', 'settings', 'jobseeker.settings.alias');
});




