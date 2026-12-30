<div class="dashboard-container dashboard-container--narrow">

    <!-- Action Bar (hidden on print) -->
    <?php
        $inv = $invoice ?? \App\Services\InvoiceService::prepareInvoiceViewModel($booking ?? []);
        $b = $inv['booking'] ?? ($booking ?? []);
        $role = class_exists('Session') ? Session::userRole() : '';
        $defaultBackUrl = ($role === 'jobseeker') ? url('/seeker/boost-profile') : (($role === 'admin') ? url('/admin/ads') : url('/recruiter/ads'));
        $backUrl = !empty($inv['back_url']) ? $inv['back_url'] : $defaultBackUrl;
        $invSiteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
        $invAddress = function_exists('getSetting') ? trim((string)getSetting('contact_address', '')) : '';
        $invCin = function_exists('getSetting') ? trim((string)getSetting('company_cin', '')) : '';
        $invSupportEmail = function_exists('getSetting') ? trim((string)getSetting('contact_email', '')) : '';
    ?>
    <div class="no-print nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-24">
        <a href="<?= e($backUrl) ?>" style="color: var(--text-secondary); text-decoration: none; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; min-height: 44px;">
            <i class="fas fa-arrow-left"></i> <?= e($inv['back_label'] ?? 'Back') ?>
        </a>
        <button type="button" class="btn btn-primary" data-print="1" style="display: inline-flex; align-items: center; gap: 8px;">
            <i class="fas fa-print"></i> Print / Download Invoice (PDF)
        </button>
    </div>

    <!-- Printable Invoice Card -->
    <div class="invoice-box invoice-card">
        
        <!-- Header -->
        <div class="invoice-head-row">
            <div>
                <div style="font-family: var(--font-heading, sans-serif); font-size: 26px; font-weight: 800; color: var(--primary, #4338ca); letter-spacing: -0.5px; margin-bottom: 6px; display: flex; align-items: center; gap: 10px;">
                    <?php $invLogoUrl = function_exists('siteBrandLogoUrl') ? siteBrandLogoUrl('desktop') : ''; ?>
                    <?php if ($invLogoUrl !== ''): ?>
                        <img src="<?= e($invLogoUrl) ?>" alt="<?= e($invSiteName) ?>" width="144" height="36" style="max-height: 36px; width: auto; object-fit: contain;">
                    <?php endif; ?>
                    <span><?= e($invSiteName) ?></span>
                </div>
                <div style="font-size: 12px; color: #4b5563; line-height: 1.5;">
                    <?= e($invSiteName) ?><?= !empty($inv['company_subtitle']) ? (' ' . e($inv['company_subtitle'])) : '' ?><br>
                    <?php if ($invAddress !== ''): ?><?= e($invAddress) ?><br><?php endif; ?>
                    <?php if ($invCin !== ''): ?><strong>Reg / Tax ID:</strong> <?= e($invCin) ?><br><?php endif; ?>
                    <?php if ($invSupportEmail !== ''): ?><strong>Support:</strong> <?= e($invSupportEmail) ?><?php endif; ?>
                </div>
            </div>

            <div class="invoice-meta-col">
                <h1 style="font-family: var(--font-heading, sans-serif); font-size: 20px; font-weight: 800; text-transform: uppercase; color: #111827; letter-spacing: 0.5px; margin: 0;">
                    Tax Invoice
                </h1>
                <div style="font-size: 13px; font-weight: 700; color: #4338ca; margin-top: 4px;">
                    #<?= e($inv['invoice_number']) ?>
                </div>
                <div style="font-size: 12px; color: #4b5563; margin-top: 6px;">
                    <strong>Invoice Date:</strong> <?= e($inv['invoice_date']) ?><br>
                    <strong>Booking Ref:</strong> <?= e($inv['booking_ref']) ?><br>
                    <strong>Status:</strong> <span style="color: <?= e($inv['status_color'] ?? '#047857') ?>; font-weight: 700; text-transform: uppercase;"><?= e($inv['status_label']) ?></span>
                </div>
            </div>
        </div>

        <!-- Billed To & Payment Details -->
        <div class="invoice-party-grid">
            <div>
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563; margin-bottom: 8px;">Billed To</div>
                <div style="font-size: 16px; font-weight: 700; color: #111827; margin-bottom: 4px;">
                    <?= e($inv['billed_to_name']) ?>
                </div>
                <div style="font-size: 13px; color: #374151; line-height: 1.5;">
                    Attn: <?= e($inv['billed_to_attn']) ?><br>
                    Email: <?php if (!empty($inv['billed_to_email'])): ?><a href="mailto:<?= e($inv['billed_to_email']) ?>" style="color:inherit; text-decoration:none;"><?= e($inv['billed_to_email']) ?></a><?php else: ?>N/A<?php endif; ?><br>
                    Account ID: #<?= e($inv['account_id']) ?>
                </div>
            </div>

            <div style="background: #f9fafb; border-radius: 12px; padding: 18px 20px;">
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563; margin-bottom: 8px;">Payment Details</div>
                <div style="font-size: 13px; color: #374151; line-height: 1.6;">
                    <strong>Transaction ID:</strong> <?= e($inv['transaction_id']) ?><br>
                    <strong>Payment Mode:</strong> <?= e($inv['payment_mode'] ?? 'Online Gateway') ?><br>
                    <?php if (!empty($inv['place_of_supply'])): ?><strong>Place of Supply:</strong> <?= e($inv['place_of_supply']) ?><br><?php endif; ?>
                    <strong>Reverse Charge:</strong> No
                </div>
            </div>
        </div>

        <!-- Line Items Table -->
        <div class="table-responsive" tabindex="0" style="margin-bottom: 32px;">
            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                <thead>
                    <tr style="background: #f9fafb; border-top: 1px solid #e5e7eb; border-bottom: 2px solid #e5e7eb;">
                        <th scope="col" style="padding: 12px 14px; font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563;">Description</th>
                        <th scope="col" style="padding: 12px 14px; font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563;">SAC Code</th>
                        <th scope="col" style="padding: 12px 14px; font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563;">Duration</th>
                        <th scope="col" style="padding: 12px 14px; font-size: 11px; text-transform: uppercase; font-weight: 700; color: #4b5563; text-align: right;">Amount (<?= e($inv['currency'] ?? (function_exists('currencyCode') ? currencyCode() : 'INR')) ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="border-bottom: 1px solid #e5e7eb;">
                        <td style="padding: 16px 14px;">
                            <div style="font-weight: 700; font-size: 14px; color: #111827;">
                                <?= e($inv['item_description']) ?>
                            </div>
                            <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">
                                Promoted: <em><?= e($inv['promoted_label']) ?></em><br>
                                Schedule: <?= e($inv['schedule_start']) ?> to <?= e($inv['schedule_end']) ?>
                            </div>
                        </td>
                        <td style="padding: 16px 14px; font-size: 13px; color: #4b5563; font-family: monospace;">
                            998365
                        </td>
                        <td style="padding: 16px 14px; font-size: 13px; color: #4b5563;">
                            <?= (int)$inv['duration_days'] ?> Days
                        </td>
                        <td style="padding: 16px 14px; font-size: 14px; font-weight: 700; color: #111827; text-align: right;">
                            <?= e($inv['formatted_subtotal']) ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Modular Totals & Taxes Breakdown -->
        <?= component('invoice-summary', [
            'subtotal' => $inv['formatted_subtotal'],
            'cgst'     => $inv['formatted_cgst'],
            'sgst'     => $inv['formatted_sgst'],
            'total'    => $inv['formatted_total']
        ]) ?>

        <!-- Footer / Declaration -->
        <div class="invoice-foot-row">
            <div class="nh-mw-440" style="font-size: 11px; color: #4b5563; line-height: 1.5;">
                <strong>Terms &amp; Conditions:</strong><br>
                1. This is a computer-generated tax invoice and does not require a physical signature.<br>
                2. Promotion services are subject to platform safety policies and active listing integrity.
                <?php if (!empty($inv['jurisdiction'])): ?><br>3. <?= e($inv['jurisdiction']) ?><?php endif; ?>
            </div>

            <div class="invoice-sign-col">
                <div style="font-size: 12px; font-weight: 700; color: #111827; margin-bottom: 24px;">For <?= e($invSiteName) ?> Marketplace Services</div>
                <div style="font-size: 11px; color: #4b5563; font-style: italic;">Authorized Signatory</div>
            </div>
        </div>

    </div>

</div>

<link rel="stylesheet" href="<?= asset('css/invoice.css') ?>">
