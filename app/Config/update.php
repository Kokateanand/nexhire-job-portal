<?php
/**
 * NexHire Signed Package Updater Configuration
 *
 * SECURITY RULE:
 * - Store ONLY the Ed25519 PUBLIC verifying key here (or in .env UPDATE_PUBLIC_KEY).
 * - NEVER store or deploy the Ed25519 private signing key on any server.
 */

$envPublicKey = function_exists('env') ? trim((string) env('UPDATE_PUBLIC_KEY', '')) : '';
$embeddedPublicKey = '86268bd83cf7a511a9536431261b546564c6c3bcb724032d44d3520286ad141c';

return [
    'public_key'             => $envPublicKey !== '' ? $envPublicKey : $embeddedPublicKey,
    'max_package_bytes'      => 52428800,
    'max_uncompressed_bytes' => 157286400,
    'max_file_count'         => 10000,
    'min_free_disk_bytes'    => 20971520,
];
