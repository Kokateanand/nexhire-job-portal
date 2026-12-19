<?php
namespace App\Services\Adapters;

use App\Contracts\MailerInterface;

/**
 * NexHire - Production PHPMailer Adapter
 * Dispatches emails via SMTP using the core Mailer subsystem.
 */
class PhpMailerAdapter implements MailerInterface {

    public function send(string $to, string $subject, string $htmlBody, array $options = []): bool {
        $toName = $options['name'] ?? '';
        return (bool) \Mailer::sendImmediate($to, $toName, $subject, $htmlBody);
    }

    public function sendTemplate(string $to, string $subject, string $templateName, array $data = []): bool {
        $toName = $data['name'] ?? '';
        $result = \Mailer::sendTemplate($templateName, $to, $toName, $data);
        return $result !== null && $result > 0;
    }

    public function queue(string $to, string $subject, string $htmlBody, array $options = []): bool {
        $toName = $options['name'] ?? '';
        $priority = (int)($options['priority'] ?? 5);
        $templateKey = $options['template_key'] ?? null;
        $id = \Mailer::queue($to, $toName, $subject, $htmlBody, $priority, $templateKey);
        return $id > 0;
    }

    public function processQueue(int $limit = 50): int {
        $result = \Mailer::processQueue($limit);
        return (int) ($result['sent'] ?? 0);
    }
}
