<?php
/**
 * NexHire - File Upload Service
 * Domain service providing specialized upload flows for Resumes, KYC Documents,
 * Company Logos, and Profile Avatars with secure MIME inspection and WebP optimization.
 */
class FileUploadService {

    /**
     * Upload candidate resume (PDF, DOC, DOCX) to secure storage
     */
    public function uploadResume(array $file): array {
        $allowed = defined('ALLOWED_RESUME_TYPES') ? ALLOWED_RESUME_TYPES : [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $maxSize = function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : (defined('MAX_RESUME_SIZE') ? MAX_RESUME_SIZE : (5 * 1024 * 1024));

        return $this->upload($file, 'resumes', $allowed, $maxSize);
    }

    /**
     * Upload company or recruiter verification document (PDF, JPG, PNG)
     */
    public function uploadKycDocument(array $file, string $subfolder = 'company_docs'): array {
        $allowed = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $maxSize = function_exists('getMaxDocBytes') ? getMaxDocBytes() : (defined('MAX_DOC_SIZE') ? MAX_DOC_SIZE : (5 * 1024 * 1024));

        return $this->upload($file, 'documents/' . trim($subfolder, '/'), $allowed, $maxSize);
    }

    /**
     * Upload company logo with WebP image conversion
     */
    public function uploadCompanyLogo(array $file): array {
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $maxSize = function_exists('getMaxImageBytes') ? getMaxImageBytes() : (defined('MAX_LOGO_SIZE') ? MAX_LOGO_SIZE : (2 * 1024 * 1024));

        return $this->upload($file, 'logos', $allowed, $maxSize);
    }

    /**
     * Upload user avatar with WebP image conversion
     */
    public function uploadAvatar(array $file): array {
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $maxSize = function_exists('getMaxImageBytes') ? getMaxImageBytes() : (defined('MAX_AVATAR_SIZE') ? MAX_AVATAR_SIZE : (2 * 1024 * 1024));

        return $this->upload($file, 'avatars', $allowed, $maxSize);
    }

    /**
     * Delete an uploaded file safely
     */
    public function deleteFile(string $relativePath): bool {
        if (class_exists('FileManager')) {
            return FileManager::delete($relativePath);
        }
        return false;
    }

    /**
     * Generic secure upload delegating to FileManager
     */
    public function upload(array $file, string $destination, array $allowedTypes, int $maxSize): array {
        if (class_exists('FileManager')) {
            return FileManager::upload($file, $destination, $allowedTypes, $maxSize);
        }
        return ['success' => false, 'error' => 'FileManager service unavailable.'];
    }
}
