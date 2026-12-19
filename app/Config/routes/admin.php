<?php
/**
 * NexHire - Admin Routes
 * System orchestration, users, jobs, companies, verification, categories, reports, settings, maintenance, locations, media, ads, scrapers, data exchange.
 * @var Router $router
 */

// ============================================
// ADMIN ROUTES (Guarded by Route-Level Auth & Role:Admin Middleware)
// ============================================
$router->group(['middleware' => ['auth', 'role:admin']], function(Router $router) {
$router->get('/admin', 'AdminController', 'dashboard', 'admin.index');
$router->get('/admin/dashboard', 'AdminController', 'dashboard', 'admin.dashboard');
$router->get('/admin/users', 'AdminUserController', 'users', 'admin.users');
$router->post('/admin/users/create', 'AdminUserController', 'createUser', 'admin.users.create');
$router->post('/admin/users/status', 'AdminUserController', 'updateUserStatus', 'admin.users.status');
$router->post('/admin/users/bulk-action', 'AdminUserController', 'bulkUserAction', 'admin.users.bulk');
$router->post('/admin/users/update/{id}', 'AdminUserController', 'updateUserDetails', 'admin.users.update');
$router->post('/admin/users/governance/{id}', 'AdminUserController', 'updateUserGovernance', 'admin.users.governance');
$router->post('/admin/users/reset-password/{id}', 'AdminUserController', 'resetUserPassword', 'admin.users.reset-password');
$router->post('/admin/users/verify/{id}', 'AdminUserController', 'toggleUserVerification', 'admin.users.verify');
$router->post('/admin/users/disable-2fa/{id}', 'AdminUserController', 'adminDisableUser2FA', 'admin.users.disable-2fa');
$router->post('/admin/users/delete/{id}', 'AdminUserController', 'deleteUser', 'admin.users.delete');
$router->post('/admin/users/restore/{id}', 'AdminUserController', 'restoreUser', 'admin.users.restore');
$router->get('/admin/users/{id}', 'AdminUserController', 'viewUser', 'admin.users.view');
$router->get('/admin/jobs', 'AdminJobController', 'jobs', 'admin.jobs');
$router->get('/admin/jobs/create', 'AdminJobController', 'createJob', 'admin.jobs.create');
$router->post('/admin/jobs/store', 'AdminJobController', 'storeAdminJob', 'admin.jobs.store');
$router->post('/admin/jobs/approve/{id}', 'AdminJobController', 'approveJob', 'admin.jobs.approve');
$router->post('/admin/jobs/reject/{id}', 'AdminJobController', 'rejectJob', 'admin.jobs.reject');
$router->post('/admin/jobs/close/{id}', 'AdminJobController', 'closeJob', 'admin.jobs.close');
$router->post('/admin/jobs/feature/{id}', 'AdminJobController', 'featureJob', 'admin.jobs.feature');
$router->post('/admin/jobs/edit/{id}', 'AdminJobController', 'updateJobDirectly', 'admin.jobs.edit');
$router->post('/admin/jobs/delete/{id}', 'AdminJobController', 'deleteJob', 'admin.jobs.delete');
$router->post('/admin/jobs/toggle-status/{id}', 'AdminJobController', 'toggleJobStatus', 'admin.jobs.toggle-status');
$router->get('/admin/companies', 'AdminUserController', 'companies', 'admin.companies');
$router->post('/admin/companies/verify/{id}', 'AdminUserController', 'verifyCompany', 'admin.companies.verify');
$router->post('/admin/companies/edit/{id}', 'AdminUserController', 'updateCompanyDirectly', 'admin.companies.edit');
$router->post('/admin/companies/delete/{id}', 'AdminUserController', 'deleteCompany', 'admin.companies.delete');
$router->post('/admin/recruiter/approve/{id}', 'AdminUserController', 'approveRecruiter', 'admin.recruiter.approve');
$router->post('/admin/recruiter/reject/{id}', 'AdminUserController', 'rejectRecruiter', 'admin.recruiter.reject');
$router->post('/admin/companies/verify-doc/{id}', 'AdminUserController', 'verifyCompanyDoc', 'admin.companies.verify-doc');
$router->post('/admin/companies/reject-doc/{id}', 'AdminUserController', 'rejectCompanyDoc', 'admin.companies.reject-doc');
$router->post('/admin/verification/request-changes', 'AdminUserController', 'requestChanges', 'admin.verification.request-changes');
$router->get('/admin/categories', 'AdminJobController', 'categories', 'admin.categories');
$router->post('/admin/categories', 'AdminJobController', 'storeCategory', 'admin.categories.store');
$router->post('/admin/categories/edit/{id}', 'AdminJobController', 'updateCategory', 'admin.categories.update');
$router->post('/admin/categories/delete/{id}', 'AdminJobController', 'deleteCategory', 'admin.categories.delete');
$router->get('/admin/reports', 'AdminBillingController', 'reports', 'admin.reports');
$router->get('/admin/reports/export', 'AdminBillingController', 'exportReport', 'admin.reports.export');
$router->get('/admin/reports/download', 'AdminBillingController', 'exportReport', 'admin.reports.download_alias');
$router->get('/admin/hiring-reports', 'AdminBillingController', 'hiringReports', 'admin.hiring.reports');
$router->get('/admin/hiring-reports/export', 'AdminBillingController', 'exportReport', 'admin.hiring.export');
$router->get('/admin/subscriptions/export', 'AdminBillingController', 'exportReport', 'admin.subscriptions.export');
$router->get('/admin/activity-log/export', 'AdminBillingController', 'exportReport', 'admin.activity.export');
$router->get('/admin/fraud-reports', 'AdminUserController', 'fraudReports', 'admin.fraud.reports');
$router->post('/admin/fraud-reports/status/{id}', 'AdminUserController', 'updateFraudStatus', 'admin.fraud.status');
$router->post('/admin/fraud-reports/enforce/{id}', 'AdminUserController', 'enforceFraudReport', 'admin.fraud.enforce');
$router->post('/admin/payments/refund/{id}', 'AdminBillingController', 'refundPayment', 'admin.payments.refund');
$router->get('/admin/payments/attention', 'AdminBillingController', 'paymentsNeedingAttention', 'admin.payments.attention');
$router->post('/admin/payments/reconcile/{id}', 'AdminBillingController', 'reconcilePayment', 'admin.payments.reconcile');
$router->post('/admin/payments/reconcile-all', 'AdminBillingController', 'reconcileAllPending', 'admin.payments.reconcile_all');
$router->post('/admin/payments/resolve/{id}', 'AdminBillingController', 'resolvePaymentAttention', 'admin.payments.resolve');
$router->post('/admin/subscriptions/reject-refund/{id}', 'AdminBillingController', 'rejectRefund', 'admin.subscriptions.reject-refund');
$router->post('/admin/subscriptions/cancel/{id}', 'AdminBillingController', 'cancelSubscriptionAdmin', 'admin.subscriptions.cancel');
$router->post('/admin/subscriptions/toggle-autorenew/{id}', 'AdminBillingController', 'toggleAutoRenewAdmin', 'admin.subscriptions.toggle-autorenew');
$router->get('/admin/settings', 'AdminSystemController', 'settings', 'admin.settings');
$router->post('/admin/settings', 'AdminSystemController', 'updateSettings', 'admin.settings.update');

// ADMIN LLM & AI ORCHESTRATION ROUTES
$router->get('/admin/llm', 'AdminController', 'llmDashboard', 'admin.llm');
$router->get('/admin/llm/dashboard', 'AdminController', 'llmDashboard', 'admin.llm.dashboard');
$router->post('/admin/llm/save', 'AdminController', 'llmSave', 'admin.llm.save');
$router->post('/admin/llm/settings', 'AdminController', 'llmSaveSettings', 'admin.llm.settings');
$router->post('/admin/llm/test', 'AdminController', 'llmTest', 'admin.llm.test');
$router->post('/admin/llm/prompt', 'AdminController', 'llmPromptPlayground', 'admin.llm.prompt');
$router->post('/admin/llm/clear-logs', 'AdminController', 'llmClearLogs', 'admin.llm.clear-logs');
$router->get('/admin/customization', 'AdminSystemController', 'customization', 'admin.customization');
$router->post('/admin/customization', 'AdminSystemController', 'updateCustomization', 'admin.customization.update');
$router->get('/admin/customization/settings-export', 'AdminSystemController', 'exportSettingsJson', 'admin.customization.settings_export');
$router->post('/admin/customization/settings-preview', 'AdminSystemController', 'previewSettingsImport', 'admin.customization.settings_preview');
$router->post('/admin/customization/settings-import', 'AdminSystemController', 'importSettingsJson', 'admin.customization.settings_import');
$router->post('/admin/password/send-otp', 'AdminSystemController', 'sendPasswordOtp', 'admin.password.send-otp');
$router->post('/admin/password/change', 'AdminSystemController', 'changePasswordWithOtp', 'admin.password.change');
$router->post('/admin/customization/test-email', 'AdminSystemController', 'sendTestEmail', 'admin.customization.test-email');
$router->post('/admin/customization/test-sms', 'AdminSystemController', 'sendTestSms', 'admin.customization.test-sms');
$router->get('/admin/maintenance', 'AdminSystemController', 'maintenance', 'admin.maintenance');
$router->get('/admin/system-logs', 'AdminSystemController', 'systemLogs', 'admin.system-logs');
$router->get('/admin/system-logs/download', 'AdminSystemController', 'downloadSystemLog', 'admin.system-logs.download');
$router->post('/admin/system-logs/clear', 'AdminSystemController', 'clearSystemLog', 'admin.system-logs.clear');
$router->post('/admin/maintenance/toggle-mode', 'AdminSystemController', 'toggleMaintenanceMode', 'admin.maintenance.toggle-mode');
$router->post('/admin/maintenance/run-migration', 'AdminSystemController', 'runMigration', 'admin.maintenance.run-migration');
$router->post('/admin/maintenance/run-all-migrations', 'AdminSystemController', 'runAllMigrations', 'admin.maintenance.run-all-migrations');
$router->post('/admin/maintenance/db-import', 'AdminSystemController', 'dbImport', 'admin.maintenance.db-import');
$router->post('/admin/maintenance/db-export', 'AdminSystemController', 'dbExport', 'admin.maintenance.db-export');
$router->post('/admin/maintenance/cleanup', 'AdminSystemController', 'cleanupFiles', 'admin.maintenance.cleanup');
$router->post('/admin/maintenance/security-fix', 'AdminSystemController', 'securityFix', 'admin.maintenance.security-fix');
$router->post('/admin/maintenance/system-update', 'AdminSystemController', 'systemUpdate', 'admin.maintenance.system-update');
$router->post('/admin/updates/apply', 'AdminSystemController', 'systemUpdate', 'admin.updates.apply');
$router->post('/admin/updates/rollback-last', 'AdminSystemController', 'rollbackLastSystemUpdate', 'admin.updates.rollback-last');
$router->post('/admin/updates/recover', 'AdminSystemController', 'recoverInterruptedUpdate', 'admin.updates.recover');
$router->post('/admin/maintenance/create-backup', 'AdminSystemController', 'createBackup', 'admin.maintenance.create-backup');
$router->post('/admin/maintenance/backups/start', 'AdminSystemController', 'startChunkedBackup', 'admin.maintenance.backups.start');
$router->post('/admin/maintenance/backups/step', 'AdminSystemController', 'stepChunkedBackup', 'admin.maintenance.backups.step');
$router->post('/admin/maintenance/backups/restore-start', 'AdminSystemController', 'startChunkedRestore', 'admin.maintenance.backups.restore_start');
$router->post('/admin/maintenance/backups/restore-step', 'AdminSystemController', 'stepChunkedRestore', 'admin.maintenance.backups.restore_step');
$router->get('/admin/maintenance/backups/active-jobs', 'AdminSystemController', 'listActiveChunkedJobs', 'admin.maintenance.backups.active_jobs');
$router->post('/admin/maintenance/backups/discard-job', 'AdminSystemController', 'discardChunkedJob', 'admin.maintenance.backups.discard_job');
$router->post('/admin/maintenance/backups/save-schedule', 'AdminSystemController', 'saveBackupScheduleSettings', 'admin.maintenance.backups.schedule');
$router->post('/admin/maintenance/backups/request-download', 'AdminSystemController', 'requestSignedBackupDownload', 'admin.maintenance.backups.request_download');
$router->post('/admin/maintenance/backups/remote-settings', 'AdminSystemController', 'saveRemoteBackupSettings', 'admin.maintenance.backups.remote_settings');
$router->post('/admin/maintenance/backups/remote-test', 'AdminSystemController', 'testRemoteBackupSettings', 'admin.maintenance.backups.remote_test');
$router->post('/admin/maintenance/backups/push-remote', 'AdminSystemController', 'pushBackupRemote', 'admin.maintenance.backups.push_remote');
$router->post('/admin/maintenance/backups/url-migrate', 'AdminSystemController', 'migrateUrls', 'admin.maintenance.backups.url_migrate');
$router->post('/admin/maintenance/rollback', 'AdminSystemController', 'rollbackUpdate', 'admin.maintenance.rollback');
$router->post('/admin/maintenance/backups/restore', 'AdminSystemController', 'restoreBackup', 'admin.maintenance.backups.restore');
$router->get('/admin/maintenance/backups/download', 'AdminSystemController', 'downloadBackup', 'admin.maintenance.backups.download');
$router->get('/admin/maintenance/backups/download/{filename}', 'AdminSystemController', 'downloadBackup', 'admin.maintenance.backups.download.file');
$router->post('/admin/maintenance/backups/upload', 'AdminSystemController', 'uploadBackup', 'admin.maintenance.backups.upload');
$router->get('/admin/maintenance/backups/inspect', 'AdminSystemController', 'inspectBackup', 'admin.maintenance.backups.inspect');
$router->post('/admin/maintenance/backups/inspect', 'AdminSystemController', 'inspectBackup', 'admin.maintenance.backups.inspect.post');
$router->get('/admin/maintenance/backups/inspect/{filename}', 'AdminSystemController', 'inspectBackup', 'admin.maintenance.backups.inspect.file');
$router->post('/admin/maintenance/delete-backup', 'AdminSystemController', 'deleteBackupFile', 'admin.maintenance.delete-backup');
$router->get('/admin/updates', 'AdminSystemController', 'updates', 'admin.updates');
$router->get('/admin/profile', 'AdminUserController', 'profile', 'admin.profile');
$router->post('/admin/profile', 'AdminUserController', 'updateProfile', 'admin.profile.update');
$router->post('/admin/profile/2fa/enable', 'AdminUserController', 'enable2FA', 'admin.profile.2fa.enable');
$router->post('/admin/profile/2fa/disable', 'AdminUserController', 'disable2FA', 'admin.profile.2fa.disable');
$router->post('/admin/profile/photo', 'AdminUserController', 'uploadProfilePhoto', 'admin.profile.photo');
$router->post('/admin/profile/photo/remove', 'AdminUserController', 'removeProfilePhoto', 'admin.profile.photo.remove');
$router->post('/admin/sitemap/generate', 'AdminCmsController', 'generateSitemap', 'admin.sitemap.generate');
$router->get('/admin/activity-log', 'AdminSystemController', 'activityLog', 'admin.activity');
$router->get('/admin/contact-messages', 'AdminCmsController', 'contactMessages', 'admin.contacts');
$router->post('/admin/contact-messages/reply', 'AdminCmsController', 'replyContactMessage', 'admin.contacts.reply');
$router->get('/admin/chatbot-feedback', 'AdminCmsController', 'chatbotFeedback', 'admin.chatbot-feedback');
$router->post('/admin/chatbot-feedback/delete/{id}', 'AdminCmsController', 'deleteChatbotFeedback', 'admin.chatbot-feedback.delete');
$router->get('/admin/locations', 'AdminJobController', 'locations', 'admin.locations');
$router->get('/admin/locations/download-template', 'AdminJobController', 'downloadLocationTemplate', 'admin.locations.download-template');
$router->post('/admin/locations/import-csv', 'AdminJobController', 'importLocationCsv', 'admin.locations.import-csv');
$router->post('/admin/locations/import-pincode', 'AdminJobController', 'importPincode', 'admin.locations.import-pincode');
$router->post('/admin/locations/compile', 'AdminJobController', 'compileLocationJson', 'admin.locations.compile');

// ADMIN LOCATION HIERARCHY CRUD (AJAX)
$router->post('/admin/locations/states/add', 'AdminJobController', 'addState', 'admin.locations.states.add');
$router->post('/admin/locations/states/edit/{id}', 'AdminJobController', 'editState', 'admin.locations.states.edit');
$router->post('/admin/locations/states/delete/{id}', 'AdminJobController', 'deleteState', 'admin.locations.states.delete');
$router->post('/admin/locations/districts/add', 'AdminJobController', 'addDistrict', 'admin.locations.districts.add');
$router->post('/admin/locations/districts/edit/{id}', 'AdminJobController', 'editDistrict', 'admin.locations.districts.edit');
$router->post('/admin/locations/districts/delete/{id}', 'AdminJobController', 'deleteDistrict', 'admin.locations.districts.delete');
$router->post('/admin/locations/talukas/add', 'AdminJobController', 'addTaluka', 'admin.locations.talukas.add');
$router->post('/admin/locations/talukas/edit/{id}', 'AdminJobController', 'editTaluka', 'admin.locations.talukas.edit');
$router->post('/admin/locations/talukas/delete/{id}', 'AdminJobController', 'deleteTaluka', 'admin.locations.talukas.delete');
$router->post('/admin/locations/villages/add', 'AdminJobController', 'addVillage', 'admin.locations.villages.add');
$router->post('/admin/locations/villages/edit/{id}', 'AdminJobController', 'editVillage', 'admin.locations.villages.edit');
$router->post('/admin/locations/villages/delete/{id}', 'AdminJobController', 'deleteVillage', 'admin.locations.villages.delete');

// Admin AJAX data loaders for hierarchy panels
$router->get('/admin/api/districts', 'AdminJobController', 'ajaxDistricts', 'admin.api.districts');
$router->get('/admin/api/talukas', 'AdminJobController', 'ajaxTalukas', 'admin.api.talukas');
$router->get('/admin/api/villages', 'AdminJobController', 'ajaxVillages', 'admin.api.villages');

$router->get('/admin/media', 'AdminSystemController', 'media', 'admin.media');
$router->get('/admin/media/view', 'AdminSystemController', 'previewMedia', 'admin.media.view');
$router->post('/admin/media/delete', 'AdminSystemController', 'deleteMedia', 'admin.media.delete');
$router->post('/admin/media/upload', 'AdminSystemController', 'uploadMediaDirectly', 'admin.media.upload');
$router->post('/admin/media/optimize', 'AdminSystemController', 'optimizeMedia', 'admin.media.optimize');
$router->post('/admin/media/delete-bulk', 'AdminSystemController', 'deleteMediaBulk', 'admin.media.delete-bulk');

// ADMIN DYNAMIC NAVIGATION MENUS ROUTES
$router->get('/admin/menus', 'AdminCmsController', 'menus', 'admin.menus');
$router->get('/admin/cms/pages', 'AdminCmsController', 'pagesList', 'admin.cms.pages');
$router->get('/admin/cms/pages/create', 'AdminCmsController', 'createPageView', 'admin.cms.pages.create');
$router->post('/admin/cms/pages/add', 'AdminCmsController', 'addPage', 'admin.cms.pages.add');
$router->get('/admin/cms/pages/edit/{id}', 'AdminCmsController', 'editPageView', 'admin.cms.pages.edit');
$router->post('/admin/cms/pages/update/{id}', 'AdminCmsController', 'updatePage', 'admin.cms.pages.update');
$router->post('/admin/cms/pages/delete/{id}', 'AdminCmsController', 'deletePage', 'admin.cms.pages.delete');
$router->post('/admin/cms/pages/toggle/{id}', 'AdminCmsController', 'togglePageStatus', 'admin.cms.pages.toggle');
$router->post('/admin/menus/store', 'AdminCmsController', 'storeMenu', 'admin.menus.store');
$router->post('/admin/menus/update/{id}', 'AdminCmsController', 'updateMenu', 'admin.menus.update');
$router->post('/admin/menus/delete/{id}', 'AdminCmsController', 'deleteMenu', 'admin.menus.delete');
$router->post('/admin/menus/reorder', 'AdminCmsController', 'reorderMenus', 'admin.menus.reorder');

$router->get('/admin/ads', 'AdminCmsController', 'ads', 'admin.ads');
$router->get('/admin/ads/export', 'AdminCmsController', 'exportAdsReport', 'admin.ads.export');
$router->post('/admin/ads/add', 'AdminCmsController', 'addAd', 'admin.ads.add');
$router->post('/admin/ads/edit/{id}', 'AdminCmsController', 'updateAd', 'admin.ads.edit');
$router->post('/admin/ads/delete/{id}', 'AdminCmsController', 'deleteAd', 'admin.ads.delete');
$router->post('/admin/ads/toggle/{id}', 'AdminCmsController', 'toggleAd', 'admin.ads.toggle');
$router->post('/admin/ads/approve/{id}', 'AdminCmsController', 'approveAdBooking', 'admin.ads.approve');
$router->post('/admin/ads/reject/{id}', 'AdminCmsController', 'rejectAdBooking', 'admin.ads.reject');
$router->post('/admin/ads/cancel/{id}', 'AdminCmsController', 'cancelAdBooking', 'admin.ads.cancel');
$router->post('/admin/ads/suspend/{id}', 'AdminCmsController', 'suspendAdBooking', 'admin.ads.suspend');
$router->get('/api/admin/ads/history/{id}', 'AdminCmsController', 'statusHistoryAdBooking', 'api.admin.ads.history');
$router->post('/admin/ads/block-dates', 'AdminCmsController', 'blockAdDates', 'admin.ads.block_dates');
$router->post('/admin/ads/unblock-dates/{id}', 'AdminCmsController', 'unblockAdDates', 'admin.ads.unblock_dates');
$router->post('/admin/ads/placements/update/{id}', 'AdminCmsController', 'updateAdPlacement', 'admin.ads.placements.update');
$router->post('/admin/ads/placements/save', 'AdminCmsController', 'saveAdPlacement', 'admin.ads.placements.save');
$router->post('/admin/ads/packages/save', 'AdminCmsController', 'saveAdPackage', 'admin.ads.packages.save');
$router->post('/admin/ads/packages/delete/{id}', 'AdminCmsController', 'deleteAdPackage', 'admin.ads.packages.delete');
$router->post('/admin/ads/settings', 'AdminCmsController', 'updateAdSettings', 'admin.ads.settings');
$router->get('/api/admin/ads/preview/{id}', 'AdminCmsController', 'previewAdAdmin', 'api.admin.ads.preview');

// ADMIN SEO & SECURITY ROUTES
$router->get('/admin/seo', 'AdminController', 'seoDashboard', 'admin.seo');
$router->get('/admin/seo/dashboard', 'AdminController', 'seoDashboard', 'admin.seo.dashboard');
$router->get('/admin/seo/pages', 'AdminController', 'seoPages', 'admin.seo.pages');
$router->get('/admin/seo/pages/edit', 'AdminController', 'seoPageEdit', 'admin.seo.pages.edit');
$router->post('/admin/seo/pages/save', 'AdminController', 'seoPageSave', 'admin.seo.pages.save');
$router->post('/admin/seo/pages/scan', 'AdminController', 'seoPageScanAll', 'admin.seo.pages.scan');
$router->get('/admin/seo/sitemap', 'AdminController', 'seoSitemap', 'admin.seo.sitemap');
$router->post('/admin/seo/sitemap/regenerate', 'AdminController', 'seoSitemapRegenerate', 'admin.seo.sitemap.regenerate');
$router->get('/admin/seo/robots', 'AdminController', 'seoRobots', 'admin.seo.robots');
$router->post('/admin/seo/robots/save', 'AdminController', 'seoRobotsSave', 'admin.seo.robots.save');
$router->get('/admin/seo/schema', 'AdminController', 'seoSchema', 'admin.seo.schema');
$router->post('/admin/seo/schema/save', 'AdminController', 'seoSchemaSave', 'admin.seo.schema.save');
$router->get('/admin/seo/indexing', 'AdminController', 'seoIndexing', 'admin.seo.indexing');
$router->post('/admin/seo/indexing/submit', 'AdminController', 'seoIndexingSubmit', 'admin.seo.indexing.submit');
$router->post('/admin/seo/indexing/process', 'AdminController', 'seoIndexingProcessQueue', 'admin.seo.indexing.process');
$router->post('/admin/seo/indexing/retry', 'AdminController', 'seoIndexingRetry', 'admin.seo.indexing.retry');
$router->post('/admin/seo/indexing/clear', 'AdminController', 'seoIndexingClear', 'admin.seo.indexing.clear');
$router->post('/admin/seo/indexing/inspect', 'AdminController', 'seoIndexingInspect', 'admin.seo.indexing.inspect');
$router->post('/admin/seo/indexing/google-api', 'AdminController', 'seoIndexingGoogleApi', 'admin.seo.indexing.google_api');
$router->get('/admin/seo/integrations', 'AdminController', 'seoIntegrations', 'admin.seo.integrations');
$router->post('/admin/seo/integrations/save', 'AdminController', 'seoIntegrationsSave', 'admin.seo.integrations.save');
$router->post('/admin/seo/integrations/test', 'AdminController', 'seoIntegrationsTest', 'admin.seo.integrations.test');
$router->get('/admin/seo/audit', 'AdminController', 'seoAudit', 'admin.seo.audit');
$router->get('/admin/seo/audit/export-csv', 'AdminController', 'seoAuditExportCsv', 'admin.seo.audit.export_csv');
$router->post('/admin/seo/audit/run', 'AdminController', 'seoAuditRun', 'admin.seo.audit.run');
$router->post('/admin/seo/audit/resolve', 'AdminController', 'seoAuditResolveIssue', 'admin.seo.audit.resolve');
$router->get('/admin/seo/performance', 'AdminController', 'seoPerformance', 'admin.seo.performance');
$router->post('/admin/seo/performance/run', 'AdminController', 'seoPerformanceRun', 'admin.seo.performance.run');
$router->get('/admin/seo/analytics', 'AdminController', 'seoAnalytics', 'admin.seo.analytics');
$router->post('/admin/seo/analytics/verify-tag', 'AdminController', 'seoVerifyAnalyticsTag', 'admin.seo.analytics.verify_tag');
$router->get('/admin/seo/redirects', 'AdminController', 'seoRedirects', 'admin.seo.redirects');
$router->post('/admin/seo/redirects/save', 'AdminController', 'seoRedirectSave', 'admin.seo.redirects.save');
$router->post('/admin/seo/redirects/delete', 'AdminController', 'seoRedirectDelete', 'admin.seo.redirects.delete');
$router->get('/admin/seo/keywords', 'AdminController', 'seoKeywords', 'admin.seo.keywords');
$router->post('/admin/seo/keywords/add', 'AdminController', 'seoKeywordAdd', 'admin.seo.keywords.add');
$router->post('/admin/seo/keywords/delete', 'AdminController', 'seoKeywordDelete', 'admin.seo.keywords.delete');
$router->get('/admin/seo/competitors', 'AdminController', 'seoCompetitors', 'admin.seo.competitors');
$router->post('/admin/seo/competitors/add', 'AdminController', 'seoCompetitorAdd', 'admin.seo.competitors.add');
$router->post('/admin/seo/competitors/delete', 'AdminController', 'seoCompetitorDelete', 'admin.seo.competitors.delete');
$router->get('/admin/seo/local', 'AdminController', 'seoLocal', 'admin.seo.local');
$router->post('/admin/seo/local/save', 'AdminController', 'seoLocalSave', 'admin.seo.local.save');
$router->post('/admin/seo/ai-suggest', 'AdminController', 'seoAiSuggestions', 'admin.seo.ai-suggest');
$router->get('/admin/seo/alerts', 'AdminController', 'seoAlerts', 'admin.seo.alerts');
$router->post('/admin/seo/alerts/read', 'AdminController', 'seoAlertRead', 'admin.seo.alerts.read');
$router->post('/admin/seo/alerts/read-all', 'AdminController', 'seoAlertReadAll', 'admin.seo.alerts.read_all');
$router->get('/admin/seo/reports', 'AdminController', 'seoReports', 'admin.seo.reports');
$router->get('/admin/seo/reports/export-csv', 'AdminController', 'seoReportExportCsv', 'admin.seo.reports.export_csv');
$router->get('/admin/seo/reports/print', 'AdminController', 'seoReportPrintPdf', 'admin.seo.reports.print');
$router->post('/admin/seo/automation/run', 'AdminController', 'seoAutomationRun', 'admin.seo.automation.run');
$router->get('/admin/seo/report', 'AdminCmsController', 'seoReport', 'admin.seo.report');
$router->post('/admin/seo/ping', 'AdminCmsController', 'pingSeoUrl', 'admin.seo.ping');
$router->post('/admin/seo/ping-all', 'AdminCmsController', 'pingAllSeoEngines', 'admin.seo.ping-all');
$router->post('/admin/seo/update', 'AdminCmsController', 'updateSeo', 'admin.seo.update');
$router->post('/admin/seo/404/resolve', 'AdminCmsController', 'resolve404Error', 'admin.seo.404.resolve');
$router->post('/admin/seo/404/delete', 'AdminCmsController', 'delete404Error', 'admin.seo.404.delete');
$router->post('/admin/seo/404/clear', 'AdminCmsController', 'clearAll404Errors', 'admin.seo.404.clear');

// MULTI-SEARCH-ENGINE & AI DISCOVERY PLATFORMS
$router->get('/admin/seo/search-engines', 'AdminController', 'seoSearchEngines', 'admin.seo.search_engines');
$router->post('/admin/seo/search-engines/save', 'AdminController', 'seoSearchEngineSave', 'admin.seo.search_engines.save');
$router->post('/admin/seo/search-engines/submit-url', 'AdminController', 'seoSearchEngineSubmitUrl', 'admin.seo.search_engines.submit_url');
$router->post('/admin/seo/search-engines/indexnow-key', 'AdminController', 'seoIndexNowRegenerateKey', 'admin.seo.search_engines.indexnow_key');
$router->post('/admin/seo/search-engines/ping-all', 'AdminController', 'seoSearchEnginePingAll', 'admin.seo.search_engines.ping_all');
$router->get('/admin/seo/search-engines/llms-txt', 'AdminController', 'seoGenerateLlmsTxt', 'admin.seo.search_engines.llms_txt');
$router->post('/admin/seo/search-engines/llms-txt', 'AdminController', 'seoGenerateLlmsTxt', 'admin.seo.search_engines.llms_txt.post');
$router->get('/admin/security', 'AdminSystemController', 'security', 'admin.security');
$router->post('/admin/security/update', 'AdminSystemController', 'updateSecurity', 'admin.security.update');



// ============================================
// JOB SCRAPER MANAGEMENT
// ============================================
$router->get('/admin/scrapers', 'AdminJobController', 'scrapers', 'admin.scrapers');
$router->post('/admin/scrapers/add', 'AdminJobController', 'addScraper', 'admin.scrapers.add');
$router->get('/admin/scrapers/download-template', 'AdminJobController', 'downloadScraperTemplate', 'admin.scrapers.download-template');
$router->post('/admin/scrapers/bulk-import', 'AdminJobController', 'bulkImportScrapers', 'admin.scrapers.bulk-import');
$router->post('/admin/scrapers/delete/{id}', 'AdminJobController', 'deleteScraper', 'admin.scrapers.delete');
$router->post('/admin/scrapers/run', 'AdminJobController', 'runScrapers', 'admin.scrapers.run');
$router->post('/api/scrapers/run', 'AdminJobController', 'apiRunScrapers', 'api.scrapers.run');
$router->get('/api/scrapers/run', 'AdminJobController', 'apiRunScrapers', 'api.scrapers.run.get_denied');
$router->post('/api/v1/scrapers/run', 'AdminJobController', 'apiRunScrapers', 'api.v1.scrapers.run');
$router->get('/api/v1/scrapers/run', 'AdminJobController', 'apiRunScrapers', 'api.v1.scrapers.run.get_denied');
$router->get('/api/scrapers/check-run', 'AdminJobController', 'apiCheckScrapersRun', 'api.scrapers.check-run');
$router->get('/api/v1/scrapers/check-run', 'AdminJobController', 'apiCheckScrapersRun', 'api.v1.scrapers.check-run');

// ============================================
// PHASE 3: DATA IMPORT & EXPORT (20 ENTITIES + SETTINGS + SCHEDULES)
// ============================================
$router->get('/admin/data-exchange', 'DataTransferController', 'index', 'admin.data-exchange');
$router->post('/admin/data-exchange/inspect', 'DataTransferController', 'inspect', 'admin.data-exchange.inspect');
$router->post('/admin/data-exchange/preview', 'DataTransferController', 'preview', 'admin.data-exchange.preview');
$router->post('/admin/data-exchange/start-batch', 'DataTransferController', 'startBatch', 'admin.data-exchange.start_batch');
$router->post('/admin/data-exchange/process-chunk', 'DataTransferController', 'processChunk', 'admin.data-exchange.process_chunk');
$router->post('/admin/data-exchange/finish-batch', 'DataTransferController', 'finishBatch', 'admin.data-exchange.finish_batch');
$router->post('/admin/data-exchange/execute', 'DataTransferController', 'execute', 'admin.data-exchange.execute');
$router->get('/admin/data-exchange/errors/{id}', 'DataTransferController', 'downloadErrors', 'admin.data-exchange.download_errors');
$router->post('/admin/data-exchange/download-preview-errors', 'DataTransferController', 'downloadPreviewErrors', 'admin.data-exchange.download_preview_errors');
$router->post('/admin/data-exchange/revert/{id}', 'DataTransferController', 'revert', 'admin.data-exchange.revert');
$router->get('/admin/data-exchange/export', 'DataTransferController', 'export', 'admin.data-exchange.export');
$router->get('/admin/data-exchange/sample/{entity}', 'DataTransferController', 'sample', 'admin.data-exchange.sample');
$router->get('/admin/data-exchange/settings/export', 'DataTransferController', 'exportSettings', 'admin.data-exchange.settings_export');
$router->post('/admin/data-exchange/settings/preview', 'DataTransferController', 'previewSettings', 'admin.data-exchange.settings_preview');
$router->post('/admin/data-exchange/settings/import', 'DataTransferController', 'importSettings', 'admin.data-exchange.settings_import');
$router->post('/admin/data-exchange/schedules/create', 'DataTransferController', 'createSchedule', 'admin.data-exchange.schedules_create');
$router->post('/admin/data-exchange/schedules/run/{id}', 'DataTransferController', 'runSchedule', 'admin.data-exchange.schedules_run');
$router->post('/admin/data-exchange/schedules/toggle/{id}', 'DataTransferController', 'toggleSchedule', 'admin.data-exchange.schedules_toggle');
$router->post('/admin/data-exchange/schedules/delete/{id}', 'DataTransferController', 'deleteSchedule', 'admin.data-exchange.schedules_delete');



// ADMIN CMS & ADVERTISING MANAGER
// ============================================
$router->get('/admin/cms', 'AdminCmsController', 'cmsRedirect', 'admin.cms');
$router->get('/admin/cms/blogs', 'AdminCmsController', 'blogsList', 'admin.cms.blogs');
$router->get('/admin/cms/blogs/create', 'AdminCmsController', 'createBlogView', 'admin.cms.blogs.create');
$router->post('/admin/cms/blogs/add', 'AdminCmsController', 'addBlog', 'admin.cms.blogs.add');
$router->get('/admin/cms/blogs/edit/{id}', 'AdminCmsController', 'editBlogView', 'admin.cms.blogs.edit');
$router->post('/admin/cms/blogs/update/{id}', 'AdminCmsController', 'updateBlog', 'admin.cms.blogs.update');
$router->post('/admin/cms/blogs/delete/{id}', 'AdminCmsController', 'deleteBlog', 'admin.cms.blogs.delete');
$router->post('/admin/cms/blogs/toggle/{id}', 'AdminCmsController', 'toggleBlogStatus', 'admin.cms.blogs.toggle');
$router->get('/admin/cms/blogs/categories', 'AdminCmsController', 'blogCategories', 'admin.cms.blogs.categories');
$router->post('/admin/cms/blogs/categories/add', 'AdminCmsController', 'addBlogCategory', 'admin.cms.blogs.categories.add');
$router->post('/admin/cms/blogs/categories/delete/{id}', 'AdminCmsController', 'deleteBlogCategory', 'admin.cms.blogs.categories.delete');

$router->get('/admin/cms/faqs', 'AdminCmsController', 'faqsList', 'admin.cms.faqs');
$router->get('/admin/cms/faqs/create', 'AdminCmsController', 'createFaqView', 'admin.cms.faqs.create');
$router->post('/admin/cms/faqs/add', 'AdminCmsController', 'addFaq', 'admin.cms.faqs.add');
$router->post('/admin/cms/faqs/update/{id}', 'AdminCmsController', 'updateFaq', 'admin.cms.faqs.update');
$router->post('/admin/cms/faqs/delete/{id}', 'AdminCmsController', 'deleteFaq', 'admin.cms.faqs.delete');
$router->get('/admin/cms/faqs/categories', 'AdminCmsController', 'faqCategories', 'admin.cms.faqs.categories');
$router->post('/admin/cms/faqs/categories/add', 'AdminCmsController', 'addFaqCategory', 'admin.cms.faqs.categories.add');
$router->post('/admin/cms/faqs/categories/delete/{id}', 'AdminCmsController', 'deleteFaqCategory', 'admin.cms.faqs.categories.delete');
// Admin ads routes configured under ADMIN ADVERTISEMENT MANAGEMENT above
$router->get('/admin/subscriptions', 'AdminBillingController', 'subscriptions', 'admin.subscriptions');
$router->get('/admin/billing', 'AdminBillingController', 'subscriptions', 'admin.billing.alias');
$router->post('/admin/plans/add', 'AdminBillingController', 'addPlan', 'admin.plans.add');
$router->post('/admin/plans/edit/{id}', 'AdminBillingController', 'updatePlan', 'admin.plans.update');
$router->post('/admin/plans/toggle/{id}', 'AdminBillingController', 'togglePlanStatus', 'admin.plans.toggle');
$router->post('/admin/plans/delete/{id}', 'AdminBillingController', 'deletePlan', 'admin.plans.delete');
$router->post('/admin/coupons/add', 'AdminBillingController', 'addCoupon', 'admin.coupons.add');
$router->post('/admin/coupons/edit/{id}', 'AdminBillingController', 'updateCoupon', 'admin.coupons.edit');
$router->post('/admin/coupons/toggle/{id}', 'AdminBillingController', 'toggleCouponStatus', 'admin.coupons.toggle');
$router->post('/admin/coupons/delete/{id}', 'AdminBillingController', 'deleteCoupon', 'admin.coupons.delete');



// ADMIN — REVIEWS MODERATION
// ============================================
$router->get('/admin/reviews', 'AdminUserController', 'reviews', 'admin.reviews');
$router->post('/admin/reviews/approve/{id}', 'AdminUserController', 'approveReview', 'admin.reviews.approve');
$router->post('/admin/reviews/reject/{id}', 'AdminUserController', 'rejectReview', 'admin.reviews.reject');
$router->post('/admin/reviews/request-changes/{id}', 'AdminUserController', 'requestChangesReview', 'admin.reviews.request-changes');

// ADMIN — CMS CRUD (Placeholder removed - now handled by granular routes above)

// ============================================
// ADMIN — ADS CRUD
// ============================================
$router->post('/admin/ads/update/{id}', 'AdminCmsController', 'updateAd', 'admin.ads.update');



// ADMIN — JOB ALERTS, MESSAGES, INTERVIEW Q, COMMUNITIES, EMAIL
// ============================================
$router->get('/admin/job-alerts', 'AdminJobController', 'jobAlerts', 'admin.job.alerts');
$router->post('/admin/job-alerts/delete/{id}', 'AdminJobController', 'deleteJobAlert', 'admin.job.alerts.delete');
$router->get('/admin/messages-monitor', 'AdminCmsController', 'messagesMonitor', 'admin.messages.monitor');
$router->get('/admin/interview-questions', 'AdminJobController', 'interviewQuestions', 'admin.interview.questions');
$router->post('/admin/interview-questions/approve/{id}', 'AdminJobController', 'approveInterviewQuestion', 'admin.iq.approve');
$router->post('/admin/interview-questions/reject/{id}', 'AdminJobController', 'rejectInterviewQuestion', 'admin.iq.reject');
$router->post('/admin/interview-questions/update/{id}', 'AdminJobController', 'updateInterviewQuestion', 'admin.iq.update');
$router->post('/admin/interview-questions/delete/{id}', 'AdminJobController', 'deleteInterviewQuestion', 'admin.iq.delete');
$router->get('/admin/communities', 'AdminCmsController', 'communitiesAdmin', 'admin.communities');
$router->post('/admin/communities/add', 'AdminCmsController', 'addCommunity', 'admin.communities.add');
$router->post('/admin/communities/toggle/{id}', 'AdminCmsController', 'toggleCommunity', 'admin.communities.toggle');
$router->post('/admin/communities/update/{id}', 'AdminCmsController', 'updateCommunity', 'admin.communities.update');
$router->post('/admin/communities/delete/{id}', 'AdminCmsController', 'deleteCommunity', 'admin.communities.delete');
$router->get('/admin/email-queue', 'AdminSystemController', 'emailQueue', 'admin.email.queue');
$router->post('/admin/email-queue/process', 'AdminSystemController', 'processEmailQueue', 'admin.email.queue.process');
$router->post('/admin/email-queue/retry-failed', 'AdminSystemController', 'retryFailedEmails', 'admin.email.queue.retry_failed');
$router->post('/admin/email-templates/add', 'AdminSystemController', 'addEmailTemplate', 'admin.email.template.add');
$router->post('/admin/email-templates/update/{id}', 'AdminSystemController', 'updateEmailTemplate', 'admin.email.template.update');
$router->post('/admin/email-templates/delete/{id}', 'AdminSystemController', 'deleteEmailTemplate', 'admin.email.template.delete');
$router->post('/admin/email-templates/test-send', 'AdminSystemController', 'sendTestEmailTemplate', 'admin.email.template.test');
$router->post('/admin/email-campaigns/add', 'AdminSystemController', 'addEmailCampaign', 'admin.email.campaign.add');
$router->post('/admin/email-campaigns/delete/{id}', 'AdminSystemController', 'deleteEmailCampaign', 'admin.email.campaign.delete');
$router->post('/admin/email-campaigns/toggle-status/{id}', 'AdminSystemController', 'toggleCampaignStatus', 'admin.email.campaign.toggle');
$router->post('/admin/email-automations/add', 'AdminSystemController', 'addAutomationFunnel', 'admin.email.automation.add');
$router->post('/admin/email-automations/toggle-status/{id}', 'AdminSystemController', 'toggleAutomationStatus', 'admin.email.automation.toggle');
$router->post('/admin/email-automations/delete/{id}', 'AdminSystemController', 'deleteAutomationFunnel', 'admin.email.automation.delete');

// ADMIN CONVENIENCE REDIRECT ALIASES & ENTERPRISE CONTROLS
$router->get('/admin/blog', 'AdminCmsController', 'cmsRedirect', 'admin.blog.alias');
$router->get('/admin/data-transfer', 'DataTransferController', 'index', 'admin.data-transfer.alias');
$router->get('/admin/teams', 'AdminSystemController', 'teams', 'admin.teams');
$router->post('/admin/teams/remove/{id}', 'AdminSystemController', 'removeTeamSeat', 'admin.teams.remove');
$router->get('/admin/referrals', 'AdminSystemController', 'referrals', 'admin.referrals');
$router->post('/admin/referrals/moderate/{id}', 'AdminSystemController', 'moderateReferral', 'admin.referrals.moderate');
$router->post('/admin/referrals/adjust-wallet', 'AdminSystemController', 'adjustWalletCredits', 'admin.referrals.adjust');
$router->post('/admin/push/generate-vapid', 'AdminSystemController', 'generateVapidKeys', 'admin.push.vapid');
});


