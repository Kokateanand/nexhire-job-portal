<?php
/**
 * NexHire - Migration for Dynamic Configurations (Payments & AI)
 * Installs dynamic configurations inside the site_settings table.
 */
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;
$db = getDB();

$settings = [
    // AI Configurations
    [
        'key' => 'ai_provider',
        'value' => 'gemini',
        'group' => 'ai_suite',
        'type' => 'text',
        'desc' => 'Active AI provider. Supported options: gemini, chatgpt, disabled'
    ],
    [
        'key' => 'gemini_api_key',
        'value' => '',
        'group' => 'ai_suite',
        'type' => 'text',
        'desc' => 'API Key for Google Gemini 1.5 Flash'
    ],
    [
        'key' => 'chatgpt_api_key',
        'value' => '',
        'group' => 'ai_suite',
        'type' => 'text',
        'desc' => 'API Key for OpenAI ChatGPT (gpt-4o-mini)'
    ],

    // Payment Configurations
    [
        'key' => 'payment_gateway',
        'value' => 'simulated',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Active payment gateway for recruiter subscriptions. Supported options: simulated, stripe, razorpay, phonepe'
    ],
    [
        'key' => 'stripe_publishable_key',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Stripe Publishable Key'
    ],
    [
        'key' => 'stripe_secret_key',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Stripe Secret API Key'
    ],
    [
        'key' => 'stripe_webhook_secret',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Stripe Webhook Signing Secret'
    ],
    [
        'key' => 'razorpay_key_id',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Razorpay Key ID'
    ],
    [
        'key' => 'razorpay_key_secret',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'Razorpay Key Secret'
    ],
    [
        'key' => 'phonepe_merchant_id',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'PhonePe Merchant ID'
    ],
    [
        'key' => 'phonepe_salt_key',
        'value' => '',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'PhonePe Salt Key'
    ],
    [
        'key' => 'phonepe_salt_index',
        'value' => '1',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'PhonePe Salt Key Index (default: 1)'
    ],
    [
        'key' => 'phonepe_env',
        'value' => 'sandbox',
        'group' => 'payments',
        'type' => 'text',
        'desc' => 'PhonePe API Environment. Options: sandbox, production'
    ],
    [
        'key' => 'homepage_hero_image',
        'value' => 'images/hero_premium.webp',
        'group' => 'general',
        'type' => 'file',
        'desc' => 'Homepage hero section mockup image (Upload custom image)'
    ]
];

$success = 0;
$errors = [];

$stmt = $db->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES (:key, :val, :group, :type, :desc)");

foreach ($settings as $setting) {
    try {
        // Double check if key already exists to prevent duplicate key warning on non-ignored DB columns
        $chk = $db->prepare("SELECT COUNT(*) FROM site_settings WHERE setting_key = ?");
        $chk->execute([$setting['key']]);
        if ($chk->fetchColumn() > 0) {
            echo "⏭️  Skip (already exists): " . $setting['key'] . "\n";
            $success++;
            continue;
        }

        $stmt->execute([
            'key' => $setting['key'],
            'val' => $setting['value'],
            'group' => $setting['group'],
            'type' => $setting['type'],
            'desc' => $setting['desc']
        ]);
        $success++;
        echo "✅ Created Setting: " . $setting['key'] . "\n";
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
        echo "❌ ERROR setting " . $setting['key'] . ": " . $e->getMessage() . "\n";
    }
}

echo "\nMigration complete! $success succeeded, " . count($errors) . " errors.\n";
