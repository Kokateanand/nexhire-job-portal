/**
 * NexHire - Admin Dashboard Interactive Module
 * Manages Chart.js visualizations, tab switching, and real-time reactive metrics.
 */
window.__adminDashboardCharts = window.__adminDashboardCharts || { growthChart: null, jobStatusChart: null };
var growthChart = window.__adminDashboardCharts.growthChart;
var jobStatusChart = window.__adminDashboardCharts.jobStatusChart;

function initAdminDashboard() {
    // 1. Growth Area Chart Setup
    const growthCanvas = document.getElementById('growthChart');

    if (growthCanvas && typeof Chart !== 'undefined') {
        if (growthChart) {
            growthChart.destroy();
            growthChart = null;
        }
        if (typeof Chart.getChart === 'function') {
            const staleByEl = Chart.getChart(growthCanvas);
            if (staleByEl) staleByEl.destroy();
            const staleById = Chart.getChart('growthChart');
            if (staleById && staleById !== staleByEl) staleById.destroy();
        }

        const growthCtx = growthCanvas.getContext('2d');
        const textColor = '#60607A';
        const gridColor = 'rgba(0, 0, 0, 0.05)';

        let growthLabels = [];
        let seekersData = [];
        let recruitersData = [];

        try {
            growthLabels = JSON.parse(growthCanvas.dataset.labels || '[]');
            seekersData = JSON.parse(growthCanvas.dataset.seekers || '[]');
            recruitersData = JSON.parse(growthCanvas.dataset.recruiters || '[]');
        } catch (e) {
            console.error('Failed to parse growth chart data', e);
        }

        growthChart = new Chart(growthCtx, {
            type: 'line',
            data: {
                labels: growthLabels,
                datasets: [
                    {
                        label: 'Job Seekers',
                        data: seekersData,
                        borderColor: '#6C63FF',
                        backgroundColor: 'rgba(108, 99, 255, 0.12)',
                        fill: true,
                        tension: 0.4,
                        borderWidth: 3,
                        pointBackgroundColor: '#6C63FF',
                        pointHoverRadius: 7
                    },
                    {
                        label: 'Recruiters',
                        data: recruitersData,
                        borderColor: '#00D9A5',
                        backgroundColor: 'rgba(0, 217, 165, 0.08)',
                        fill: true,
                        tension: 0.4,
                        borderWidth: 3,
                        pointBackgroundColor: '#00D9A5',
                        pointHoverRadius: 7
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            color: textColor,
                            font: { family: 'Inter', size: 12, weight: '500' }
                        }
                    },
                    tooltip: {
                        padding: 12,
                        borderRadius: 8,
                        titleFont: { family: 'Outfit', size: 14, weight: '600' },
                        bodyFont: { family: 'Inter', size: 13 }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: textColor, font: { family: 'Inter', size: 11 } }
                    },
                    y: {
                        grid: { color: gridColor },
                        ticks: { color: textColor, font: { family: 'Inter', size: 11 }, precision: 0 }
                    }
                }
            }
        });
    }

    // 2. Job Status Doughnut Chart Setup
    const statusCanvas = document.getElementById('jobStatusChart');
    if (statusCanvas && typeof Chart !== 'undefined') {
        if (jobStatusChart) {
            jobStatusChart.destroy();
            jobStatusChart = null;
        }
        if (typeof Chart.getChart === 'function') {
            const staleByEl = Chart.getChart(statusCanvas);
            if (staleByEl) staleByEl.destroy();
            const staleById = Chart.getChart('jobStatusChart');
            if (staleById && staleById !== staleByEl) staleById.destroy();
        }
        const statusCtx = statusCanvas.getContext('2d');
        const textColor = '#60607A';

        let statusLabels = [];
        let statusCounts = [];

        try {
            statusLabels = JSON.parse(statusCanvas.dataset.labels || '[]');
            statusCounts = JSON.parse(statusCanvas.dataset.counts || '[]');
        } catch (e) {
            console.error('Failed to parse status chart data', e);
        }

        const statusColorMap = {
            active: 'rgba(16, 185, 129, 0.85)',
            published: 'rgba(16, 185, 129, 0.85)',
            pending: 'rgba(245, 158, 11, 0.85)',
            pending_review: 'rgba(245, 158, 11, 0.85)',
            draft: 'rgba(148, 163, 184, 0.85)',
            paused: 'rgba(59, 130, 246, 0.85)',
            expired: 'rgba(249, 115, 22, 0.85)',
            closed: 'rgba(239, 68, 68, 0.85)',
            rejected: 'rgba(220, 38, 38, 0.85)',
            removed: 'rgba(100, 116, 139, 0.85)',
            archived: 'rgba(100, 116, 139, 0.85)'
        };
        const formattedStatusLabels = statusLabels.map(l => {
            const raw = String(l || '');
            return raw.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        });
        const fallbackPalette = [
            'rgba(59, 130, 246, 0.85)',
            'rgba(139, 92, 246, 0.85)',
            'rgba(16, 185, 129, 0.85)',
            'rgba(245, 158, 11, 0.85)',
            'rgba(239, 68, 68, 0.85)'
        ];
        const statusColors = statusLabels.map((l, idx) => {
            const key = String(l || '').trim().toLowerCase().replace(/\s+/g, '_');
            return statusColorMap[key] || fallbackPalette[idx % fallbackPalette.length];
        });

        jobStatusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: formattedStatusLabels,
                datasets: [{
                    data: statusCounts,
                    backgroundColor: statusColors,
                    borderColor: '#ffffff',
                    borderWidth: 2,
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            color: textColor,
                            boxWidth: 12,
                            padding: 12,
                            font: { family: 'Inter', size: 11, weight: '500' }
                        }
                    },
                    tooltip: {
                        padding: 10,
                        borderRadius: 8,
                        bodyFont: { family: 'Inter', size: 13 }
                    }
                },
                cutout: '65%'
            }
        });
        window.__adminDashboardCharts.jobStatusChart = jobStatusChart;
    }
    window.__adminDashboardCharts.growthChart = growthChart;
}

// 3. Global Reactive Engine (Bound Once)
if (!window.__adminDashboardEventsBound) {
    window.__adminDashboardEventsBound = true;

    function animateVal(el, newVal) {
        if (!el) return;
        const cur = parseInt(el.textContent) || 0;
        if (cur !== newVal) {
            el.textContent = newVal;
            el.classList.remove('metric-pulse');
            void el.offsetWidth;
            el.classList.add('metric-pulse');
        }
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    if (!window.__adminRealtimeListenersBound) {
        window.__adminRealtimeListenersBound = true;

        window.addEventListener('nexhire:user_registered', function(e) {
            const u = e.detail;
            if (!u) return;

            const tbody = document.getElementById('admin-recent-users-tbody');
            if (tbody && !document.getElementById('admin-user-row-' + u.user_id)) {
                const emptyRow = document.getElementById('admin-empty-users-row');
                if (emptyRow) emptyRow.remove();

                const tr = document.createElement('tr');
                tr.id = 'admin-user-row-' + u.user_id;
                tr.className = 'live-card-highlight';
                tr.innerHTML = `
                    <td><strong style="color:var(--text-primary)">${escapeHtml(u.full_name)}</strong></td>
                    <td>${escapeHtml(u.email)}</td>
                    <td><span class="badge badge-${u.role === 'recruiter' ? 'info' : (u.role === 'admin' ? 'purple' : 'primary')}">${escapeHtml(u.role_label)}</span></td>
                    <td><span class="badge ${u.status_class}">${escapeHtml(u.status_label)}</span></td>
                    <td>just now</td>
                `;
                tbody.insertBefore(tr, tbody.firstChild);

                const totalUsersEl = document.getElementById('admin-stat-total-users');
                if (totalUsersEl) animateVal(totalUsersEl, (parseInt(totalUsersEl.textContent) || 0) + 1);

                if (u.role === 'jobseeker') {
                    const sEl = document.getElementById('admin-stat-seekers');
                    if (sEl) animateVal(sEl, (parseInt(sEl.textContent) || 0) + 1);
                    const subEl = document.getElementById('admin-stat-seekers-sub');
                    if (subEl) subEl.textContent = (parseInt(subEl.textContent) || 0) + 1;
                } else if (u.role === 'recruiter') {
                    const rEl = document.getElementById('admin-stat-recruiters');
                    if (rEl) animateVal(rEl, (parseInt(rEl.textContent) || 0) + 1);
                    const subREl = document.getElementById('admin-stat-recruiters-sub');
                    if (subREl) subREl.textContent = (parseInt(subREl.textContent) || 0) + 1;
                }
            }
        });

        window.addEventListener('nexhire:new_activity_log', function(e) {
            const log = e.detail;
            if (!log || document.getElementById('admin-log-item-' + log.log_id)) return;

            const timeline = document.getElementById('admin-activity-timeline');
            if (timeline) {
                const item = document.createElement('div');
                if (log.log_id) item.id = 'admin-log-item-' + log.log_id;
                const colorClass = log.is_security_flag ? 'danger' : 'info';
                item.className = 'timeline-item-custom ' + colorClass + ' live-card-highlight';
                item.innerHTML = `
                    <span class="timeline-dot"></span>
                    <div class="timeline-content-custom">
                        <div class="timeline-header-custom">${escapeHtml(log.action ? log.action.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()) : 'Action')}</div>
                        <div class="timeline-desc-custom">${escapeHtml(log.description || '')}</div>
                        <div class="timeline-time-custom">
                            <i class="far fa-clock" style="margin-right: 4px;"></i>just now
                            ${log.user_name ? 'by <span style="font-weight: 600; color: var(--text-secondary);">' + escapeHtml(log.user_name) + '</span>' : ''}
                        </div>
                    </div>
                `;
                timeline.insertBefore(item, timeline.firstChild);
            }
        });

        window.addEventListener('nexhire:new_job_posted', function(e) {
            const j = e.detail;
            if (!j) return;
            const totalJobsEl = document.getElementById('admin-stat-total-jobs');
            if (totalJobsEl) animateVal(totalJobsEl, (parseInt(totalJobsEl.textContent) || 0) + 1);
        });

        window.addEventListener('nexhire:metrics_updated', function(e) {
            const m = e.detail;
            if (!m) return;
            if (m.total_users !== undefined) animateVal(document.getElementById('admin-stat-total-users'), m.total_users);
            if (m.total_seekers !== undefined) {
                animateVal(document.getElementById('admin-stat-seekers'), m.total_seekers);
                const sub = document.getElementById('admin-stat-seekers-sub');
                if (sub) sub.textContent = m.total_seekers;
            }
            if (m.total_recruiters !== undefined) {
                animateVal(document.getElementById('admin-stat-recruiters'), m.total_recruiters);
                const sub = document.getElementById('admin-stat-recruiters-sub');
                if (sub) sub.textContent = m.total_recruiters;
            }
            if (m.total_jobs !== undefined) animateVal(document.getElementById('admin-stat-total-jobs'), m.total_jobs);
            if (m.active_jobs !== undefined) {
                const aj = document.getElementById('admin-stat-active-jobs');
                if (aj) aj.textContent = m.active_jobs + ' Active';
            }
            if (m.pending_jobs !== undefined) {
                const pj = document.getElementById('admin-stat-pending-jobs');
                if (pj) pj.textContent = m.pending_jobs + ' Pending';
            }
            if (m.total_apps !== undefined) animateVal(document.getElementById('admin-stat-total-apps'), m.total_apps);
            if (m.total_hires !== undefined) animateVal(document.getElementById('admin-stat-hires'), m.total_hires);
            if (m.open_fraud !== undefined) {
                animateVal(document.getElementById('admin-stat-fraud'), m.open_fraud);
                const fraudBadge = document.getElementById('admin-hub-fraud-badge');
                if (fraudBadge) {
                    const cnt = parseInt(m.open_fraud, 10) || 0;
                    fraudBadge.textContent = cnt + ' Active';
                    fraudBadge.style.display = cnt > 0 ? '' : 'none';
                }
            }
            if (m.pending_kyc !== undefined) {
                animateVal(document.getElementById('admin-stat-pending-kyc'), m.pending_kyc);
                const kycBadge = document.getElementById('admin-hub-kyc-badge');
                if (kycBadge) {
                    const cnt = parseInt(m.pending_kyc, 10) || 0;
                    kycBadge.textContent = cnt + ' Unverified';
                    kycBadge.style.display = cnt > 0 ? '' : 'none';
                }
            }
            if (m.gross_revenue !== undefined) {
                const revEl = document.getElementById('admin-stat-revenue');
                if (revEl) {
                    const sym = (typeof window.APP_CURRENCY_SYMBOL === 'string' && window.APP_CURRENCY_SYMBOL) ? window.APP_CURRENCY_SYMBOL : '₹';
                    const loc = (typeof window.APP_CURRENCY_LOCALE === 'string' && window.APP_CURRENCY_LOCALE) ? window.APP_CURRENCY_LOCALE : 'en-IN';
                    const formatted = sym + Number(m.gross_revenue || 0).toLocaleString(loc, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    if (revEl.textContent !== formatted) {
                        revEl.textContent = formatted;
                        revEl.classList.remove('metric-pulse');
                        void revEl.offsetWidth;
                        revEl.classList.add('metric-pulse');
                    }
                }
            }
        });
    }
}

// Lifecycle Initializers
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAdminDashboard);
} else {
    initAdminDashboard();
}
if (typeof Chart === 'undefined') {
    const chartTag = document.getElementById('chartJsCdn');
    if (chartTag) {
        chartTag.addEventListener('load', initAdminDashboard, { once: true });
    }
}
document.addEventListener('tab:loaded', initAdminDashboard);
document.addEventListener('pjax:success', initAdminDashboard);

// Global Tab Switcher
window.switchDashboardTab = function(evt, tabId) {
    const tabContents = document.querySelectorAll('.tab-content');
    tabContents.forEach(content => content.classList.remove('active'));

    const tabBtns = document.querySelectorAll('.tab-btn');
    tabBtns.forEach(btn => btn.classList.remove('active'));

    const target = document.getElementById(tabId);
    if (target) target.classList.add('active');
    const trigger = evt && (
        (evt.classList && evt.classList.contains('tab-btn')) ? evt :
        (evt.currentTarget && evt.currentTarget.classList && evt.currentTarget.classList.contains('tab-btn')) ? evt.currentTarget :
        (evt.target && evt.target.closest ? evt.target.closest('.tab-btn') : null)
    );
    if (trigger) trigger.classList.add('active');
};
if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        switchDashboardTab: function(tabId, el) {
            window.switchDashboardTab(el, tabId);
        }
    });
}
