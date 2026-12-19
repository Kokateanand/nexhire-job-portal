<?php
/**
 * NexHire - Top Route / Page Transition Progress Bar & Loading Skeletons
 */
if (!function_exists('renderJobCardSkeletons')) {
    function renderJobCardSkeletons(int $count = 3): string {
        $out = '<div class="jobs-skeleton-container" aria-hidden="true">';
        for ($i = 0; $i < $count; $i++) {
            $out .= '<div class="skeleton-card">
                <div class="skeleton-header">
                    <div class="skeleton-avatar skeleton"></div>
                    <div class="skeleton-title-group">
                        <div class="skeleton-title skeleton"></div>
                        <div class="skeleton-subtitle skeleton"></div>
                    </div>
                </div>
                <div class="skeleton-body">
                    <div class="skeleton-line skeleton"></div>
                    <div class="skeleton-line short skeleton"></div>
                </div>
                <div class="skeleton-badges">
                    <div class="skeleton-badge skeleton"></div>
                    <div class="skeleton-badge skeleton"></div>
                    <div class="skeleton-badge skeleton"></div>
                </div>
                <div class="skeleton-footer">
                    <div class="skeleton-line skeleton nh-mw-100"></div>
                    <div class="skeleton-btn skeleton"></div>
                </div>
            </div>';
        }
        $out .= '</div>';
        return $out;
    }
}
?>
<!-- NexHire Top Page Loading Progress Bar -->
<div id="pageLoadingBar" class="page-loading-bar" role="progressbar" aria-hidden="true" aria-valuemin="0" aria-valuemax="100"></div>
