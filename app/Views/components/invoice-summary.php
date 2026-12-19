<?php
/**
 * NexHire - Modular Reusable Invoice Tax Summary Breakdown Component
 *
 * Usage:
 * <?= component('invoice-summary', [
 *     'subtotal' => '₹1,500.00',
 *     'cgst'     => '₹135.00',
 *     'sgst'     => '₹135.00',
 *     'total'    => '₹1,770.00',
 *     'discount' => '₹0.00'
 * ]) ?>
 */

$defaultZero = function_exists('formatCurrency') ? formatCurrency(0) : ((function_exists('currencySymbol') ? currencySymbol() : '₹') . '0.00');
$subtotal = $subtotal ?? $defaultZero;
$cgst     = $cgst ?? $defaultZero;
$sgst     = $sgst ?? $defaultZero;
$total    = $total ?? $defaultZero;
$discount = $discount ?? null;
$currency = $currency ?? (function_exists('getSetting') ? getSetting('currency', 'INR') : 'INR');
$taxPct   = $tax_percentage ?? (function_exists('getSetting') ? (float)getSetting('tax_percentage', '18.00') : 18.0);
$halfPct  = rtrim(rtrim(number_format($taxPct / 2, 2), '0'), '.');
?>
<div class="invoice-tax-summary" style="display:flex; justify-content:flex-end; margin-bottom:40px;">
    <div class="nh-mw-340 nh-bg-sec nh-br-12 nh-p-20 nh-b-border">
        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; padding:6px 0; font-size:13px; color:var(--text-secondary, #4b5563);">
            <span>Subtotal / Taxable Value:</span>
            <span style="font-weight:600; color:var(--text-primary, #111827);"><?= htmlspecialchars((string)$subtotal) ?></span>
        </div>

        <?php if (!empty($discount)): ?>
            <div style="display:flex; justify-content:space-between; padding:6px 0; font-size:13px; color:#059669;">
                <span>Discount Applied:</span>
                <span class="nh-fw-600">-<?= htmlspecialchars((string)$discount) ?></span>
            </div>
        <?php endif; ?>

        <div style="display:flex; justify-content:space-between; padding:6px 0; font-size:13px; color:#4b5563;">
            <span>CGST @ <?= e($halfPct) ?>%:</span>
            <span style="font-weight:600; color:#111827;"><?= htmlspecialchars((string)$cgst) ?></span>
        </div>

        <div style="display:flex; justify-content:space-between; padding:6px 0; font-size:13px; color:#4b5563;">
            <span>SGST @ <?= e($halfPct) ?>%:</span>
            <span style="font-weight:600; color:#111827;"><?= htmlspecialchars((string)$sgst) ?></span>
        </div>

        <div style="display:flex; justify-content:space-between; padding:12px 0; border-top:2px solid #e5e7eb; margin-top:8px; font-size:16px; font-weight:800; color:#111827;">
            <span>Total Amount Paid:</span>
            <span style="color:var(--primary, #4f46e5); font-size:1.15rem;"><?= htmlspecialchars((string)$total) ?></span>
        </div>

        <div style="font-size:11px; color:#6b7280; text-align:right; margin-top:2px;">
            (<?= e(strtoupper((string)$currency)) ?>)
        </div>
    </div>
</div>
