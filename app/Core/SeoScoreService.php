<?php
/**
 * NexHire - On-Page SEO Analysis & Scoring Engine
 * Analyzes metadata, titles, descriptions, focus keywords, robots directives,
 * OpenGraph attributes, content length, and returns an actionable 0-100 SEO score.
 */

class SeoScoreService {

    /**
     * Analyze a page's SEO metadata and content
     * 
     * @param array $data Page SEO fields (seo_title, meta_description, focus_keyword, canonical_url, meta_robots, og_title, og_image, content, etc.)
     * @return array Analysis report with score, grade, checks, warnings, and recommendations
     */
    public static function analyze(array $data): array {
        $score = 0;
        $maxScore = 100;
        $passed = [];
        $failed = [];
        $warnings = [];
        $recommendations = [];

        $title = trim($data['seo_title'] ?? $data['page_title'] ?? '');
        $desc = trim($data['meta_description'] ?? '');
        $keyword = trim($data['focus_keyword'] ?? '');
        $canonical = trim($data['canonical_url'] ?? '');
        $robots = trim($data['meta_robots'] ?? 'index, follow');
        $ogTitle = trim($data['og_title'] ?? '');
        $ogImage = trim($data['og_image'] ?? '');
        $content = trim($data['content'] ?? '');

        // 1. Meta Title Presence (15 Points)
        if (!empty($title)) {
            $score += 10;
            $titleLen = mb_strlen($title);
            if ($titleLen >= 40 && $titleLen <= 65) {
                $score += 5;
                $passed[] = [
                    'check' => 'Title Length Optimal',
                    'points' => 15,
                    'message' => "Page title length is perfect ({$titleLen} characters, optimal range: 40-65)."
                ];
            } elseif ($titleLen < 40) {
                $warnings[] = [
                    'check' => 'Title Too Short',
                    'message' => "Page title is {$titleLen} characters. Aim for at least 45-60 characters for maximum SERP presence."
                ];
                $recommendations[] = "Expand the title with high-intent keywords or brand identity.";
            } else {
                $warnings[] = [
                    'check' => 'Title Too Long',
                    'message' => "Page title is {$titleLen} characters. Google may truncate titles longer than 65 characters."
                ];
                $recommendations[] = "Shorten the title to under 60 characters to prevent SERP truncation.";
            }
        } else {
            $failed[] = [
                'check' => 'Missing Meta Title',
                'severity' => 'Critical',
                'deduction' => 15,
                'message' => 'Page is missing a meta title. Search engines require a clear title tag.'
            ];
            $recommendations[] = "Add a compelling title between 50 and 60 characters.";
        }

        // 2. Meta Description Presence & Length (15 Points)
        if (!empty($desc)) {
            $score += 10;
            $descLen = mb_strlen($desc);
            if ($descLen >= 120 && $descLen <= 165) {
                $score += 5;
                $passed[] = [
                    'check' => 'Meta Description Optimal',
                    'points' => 15,
                    'message' => "Meta description length is ideal ({$descLen} characters, optimal range: 120-165)."
                ];
            } elseif ($descLen < 120) {
                $warnings[] = [
                    'check' => 'Meta Description Short',
                    'message' => "Meta description is {$descLen} characters. We recommend between 130 and 160 characters."
                ];
                $recommendations[] = "Provide a more descriptive summary with key value propositions and a call to action.";
            } else {
                $warnings[] = [
                    'check' => 'Meta Description Too Long',
                    'message' => "Meta description is {$descLen} characters. Search engines typically display up to 160 characters."
                ];
                $recommendations[] = "Trim description to under 160 characters.";
            }
        } else {
            $failed[] = [
                'check' => 'Missing Meta Description',
                'severity' => 'Critical',
                'deduction' => 15,
                'message' => 'Page is missing a meta description. Search engines will generate an arbitrary snippet.'
            ];
            $recommendations[] = "Write a clear meta description (130-160 characters) summarizing page intent.";
        }

        // 3. Focus Keyword Analysis (20 Points)
        if (!empty($keyword)) {
            $score += 5;
            $kwLower = mb_strtolower($keyword);

            // In Title
            if (str_contains(mb_strtolower($title), $kwLower)) {
                $score += 8;
                $passed[] = [
                    'check' => 'Keyword in Title',
                    'points' => 8,
                    'message' => "Focus keyword '{$keyword}' appears inside the page title."
                ];
            } else {
                $warnings[] = [
                    'check' => 'Keyword Missing in Title',
                    'message' => "Focus keyword '{$keyword}' does not appear in the SEO title."
                ];
                $recommendations[] = "Place focus keyword near the beginning of your SEO title.";
            }

            // In Meta Description
            if (str_contains(mb_strtolower($desc), $kwLower)) {
                $score += 7;
                $passed[] = [
                    'check' => 'Keyword in Description',
                    'points' => 7,
                    'message' => "Focus keyword '{$keyword}' appears in the meta description."
                ];
            } else {
                $warnings[] = [
                    'check' => 'Keyword Missing in Description',
                    'message' => "Focus keyword '{$keyword}' does not appear in the meta description."
                ];
                $recommendations[] = "Include your focus keyword naturally in the meta description.";
            }
        } else {
            $failed[] = [
                'check' => 'No Focus Keyword Defined',
                'severity' => 'Medium',
                'deduction' => 20,
                'message' => 'No focus keyword target is defined for this page.'
            ];
            $recommendations[] = "Define a primary focus keyword representing the main search intent of this page.";
        }

        // 4. Indexability & Meta Robots (15 Points)
        if (str_contains(strtolower($robots), 'noindex')) {
            $warnings[] = [
                'check' => 'Page Set to Noindex',
                'message' => 'This page is configured with "noindex". Search engines will deliberately exclude it from search results.'
            ];
        } else {
            $score += 15;
            $passed[] = [
                'check' => 'Indexable Directives',
                'points' => 15,
                'message' => 'Page meta robots allow search engine crawling and indexing (index, follow).'
            ];
        }

        // 5. Canonical URL Configuration (15 Points)
        if (!empty($canonical) || !empty($data['page_url'])) {
            $score += 15;
            $passed[] = [
                'check' => 'Canonical URL Assigned',
                'points' => 15,
                'message' => 'Canonical URL is properly declared, protecting against duplicate parameter penalties.'
            ];
        } else {
            $failed[] = [
                'check' => 'Missing Canonical URL',
                'severity' => 'High',
                'deduction' => 15,
                'message' => 'No canonical URL assigned. Duplicate URLs may split PageRank.'
            ];
            $recommendations[] = "Assign an authoritative canonical URL.";
        }

        // 6. Social Media & OpenGraph Sharing (20 Points)
        $ogScore = 0;
        if (!empty($ogTitle) || !empty($title)) $ogScore += 10;
        if (!empty($ogImage)) $ogScore += 10;
        $score += $ogScore;

        if ($ogScore === 20) {
            $passed[] = [
                'check' => 'Social Sharing (OpenGraph) Configured',
                'points' => 20,
                'message' => 'Social share title and preview image are both defined.'
            ];
        } else {
            $warnings[] = [
                'check' => 'Incomplete OpenGraph Tags',
                'message' => 'Social share preview image or title is missing.'
            ];
            $recommendations[] = "Upload a high-resolution 1200x630 social share banner (og:image).";
        }

        // Final Score normalizer
        $finalScore = max(0, min(100, $score));

        $grade = match(true) {
            $finalScore >= 90 => 'A',
            $finalScore >= 75 => 'B',
            $finalScore >= 60 => 'C',
            $finalScore >= 40 => 'D',
            default => 'F'
        };

        return [
            'score' => $finalScore,
            'grade' => $grade,
            'status' => $finalScore >= 75 ? 'Good' : ($finalScore >= 50 ? 'Needs Improvement' : 'Poor'),
            'passed_checks' => $passed,
            'failed_checks' => $failed,
            'warnings' => $warnings,
            'recommendations' => $recommendations
        ];
    }
}
