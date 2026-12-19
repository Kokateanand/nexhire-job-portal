<?php
/**
 * NexHire - Update Career Portal Scrapers
 */
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
$dbConfig = file_exists(__DIR__ . '/app/Config/database.php') ? __DIR__ . '/app/Config/database.php' : dirname(__DIR__, 2) . '/app/Config/database.php';
require_once $dbConfig;

try {
    $db = getDB();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "=== Migrating Career Portal Scrapers ===\n";
    
    // Delete non-working naukri scraper
    $db->exec("DELETE FROM career_portals WHERE company_name = 'naukri'");
    echo "✅ Removed non-working 'naukri' scraper.\n";
    
    // Check and add We Work Remotely
    $stmt = $db->prepare("SELECT id FROM career_portals WHERE company_name = :name LIMIT 1");
    $stmt->execute(['name' => 'We Work Remotely']);
    if (!$stmt->fetch()) {
        $db->prepare("INSERT INTO career_portals (company_name, portal_url, parser_type, is_active) VALUES (:name, :url, :type, 1)")
           ->execute([
               'name' => 'We Work Remotely',
               'url' => 'https://weworkremotely.com/categories/remote-programming-jobs.rss',
               'type' => 'rss'
           ]);
        echo "✅ Added 'We Work Remotely' RSS scraper.\n";
    }
    
    // Check and add RemoteOK
    $stmt->execute(['name' => 'RemoteOK']);
    if (!$stmt->fetch()) {
        $db->prepare("INSERT INTO career_portals (company_name, portal_url, parser_type, is_active) VALUES (:name, :url, :type, 1)")
           ->execute([
               'name' => 'RemoteOK',
               'url' => 'https://remoteok.com/remote-jobs.rss',
               'type' => 'rss'
           ]);
        echo "✅ Added 'RemoteOK' RSS scraper.\n";
    }
    
    echo "🎉 Scraper sources migration completed successfully!\n";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
