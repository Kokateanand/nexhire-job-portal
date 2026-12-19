<?php
/**
 * NexHire Location Management System - Offline JSON Validation Test
 */

$root = dirname(__DIR__, 2);
if (!defined('BASE_PATH')) define('BASE_PATH', $root);
require_once dirname(__DIR__, 2) . '/app/Core/LocationService.php';

echo "========================================================\n";
echo "       NexHire Offline Location System Test Suite\n";
echo "========================================================\n";

$pass = true;

// Test 1: Load Country JSON
echo "Running Test 1: Verify states.json static files...\n";
$statesPath = dirname(__DIR__, 2) . '/public/location/states.json';
if (!file_exists($statesPath)) {
    echo "  ❌ Fail: states.json does not exist. Run exporter first.\n";
    $pass = false;
} else {
    $states = json_decode(file_get_contents($statesPath), true);
    if (empty($states)) {
        echo "  ❌ Fail: states.json is empty.\n";
        $pass = false;
    } else {
        echo "  ✅ Pass: states.json parsed with " . count($states) . " records.\n";
    }
}

// Test 2: Verify District mapping from JSON
echo "Running Test 2: Validate state/district lookup via LocationService...\n";
if (LocationService::validateState(32)) { // Delhi state_id = 32
    echo "  ✅ Pass: Delhi State ID successfully validated.\n";
} else {
    echo "  ❌ Fail: Delhi State ID validation failed.\n";
    $pass = false;
}

if (LocationService::validateDistrict(721, 32)) { // Central Delhi = 721, State = 32
    echo "  ✅ Pass: Central Delhi District ID successfully validated.\n";
} else {
    echo "  ❌ Fail: Central Delhi District ID validation failed.\n";
    $pass = false;
}

// Test 3: Verify resolvePincode for offline files
echo "Running Test 3: Verify PIN code details resolution...\n";
$pin = LocationService::resolvePincode("413705");
if ($pin && isset($pin['office']) && $pin['office'] === "Kolhar BK") {
    echo "  ✅ Pass: Pincode 413705 successfully resolved offline.\n";
} else {
    echo "  ❌ Fail: Pincode 413705 offline resolution failed.\n";
    $pass = false;
}

// Test 4: Verify Location Mapping (Valid inputs)
echo "Running Test 4: Verify correct mapping (State, District vs PIN) succeeds...\n";
$err = LocationService::verifyLocationMapping(
    (int)$pin['state_id'],
    (int)$pin['district_id'],
    (int)$pin['taluka_id'],
    (int)$pin['village_id'],
    "413705"
);
if ($err === null) {
    echo "  ✅ Pass: Correct mapping returned success.\n";
} else {
    echo "  ❌ Fail: Correct mapping returned error: {$err}\n";
    $pass = false;
}

// Test 5: Verify Location Mapping (Mismatched inputs)
echo "Running Test 5: Verify incorrect mapping flags failure...\n";
$errMismatched = LocationService::verifyLocationMapping(
    32,  // Delhi instead of Maharashtra
    721,
    0,
    0,
    "413705"
);
if ($errMismatched !== null) {
    echo "  ✅ Pass: Incorrect mapping successfully flagged with: '{$errMismatched}'\n";
} else {
    echo "  ❌ Fail: Incorrect mapping was allowed to pass.\n";
    $pass = false;
}

echo "========================================================\n";
if ($pass) {
    echo "  🎉 SUCCESS: ALL LOCATION TESTS PASSED!\n";
    exit(0);
} else {
    echo "  🚨 ERROR: SOME TESTS FAILED.\n";
    exit(1);
}
