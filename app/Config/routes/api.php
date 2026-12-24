<?php
/**
 * NexHire - Core API & Webhook Routes
 * Location APIs, notifications, realtime sync, payments webhooks, messaging, chatbot.
 * @var Router $router
 */

// LOCATION API (Cascading Dropdowns)
// ============================================
$router->get('/api/states', 'LocationController', 'states', 'api.states')->middleware(['throttle:60,1']);
$router->get('/api/districts', 'LocationController', 'districts', 'api.districts')->middleware(['throttle:60,1']);
$router->get('/api/talukas', 'LocationController', 'talukas', 'api.talukas')->middleware(['throttle:60,1']);
$router->get('/api/villages', 'LocationController', 'villages', 'api.villages')->middleware(['throttle:60,1']);
$router->get('/api/pincode/{code}', 'LocationController', 'pincode', 'api.pincode')->middleware(['throttle:60,1']);


// NOTIFICATIONS (AJAX - Authenticated)
// ============================================
$router->group(['middleware' => ['auth']], function(Router $router) {
    $router->get('/notifications', 'NotificationController', 'index', 'notifications');
    $router->get('/notifications/count', 'NotificationController', 'unreadCount', 'notifications.count');
    $router->get('/api/notifications', 'NotificationController', 'getRecent', 'api.notifications');
    $router->post('/notifications/read/{id}', 'NotificationController', 'markRead', 'notifications.read');
    $router->post('/notifications/read-all', 'NotificationController', 'markAllRead', 'notifications.read.all');
    $router->post('/notifications/dismiss/{id}', 'NotificationController', 'dismiss', 'notifications.dismiss');
    $router->post('/api/realtime/sync', 'NotificationController', 'sync', 'api.realtime.sync')->middleware(['throttle:180,1']);
    $router->get('/api/realtime/sync', 'NotificationController', 'sync', 'api.realtime.sync.get')->middleware(['throttle:180,1']);
    $router->get('/api/realtime/stream', 'NotificationController', 'stream', 'api.realtime.stream')->middleware(['throttle:60,1']);
    $router->get('/api/push/vapid-key', 'NotificationController', 'pushVapidKey', 'api.push.vapid');
    $router->post('/api/push/subscribe', 'NotificationController', 'pushSubscribe', 'api.push.subscribe')->middleware(['throttle:30,1']);
    $router->post('/api/push/unsubscribe', 'NotificationController', 'pushUnsubscribe', 'api.push.unsubscribe')->middleware(['throttle:30,1']);
    $router->post('/api/push/test', 'NotificationController', 'pushTest', 'api.push.test')->middleware(['throttle:10,1']);
});



// API ENDPOINTS (AJAX)
// ============================================
$router->get('/api/jobs/search', 'JobController', 'apiSearch', 'api.jobs.search')->middleware(['throttle:60,1']);
$router->get('/api/v1/jobs/search', 'JobController', 'apiSearch', 'api.v1.jobs.search')->middleware(['throttle:60,1']);
$router->get('/api/jobs/suggestions', 'JobController', 'suggestions', 'api.jobs.suggestions')->middleware(['throttle:60,1']);
$router->get('/api/companies/search', 'PageController', 'apiCompaniesSearch', 'api.companies.search')->middleware(['throttle:60,1']);
$router->get('/api/locations', 'LocationController', 'states', 'api.locations')->middleware(['throttle:60,1']);
$router->get('/api/v1/locations', 'LocationController', 'states', 'api.v1.locations')->middleware(['throttle:60,1']);
$router->get('/api/categories', 'JobController', 'apiCategories', 'api.categories')->middleware(['throttle:60,1']);
$router->get('/api/v1/categories', 'JobController', 'apiCategories', 'api.v1.categories')->middleware(['throttle:60,1']);
$router->get('/api/location-search', 'LocationController', 'search', 'api.location-search')->middleware(['throttle:60,1']);
$router->get('/api/site-search', 'SearchController', 'apiSearch', 'api.site.search')->middleware(['throttle:60,1']);
$router->get('/api/communities/post/{id}/replies', 'CommunityController', 'pollReplies', 'api.communities.replies')->middleware(['throttle:120,1']);



// PAYMENT GATEWAY WEBHOOKS (Cryptographically Authenticated)
// ============================================
$router->post('/webhook/stripe', 'PaymentWebhookController', 'handleStripe', 'webhook.stripe')->middleware(['throttle:60,1']);
$router->post('/webhook/razorpay', 'PaymentWebhookController', 'handleRazorpay', 'webhook.razorpay')->middleware(['throttle:60,1']);
$router->post('/webhook/phonepe', 'PaymentWebhookController', 'handlePhonePe', 'webhook.phonepe')->middleware(['throttle:60,1']);
$router->post('/api/v1/webhook/stripe', 'PaymentWebhookController', 'handleStripe', 'api.v1.webhook.stripe')->middleware(['throttle:60,1']);
$router->post('/api/v1/webhook/razorpay', 'PaymentWebhookController', 'handleRazorpay', 'api.v1.webhook.razorpay')->middleware(['throttle:60,1']);
$router->post('/api/v1/webhook/phonepe', 'PaymentWebhookController', 'handlePhonePe', 'api.v1.webhook.phonepe')->middleware(['throttle:60,1']);

// THIRD-PARTY & INTEGRATION WEBHOOKS (ATS, GitHub, Email - Cryptographically Authenticated)
// ============================================
$router->post('/webhook/ats', 'PaymentWebhookController', 'handleAts', 'webhook.ats');
$router->post('/api/v1/webhook/ats', 'PaymentWebhookController', 'handleAts', 'api.v1.webhook.ats');
$router->post('/webhook/github', 'PaymentWebhookController', 'handleGithub', 'webhook.github');
$router->post('/api/v1/webhook/github', 'PaymentWebhookController', 'handleGithub', 'api.v1.webhook.github');
$router->post('/webhook/email', 'PaymentWebhookController', 'handleEmail', 'webhook.email');
$router->post('/api/v1/webhook/email', 'PaymentWebhookController', 'handleEmail', 'api.v1.webhook.email');



// MESSAGING (Phase 3.6 - Authenticated)
// ============================================
$router->group(['middleware' => ['auth']], function(Router $router) {
    $router->get('/messages', 'MessageController', 'index', 'messages');
    $router->get('/messages/{convId}', 'MessageController', 'conversation', 'messages.conversation');
    $router->get('/api/messages/{convId}', 'MessageController', 'apiMessages', 'api.messages.cursor');
    $router->post('/messages/send', 'MessageController', 'send', 'messages.send');
    $router->post('/messages/start', 'MessageController', 'startConversation', 'messages.start');
    $router->post('/messages/archive/{convId}', 'MessageController', 'archiveConversation', 'messages.archive');
    $router->post('/messages/delete/{convId}', 'MessageController', 'deleteConversation', 'messages.delete');
    $router->post('/messages/report/{convId}', 'MessageController', 'reportConversation', 'messages.report');
});



// AI CHATBOT WIDGET API
// ============================================
$router->post('/api/chatbot/message', 'ChatbotController', 'message', 'api.chatbot.message')->middleware(['throttle:20,1']);
$router->post('/api/v1/chatbot/message', 'ChatbotController', 'message', 'api.v1.chatbot.message')->middleware(['throttle:20,1']);
$router->post('/api/chatbot/feedback', 'ChatbotController', 'feedback', 'api.chatbot.feedback');
$router->post('/api/v1/chatbot/feedback', 'ChatbotController', 'feedback', 'api.v1.chatbot.feedback');
$router->post('/api/chatbot/ticket', 'ChatbotController', 'ticket', 'api.chatbot.ticket')->middleware(['throttle:10,1']);
$router->post('/api/v1/chatbot/ticket', 'ChatbotController', 'ticket', 'api.v1.chatbot.ticket')->middleware(['throttle:10,1']);
$router->get('/api/chatbot/ticket/{id}', 'ChatbotController', 'getTicketStatus', 'api.chatbot.ticket.status')->middleware(['auth:api']);
$router->get('/api/v1/chatbot/ticket/{id}', 'ChatbotController', 'getTicketStatus', 'api.v1.chatbot.ticket.status')->middleware(['auth:api']);
// Captcha endpoints configured in Authentication section above

// RESTFUL API VERSION 1 SPECIFICATION
// ============================================
require_once __DIR__ . '/api_v1.php';


