<?php
/**
 * NexHire - Trust & Safety Scanner
 * Proactively scans job postings, messages, and profiles for known fraud and fee extortion patterns.
 */
class TrustSafetyScanner {

    protected static array $scamPatterns = [
        'fee_demand' => [
            'registration fee', 'processing fee', 'security deposit', 'training fee',
            'uniform charges', 'laptop deposit', 'documentation charges', 'refundable deposit',
            'pay to account', 'joining charges', 'exam fee required'
        ],
        'payment_methods' => [
            'send money via gpay', 'pay via phonepe', 'transfer to upi', 'paytm to number',
            'crypto transfer', 'usdt deposit'
        ],
        'task_scam' => [
            'earn 5000 daily guaranteed', 'earn daily guaranteed', 'like youtube video and earn',
            'telegram task job', 'daily payout guaranteed', 'data entry pay advance'
        ],
        'suspicious_redirect' => [
            't.me/', 'telegram.me/', 'wa.me/'
        ]
    ];

    /**
     * Scan arbitrary text content for fraud or scam indicators.
     * Returns an array with detection results.
     */
    public static function scan(string $text): array {
        $clean = mb_strtolower(strip_tags($text));
        $matches = [];
        $categoriesDetected = [];

        foreach (self::$scamPatterns as $cat => $phrases) {
            foreach ($phrases as $phrase) {
                if (str_contains($clean, $phrase)) {
                    $matches[] = $phrase;
                    $categoriesDetected[$cat] = true;
                }
            }
        }

        $flagged = !empty($matches);
        return [
            'flagged' => $flagged,
            'risk_level' => count($matches) >= 2 ? 'high' : ($flagged ? 'medium' : 'low'),
            'categories' => array_keys($categoriesDetected),
            'matched_terms' => array_values(array_unique($matches)),
        ];
    }
}
