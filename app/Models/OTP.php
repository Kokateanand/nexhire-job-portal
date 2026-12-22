<?php
/**
 * NexHire - OTP Model
 */
class OTP extends Model {
    protected string $table = 'otp_codes';
    
    protected array $fillable = [
        'user_id',
        'identifier',
        'otp_code',
        'type',
        'expires_at',
        'is_used',
        'attempts',
    ];

    private ?string $lastFailureReason = null;

    /**
     * Get the failure reason of the most recent verifyOTP call
     */
    public function getLastFailureReason(): ?string {
        return $this->lastFailureReason;
    }
    
    /**
     * Normalize OTP type string
     */
    private function normalizeType(string $type): string {
        return match(strtolower(trim($type))) {
            'email_verification', 'email_verify' => 'verify_email',
            'mobile_verification', 'mobile_verify' => 'verify_mobile',
            'register' => 'registration',
            default => $type
        };
    }
    
    private function buildTypeBindings(string $type): array {
        $type = $this->normalizeType($type);
        $types = in_array($type, ['registration', 'verify_email']) ? ['registration', 'verify_email'] : [$type];
        $typeParams = [];
        $placeholders = [];
        foreach ($types as $idx => $t) {
            $key = "t{$idx}";
            $placeholders[] = ":{$key}";
            $typeParams[$key] = $t;
        }
        return [implode(', ', $placeholders), $typeParams, $type];
    }
    
    /**
     * Generate and store OTP
     */
    public function generateOTP(string $identifier, string $type, ?int $userId = null): string {
        [$inTypes, $typeParams, $normType] = $this->buildTypeBindings($type);
        // Invalidate previous OTPs of same type
        $this->execute(
            "UPDATE otp_codes SET is_used = 1 WHERE identifier = :id AND type IN ($inTypes) AND is_used = 0",
            array_merge(['id' => $identifier], $typeParams)
        );
        
        $otp = generateOTP();
        $expiryMinutes = function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : (defined('OTP_EXPIRY_MINUTES') ? (int)OTP_EXPIRY_MINUTES : 10);
        $this->create([
            'user_id'    => $userId,
            'identifier' => $identifier,
            'otp_code'   => password_hash($otp, PASSWORD_BCRYPT),
            'type'       => $normType,
            'expires_at' => date('Y-m-d H:i:s', time() + ($expiryMinutes * 60)),
        ]);
        
        return $otp;
    }
    
    /**
     * Verify OTP
     */
    public function verifyOTP(string $identifier, string $otp, string $type): bool {
        $this->lastFailureReason = null;
        [$inTypes, $typeParams] = $this->buildTypeBindings($type);

        $startedTx = false;
        if (!$this->db->inTransaction()) {
            $this->db->beginTransaction();
            $startedTx = true;
        }

        try {
            $record = $this->query(
                "SELECT * FROM otp_codes WHERE identifier = :id AND type IN ($inTypes) ORDER BY id DESC LIMIT 1 FOR UPDATE",
                array_merge(['id' => $identifier], $typeParams)
            );

            if (empty($record)) {
                if ($startedTx && $this->db->inTransaction()) $this->db->commit();
                $this->lastFailureReason = 'not_found';
                return false;
            }
            $record = $record[0];

            // Check max attempts
            if ((int)$record['attempts'] >= 5) {
                $this->execute("UPDATE otp_codes SET is_used = 1 WHERE id = :id", ['id' => $record['id']]);
                if ($startedTx && $this->db->inTransaction()) $this->db->commit();
                $this->lastFailureReason = 'max_attempts';
                return false;
            }

            // Check already used
            if ((int)$record['is_used'] === 1) {
                if ($startedTx && $this->db->inTransaction()) $this->db->commit();
                $this->lastFailureReason = 'already_used';
                return false;
            }

            // Check expiry
            if (strtotime($record['expires_at']) < time()) {
                if ($startedTx && $this->db->inTransaction()) $this->db->commit();
                $this->lastFailureReason = 'expired';
                return false;
            }

            // Increment attempt counter and burn if max attempts reached
            $newAttempts = (int)$record['attempts'] + 1;
            if ($newAttempts >= 5) {
                $this->execute(
                    "UPDATE otp_codes SET attempts = :attempts, is_used = 1 WHERE id = :id",
                    ['attempts' => $newAttempts, 'id' => $record['id']]
                );
            } else {
                $this->execute(
                    "UPDATE otp_codes SET attempts = :attempts WHERE id = :id",
                    ['attempts' => $newAttempts, 'id' => $record['id']]
                );
            }

            // Verify OTP (hashed comparison)
            if (!password_verify($otp, $record['otp_code'])) {
                if ($startedTx && $this->db->inTransaction()) $this->db->commit();
                $this->lastFailureReason = ($newAttempts >= 5) ? 'max_attempts' : 'invalid';
                return false;
            }

            // Mark as used atomically inside same FOR UPDATE lock
            $this->execute("UPDATE otp_codes SET is_used = 1 WHERE id = :id", ['id' => $record['id']]);
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->commit();
            }
            $this->lastFailureReason = null;
            return true;
        } catch (\Throwable $e) {
            if ($startedTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    
    /**
     * Check if can resend OTP (60 second cooldown + hourly 10-resend cap)
     */
    public function canResend(string $identifier, string $type): bool {
        [$inTypes, $typeParams] = $this->buildTypeBindings($type);
        $params = array_merge(['id' => $identifier], $typeParams);

        $last = $this->query(
            "SELECT created_at FROM otp_codes WHERE identifier = :id AND type IN ($inTypes) ORDER BY created_at DESC LIMIT 1",
            $params
        );
        if (!empty($last) && (time() - strtotime((string)$last[0]['created_at'])) <= 60) {
            $this->lastFailureReason = 'Please wait at least 60 seconds before requesting another verification code.';
            return false;
        }

        $hourlyRows = $this->query(
            "SELECT COUNT(*) AS cnt FROM otp_codes WHERE identifier = :id AND type IN ($inTypes) AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            $params
        );
        $hourlyCount = (int)($hourlyRows[0]['cnt'] ?? 0);
        if ($hourlyCount >= 10) {
            $this->lastFailureReason = 'Too many verification code requests in the last hour. Please try again later.';
            return false;
        }

        return true;
    }
    
    /**
     * Cleanup expired OTPs
     */
    public function cleanup(): void {
        $this->execute("DELETE FROM otp_codes WHERE expires_at < NOW() OR is_used = 1");
    }
}
