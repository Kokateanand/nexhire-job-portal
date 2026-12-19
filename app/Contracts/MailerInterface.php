<?php
namespace App\Contracts;

/**
 * NexHire - Mailer Service Contract
 * Standardizes email dispatching, templating, and queue processing across production and test environments.
 */
interface MailerInterface {

    /**
     * Send an email immediately
     */
    public function send(string $to, string $subject, string $htmlBody, array $options = []): bool;

    /**
     * Send an email using an HTML template
     */
    public function sendTemplate(string $to, string $subject, string $templateName, array $data = []): bool;

    /**
     * Push an email to the queue for background delivery
     */
    public function queue(string $to, string $subject, string $htmlBody, array $options = []): bool;

    /**
     * Process pending messages in the queue
     */
    public function processQueue(int $limit = 50): int;
}
