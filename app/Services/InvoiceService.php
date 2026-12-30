<?php
namespace App\Services;

/**
 * NexHire - Invoice Service
 * Encapsulates invoice calculation, GST breakdown, serial formatting, and role navigation.
 */
class InvoiceService {
    /**
     * Prepares a structured, presentation-ready invoice view model.
     *
     * @param array $booking
     * @param string|null $userRole
     * @return array
     */
    public static function prepareInvoiceViewModel(array $booking, ?string $userRole = null): array {
        $userRole = $userRole ?? (\class_exists('Session') ? (\Session::userRole() ?: (\Session::get('role') ?? '')) : '');
        $isCandidateBoost = (($booking['promoted_type'] ?? '') === 'candidate_profile');

        if ($userRole === 'jobseeker' || $isCandidateBoost) {
            $backUrl = url('/seeker/boost-profile');
            $backLabel = 'Back to Profile Boost';
        } elseif ($userRole === 'admin') {
            $backUrl = url('/admin/ads');
            $backLabel = 'Back to Ads Moderation';
        } else {
            $backUrl = url('/recruiter/ads');
            $backLabel = 'Back to Promotions';
        }

        $bookingId = (int)($booking['id'] ?? 0);
        $createdAt = $booking['created_at'] ?? 'now';
        $invoiceNumber = !empty($booking['invoice_number'])
            ? (string)$booking['invoice_number']
            : ('INV-' . date('Y', strtotime($createdAt)) . '-' . str_pad((string)$bookingId, 5, '0', STR_PAD_LEFT));

        $basePrice = (float)($booking['base_price'] ?? 0.00);
        $gstAmount = (float)($booking['gst_amount'] ?? 0.00);
        $totalAmount = (float)($booking['total_amount'] ?? ($basePrice + $gstAmount));
        $cgstAmount = round($gstAmount / 2, 2);
        $sgstAmount = round($gstAmount - $cgstAmount, 2);

        $bookingStatus = strtolower(trim((string)($booking['status'] ?? '')));
        $paymentStatus = strtolower(trim((string)($booking['payment_status'] ?? '')));
        if ($bookingStatus === 'rejected_refunded' || $paymentStatus === 'refunded') {
            $statusLabel = 'Refunded';
            $statusColor = '#b91c1c';
        } elseif ($bookingStatus === 'cancelled') {
            $statusLabel = 'Cancelled';
            $statusColor = '#6b7280';
        } elseif ($bookingStatus === 'expired') {
            $statusLabel = 'Expired';
            $statusColor = '#6b7280';
        } elseif ($bookingStatus === 'cart' && $paymentStatus === '') {
            $statusLabel = 'Unpaid Draft';
            $statusColor = '#92400e';
        } elseif ($bookingStatus === 'pending_payment' || $paymentStatus === 'pending' || $paymentStatus === 'created') {
            $statusLabel = 'Pending Payment';
            $statusColor = '#92400e';
        } elseif ($paymentStatus === 'failed' || $paymentStatus === 'refund_failed') {
            $statusLabel = ucwords(str_replace('_', ' ', $paymentStatus));
            $statusColor = '#b91c1c';
        } elseif ($paymentStatus === 'refund_pending') {
            $statusLabel = 'Refund Pending';
            $statusColor = '#92400e';
        } else {
            $statusLabel = 'Paid & Confirmed';
            $statusColor = '#047857';
        }

        $rawMethod = trim((string)($booking['payment_method'] ?? ($booking['gateway'] ?? '')));
        $paymentModeLabel = $rawMethod !== '' ? ucwords(str_replace('_', ' ', $rawMethod)) : 'Online Gateway';

        $defaultCode = defined('DEFAULT_CURRENCY_CODE') ? DEFAULT_CURRENCY_CODE : 'INR';
        $defaultSym = defined('DEFAULT_CURRENCY_SYMBOL') ? DEFAULT_CURRENCY_SYMBOL : '₹';
        $currencySym = function_exists('currencySymbol') ? currencySymbol() : (function_exists('getSetting') ? (trim((string)getSetting('currency_symbol', $defaultSym)) ?: $defaultSym) : $defaultSym);
        $currencyCode = function_exists('currencyCode') ? currencyCode() : (function_exists('getSetting') ? (strtoupper(trim((string)getSetting('currency', $defaultCode))) ?: $defaultCode) : $defaultCode);
        $taxPct = function_exists('getSetting') ? max(0.0, min(100.0, (float)getSetting('tax_percentage', '18.00'))) : 18.0;

        $invSubtitle = function_exists('getSetting') ? trim((string)getSetting('invoice_company_subtitle', 'Digital Recruitment & Marketplace Services')) : 'Digital Recruitment & Marketplace Services';
        $invPlace = function_exists('getSetting') ? trim((string)getSetting('invoice_place_of_supply', '')) : '';
        $invJurisdiction = function_exists('getSetting') ? trim((string)getSetting('invoice_jurisdiction', '')) : '';
        $fmtDate = static fn(string $dt): string => function_exists('formatDate') ? formatDate($dt) : date('d M Y', strtotime($dt));
        $fmtMoney = static fn(float $amt): string => function_exists('formatCurrency') ? formatCurrency($amt, 2) : ($currencySym . number_format($amt, 2));

        return [
            'booking'            => $booking,
            'back_url'           => $backUrl,
            'back_label'         => $backLabel,
            'invoice_number'     => $invoiceNumber,
            'invoice_date'       => $fmtDate((string)$createdAt),
            'booking_ref'        => $booking['booking_reference'] ?? ('REF_' . $bookingId),
            'schedule_start'     => !empty($booking['start_date']) ? $fmtDate((string)$booking['start_date']) : '',
            'schedule_end'       => !empty($booking['end_date']) ? $fmtDate((string)$booking['end_date']) : '',
            'duration_days'      => (int)($booking['duration_days'] ?? 0),
            'base_price'         => $basePrice,
            'gst_amount'         => $gstAmount,
            'cgst_amount'        => $cgstAmount,
            'sgst_amount'        => $sgstAmount,
            'total_amount'       => $totalAmount,
            'tax_percentage'     => $taxPct,
            'currency'           => $currencyCode,
            'formatted_subtotal' => $fmtMoney($basePrice),
            'formatted_cgst'     => $fmtMoney($cgstAmount),
            'formatted_sgst'     => $fmtMoney($sgstAmount),
            'formatted_total'    => $fmtMoney($totalAmount),
            'company_subtitle'   => $invSubtitle,
            'place_of_supply'    => $invPlace,
            'jurisdiction'       => $invJurisdiction,
            'status_label'       => $statusLabel,
            'status_color'       => $statusColor,
            'is_refunded'        => ($bookingStatus === 'rejected_refunded' || $paymentStatus === 'refunded'),
            'payment_mode'       => $paymentModeLabel,
            'billed_to_name'     => $booking['company_name'] ?? $booking['user_name'] ?? 'Authorized Recruiter',
            'billed_to_attn'     => $booking['user_name'] ?? 'Authorized Account',
            'billed_to_email'    => $booking['user_email'] ?? '',
            'account_id'         => 'USR-' . (int)($booking['user_id'] ?? 0),
            'transaction_id'     => $booking['payment_reference'] ?? ('TXN_AD_' . $bookingId),
            'item_description'   => ($booking['placement_name'] ?? 'Placement') . ' — ' . ($booking['package_name'] ?? 'Package'),
            'promoted_label'     => $booking['job_title'] ?? ($isCandidateBoost ? ('Candidate Profile — ' . ($booking['user_name'] ?? 'Job Seeker')) : ('Listing #' . ($booking['promoted_id'] ?? ''))),
        ];
    }
}

if (!class_exists('InvoiceService', false)) {
    class_alias('App\\Services\\InvoiceService', 'InvoiceService');
}
