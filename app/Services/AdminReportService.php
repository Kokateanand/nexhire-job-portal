<?php
namespace App\Services;

/**
 * NexHire - Admin Report & Analytics Service
 * Handles data aggregation, financial math, chart percentage normalizations,
 * and presentation modeling outside of views.
 */
class AdminReportService {
    /**
     * Process raw monthly user registration rows into presentation-ready chart columns.
     *
     * @param array $monthlyData
     * @return array
     */
    public static function prepareGrowthChartData(array $monthlyData): array {
        if (empty($monthlyData)) {
            return ['has_data' => false, 'columns' => []];
        }

        $months = [];
        $maxCount = 1;

        foreach ($monthlyData as $row) {
            $m = $row['month'] ?? '';
            $r = $row['role'] ?? 'jobseeker';
            $c = (int) ($row['cnt'] ?? 0);

            if (!isset($months[$m])) {
                $months[$m] = ['jobseeker' => 0, 'recruiter' => 0, 'admin' => 0];
            }
            $months[$m][$r] = $c;
            $tot = array_sum($months[$m]);
            if ($tot > $maxCount) {
                $maxCount = $tot;
            }
        }

        $columns = [];
        foreach (array_slice($months, -8) as $monthName => $roles) {
            $seekerVal = $roles['jobseeker'];
            $recruiterVal = $roles['recruiter'];
            $totalVal = $seekerVal + $recruiterVal;
            $totalPct = ($totalVal / $maxCount) * 100;
            $denominator = $totalVal > 0 ? $totalVal : 1;

            $columns[] = [
                'month_name'    => $monthName,
                'month_label'   => date('M y', strtotime($monthName . '-01')),
                'seeker_val'    => $seekerVal,
                'recruiter_val' => $recruiterVal,
                'total_val'     => $totalVal,
                'total_pct'     => round($totalPct, 1),
                'seeker_pct'    => round(($seekerVal / $denominator) * 100, 1),
                'recruiter_pct' => round(($recruiterVal / $denominator) * 100, 1),
                'tooltip'       => "{$monthName}: {$totalVal} registrations",
            ];
        }

        return [
            'has_data' => !empty($columns),
            'columns'  => $columns,
        ];
    }

    /**
     * Computes percentage shares for subscriber interest categories.
     *
     * @param array $categorySubscribers
     * @return array
     */
    public static function prepareCategorySubscribers(array $categorySubscribers): array {
        if (empty($categorySubscribers)) {
            return [];
        }

        $totalSubs = (int) array_sum(array_column($categorySubscribers, 'cnt'));
        $enriched = [];

        foreach ($categorySubscribers as $cs) {
            $cnt = (int) ($cs['cnt'] ?? 0);
            $pct = $totalSubs > 0 ? round(($cnt / $totalSubs) * 100, 1) : 0.0;
            $enriched[] = [
                'category_name' => $cs['category_name'] ?? 'General',
                'cnt'           => $cnt,
                'percentage'    => $pct,
            ];
        }

        return $enriched;
    }

    /**
     * Enriches hiring report trends and candidate records with display dates and currencies.
     *
     * @param array $stats
     * @param array $topCompanies
     * @param array $monthlyTrend
     * @param array $records
     * @return array
     */
    public static function prepareHiringReportsViewModel(
        array $stats,
        array $topCompanies,
        array $monthlyTrend,
        array $records
    ): array {
        $avgSalary = (float) ($stats['avg_salary'] ?? 0.00);
        $formattedStats = [
            'total_hires'          => (int) ($stats['total_hires'] ?? 0),
            'totalHires'           => (int) ($stats['total_hires'] ?? 0),
            'total_joined'         => (int) ($stats['total_joined'] ?? 0),
            'totalJoined'          => (int) ($stats['total_joined'] ?? 0),
            'last_30_days'         => (int) ($stats['last_30_days'] ?? 0),
            'last30Days'           => (int) ($stats['last_30_days'] ?? 0),
            'last_90_days'         => (int) ($stats['last_90_days'] ?? 0),
            'last90Days'           => (int) ($stats['last_90_days'] ?? 0),
            'avg_salary'           => $avgSalary,
            'avgSalary'            => $avgSalary,
            'formatted_avg_salary' => $avgSalary > 0 ? (function_exists('formatCurrency') ? formatCurrency($avgSalary, 0) : ('₹' . number_format($avgSalary, 0))) : '—',
            'formattedAvgSalary'   => $avgSalary > 0 ? (function_exists('formatCurrency') ? formatCurrency($avgSalary, 0) : ('₹' . number_format($avgSalary, 0))) : '—',
        ];

        $formattedTrend = [];
        foreach ($monthlyTrend as $m) {
            $monthStr = $m['month'] ?? '';
            $formattedTrend[] = [
                'month'       => $monthStr,
                'month_raw'   => $monthStr,
                'month_label' => !empty($monthStr) ? date('M Y', strtotime($monthStr . '-01')) : '',
                'count'       => (int) ($m['count'] ?? 0),
            ];
        }

        $formattedRecords = [];
        foreach ($records as $r) {
            $status = $r['status'] ?? 'hired';
            $badgeClass = match($status) {
                'joined'     => 'badge-success',
                'terminated' => 'badge-danger',
                'resigned'   => 'badge-secondary',
                'hired'      => 'badge-warning',
                default      => 'badge-info',
            };

            $formattedRecords[] = array_merge($r, [
                'id'                   => (int) ($r['id'] ?? 0),
                'candidate_name'       => $r['candidate_name'] ?? 'Unknown',
                'candidate_email'      => $r['candidate_email'] ?? '',
                'company_name'         => $r['company_name'] ?? 'Unknown Company',
                'job_title'            => $r['job_title'] ?? 'Listing',
                'applied_date_label'   => !empty($r['applied_date']) ? (function_exists('formatDate') ? formatDate((string)$r['applied_date']) : date('d M Y', strtotime($r['applied_date']))) : '—',
                'hired_date_label'     => !empty($r['hired_date']) ? (function_exists('formatDate') ? formatDate((string)$r['hired_date']) : date('d M Y', strtotime($r['hired_date']))) : '—',
                'joined_date_label'    => !empty($r['joined_date']) ? (function_exists('formatDate') ? formatDate((string)$r['joined_date']) : date('d M Y', strtotime($r['joined_date']))) : null,
                'offered_salary_label' => !empty($r['offered_salary']) ? (function_exists('formatCurrency') ? formatCurrency((float)$r['offered_salary'], 0) : ('₹' . number_format((float)$r['offered_salary'], 0))) : '—',
                'status'               => $status,
                'status_badge_class'   => $badgeClass,
            ]);
        }

        return [
            'stats'         => $formattedStats,
            'top_companies' => $topCompanies,
            'topCompanies'  => $topCompanies,
            'monthly_trend' => $formattedTrend,
            'monthlyTrend'  => $formattedTrend,
            'records'       => $formattedRecords,
        ];
    }
}

if (!class_exists('AdminReportService', false)) {
    class_alias('App\\Services\\AdminReportService', 'AdminReportService');
}
