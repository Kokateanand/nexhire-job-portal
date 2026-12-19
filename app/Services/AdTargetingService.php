<?php
/**
 * NexHire - Ad Targeting Service
 * 
 * Evaluates candidate and visitor contextual parameters against campaign
 * targeting constraints (devices, locations, job categories, etc.).
 */

class AdTargetingService {

    /**
     * Check if a campaign's targeting rules match the current request context
     *
     * @param array $booking Booking row containing target_devices, target_locations, target_categories
     * @param array $context Context array: ['device' => 'desktop|mobile|tablet', 'location' => 'City', 'category_id' => 5]
     * @return bool
     */
    public static function matches(array $booking, array $context = []): bool {
        // 1. Device Targeting
        $targetDevices = strtolower(trim((string)($booking['target_devices'] ?? 'all')));
        if ($targetDevices !== 'all' && !empty($targetDevices)) {
            $visitorDevice = strtolower(trim((string)($context['device'] ?? self::detectDevice($_SERVER['HTTP_USER_AGENT'] ?? ''))));
            if ($targetDevices !== $visitorDevice) {
                return false;
            }
        }

        // 2. Location Targeting
        $targetLocsRaw = $booking['target_locations'] ?? null;
        if (!empty($targetLocsRaw)) {
            $targetLocs = is_array($targetLocsRaw) ? $targetLocsRaw : json_decode($targetLocsRaw, true);
            if (is_array($targetLocs) && !empty($targetLocs)) {
                $visitorLoc = strtolower(trim((string)($context['location'] ?? '')));
                if (!empty($visitorLoc)) {
                    $matched = false;
                    foreach ($targetLocs as $loc) {
                        $locClean = strtolower(trim((string)$loc));
                        if ($locClean === 'all' || str_contains($visitorLoc, $locClean) || str_contains($locClean, $visitorLoc)) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        return false;
                    }
                }
            }
        }

        // 3. Category Targeting
        $targetCatsRaw = $booking['target_categories'] ?? null;
        if (!empty($targetCatsRaw)) {
            $targetCats = is_array($targetCatsRaw) ? $targetCatsRaw : json_decode($targetCatsRaw, true);
            if (is_array($targetCats) && !empty($targetCats)) {
                $contextCatId = !empty($context['category_id']) ? (int)$context['category_id'] : null;
                if ($contextCatId !== null && !in_array($contextCatId, array_map('intval', $targetCats), true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Infer device type from User-Agent string
     */
    public static function detectDevice(?string $ua): string {
        if (empty($ua)) {
            return 'desktop';
        }
        $ua = strtolower($ua);
        if (str_contains($ua, 'tablet') || str_contains($ua, 'ipad') || str_contains($ua, 'playbook') || str_contains($ua, 'silk')) {
            return 'tablet';
        }
        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone') || str_contains($ua, 'ipod') || str_contains($ua, 'blackberry') || str_contains($ua, 'opera mini')) {
            return 'mobile';
        }
        return 'desktop';
    }
}
