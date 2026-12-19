<?php

namespace App\Services\DataTransfer;

use PDO;
use RuntimeException;
use InvalidArgumentException;

/**
 * Persistence adapters, batched duplicate prefetching, snapshot capture/rollback,
 * atomic record deletion on batch revert, and safe sanitized export queries for
 * all 17 extended Data Exchange entities + revert support across all 18 importable entities.
 */
trait ExtendedPersistenceTrait {

    protected static function synthesizeUniqueSlug(PDO $db, string $table, string $title, string $prefix, ?string $preferred = null): string {
        $raw = trim((string)($preferred ?? ''));
        $base = $raw !== '' ? $raw : $title;
        $slug = function_exists('slugify') ? slugify($base) : strtolower(preg_replace('/[^a-z0-9]+/i', '-', $base) ?? '');
        $slug = trim($slug, '-');
        if ($slug === '' || $slug === 'n-a') {
            $slug = $prefix . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
        }

        $candidate = mb_substr($slug, 0, 110, 'UTF-8');
        $st = $db->prepare("SELECT 1 FROM `{$table}` WHERE `slug` = ? LIMIT 1");
        $st->execute([$candidate]);
        if ($st->fetchColumn()) {
            $candidate = mb_substr($candidate, 0, 100, 'UTF-8') . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }
        return $candidate;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function prefetchExtendedLookups(string $entity, array $rows, PDO $db): array {
        $cache = [
            'by_slug' => [],
            'by_name' => [],
            'by_key' => [],
            'users_by_email' => [],
            'jobs_by_slug' => [],
            'jobs_by_ext' => [],
            'jobs_by_comp_title' => [],
            'companies_by_name' => [],
            'apps_by_pair' => [],
            'cat_by_name' => [],
            'loc_villages' => [],
            'states_by_name' => [],
            'districts_by_name' => [],
            'alerts_by_sig' => [],
        ];

        $collect = static function (array $rows, string $col, bool $lower = true): array {
            $vals = [];
            foreach ($rows as $r) {
                $v = trim((string)($r[$col] ?? ''));
                if ($v !== '') {
                    $k = $lower ? mb_strtolower($v, 'UTF-8') : $v;
                    $vals[$k] = $v;
                }
            }
            return $vals;
        };

        switch ($entity) {
            case 'companies':
                $slugs = array_keys($collect($rows, 'slug'));
                $names = array_values($collect($rows, 'name'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM companies WHERE deleted_at IS NULL AND slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                foreach (array_chunk($names, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM companies WHERE deleted_at IS NULL AND name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                break;

            case 'applications':
                $emails = array_keys($collect($rows, 'jobseeker_email'));
                $jobSlugs = array_values($collect($rows, 'job_slug', false));
                $jobExts = array_values($collect($rows, 'job_external_id', false));
                $jobTitles = array_values($collect($rows, 'job_title', false));
                $compNames = array_values($collect($rows, 'company_name', false));

                foreach (array_chunk($emails, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, email FROM users WHERE deleted_at IS NULL AND email IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['users_by_email'][strtolower((string)$r['email'])] = $r;
                    }
                }
                foreach (array_chunk($jobSlugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, slug, title, company_id, external_id FROM jobs WHERE deleted_at IS NULL AND slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['jobs_by_slug'][(string)$r['slug']] = $r;
                    }
                }
                foreach (array_chunk($jobExts, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, slug, title, company_id, external_id FROM jobs WHERE deleted_at IS NULL AND external_id IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['jobs_by_ext'][(string)$r['external_id']] = $r;
                    }
                }
                foreach (array_chunk($compNames, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name FROM companies WHERE deleted_at IS NULL AND name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['companies_by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                if (!empty($jobTitles) && !empty($cache['companies_by_name'])) {
                    $cids = array_map(static fn($c) => (int)$c['id'], array_values($cache['companies_by_name']));
                    $cPh = implode(',', array_fill(0, count($cids), '?'));
                    foreach (array_chunk($jobTitles, 300) as $ch) {
                        $tPh = implode(',', array_fill(0, count($ch), '?'));
                        $st = $db->prepare("SELECT id, title, slug, company_id, external_id FROM jobs WHERE deleted_at IS NULL AND company_id IN ({$cPh}) AND title IN ({$tPh})");
                        $st->execute(array_merge($cids, $ch));
                        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                            $k = (int)$r['company_id'] . '|' . mb_strtolower(trim((string)$r['title']), 'UTF-8');
                            $cache['jobs_by_comp_title'][$k] = $r;
                        }
                    }
                }

                $userIds = array_map(static fn($u) => (int)$u['id'], array_values($cache['users_by_email']));
                if (!empty($userIds)) {
                    foreach (array_chunk($userIds, 400) as $ch) {
                        $ph = implode(',', array_fill(0, count($ch), '?'));
                        $st = $db->prepare("SELECT id, job_id, jobseeker_id, status FROM job_applications WHERE deleted_at IS NULL AND jobseeker_id IN ({$ph})");
                        $st->execute($ch);
                        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                            $cache['apps_by_pair'][(int)$r['job_id'] . '|' . (int)$r['jobseeker_id']] = $r;
                        }
                    }
                }
                break;

            case 'categories':
                $slugs = array_keys($collect($rows, 'slug'));
                $names = array_values($collect($rows, 'name'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM job_categories WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                foreach (array_chunk($names, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM job_categories WHERE name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                break;

            case 'locations':
                $pins = array_values($collect($rows, 'pincode', false));
                $vNames = array_values($collect($rows, 'village_name', false));
                if (!empty($pins)) {
                    foreach (array_chunk($pins, 400) as $ch) {
                        $ph = implode(',', array_fill(0, count($ch), '?'));
                        $st = $db->prepare("
                            SELECT v.id, v.name AS village_name, v.pincode,
                                   t.name AS taluka_name, d.name AS district_name,
                                   s.name AS state_name, c.name AS country_name
                            FROM villages v
                            JOIN talukas t ON t.id = v.taluka_id
                            JOIN districts d ON d.id = t.district_id
                            JOIN states s ON s.id = d.state_id
                            JOIN countries c ON c.id = s.country_id
                            WHERE v.pincode IN ({$ph})
                        ");
                        $st->execute($ch);
                        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                            $sig = self::locationCompositeKey($r);
                            $cache['loc_villages'][$sig] = $r;
                        }
                    }
                }
                if (!empty($vNames)) {
                    foreach (array_chunk($vNames, 400) as $ch) {
                        $ph = implode(',', array_fill(0, count($ch), '?'));
                        $st = $db->prepare("
                            SELECT v.id, v.name AS village_name, v.pincode,
                                   t.name AS taluka_name, d.name AS district_name,
                                   s.name AS state_name, c.name AS country_name
                            FROM villages v
                            JOIN talukas t ON t.id = v.taluka_id
                            JOIN districts d ON d.id = t.district_id
                            JOIN states s ON s.id = d.state_id
                            JOIN countries c ON c.id = s.country_id
                            WHERE v.name IN ({$ph})
                        ");
                        $st->execute($ch);
                        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                            $sig = self::locationCompositeKey($r);
                            $cache['loc_villages'][$sig] = $r;
                        }
                    }
                }
                break;

            case 'blogs':
                $slugs = array_keys($collect($rows, 'slug'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, title, slug FROM blogs WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                break;

            case 'blog_categories':
                $slugs = array_keys($collect($rows, 'slug'));
                $names = array_values($collect($rows, 'name'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM blog_categories WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                foreach (array_chunk($names, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM blog_categories WHERE name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                break;

            case 'faqs':
                $st = $db->query("SELECT id, question, category_id FROM faqs");
                while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                    $qHash = md5(mb_strtolower(trim((string)$r['question']), 'UTF-8'));
                    $cache['by_key'][$qHash] = $r;
                }
                break;

            case 'faq_categories':
                $slugs = array_keys($collect($rows, 'slug'));
                $names = array_values($collect($rows, 'name'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM faq_categories WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                foreach (array_chunk($names, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM faq_categories WHERE name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                break;

            case 'pages':
                $slugs = array_keys($collect($rows, 'slug'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, title, slug FROM pages WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                break;

            case 'menus':
                $groups = array_values($collect($rows, 'menu_group', false));
                foreach (array_chunk($groups, 200) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, menu_group, label, link_path FROM menus WHERE menu_group IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $mk = strtolower(trim((string)$r['menu_group']) . '|' . trim((string)$r['label']) . '|' . trim((string)$r['link_path']));
                        $cache['by_key'][$mk] = $r;
                    }
                }
                break;

            case 'plans':
                $slugs = array_keys($collect($rows, 'slug'));
                $names = array_values($collect($rows, 'name'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM subscription_plans WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                foreach (array_chunk($names, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, name, slug FROM subscription_plans WHERE name IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_name'][mb_strtolower((string)$r['name'], 'UTF-8')] = $r;
                    }
                }
                break;

            case 'email_templates':
                $slugs = array_keys($collect($rows, 'slug'));
                foreach (array_chunk($slugs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, slug, template_key, name FROM email_templates WHERE slug IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_slug'][strtolower((string)$r['slug'])] = $r;
                    }
                }
                break;

            case 'seo_page_metadata':
                $urls = array_values($collect($rows, 'page_url', false));
                foreach (array_chunk($urls, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, page_url FROM seo_page_metadata WHERE page_url IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_key'][strtolower(trim((string)$r['page_url']))] = $r;
                    }
                }
                break;

            case 'redirects':
                $srcs = array_values($collect($rows, 'source_url', false));
                foreach (array_chunk($srcs, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, source_url, target_url FROM redirects WHERE source_url IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['by_key'][strtolower(trim((string)$r['source_url']))] = $r;
                    }
                }
                break;

            case 'job_alerts':
                $emails = array_keys($collect($rows, 'user_email'));
                foreach (array_chunk($emails, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, email FROM users WHERE deleted_at IS NULL AND email IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $cache['users_by_email'][strtolower((string)$r['email'])] = $r;
                    }
                }
                $uIds = array_map(static fn($u) => (int)$u['id'], array_values($cache['users_by_email']));
                foreach (array_chunk($uIds, 400) as $ch) {
                    $ph = implode(',', array_fill(0, count($ch), '?'));
                    $st = $db->prepare("SELECT id, user_id, keywords, frequency FROM job_alerts WHERE user_id IN ({$ph})");
                    $st->execute($ch);
                    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                        $sig = (int)$r['user_id'] . '|' . mb_strtolower(trim((string)($r['keywords'] ?? '')), 'UTF-8') . '|' . strtolower((string)$r['frequency']);
                        $cache['alerts_by_sig'][$sig] = $r;
                    }
                }
                break;
        }

        return $cache;
    }

    /**
     * Check DB duplicate for an extended entity row.
     */
    protected static function checkExtendedDuplicate(string $entity, array $row, PDO $db, ?array $prefetch = null): ?array {
        switch ($entity) {
            case 'companies':
                $slug = strtolower(trim((string)($row['slug'] ?? '')));
                $name = trim((string)($row['name'] ?? ''));
                if ($slug === '' && $name !== '' && function_exists('slugify')) {
                    $cand = slugify($name);
                    if ($cand !== '' && $cand !== 'n-a') {
                        $slug = $cand;
                    }
                }
                if ($slug !== '') {
                    if ($prefetch !== null && isset($prefetch['by_slug'][$slug])) {
                        return $prefetch['by_slug'][$slug];
                    }
                    $st = $db->prepare("SELECT id, name, slug FROM companies WHERE deleted_at IS NULL AND slug = ? LIMIT 1");
                    $st->execute([$slug]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                if ($name !== '') {
                    $lk = mb_strtolower($name, 'UTF-8');
                    if ($prefetch !== null && isset($prefetch['by_name'][$lk])) {
                        return $prefetch['by_name'][$lk];
                    }
                    $st = $db->prepare("SELECT id, name, slug FROM companies WHERE deleted_at IS NULL AND name = ? LIMIT 1");
                    $st->execute([$name]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'applications':
                $jobId = self::resolveApplicationJobId($row, $db, $prefetch);
                $userId = self::resolveUserIdByEmail((string)($row['jobseeker_email'] ?? ''), $db, $prefetch);
                if ($jobId && $userId) {
                    $pair = $jobId . '|' . $userId;
                    if ($prefetch !== null && isset($prefetch['apps_by_pair'][$pair])) {
                        return $prefetch['apps_by_pair'][$pair];
                    }
                    $st = $db->prepare("SELECT id, job_id, jobseeker_id, status FROM job_applications WHERE deleted_at IS NULL AND job_id = ? AND jobseeker_id = ? LIMIT 1");
                    $st->execute([$jobId, $userId]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'categories':
            case 'blog_categories':
            case 'faq_categories':
            case 'plans':
                $table = match ($entity) {
                    'categories' => 'job_categories',
                    'blog_categories' => 'blog_categories',
                    'faq_categories' => 'faq_categories',
                    'plans' => 'subscription_plans',
                };
                $slug = strtolower(trim((string)($row['slug'] ?? '')));
                $name = trim((string)($row['name'] ?? ''));
                if ($slug === '' && $name !== '' && function_exists('slugify')) {
                    $cand = slugify($name);
                    if ($cand !== '' && $cand !== 'n-a') {
                        $slug = $cand;
                    }
                }
                if ($slug !== '') {
                    if ($prefetch !== null && isset($prefetch['by_slug'][$slug])) {
                        return $prefetch['by_slug'][$slug];
                    }
                    $st = $db->prepare("SELECT id, name, slug FROM `{$table}` WHERE slug = ? LIMIT 1");
                    $st->execute([$slug]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                if ($name !== '') {
                    $lk = mb_strtolower($name, 'UTF-8');
                    if ($prefetch !== null && isset($prefetch['by_name'][$lk])) {
                        return $prefetch['by_name'][$lk];
                    }
                    $st = $db->prepare("SELECT id, name, slug FROM `{$table}` WHERE name = ? LIMIT 1");
                    $st->execute([$name]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'locations':
                $sig = self::locationCompositeKey($row);
                if ($prefetch !== null && isset($prefetch['loc_villages'][$sig])) {
                    return $prefetch['loc_villages'][$sig];
                }
                $country = trim((string)($row['country_name'] ?? 'India')) ?: 'India';
                $state = trim((string)($row['state_name'] ?? ''));
                $district = trim((string)($row['district_name'] ?? ''));
                $taluka = trim((string)($row['taluka_name'] ?? '')) ?: $district;
                $village = trim((string)($row['village_name'] ?? ''));
                $pin = trim((string)($row['pincode'] ?? ''));
                $targetVillage = $village !== '' ? $village : ($pin !== '' ? 'Pincode ' . $pin : $taluka);
                $st = $db->prepare("
                    SELECT v.id, v.name AS village_name, v.pincode
                    FROM villages v
                    JOIN talukas t ON t.id = v.taluka_id
                    JOIN districts d ON d.id = t.district_id
                    JOIN states s ON s.id = d.state_id
                    JOIN countries c ON c.id = s.country_id
                    WHERE c.name = ? AND s.name = ? AND d.name = ? AND t.name = ? AND v.name = ? AND COALESCE(v.pincode, '') = ?
                    LIMIT 1
                ");
                $st->execute([$country, $state, $district, $taluka, $targetVillage, $pin]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            case 'blogs':
                $slug = strtolower(trim((string)($row['slug'] ?? '')));
                if ($slug === '' && !empty($row['title']) && function_exists('slugify')) {
                    $cand = slugify((string)$row['title']);
                    if ($cand !== '' && $cand !== 'n-a') $slug = $cand;
                }
                if ($slug !== '') {
                    if ($prefetch !== null && isset($prefetch['by_slug'][$slug])) return $prefetch['by_slug'][$slug];
                    $st = $db->prepare("SELECT id, title, slug FROM blogs WHERE slug = ? LIMIT 1");
                    $st->execute([$slug]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'faqs':
                $q = trim((string)($row['question'] ?? ''));
                if ($q === '') return null;
                $qHash = md5(mb_strtolower($q, 'UTF-8'));
                if ($prefetch !== null && isset($prefetch['by_key'][$qHash])) {
                    return $prefetch['by_key'][$qHash];
                }
                $st = $db->prepare("SELECT id, question FROM faqs WHERE question = ? LIMIT 1");
                $st->execute([$q]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            case 'pages':
                $slug = strtolower(trim((string)($row['slug'] ?? '')));
                if ($slug === '' && !empty($row['title']) && function_exists('slugify')) {
                    $cand = slugify((string)$row['title']);
                    if ($cand !== '' && $cand !== 'n-a') $slug = $cand;
                }
                if ($slug !== '') {
                    if ($prefetch !== null && isset($prefetch['by_slug'][$slug])) return $prefetch['by_slug'][$slug];
                    $st = $db->prepare("SELECT id, title, slug FROM pages WHERE slug = ? LIMIT 1");
                    $st->execute([$slug]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'menus':
                $mk = strtolower(trim((string)($row['menu_group'] ?? '')) . '|' . trim((string)($row['label'] ?? '')) . '|' . trim((string)($row['link_path'] ?? '')));
                if ($prefetch !== null && isset($prefetch['by_key'][$mk])) {
                    return $prefetch['by_key'][$mk];
                }
                $st = $db->prepare("SELECT id, menu_group, label, link_path FROM menus WHERE menu_group = ? AND label = ? AND link_path = ? LIMIT 1");
                $st->execute([trim((string)($row['menu_group'] ?? '')), trim((string)($row['label'] ?? '')), trim((string)($row['link_path'] ?? ''))]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            case 'email_templates':
                $slug = strtolower(trim((string)($row['slug'] ?? '')));
                if ($slug === '' && !empty($row['template_key']) && function_exists('slugify')) {
                    $slug = slugify((string)$row['template_key']);
                }
                if ($slug === '' && !empty($row['name']) && function_exists('slugify')) {
                    $cand = slugify((string)$row['name']);
                    if ($cand !== '' && $cand !== 'n-a') $slug = $cand;
                }
                if ($slug !== '') {
                    if ($prefetch !== null && isset($prefetch['by_slug'][$slug])) return $prefetch['by_slug'][$slug];
                    $st = $db->prepare("SELECT id, slug, template_key, name FROM email_templates WHERE slug = ? LIMIT 1");
                    $st->execute([$slug]);
                    if ($f = $st->fetch(PDO::FETCH_ASSOC)) return $f;
                }
                return null;

            case 'seo_page_metadata':
                $pu = trim((string)($row['page_url'] ?? ''));
                if ($pu === '') return null;
                $lk = strtolower($pu);
                if ($prefetch !== null && isset($prefetch['by_key'][$lk])) return $prefetch['by_key'][$lk];
                $st = $db->prepare("SELECT id, page_url FROM seo_page_metadata WHERE page_url = ? LIMIT 1");
                $st->execute([$pu]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            case 'redirects':
                $su = trim((string)($row['source_url'] ?? ''));
                if ($su === '') return null;
                $lk = strtolower($su);
                if ($prefetch !== null && isset($prefetch['by_key'][$lk])) return $prefetch['by_key'][$lk];
                $st = $db->prepare("SELECT id, source_url, target_url FROM redirects WHERE source_url = ? LIMIT 1");
                $st->execute([$su]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            case 'job_alerts':
                $userId = self::resolveUserIdByEmail((string)($row['user_email'] ?? ''), $db, $prefetch);
                if (!$userId) return null;
                $kw = mb_strtolower(trim((string)($row['keywords'] ?? '')), 'UTF-8');
                $freq = strtolower(trim((string)($row['frequency'] ?? 'daily'))) ?: 'daily';
                $sig = $userId . '|' . $kw . '|' . $freq;
                if ($prefetch !== null && isset($prefetch['alerts_by_sig'][$sig])) {
                    return $prefetch['alerts_by_sig'][$sig];
                }
                $st = $db->prepare("SELECT id, user_id, keywords, frequency FROM job_alerts WHERE user_id = ? AND COALESCE(keywords, '') = ? AND frequency = ? LIMIT 1");
                $st->execute([$userId, trim((string)($row['keywords'] ?? '')), $freq]);
                return $st->fetch(PDO::FETCH_ASSOC) ?: null;

            default:
                return null;
        }
    }

    protected static function getExtendedRowSignature(string $entity, array $data): string {
        return match ($entity) {
            'companies' => 'comp:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['name'] ?? '')), 'UTF-8')),
            'applications' => 'app:' . strtolower(trim((string)($data['jobseeker_email'] ?? ''))) . '|' . strtolower(trim((string)($data['job_slug'] ?? $data['job_external_id'] ?? ($data['job_title'] ?? '')))),
            'categories' => 'cat:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['name'] ?? '')), 'UTF-8')),
            'locations' => 'loc:' . self::locationCompositeKey($data),
            'blogs' => 'blog:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : md5(mb_strtolower(trim((string)($data['title'] ?? '')), 'UTF-8'))),
            'blog_categories' => 'bcat:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['name'] ?? '')), 'UTF-8')),
            'faqs' => 'faq:' . md5(mb_strtolower(trim((string)($data['question'] ?? '')), 'UTF-8')),
            'faq_categories' => 'fcat:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['name'] ?? '')), 'UTF-8')),
            'pages' => 'page:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['title'] ?? '')), 'UTF-8')),
            'menus' => 'menu:' . strtolower(trim((string)($data['menu_group'] ?? '')) . '|' . trim((string)($data['label'] ?? '')) . '|' . trim((string)($data['link_path'] ?? ''))),
            'plans' => 'plan:' . (!empty($data['slug']) ? strtolower(trim((string)$data['slug'])) : mb_strtolower(trim((string)($data['name'] ?? '')), 'UTF-8')),
            'email_templates' => 'tpl:' . strtolower(trim((string)($data['slug'] ?? $data['template_key'] ?? ($data['name'] ?? '')))),
            'seo_page_metadata' => 'seo:' . strtolower(trim((string)($data['page_url'] ?? ''))),
            'redirects' => 'redir:' . strtolower(trim((string)($data['source_url'] ?? ''))),
            'job_alerts' => 'alert:' . strtolower(trim((string)($data['user_email'] ?? ''))) . '|' . mb_strtolower(trim((string)($data['keywords'] ?? '')), 'UTF-8') . '|' . strtolower(trim((string)($data['frequency'] ?? 'daily'))),
            default => throw new InvalidArgumentException("Unsupported entity signature request: {$entity}"),
        };
    }

    protected static function captureExtendedSnapshot(string $entity, int $recordId, PDO $db): array {
        $def = self::ENTITY_CATALOG[$entity] ?? null;
        if (!$def || empty($def['table']) || !empty($def['export_only'])) {
            return [];
        }
        $table = $def['table'];
        $stmt = $db->prepare("SELECT * FROM `{$table}` WHERE id = ? LIMIT 1");
        $stmt->execute([$recordId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    protected static function createExtendedRecord(
        string $entity,
        array $data,
        int $currentUserId,
        PDO $db,
        array &$createdMeta = [],
        array &$runtimeCache = []
    ): int {
        switch ($entity) {
            case 'companies':
                $name = trim((string)$data['name']);
                $slug = self::synthesizeUniqueSlug($db, 'companies', $name, 'comp', $data['slug'] ?? null);
                $phoneEnc = !empty($data['phone']) ? \App\Core\Crypto::encryptField((string)$data['phone'], 'companies.phone', false) : null;
                $addrEnc = !empty($data['address']) ? \App\Core\Crypto::encryptField((string)$data['address'], 'companies.address', false) : null;
                $st = $db->prepare("
                    INSERT INTO companies
                    (name, legal_name, company_type, slug, official_email, phone, industry, website,
                     headquarters, employee_count, founded_year, city, state, country, address, pincode,
                     description, mission, culture, benefits, is_verified, status, is_active, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    $name,
                    !empty($data['legal_name']) ? trim((string)$data['legal_name']) : null,
                    !empty($data['company_type']) ? strtolower((string)$data['company_type']) : 'company',
                    $slug,
                    !empty($data['official_email']) ? strtolower(trim((string)$data['official_email'])) : null,
                    $phoneEnc,
                    !empty($data['industry']) ? trim((string)$data['industry']) : null,
                    !empty($data['website']) ? trim((string)$data['website']) : null,
                    !empty($data['headquarters']) ? trim((string)$data['headquarters']) : null,
                    !empty($data['employee_count']) ? trim((string)$data['employee_count']) : null,
                    isset($data['founded_year']) && $data['founded_year'] !== '' ? (int)$data['founded_year'] : null,
                    !empty($data['city']) ? trim((string)$data['city']) : null,
                    !empty($data['state']) ? trim((string)$data['state']) : null,
                    !empty($data['country']) ? trim((string)$data['country']) : 'India',
                    $addrEnc,
                    !empty($data['pincode']) ? trim((string)$data['pincode']) : null,
                    $data['description'] ?? null,
                    $data['mission'] ?? null,
                    $data['culture'] ?? null,
                    $data['benefits'] ?? null,
                    isset($data['is_verified']) && $data['is_verified'] !== '' ? (int)$data['is_verified'] : 0,
                    !empty($data['status']) ? strtolower((string)$data['status']) : 'active',
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                ]);
                return (int)$db->lastInsertId();

            case 'applications':
                $jobId = self::resolveApplicationJobId($data, $db, null);
                if (!$jobId) {
                    throw new RuntimeException("Referenced job could not be resolved for application row.");
                }
                $userId = self::resolveUserIdByEmail((string)$data['jobseeker_email'], $db, null);
                if (!$userId) {
                    throw new RuntimeException("Jobseeker account '{$data['jobseeker_email']}' not found.");
                }
                $existingSoft = $db->prepare("SELECT id FROM job_applications WHERE job_id = ? AND jobseeker_id = ? AND deleted_at IS NOT NULL LIMIT 1");
                $existingSoft->execute([$jobId, $userId]);
                if ($softId = $existingSoft->fetchColumn()) {
                    throw new RuntimeException("Conflict: soft-deleted application #{$softId} already exists for job #{$jobId} and user #{$userId}.");
                }
                $appliedAt = !empty($data['applied_at']) ? date('Y-m-d H:i:s', strtotime((string)$data['applied_at']) ?: time()) : date('Y-m-d H:i:s');
                $st = $db->prepare("
                    INSERT INTO job_applications
                    (job_id, jobseeker_id, status, recruiter_notes, rating, offered_salary, cover_letter, rejection_reason, applied_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    $jobId,
                    $userId,
                    !empty($data['status']) ? strtolower((string)$data['status']) : 'applied',
                    $data['recruiter_notes'] ?? null,
                    isset($data['rating']) && $data['rating'] !== '' ? (int)$data['rating'] : null,
                    (isset($data['offered_salary']) && $data['offered_salary'] !== '') ? (float)$data['offered_salary'] : null,
                    $data['cover_letter'] ?? null,
                    $data['rejection_reason'] ?? null,
                    $appliedAt,
                ]);
                return (int)$db->lastInsertId();

            case 'categories':
                $name = trim((string)$data['name']);
                $slug = self::synthesizeUniqueSlug($db, 'job_categories', $name, 'cat', $data['slug'] ?? null);
                $parentId = null;
                if (!empty($data['parent_slug'])) {
                    $pSt = $db->prepare("SELECT id FROM job_categories WHERE slug = ? LIMIT 1");
                    $pSt->execute([trim((string)$data['parent_slug'])]);
                    $parentId = $pSt->fetchColumn() ?: null;
                    if ($parentId !== null) $parentId = (int)$parentId;
                }
                $st = $db->prepare("
                    INSERT INTO job_categories (name, slug, icon, parent_id, sort_order, is_active, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    $name,
                    $slug,
                    !empty($data['icon']) ? trim((string)$data['icon']) : null,
                    $parentId,
                    isset($data['sort_order']) && $data['sort_order'] !== '' ? (int)$data['sort_order'] : 0,
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                ]);
                return (int)$db->lastInsertId();

            case 'locations':
                $country = trim((string)($data['country_name'] ?? 'India')) ?: 'India';
                $state = trim((string)$data['state_name']);
                $district = trim((string)$data['district_name']);
                $taluka = trim((string)($data['taluka_name'] ?? '')) ?: $district;
                $pin = !empty($data['pincode']) ? trim((string)$data['pincode']) : null;
                $village = trim((string)($data['village_name'] ?? '')) ?: ($pin !== null ? 'Pincode ' . $pin : $taluka);

                $countryId = self::resolveOrInsertGeoNode($db, $runtimeCache, 'countries', ['name' => $country], $createdMeta, '_auto_country_id');
                $stateId = self::resolveOrInsertGeoNode($db, $runtimeCache, 'states', ['country_id' => $countryId, 'name' => $state], $createdMeta, '_auto_state_id');
                $districtId = self::resolveOrInsertGeoNode($db, $runtimeCache, 'districts', ['state_id' => $stateId, 'name' => $district], $createdMeta, '_auto_district_id');
                $talukaId = self::resolveOrInsertGeoNode($db, $runtimeCache, 'talukas', ['district_id' => $districtId, 'name' => $taluka], $createdMeta, '_auto_taluka_id');

                $vSt = $db->prepare("INSERT INTO villages (taluka_id, name, pincode) VALUES (?, ?, ?)");
                $vSt->execute([$talukaId, $village, $pin]);
                return (int)$db->lastInsertId();

            case 'blogs':
                $title = trim((string)$data['title']);
                $slug = self::synthesizeUniqueSlug($db, 'blogs', $title, 'blog', $data['slug'] ?? null);
                $catId = null;
                if (!empty($data['category_name'])) {
                    [$catId, $wasNew] = self::resolveOrCreateNamedCategory($db, 'blog_categories', trim((string)$data['category_name']), 'bcat', $runtimeCache);
                    if ($wasNew) $createdMeta['_auto_blog_cat_id'] = $catId;
                }
                $authorId = !empty($data['author_email'])
                    ? (self::resolveUserIdByEmail((string)$data['author_email'], $db, null) ?: $currentUserId)
                    : $currentUserId;
                if ($authorId <= 0) {
                    $authorId = (int)($db->query("SELECT id FROM users WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
                }
                $st = $db->prepare("
                    INSERT INTO blogs
                    (title, slug, content, excerpt, tags, image_path, author_id, status, category_id, meta_title, meta_description, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    $title,
                    $slug,
                    (string)$data['content'],
                    $data['excerpt'] ?? null,
                    $data['tags'] ?? null,
                    $data['image_path'] ?? null,
                    $authorId,
                    !empty($data['status']) ? strtolower((string)$data['status']) : 'draft',
                    $catId,
                    $data['meta_title'] ?? null,
                    $data['meta_description'] ?? null,
                ]);
                return (int)$db->lastInsertId();

            case 'blog_categories':
            case 'faq_categories':
                $table = $entity;
                $prefix = $entity === 'blog_categories' ? 'bcat' : 'fcat';
                $name = trim((string)$data['name']);
                $slug = self::synthesizeUniqueSlug($db, $table, $name, $prefix, $data['slug'] ?? null);
                $st = $db->prepare("INSERT INTO `{$table}` (name, slug, created_at) VALUES (?, ?, NOW())");
                $st->execute([$name, $slug]);
                return (int)$db->lastInsertId();

            case 'faqs':
                $catId = null;
                if (!empty($data['category_name'])) {
                    [$catId, $wasNew] = self::resolveOrCreateNamedCategory($db, 'faq_categories', trim((string)$data['category_name']), 'fcat', $runtimeCache);
                    if ($wasNew) $createdMeta['_auto_faq_cat_id'] = $catId;
                }
                $st = $db->prepare("
                    INSERT INTO faqs (question, answer, category_id, sort_order, is_active, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    trim((string)$data['question']),
                    (string)$data['answer'],
                    $catId,
                    isset($data['sort_order']) && $data['sort_order'] !== '' ? (int)$data['sort_order'] : 0,
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                ]);
                return (int)$db->lastInsertId();

            case 'pages':
                $title = trim((string)$data['title']);
                $slug = self::synthesizeUniqueSlug($db, 'pages', $title, 'page', $data['slug'] ?? null);
                $st = $db->prepare("
                    INSERT INTO pages
                    (title, slug, subtitle, version_label, content, meta_title, meta_description, status, sort_order, created_by, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    $title,
                    $slug,
                    $data['subtitle'] ?? null,
                    $data['version_label'] ?? null,
                    $data['content'] ?? '',
                    $data['meta_title'] ?? null,
                    $data['meta_description'] ?? null,
                    !empty($data['status']) ? strtolower((string)$data['status']) : 'draft',
                    isset($data['sort_order']) && $data['sort_order'] !== '' ? (int)$data['sort_order'] : 0,
                    $currentUserId > 0 ? $currentUserId : null,
                ]);
                return (int)$db->lastInsertId();

            case 'menus':
                $st = $db->prepare("
                    INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active, visibility_scope, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    trim((string)$data['menu_group']),
                    trim((string)$data['label']),
                    trim((string)$data['link_path']),
                    !empty($data['icon_class']) ? trim((string)$data['icon_class']) : '',
                    isset($data['sort_order']) && $data['sort_order'] !== '' ? (int)$data['sort_order'] : 0,
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                    !empty($data['visibility_scope']) ? trim((string)$data['visibility_scope']) : 'all',
                ]);
                return (int)$db->lastInsertId();

            case 'plans':
                $name = trim((string)$data['name']);
                $slug = self::synthesizeUniqueSlug($db, 'subscription_plans', $name, 'plan', $data['slug'] ?? null);
                $featuresJson = self::encodeFeaturesValue($data['features'] ?? null);
                $st = $db->prepare("
                    INSERT INTO subscription_plans
                    (name, slug, plan_name, description, price, duration_days, job_post_limit, resume_view_limit,
                     featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    $name,
                    $slug,
                    !empty($data['plan_name']) ? trim((string)$data['plan_name']) : $name,
                    $data['description'] ?? null,
                    isset($data['price']) && $data['price'] !== '' ? (float)$data['price'] : 0.00,
                    isset($data['duration_days']) && $data['duration_days'] !== '' ? (int)$data['duration_days'] : 30,
                    isset($data['job_post_limit']) && $data['job_post_limit'] !== '' ? (int)$data['job_post_limit'] : null,
                    isset($data['resume_view_limit']) && $data['resume_view_limit'] !== '' ? (int)$data['resume_view_limit'] : null,
                    isset($data['featured_jobs']) && $data['featured_jobs'] !== '' ? (int)$data['featured_jobs'] : 0,
                    isset($data['urgent_jobs']) && $data['urgent_jobs'] !== '' ? (int)$data['urgent_jobs'] : 0,
                    isset($data['max_team_seats']) && $data['max_team_seats'] !== '' ? (int)$data['max_team_seats'] : 3,
                    $featuresJson,
                    isset($data['is_popular']) && $data['is_popular'] !== '' ? (int)$data['is_popular'] : 0,
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                    isset($data['sort_order']) && $data['sort_order'] !== '' ? (int)$data['sort_order'] : 0,
                ]);
                return (int)$db->lastInsertId();

            case 'email_templates':
                $name = trim((string)$data['name']);
                $preferredSlug = !empty($data['slug']) ? (string)$data['slug'] : (!empty($data['template_key']) ? (string)$data['template_key'] : $name);
                $slug = self::synthesizeUniqueSlug($db, 'email_templates', $name, 'tpl', $preferredSlug);
                $tplKey = !empty($data['template_key']) ? trim((string)$data['template_key']) : $slug;
                $varsJson = self::encodeFeaturesValue($data['variables'] ?? null);
                $st = $db->prepare("
                    INSERT INTO email_templates (template_key, slug, name, subject, body, variables, is_active, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    $tplKey,
                    $slug,
                    $name,
                    trim((string)$data['subject']),
                    (string)$data['body'],
                    $varsJson,
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                ]);
                return (int)$db->lastInsertId();

            case 'seo_page_metadata':
                $st = $db->prepare("
                    INSERT INTO seo_page_metadata
                    (page_url, page_title, page_type, seo_title, meta_description, focus_keyword, secondary_keywords,
                     canonical_url, meta_robots, og_title, og_description, og_image, twitter_card,
                     twitter_title, twitter_description, twitter_image, is_indexed, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    trim((string)$data['page_url']),
                    $data['page_title'] ?? null,
                    !empty($data['page_type']) ? trim((string)$data['page_type']) : 'static',
                    $data['seo_title'] ?? null,
                    $data['meta_description'] ?? null,
                    $data['focus_keyword'] ?? null,
                    $data['secondary_keywords'] ?? null,
                    $data['canonical_url'] ?? null,
                    !empty($data['meta_robots']) ? trim((string)$data['meta_robots']) : 'index, follow',
                    $data['og_title'] ?? null,
                    $data['og_description'] ?? null,
                    $data['og_image'] ?? null,
                    !empty($data['twitter_card']) ? trim((string)$data['twitter_card']) : 'summary_large_image',
                    $data['twitter_title'] ?? null,
                    $data['twitter_description'] ?? null,
                    $data['twitter_image'] ?? null,
                    isset($data['is_indexed']) && $data['is_indexed'] !== '' ? (int)$data['is_indexed'] : 0,
                ]);
                return (int)$db->lastInsertId();

            case 'redirects':
                $st = $db->prepare("
                    INSERT INTO redirects (source_url, target_url, status_code, created_at, updated_at)
                    VALUES (?, ?, ?, NOW(), NOW())
                ");
                $st->execute([
                    trim((string)$data['source_url']),
                    trim((string)$data['target_url']),
                    !empty($data['status_code']) ? (int)$data['status_code'] : 301,
                ]);
                return (int)$db->lastInsertId();

            case 'job_alerts':
                $userId = self::resolveUserIdByEmail((string)$data['user_email'], $db, null);
                if (!$userId) {
                    throw new RuntimeException("User '{$data['user_email']}' not found for job alert.");
                }
                $stateId = self::lookupIdByName($db, 'states', $data['state_name'] ?? null);
                $districtId = self::lookupIdByName($db, 'districts', $data['district_name'] ?? null);
                $categoryId = self::lookupIdByName($db, 'job_categories', $data['category_name'] ?? null);
                $st = $db->prepare("
                    INSERT INTO job_alerts
                    (user_id, keywords, state_id, district_id, category_id, job_type, work_type, salary_min, frequency, is_active, cooldown_minutes, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $st->execute([
                    $userId,
                    !empty($data['keywords']) ? trim((string)$data['keywords']) : null,
                    $stateId,
                    $districtId,
                    $categoryId,
                    !empty($data['job_type']) ? strtolower((string)$data['job_type']) : null,
                    !empty($data['work_type']) ? strtolower((string)$data['work_type']) : null,
                    isset($data['salary_min']) && $data['salary_min'] !== '' ? (int)$data['salary_min'] : 0,
                    !empty($data['frequency']) ? strtolower((string)$data['frequency']) : 'daily',
                    isset($data['is_active']) && $data['is_active'] !== '' ? (int)$data['is_active'] : 1,
                    isset($data['cooldown_minutes']) && $data['cooldown_minutes'] !== '' ? (int)$data['cooldown_minutes'] : 60,
                ]);
                return (int)$db->lastInsertId();

            default:
                throw new InvalidArgumentException("Unsupported create entity: {$entity}");
        }
    }

    protected static function updateExtendedRecord(string $entity, int $recordId, array $data, PDO $db, array $allowedFields = []): void {
        $can = static fn(string $f): bool => empty($allowedFields) || in_array($f, $allowedFields, true);
        $set = [];
        $params = [];

        $assign = static function (string $col, mixed $val, string $key) use (&$set, &$params, $can): void {
            if ($can($key) && $val !== null && $val !== '') {
                $set[] = "`{$col}` = ?";
                $params[] = $val;
            }
        };

        switch ($entity) {
            case 'companies':
                foreach (['name', 'legal_name', 'company_type', 'official_email', 'industry', 'website', 'headquarters', 'employee_count', 'city', 'state', 'country', 'pincode', 'description', 'mission', 'culture', 'benefits', 'status'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('founded_year') && isset($data['founded_year']) && $data['founded_year'] !== '') {
                    $set[] = "`founded_year` = ?";
                    $params[] = (int)$data['founded_year'];
                }
                if ($can('is_verified') && isset($data['is_verified']) && $data['is_verified'] !== '') {
                    $set[] = "`is_verified` = ?";
                    $params[] = (int)$data['is_verified'];
                }
                if ($can('is_active') && isset($data['is_active']) && $data['is_active'] !== '') {
                    $set[] = "`is_active` = ?";
                    $params[] = (int)$data['is_active'];
                }
                if ($can('phone') && !empty($data['phone'])) {
                    $set[] = "`phone` = ?";
                    $params[] = \App\Core\Crypto::encryptField((string)$data['phone'], 'companies.phone', false);
                }
                if ($can('address') && !empty($data['address'])) {
                    $set[] = "`address` = ?";
                    $params[] = \App\Core\Crypto::encryptField((string)$data['address'], 'companies.address', false);
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE companies SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'applications':
                foreach (['status', 'recruiter_notes', 'cover_letter', 'rejection_reason'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('offered_salary') && isset($data['offered_salary']) && $data['offered_salary'] !== '') {
                    $set[] = "`offered_salary` = ?";
                    $params[] = (float)$data['offered_salary'];
                }
                if ($can('rating') && isset($data['rating']) && $data['rating'] !== '') {
                    $set[] = "`rating` = ?";
                    $params[] = (int)$data['rating'];
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE job_applications SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'categories':
                $assign('name', $data['name'] ?? null, 'name');
                $assign('icon', $data['icon'] ?? null, 'icon');
                if ($can('sort_order') && isset($data['sort_order']) && $data['sort_order'] !== '') {
                    $set[] = "`sort_order` = ?";
                    $params[] = (int)$data['sort_order'];
                }
                if ($can('is_active') && isset($data['is_active']) && $data['is_active'] !== '') {
                    $set[] = "`is_active` = ?";
                    $params[] = (int)$data['is_active'];
                }
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE job_categories SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'locations':
                $assign('pincode', $data['pincode'] ?? null, 'pincode');
                $assign('name', $data['village_name'] ?? null, 'village_name');
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE villages SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'blogs':
                foreach (['title', 'excerpt', 'content', 'tags', 'image_path', 'status', 'meta_title', 'meta_description'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE blogs SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'blog_categories':
            case 'faq_categories':
                $assign('name', $data['name'] ?? null, 'name');
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE `{$entity}` SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'faqs':
                $assign('answer', $data['answer'] ?? null, 'answer');
                if ($can('sort_order') && isset($data['sort_order']) && $data['sort_order'] !== '') {
                    $set[] = "`sort_order` = ?";
                    $params[] = (int)$data['sort_order'];
                }
                if ($can('is_active') && isset($data['is_active']) && $data['is_active'] !== '') {
                    $set[] = "`is_active` = ?";
                    $params[] = (int)$data['is_active'];
                }
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE faqs SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'pages':
                foreach (['title', 'subtitle', 'version_label', 'content', 'meta_title', 'meta_description', 'status'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('sort_order') && isset($data['sort_order']) && $data['sort_order'] !== '') {
                    $set[] = "`sort_order` = ?";
                    $params[] = (int)$data['sort_order'];
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE pages SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'menus':
                $assign('icon_class', $data['icon_class'] ?? null, 'icon_class');
                $assign('visibility_scope', $data['visibility_scope'] ?? null, 'visibility_scope');
                if ($can('sort_order') && isset($data['sort_order']) && $data['sort_order'] !== '') {
                    $set[] = "`sort_order` = ?";
                    $params[] = (int)$data['sort_order'];
                }
                if ($can('is_active') && isset($data['is_active']) && $data['is_active'] !== '') {
                    $set[] = "`is_active` = ?";
                    $params[] = (int)$data['is_active'];
                }
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE menus SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'plans':
                foreach (['name', 'plan_name', 'description'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('price') && isset($data['price']) && $data['price'] !== '') {
                    $set[] = "`price` = ?";
                    $params[] = (float)$data['price'];
                }
                foreach (['duration_days', 'job_post_limit', 'resume_view_limit', 'featured_jobs', 'urgent_jobs', 'max_team_seats', 'is_popular', 'is_active', 'sort_order'] as $ic) {
                    if ($can($ic) && isset($data[$ic]) && $data[$ic] !== '') {
                        $set[] = "`{$ic}` = ?";
                        $params[] = (int)$data[$ic];
                    }
                }
                if ($can('features') && isset($data['features']) && $data['features'] !== '') {
                    $set[] = "`features` = ?";
                    $params[] = self::encodeFeaturesValue($data['features']);
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE subscription_plans SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'email_templates':
                foreach (['template_key', 'name', 'subject', 'body'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('variables') && isset($data['variables']) && $data['variables'] !== '') {
                    $set[] = "`variables` = ?";
                    $params[] = self::encodeFeaturesValue($data['variables']);
                }
                if ($can('is_active') && isset($data['is_active']) && $data['is_active'] !== '') {
                    $set[] = "`is_active` = ?";
                    $params[] = (int)$data['is_active'];
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE email_templates SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'seo_page_metadata':
                foreach (['page_title', 'page_type', 'seo_title', 'meta_description', 'focus_keyword', 'secondary_keywords', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image', 'twitter_card', 'twitter_title', 'twitter_description', 'twitter_image'] as $c) {
                    $assign($c, $data[$c] ?? null, $c);
                }
                if ($can('is_indexed') && isset($data['is_indexed']) && $data['is_indexed'] !== '') {
                    $set[] = "`is_indexed` = ?";
                    $params[] = (int)$data['is_indexed'];
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE seo_page_metadata SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'redirects':
                $assign('target_url', $data['target_url'] ?? null, 'target_url');
                if ($can('status_code') && !empty($data['status_code'])) {
                    $set[] = "`status_code` = ?";
                    $params[] = (int)$data['status_code'];
                }
                if (!empty($set)) {
                    $set[] = "`updated_at` = NOW()";
                    $params[] = $recordId;
                    $db->prepare("UPDATE redirects SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;

            case 'job_alerts':
                $assign('keywords', $data['keywords'] ?? null, 'keywords');
                $assign('job_type', $data['job_type'] ?? null, 'job_type');
                $assign('work_type', $data['work_type'] ?? null, 'work_type');
                $assign('frequency', $data['frequency'] ?? null, 'frequency');
                foreach (['salary_min', 'is_active', 'cooldown_minutes'] as $ic) {
                    if ($can($ic) && isset($data[$ic]) && $data[$ic] !== '') {
                        $set[] = "`{$ic}` = ?";
                        $params[] = (int)$data[$ic];
                    }
                }
                if (!empty($set)) {
                    $params[] = $recordId;
                    $db->prepare("UPDATE job_alerts SET " . implode(', ', $set) . " WHERE id = ?")->execute($params);
                }
                break;
        }
    }

    protected static function restoreExtendedRecord(string $entity, int $recordId, array $snapshot, PDO $db): void {
        if (empty($snapshot)) {
            return;
        }
        $def = self::ENTITY_CATALOG[$entity] ?? null;
        if (!$def || empty($def['table']) || !empty($def['export_only'])) {
            return;
        }
        $table = $def['table'];
        $allowedCols = array_diff(array_keys($snapshot), ['id', 'created_at']);
        if (empty($allowedCols)) {
            return;
        }
        $sets = [];
        $params = [];
        foreach ($allowedCols as $col) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', (string)$col)) {
                continue;
            }
            $sets[] = "`{$col}` = ?";
            $params[] = $snapshot[$col];
        }
        if (empty($sets)) {
            return;
        }
        $params[] = $recordId;
        $db->prepare("UPDATE `{$table}` SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
    }

    /**
     * Atomically remove created record (and any orphaned auto-created parent nodes) during full batch Revert.
     */
    protected static function deleteCreatedEntityRecord(string $entity, int $recordId, array $meta, PDO $db): void {
        if ($recordId <= 0) {
            return;
        }
        switch ($entity) {
            case 'jobs':
                $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$recordId]);
                if (!empty($meta['_auto_recruiter_id'])) {
                    $rid = (int)$meta['_auto_recruiter_id'];
                    $cnt = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id = {$rid}")->fetchColumn();
                    if ($cnt === 0) {
                        $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$rid]);
                        $db->prepare("DELETE FROM users WHERE id = ? AND role = 'recruiter'")->execute([$rid]);
                    }
                }
                if (!empty($meta['_auto_company_id'])) {
                    self::deleteCompanyIfOrphan($db, (int)$meta['_auto_company_id']);
                }
                break;

            case 'recruiters':
                $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$recordId]);
                $db->prepare("DELETE FROM users WHERE id = ? AND role = 'recruiter'")->execute([$recordId]);
                if (!empty($meta['_auto_company_id'])) {
                    self::deleteCompanyIfOrphan($db, (int)$meta['_auto_company_id']);
                }
                break;

            case 'users':
                $db->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'")->execute([$recordId]);
                break;

            case 'companies':
                self::deleteCompanyIfOrphan($db, $recordId);
                break;

            case 'applications':
                $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$recordId]);
                break;

            case 'categories':
                $db->prepare("DELETE FROM job_categories WHERE id = ?")->execute([$recordId]);
                break;

            case 'locations':
                $db->prepare("DELETE FROM villages WHERE id = ?")->execute([$recordId]);
                $cascade = [
                    ['_auto_taluka_id', 'talukas', 'villages', 'taluka_id'],
                    ['_auto_district_id', 'districts', 'talukas', 'district_id'],
                    ['_auto_state_id', 'states', 'districts', 'state_id'],
                    ['_auto_country_id', 'countries', 'states', 'country_id'],
                ];
                foreach ($cascade as [$mKey, $table, $childTbl, $fkCol]) {
                    if (!empty($meta[$mKey])) {
                        $nid = (int)$meta[$mKey];
                        $cnt = (int)$db->query("SELECT COUNT(*) FROM `{$childTbl}` WHERE `{$fkCol}` = {$nid}")->fetchColumn();
                        if ($cnt === 0) {
                            $db->prepare("DELETE FROM `{$table}` WHERE id = ?")->execute([$nid]);
                        }
                    }
                }
                break;

            case 'blogs':
                $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$recordId]);
                if (!empty($meta['_auto_blog_cat_id'])) {
                    $cid = (int)$meta['_auto_blog_cat_id'];
                    if ((int)$db->query("SELECT COUNT(*) FROM blogs WHERE category_id = {$cid}")->fetchColumn() === 0) {
                        $db->prepare("DELETE FROM blog_categories WHERE id = ?")->execute([$cid]);
                    }
                }
                break;

            case 'faqs':
                $db->prepare("DELETE FROM faqs WHERE id = ?")->execute([$recordId]);
                if (!empty($meta['_auto_faq_cat_id'])) {
                    $cid = (int)$meta['_auto_faq_cat_id'];
                    if ((int)$db->query("SELECT COUNT(*) FROM faqs WHERE category_id = {$cid}")->fetchColumn() === 0) {
                        $db->prepare("DELETE FROM faq_categories WHERE id = ?")->execute([$cid]);
                    }
                }
                break;

            case 'blog_categories':
            case 'faq_categories':
            case 'pages':
            case 'menus':
            case 'email_templates':
            case 'seo_page_metadata':
            case 'redirects':
            case 'job_alerts':
                $table = $entity;
                $db->prepare("DELETE FROM `{$table}` WHERE id = ?")->execute([$recordId]);
                break;

            case 'plans':
                $db->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$recordId]);
                break;
        }
    }

    /**
     * Build safe, PII-minimized streaming export SQL + parameters for extended entities.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected static function buildExtendedExportQuery(string $entity, array $filters = []): array {
        $where = [];
        $params = [];
        $statusFilter = trim((string)($filters['status'] ?? ''));

        switch ($entity) {
            case 'companies':
                $where[] = 'c.deleted_at IS NULL';
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'c.status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT c.id, c.name, c.legal_name, c.company_type, c.slug, c.official_email, c.phone, c.industry,
                               c.website, c.headquarters, c.employee_count, c.founded_year, c.city, c.state, c.country,
                               c.address, c.pincode, c.description, c.mission, c.culture, c.benefits,
                               c.is_verified, c.status, c.is_active, c.created_at
                        FROM companies c";
                break;

            case 'applications':
                $where[] = 'a.deleted_at IS NULL';
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'a.status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT j.slug AS job_slug, j.external_id AS job_external_id, j.title AS job_title,
                               COALESCE(c.name, '') AS company_name, u.email AS jobseeker_email,
                               a.status, a.recruiter_notes, a.rating, a.offered_salary, a.cover_letter,
                               a.rejection_reason, a.applied_at
                        FROM job_applications a
                        LEFT JOIN jobs j ON j.id = a.job_id
                        LEFT JOIN companies c ON c.id = j.company_id
                        LEFT JOIN users u ON u.id = a.jobseeker_id";
                break;

            case 'categories':
                $sql = "SELECT jc.name, jc.slug, COALESCE(p.slug, '') AS parent_slug, jc.icon, jc.sort_order, jc.is_active
                        FROM job_categories jc
                        LEFT JOIN job_categories p ON p.id = jc.parent_id";
                break;

            case 'locations':
                $sql = "SELECT c.name AS country_name, s.name AS state_name, d.name AS district_name,
                               t.name AS taluka_name, v.name AS village_name, v.pincode
                        FROM villages v
                        JOIN talukas t ON t.id = v.taluka_id
                        JOIN districts d ON d.id = t.district_id
                        JOIN states s ON s.id = d.state_id
                        JOIN countries c ON c.id = s.country_id";
                break;

            case 'blogs':
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'b.status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT b.title, b.slug, COALESCE(bc.name, '') AS category_name, b.excerpt, b.content, b.tags,
                               b.image_path, COALESCE(u.email, '') AS author_email, b.status, b.meta_title, b.meta_description
                        FROM blogs b
                        LEFT JOIN blog_categories bc ON bc.id = b.category_id
                        LEFT JOIN users u ON u.id = b.author_id";
                break;

            case 'blog_categories':
                $sql = "SELECT name, slug FROM blog_categories";
                break;

            case 'faqs':
                $sql = "SELECT f.question, f.answer, COALESCE(fc.name, '') AS category_name, f.sort_order, f.is_active
                        FROM faqs f
                        LEFT JOIN faq_categories fc ON fc.id = f.category_id";
                break;

            case 'faq_categories':
                $sql = "SELECT name, slug FROM faq_categories";
                break;

            case 'pages':
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT title, slug, subtitle, version_label, content, meta_title, meta_description, status, sort_order FROM pages";
                break;

            case 'menus':
                $sql = "SELECT menu_group, label, link_path, icon_class, sort_order, is_active, visibility_scope FROM menus";
                break;

            case 'plans':
                $where[] = 'deleted_at IS NULL';
                $sql = "SELECT name, slug, plan_name, description, price, duration_days, job_post_limit, resume_view_limit,
                               featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order
                        FROM subscription_plans";
                break;

            case 'email_templates':
                $sql = "SELECT template_key, slug, name, subject, body, variables, is_active FROM email_templates";
                break;

            case 'seo_page_metadata':
                $sql = "SELECT page_url, page_title, page_type, seo_title, meta_description, focus_keyword, secondary_keywords,
                               canonical_url, meta_robots, og_title, og_description, og_image, twitter_card,
                               twitter_title, twitter_description, twitter_image, is_indexed
                        FROM seo_page_metadata";
                break;

            case 'redirects':
                $sql = "SELECT source_url, target_url, status_code FROM redirects";
                break;

            case 'job_alerts':
                $sql = "SELECT u.email AS user_email, a.keywords, COALESCE(s.name, '') AS state_name,
                               COALESCE(d.name, '') AS district_name, COALESCE(jc.name, '') AS category_name,
                               a.job_type, a.work_type, a.salary_min, a.frequency, a.is_active, a.cooldown_minutes
                        FROM job_alerts a
                        JOIN users u ON u.id = a.user_id
                        LEFT JOIN states s ON s.id = a.state_id
                        LEFT JOIN districts d ON d.id = a.district_id
                        LEFT JOIN job_categories jc ON jc.id = a.category_id";
                break;

            case 'contact_messages':
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT id, name, email, phone, subject, message, status, ticket_type, priority,
                               admin_reply, resolution_notes, replied_at, created_at
                        FROM contact_messages";
                break;

            case 'reports':
                if ($statusFilter !== '' && $statusFilter !== 'all') {
                    $where[] = 'fr.status = ?';
                    $params[] = $statusFilter;
                }
                $sql = "SELECT fr.id, fr.report_reference, COALESCE(rep.email, '') AS reporter_email,
                               fr.target_type, fr.target_id, COALESCE(ru.email, '') AS reported_user_email,
                               COALESCE(rc.name, '') AS reported_company_name, COALESCE(rj.title, '') AS reported_job_title,
                               fr.category, fr.description, fr.status, fr.action_taken, fr.enforcement_scope,
                               fr.admin_notes, fr.appeal_notes, fr.is_appealed, fr.resolved_at, fr.created_at
                        FROM fraud_reports fr
                        LEFT JOIN users rep ON rep.id = fr.reporter_id
                        LEFT JOIN users ru ON ru.id = fr.reported_user_id
                        LEFT JOIN companies rc ON rc.id = fr.reported_company_id
                        LEFT JOIN jobs rj ON rj.id = fr.reported_job_id";
                break;

            default:
                throw new InvalidArgumentException("Unsupported export entity: {$entity}");
        }

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $orderCol = match ($entity) {
            'companies' => 'c.id ASC',
            'applications' => 'a.id ASC',
            'categories' => 'jc.sort_order ASC, jc.id ASC',
            'locations' => 'v.id ASC',
            'blogs' => 'b.id ASC',
            'faqs' => 'f.sort_order ASC, f.id ASC',
            'menus' => 'menu_group ASC, sort_order ASC, id ASC',
            'plans' => 'sort_order ASC, id ASC',
            'job_alerts' => 'a.id ASC',
            'reports' => 'fr.id ASC',
            default => 'id ASC',
        };
        $sql .= ' ORDER BY ' . $orderCol;

        return [$sql, $params];
    }

    /**
     * Decrypt authorized fields & strip any secret keys before serialization.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    protected static function formatExtendedExportRow(string $entity, array $row): array {
        if ($entity === 'companies') {
            $row = \App\Core\Crypto::decryptRow($row, [
                'phone' => 'companies.phone',
                'address' => 'companies.address',
            ], false) ?? $row;
        } elseif ($entity === 'contact_messages') {
            $row = \App\Core\Crypto::decryptRow($row, [
                'phone' => 'contact_messages.phone',
            ], false) ?? $row;
        }
        return \App\Core\Crypto::stripSensitiveExportFields($row);
    }

    // -------------------------------------------------------------------------
    // Internal Entity Resolution Helpers
    // -------------------------------------------------------------------------

    private static function locationCompositeKey(array $r): string {
        $country = mb_strtolower(trim((string)($r['country_name'] ?? 'India')) ?: 'India', 'UTF-8');
        $state = mb_strtolower(trim((string)($r['state_name'] ?? '')), 'UTF-8');
        $district = mb_strtolower(trim((string)($r['district_name'] ?? '')), 'UTF-8');
        $taluka = mb_strtolower(trim((string)($r['taluka_name'] ?? '')) ?: $district, 'UTF-8');
        $pin = strtolower(trim((string)($r['pincode'] ?? '')));
        $villageRaw = trim((string)($r['village_name'] ?? ''));
        $village = mb_strtolower($villageRaw !== '' ? $villageRaw : ($pin !== '' ? 'Pincode ' . $pin : $taluka), 'UTF-8');
        return "{$country}|{$state}|{$district}|{$taluka}|{$village}|{$pin}";
    }

    private static function resolveApplicationJobId(array $data, PDO $db, ?array $prefetch): ?int {
        if (!empty($data['job_id']) && ctype_digit((string)$data['job_id'])) {
            $jid = (int)$data['job_id'];
            $st = $db->prepare("SELECT id FROM jobs WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$jid]);
            if ($st->fetchColumn()) return $jid;
        }
        if (!empty($data['job_external_id'])) {
            $ext = trim((string)$data['job_external_id']);
            if ($prefetch !== null && isset($prefetch['jobs_by_ext'][$ext])) {
                return (int)$prefetch['jobs_by_ext'][$ext]['id'];
            }
            $st = $db->prepare("SELECT id FROM jobs WHERE deleted_at IS NULL AND external_id = ? LIMIT 1");
            $st->execute([$ext]);
            if ($id = $st->fetchColumn()) return (int)$id;
        }
        if (!empty($data['job_slug'])) {
            $sl = trim((string)$data['job_slug']);
            if ($prefetch !== null && isset($prefetch['jobs_by_slug'][$sl])) {
                return (int)$prefetch['jobs_by_slug'][$sl]['id'];
            }
            $st = $db->prepare("SELECT id FROM jobs WHERE deleted_at IS NULL AND slug = ? LIMIT 1");
            $st->execute([$sl]);
            if ($id = $st->fetchColumn()) return (int)$id;
        }
        if (!empty($data['job_title']) && !empty($data['company_name'])) {
            $compName = mb_strtolower(trim((string)$data['company_name']), 'UTF-8');
            $compId = null;
            if ($prefetch !== null && isset($prefetch['companies_by_name'][$compName])) {
                $compId = (int)$prefetch['companies_by_name'][$compName]['id'];
            } else {
                $cst = $db->prepare("SELECT id FROM companies WHERE deleted_at IS NULL AND name = ? LIMIT 1");
                $cst->execute([trim((string)$data['company_name'])]);
                $cVal = $cst->fetchColumn();
                $compId = $cVal ? (int)$cVal : null;
            }
            if ($compId) {
                $key = $compId . '|' . mb_strtolower(trim((string)$data['job_title']), 'UTF-8');
                if ($prefetch !== null && isset($prefetch['jobs_by_comp_title'][$key])) {
                    return (int)$prefetch['jobs_by_comp_title'][$key]['id'];
                }
                $jst = $db->prepare("SELECT id FROM jobs WHERE deleted_at IS NULL AND company_id = ? AND title = ? LIMIT 1");
                $jst->execute([$compId, trim((string)$data['job_title'])]);
                if ($id = $jst->fetchColumn()) return (int)$id;
            }
        }
        return null;
    }

    private static function resolveUserIdByEmail(string $email, PDO $db, ?array $prefetch): ?int {
        $em = strtolower(trim($email));
        if ($em === '') return null;
        if ($prefetch !== null && isset($prefetch['users_by_email'][$em])) {
            return (int)$prefetch['users_by_email'][$em]['id'];
        }
        $st = $db->prepare("SELECT id FROM users WHERE deleted_at IS NULL AND email = ? LIMIT 1");
        $st->execute([$em]);
        $id = $st->fetchColumn();
        return $id ? (int)$id : null;
    }

    private static function resolveOrInsertGeoNode(
        PDO $db,
        array &$runtimeCache,
        string $table,
        array $cols,
        array &$createdMeta,
        string $metaKey
    ): int {
        $cacheKey = $table . ':' . implode('|', array_map(static fn($v) => mb_strtolower((string)$v, 'UTF-8'), $cols));
        if (isset($runtimeCache[$cacheKey])) {
            return $runtimeCache[$cacheKey];
        }
        $whereParts = [];
        $params = [];
        foreach ($cols as $col => $val) {
            $whereParts[] = "`{$col}` = ?";
            $params[] = $val;
        }
        $st = $db->prepare("SELECT id FROM `{$table}` WHERE " . implode(' AND ', $whereParts) . " LIMIT 1");
        $st->execute($params);
        $existing = $st->fetchColumn();
        if ($existing) {
            $id = (int)$existing;
            $runtimeCache[$cacheKey] = $id;
            return $id;
        }
        $colNames = array_map(static fn($k) => "`{$k}`", array_keys($cols));
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $ins = $db->prepare("INSERT INTO `{$table}` (" . implode(', ', $colNames) . ") VALUES ({$placeholders})");
        $ins->execute(array_values($cols));
        $id = (int)$db->lastInsertId();
        $createdMeta[$metaKey] = $id;
        $runtimeCache[$cacheKey] = $id;
        return $id;
    }

    /**
     * @return array{0: int, 1: bool} [categoryId, wasCreated]
     */
    private static function resolveOrCreateNamedCategory(PDO $db, string $table, string $name, string $prefix, array &$runtimeCache): array {
        $ck = $table . ':' . mb_strtolower($name, 'UTF-8');
        if (isset($runtimeCache[$ck])) {
            return [$runtimeCache[$ck], false];
        }
        $st = $db->prepare("SELECT id FROM `{$table}` WHERE name = ? LIMIT 1");
        $st->execute([$name]);
        $id = $st->fetchColumn();
        if ($id) {
            $runtimeCache[$ck] = (int)$id;
            return [(int)$id, false];
        }
        $slug = self::synthesizeUniqueSlug($db, $table, $name, $prefix);
        $ins = $db->prepare("INSERT INTO `{$table}` (name, slug, created_at) VALUES (?, ?, NOW())");
        $ins->execute([$name, $slug]);
        $newId = (int)$db->lastInsertId();
        $runtimeCache[$ck] = $newId;
        return [$newId, true];
    }

    private static function lookupIdByName(PDO $db, string $table, ?string $name): ?int {
        $n = trim((string)($name ?? ''));
        if ($n === '') return null;
        $st = $db->prepare("SELECT id FROM `{$table}` WHERE name = ? LIMIT 1");
        $st->execute([$n]);
        $id = $st->fetchColumn();
        return $id ? (int)$id : null;
    }

    private static function encodeFeaturesValue(mixed $val): ?string {
        if ($val === null || trim((string)$val) === '') {
            return null;
        }
        if (is_array($val)) {
            return json_encode(array_values($val), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
        }
        $str = trim((string)$val);
        if ((str_starts_with($str, '[') && str_ends_with($str, ']')) || (str_starts_with($str, '{') && str_ends_with($str, '}'))) {
            if (json_decode($str) !== null) {
                return $str;
            }
        }
        $sep = str_contains($str, '|') ? '|' : ',';
        $items = array_values(array_filter(array_map('trim', explode($sep, $str)), static fn($v) => $v !== ''));
        return json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    private static function deleteCompanyIfOrphan(PDO $db, int $cid): void {
        if ($cid <= 0) return;
        $jobsCnt = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE company_id = {$cid}")->fetchColumn();
        $rpCnt = (int)$db->query("SELECT COUNT(*) FROM recruiter_profiles WHERE company_id = {$cid}")->fetchColumn();
        if ($jobsCnt === 0 && $rpCnt === 0) {
            try {
                $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$cid]);
            } catch (\Throwable $e) {
                // Keep company intact if another FK references it concurrently
                \App\Core\ErrorHandler::logWarningThrowable($e, 'ExtendedPersistenceTrait::deleteCompanyIfOrphan skipped FK-referenced company');
            }
        }
    }
}
