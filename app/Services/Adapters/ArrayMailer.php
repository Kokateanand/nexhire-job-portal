<?php
namespace App\Services\Adapters;

use App\Contracts\MailerInterface;

/**
 * NexHire - In-Memory Array Mailer Adapter (Testing)
 * Collects emails in memory arrays without making network socket connections.
 */
class ArrayMailer implements MailerInterface {

    private array $sent = [];
    private array $queued = [];

    public function send(string $to, string $subject, string $htmlBody, array $options = []): bool {
        $this->sent[] = [
            'to' => $to,
            'subject' => $subject,
            'body' => $htmlBody,
            'options' => $options,
            'sent_at' => date('Y-m-d H:i:s'),
        ];
        return true;
    }

    public function sendTemplate(string $to, string $subject, string $templateName, array $data = []): bool {
        return $this->send($to, $subject, "Template: {$templateName} - " . json_encode($data));
    }

    public function queue(string $to, string $subject, string $htmlBody, array $options = []): bool {
        $this->queued[] = [
            'to' => $to,
            'subject' => $subject,
            'body' => $htmlBody,
            'options' => $options,
            'queued_at' => date('Y-m-d H:i:s'),
        ];
        return true;
    }

    public function processQueue(int $limit = 50): int {
        $count = 0;
        while (!empty($this->queued) && $count < $limit) {
            $item = array_shift($this->queued);
            $this->sent[] = $item;
            $count++;
        }
        return $count;
    }

    public function getSent(): array {
        return $this->sent;
    }

    public function getQueued(): array {
        return $this->queued;
    }

    public function hasSentTo(string $email, ?string $subject = null): bool {
        foreach ($this->sent as $item) {
            if ($item['to'] === $email) {
                if ($subject === null || str_contains($item['subject'], $subject)) {
                    return true;
                }
            }
        }
        return false;
    }

    public function reset(): void {
        $this->sent = [];
        $this->queued = [];
    }
}
