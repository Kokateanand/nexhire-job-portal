<?php
/**
 * NexHire - Storage Controller
 * Handles secure serving of private files via signed, expiring URLs.
 */

use App\Services\StorageService;

class StorageController extends Controller {

    /**
     * Download or stream a private file via a signed, expiring URL
     */
    public function downloadSigned(): void {
        $path = (string)($this->input('path', '') ?? '');
        $expires = (int)($this->input('expires', 0) ?? 0);
        $signature = (string)($this->input('sig', '') ?? ($this->input('signature', '') ?? ''));
        $download = (string)($this->input('download', '0') ?? '0');

        $options = [
            'download' => ($download === '1' || $download === 'true'),
        ];

        $validation = StorageService::validateSignature($path, $expires, $signature, $options);

        if (!$validation['valid']) {
            $status = $validation['status'] ?? 403;
            http_response_code($status);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            echo "Access Denied: " . ($validation['error'] ?? 'Invalid signed URL.');
            if (!defined('TESTING') || !TESTING) {
                exit;
            }
            return;
        }

        // Valid signature & unexpired timestamp: serve file securely
        StorageService::serve($validation['file_path'], [
            'download' => $options['download'],
            'filename' => $validation['filename'],
            'mime'     => $validation['mime'],
        ]);
    }
}
