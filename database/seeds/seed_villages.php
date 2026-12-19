<?php
/**
 * Representative Villages Seeder
 * Seeds villages under Rahata, Sangamner, Haveli, Mulshi talukas
 * Run: php database/seeds/seed_villages.php
 */

require_once __DIR__ . '/../../app/Config/database.php';

$db = getDB();

echo "Starting Representative Villages Seeder...\n";

// Clear existing villages
$db->exec("DELETE FROM villages");
$db->exec("ALTER TABLE villages AUTO_INCREMENT = 1");

$villagesData = [
    // Rahata Taluka (ID 9)
    9 => [
        'Loni Khurd', 'Loni Budruk', 'Kolhar Budruk', 'Kolhar Khurd',
        'Wakadi', 'Babhaleshwar', 'Shirdi', 'Pimpalgaon', 'Rahata City'
    ],
    // Sangamner Taluka (ID 11)
    11 => [
        'Sangamner City', 'Ghulewadi', 'Chandanapuri', 'Rajapur', 'Ashwi Khurd', 'Ashwi Budruk'
    ],
    // Haveli Taluka (ID 248)
    248 => [
        'Shivajinagar', 'Kothrud', 'Hadapsar', 'Uruli Kanchan', 'Wagholi', 'Fursungi', 'Loni Kalbhor', 'Khadakwasla'
    ],
    // Mulshi Taluka (ID 253)
    253 => [
        'Hinjawadi', 'Pirangut', 'Bhugaon', 'Lavasa', 'Paud', 'M मान (Maan)', 'Nande'
    ]
];

$stmt = $db->prepare("INSERT INTO villages (taluka_id, name) VALUES (?, ?)");
$count = 0;

foreach ($villagesData as $talukaId => $villages) {
    // Double check if taluka exists
    $exists = $db->query("SELECT id FROM talukas WHERE id = " . (int)$talukaId)->fetch();
    if (!$exists) {
        echo "WARNING: Taluka ID $talukaId not found in talukas table. Skipping...\n";
        continue;
    }
    
    foreach ($villages as $name) {
        $stmt->execute([$talukaId, $name]);
        $count++;
    }
}

echo "✓ Seeding complete: Successfully seeded $count villages.\n";
