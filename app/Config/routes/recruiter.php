<?php
/**
 * NexHire - Recruiter Routes
 * Recruiter dashboard, job postings, applicants Kanban, interview schedules, plans, checkout, talent search.
 * @var Router $router
 */

// ============================================
// RECRUITER ROUTES (Guarded by Route-Level Auth & Role:Recruiter Middleware)
// ============================================
$router->group(['middleware' => ['auth', 'role:recruiter']], function(Router $router) {
$router->get('/recruiter/approval', 'RecruiterController', 'showApproval', 'recruiter.approval');
$router->post('/recruiter/approval/submit', 'RecruiterController', 'submitApproval', 'recruiter.approval.submit');
$router->get('/recruiter/dashboard', 'RecruiterController', 'dashboard', 'recruiter.dashboard');
$router->get('/recruiter/profile', 'RecruiterController', 'profile', 'recruiter.profile');
$router->post('/recruiter/profile', 'RecruiterController', 'updateProfile', 'recruiter.profile.update');
$router->post('/recruiter/profile/remove-photo', 'RecruiterController', 'removeProfilePhoto', 'recruiter.profile.remove-photo');
$router->get('/recruiter/company', 'RecruiterController', 'companyProfile', 'recruiter.company');
$router->post('/recruiter/company', 'RecruiterController', 'updateCompany', 'recruiter.company.update');
$router->post('/recruiter/company/remove-cover', 'RecruiterController', 'removeCompanyCover', 'recruiter.company.remove-cover');
$router->post('/recruiter/company/remove-logo', 'RecruiterController', 'removeCompanyLogo', 'recruiter.company.remove-logo');
$router->get('/recruiter/jobs', 'RecruiterController', 'manageJobs', 'recruiter.jobs');
$router->get('/recruiter/jobs/create', 'RecruiterController', 'createJob', 'recruiter.jobs.create');
$router->post('/recruiter/jobs/create', 'RecruiterController', 'storeJob', 'recruiter.jobs.store');
$router->get('/recruiter/jobs/edit/{id}', 'RecruiterController', 'editJob', 'recruiter.jobs.edit');
$router->post('/recruiter/jobs/edit/{id}', 'RecruiterController', 'updateJob', 'recruiter.jobs.update');
$router->post('/recruiter/jobs/delete/{id}', 'RecruiterController', 'deleteJob', 'recruiter.jobs.delete');
$router->post('/recruiter/jobs/duplicate/{id}', 'RecruiterController', 'duplicateJob', 'recruiter.jobs.duplicate');
$router->post('/recruiter/jobs/toggle/{id}', 'RecruiterController', 'toggleJob', 'recruiter.jobs.toggle');
$router->post('/recruiter/jobs/close/{id}', 'RecruiterController', 'closeJob', 'recruiter.jobs.close');
$router->get('/recruiter/applicants', 'RecruiterController', 'allApplicants', 'recruiter.applicants.index');
$router->get('/recruiter/applicants/export', 'RecruiterController', 'exportReport', 'recruiter.applicants.export.all');
$router->get('/recruiter/applicants/{id}', 'RecruiterController', 'viewApplicants', 'recruiter.applicants');
$router->get('/recruiter/jobs/{id}/kanban', 'RecruiterController', 'applicationsKanban', 'recruiter.jobs.kanban');
$router->post('/recruiter/applicants/status', 'RecruiterController', 'updateApplicantStatus', 'recruiter.applicants.status');
$router->get('/recruiter/applicants/details/{id}', 'RecruiterController', 'getApplicantDetails', 'recruiter.applicants.details');
$router->post('/recruiter/applicants/save-notes', 'RecruiterController', 'saveApplicantNotes', 'recruiter.applicants.save-notes');
$router->post('/recruiter/applicants/batch-action', 'RecruiterController', 'batchApplicantAction', 'recruiter.applicants.batch-action');

$router->post('/api/v1/recruiter/applicants/status', 'RecruiterController', 'updateApplicantStatus', 'api.v1.recruiter.applicants.status');
$router->get('/api/v1/recruiter/applicants/details/{id}', 'RecruiterController', 'getApplicantDetails', 'api.v1.recruiter.applicants.details');
$router->post('/api/v1/recruiter/applicants/save-notes', 'RecruiterController', 'saveApplicantNotes', 'api.v1.recruiter.applicants.save-notes');
$router->post('/api/v1/recruiter/applicants/batch-action', 'RecruiterController', 'batchApplicantAction', 'api.v1.recruiter.applicants.batch-action');
$router->get('/api/v1/recruiter/analytics', 'RecruiterController', 'apiAnalytics', 'api.v1.recruiter.analytics');
$router->get('/api/recruiter/analytics', 'RecruiterController', 'apiAnalytics', 'api.recruiter.analytics');
$router->get('/recruiter/interviews', 'RecruiterController', 'interviews', 'recruiter.interviews');
$router->post('/recruiter/interview/schedule', 'RecruiterController', 'scheduleInterview', 'recruiter.interview.schedule');
$router->post('/recruiter/interview/reschedule/{id}', 'InterviewController', 'reschedule', 'recruiter.interview.reschedule');
$router->post('/recruiter/interview/cancel/{id}', 'InterviewController', 'cancel', 'recruiter.interview.cancel');
$router->post('/recruiter/interview/feedback', 'RecruiterController', 'interviewFeedback', 'recruiter.interview.feedback');
$router->get('/recruiter/settings', 'RecruiterController', 'settings', 'recruiter.settings');
$router->post('/recruiter/settings/password/send-otp', 'RecruiterController', 'sendPasswordOtp', 'recruiter.settings.password.send-otp')->middleware(['throttle:10,1']);
$router->post('/recruiter/settings/password', 'RecruiterController', 'changePassword', 'recruiter.settings.password')->middleware(['throttle:10,1']);
$router->post('/recruiter/settings/2fa/enable', 'RecruiterController', 'enable2FA', 'recruiter.settings.2fa.enable');
$router->post('/recruiter/settings/2fa/disable', 'RecruiterController', 'disable2FA', 'recruiter.settings.2fa.disable');
$router->post('/recruiter/settings/notifications', 'RecruiterController', 'updateNotifications', 'recruiter.settings.notifications');



// RECRUITER CRM & SUBSCRIPTIONS
// ============================================
$router->get('/recruiter/plans', 'RecruiterController', 'plans', 'recruiter.plans');
$router->get('/recruiter/billing', 'RecruiterController', 'billing', 'recruiter.billing');
$router->post('/recruiter/billing/verify-payment', 'RecruiterController', 'verifyPendingPayments', 'recruiter.billing.verify_payment')->middleware(['throttle:10,1']);
$router->post('/recruiter/plans/subscribe', 'RecruiterController', 'subscribePlan', 'recruiter.plans.subscribe')->middleware(['throttle:10,1']);
$router->get('/recruiter/checkout', 'RecruiterController', 'checkout', 'recruiter.checkout');
$router->post('/recruiter/checkout/confirm', 'RecruiterController', 'confirmPayment', 'recruiter.checkout.confirm')->middleware(['throttle:10,1']);
$router->get('/recruiter/checkout/phonepe-return', 'RecruiterController', 'phonepeReturn', 'recruiter.checkout.phonepe_return')->middleware(['throttle:15,1']);
$router->post('/recruiter/checkout/cancel', 'RecruiterController', 'cancelCheckout', 'recruiter.checkout.cancel');
$router->post('/recruiter/plans/trial', 'RecruiterController', 'startTrial', 'recruiter.plans.trial')->middleware(['throttle:5,1']);
$router->post('/recruiter/plans/toggle-autorenew', 'RecruiterController', 'toggleAutoRenew', 'recruiter.plans.toggle-autorenew');
$router->post('/recruiter/plans/cancel', 'RecruiterController', 'cancelSubscription', 'recruiter.plans.cancel');
$router->post('/api/coupons/validate', 'RecruiterController', 'validateCoupon', 'api.coupons.validate')->middleware(['throttle:15,1']);
$router->post('/api/v1/coupons/validate', 'RecruiterController', 'validateCoupon', 'api.v1.coupons.validate')->middleware(['throttle:15,1']);



// RECRUITER — NEW PHASE 1-3 FEATURES
// ============================================
$router->get('/recruiter/reports', 'RecruiterController', 'reports', 'recruiter.reports');
$router->get('/recruiter/reports/export', 'RecruiterController', 'exportReport', 'recruiter.reports.export');
$router->get('/recruiter/applicants/{id}/export', 'RecruiterController', 'exportApplicants', 'recruiter.applicants.export');
$router->get('/recruiter/analytics', 'RecruiterController', 'analytics', 'recruiter.analytics');
$router->get('/recruiter/talent-search', 'RecruiterController', 'talentSearch', 'recruiter.talent.search');
$router->get('/recruiter/candidate/{id}', 'RecruiterController', 'candidateProfile', 'recruiter.candidate.profile');

// RECRUITER — SELF-SERVICE ADS & PROMOTIONS MARKETPLACE
// ============================================
$router->get('/recruiter/ads', 'RecruiterController', 'ads', 'recruiter.ads');
$router->get('/recruiter/ads/export', 'RecruiterController', 'exportAds', 'recruiter.ads.export');
$router->get('/recruiter/ads/promote', 'RecruiterController', 'promoteJob', 'recruiter.ads.promote');
$router->post('/recruiter/ads/hold', 'RecruiterController', 'holdAdSlot', 'recruiter.ads.hold')->middleware(['throttle:15,1']);
$router->get('/recruiter/ads/checkout/{ref}', 'RecruiterController', 'checkoutAd', 'recruiter.ads.checkout');
$router->post('/recruiter/ads/checkout/confirm', 'RecruiterController', 'confirmAdPayment', 'recruiter.ads.confirm')->middleware(['throttle:10,1']);
$router->get('/recruiter/ads/checkout/phonepe-return', 'RecruiterController', 'phonepeAdReturn', 'recruiter.ads.phonepe_return')->middleware(['throttle:15,1']);
$router->get('/recruiter/ads/analytics/{id}', 'RecruiterController', 'adAnalytics', 'recruiter.ads.analytics');
$router->post('/recruiter/ads/pause/{id}', 'RecruiterController', 'pauseAd', 'recruiter.ads.pause');
$router->post('/recruiter/ads/resume/{id}', 'RecruiterController', 'resumeAd', 'recruiter.ads.resume');
$router->post('/recruiter/ads/duplicate/{id}', 'RecruiterController', 'duplicateAd', 'recruiter.ads.duplicate');
$router->get('/api/recruiter/ads/preview/{id}', 'RecruiterController', 'previewAd', 'api.recruiter.ads.preview');
$router->post('/recruiter/ads/extend/{id}', 'RecruiterController', 'extendAd', 'recruiter.ads.extend');
$router->post('/recruiter/ads/cancel/{id}', 'RecruiterController', 'cancelAd', 'recruiter.ads.cancel');
$router->get('/recruiter/ads/invoice/{id}', 'RecruiterController', 'adInvoice', 'recruiter.ads.invoice');
$router->post('/api/recruiter/ads/check-availability', 'RecruiterController', 'apiCheckAdAvailability', 'api.recruiter.ads.check');

// RECRUITER — COMPANY TEAM
// ============================================
$router->get('/recruiter/team', 'RecruiterController', 'team', 'recruiter.team');
$router->post('/recruiter/team/invite', 'RecruiterController', 'inviteTeamMember', 'recruiter.team.invite')->middleware(['throttle:15,1']);
$router->post('/recruiter/team/role/{id}', 'RecruiterController', 'updateTeamMemberRole', 'recruiter.team.role');
$router->post('/recruiter/team/remove/{id}', 'RecruiterController', 'removeTeamMember', 'recruiter.team.remove');
$router->post('/recruiter/team/resend/{id}', 'RecruiterController', 'resendTeamInvite', 'recruiter.team.resend')->middleware(['throttle:10,1']);
});
