# 🧩 NexHire Component Library Documentation

NexHire includes a modular, reusable UI component library located in `app/Views/components/`. All components are invoked using the universal `component()` helper function defined in `app/Core/Helpers/ViewHelpers.php`.

---

## 🛠️ Universal Helper: `component()`

```php
<?= component(string $name, array $data = [], bool $return = true): string ?>
```

- **`$name`**: The component filename without extension (e.g., `'stat-card'`, `'dashboard-header'`, `'empty-state'`). Kebab-case and snake_case are automatically resolved.
- **`$data`**: Associative array of variables extracted into the component view scope.
- **`$return`**: Defaults to `true` (returns the rendered HTML string for inline echo `<?= ... ?>`). If set to `false`, echoes directly.
- **Fallback**: Automatically falls back to `app/Views/shared/` if a component is located in the shared view partials folder.

---

## 📋 Available Components

### 1. `stat-card` — Metric & KPI Card

Renders high-visibility metric cards supporting both solid and glassmorphic designs, status colors, and trend badges.

#### File: `app/Views/components/stat-card.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `title` / `label` | `string` | `''` | Metric label (e.g. "Total Registered Users") |
| `value` | `string\|int\|float` | `0` | Primary metric number or formatted currency (e.g. "1,250" or "₹45,000.00") |
| `icon` | `string` | `''` | FontAwesome icon class (e.g. `'fas fa-users'`) |
| `variant` / `type` | `string` | `'primary'` | Palette theme: `'primary'`, `'success'`, `'info'`, `'warning'`, `'danger'`, `'accent'` |
| `subtext` | `string` | `''` | Secondary trend or explanation text |
| `subicon` | `string` | `''` | FontAwesome icon for subtext |
| `glass` | `bool` | `false` | Enables translucent glassmorphic gradient background with radial glows |
| `id` | `string` | `''` | HTML `id` attribute for card container |
| `valueId` | `string` | `''` | HTML `id` attribute for value element (useful for automated testing) |
| `style` | `string` | `''` | Inline CSS style overrides |
| `class` | `string` | `''` | Additional CSS class names |

#### Usage Examples:
```php
<!-- Standard KPI Card -->
<?= component('stat-card', [
    'title'   => 'Active Job Postings',
    'value'   => 124,
    'icon'    => 'fas fa-briefcase',
    'variant' => 'info',
    'subtext' => 'Updated 5 minutes ago'
]) ?>

<!-- Glassmorphic Financial Card -->
<?= component('stat-card', [
    'title'   => 'Total Revenue',
    'value'   => '₹' . number_format($revenue, 2),
    'icon'    => 'fas fa-wallet',
    'variant' => 'primary',
    'subtext' => 'All processed billing transactions',
    'subicon' => 'fas fa-check-circle',
    'glass'   => true
]) ?>
```

---

### 2. `dashboard-header` — Portal Page Header

Standardized page header across all user dashboards (Admin, Recruiter, Seeker). Includes breadcrumb hierarchies, title, icon, subtitle, badges, and action button groups.

#### File: `app/Views/components/dashboard-header.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `title` | `string` | `''` | Main page heading |
| `subtitle` | `string` | `''` | Explanatory subtitle or description |
| `icon` | `string` | `''` | FontAwesome icon preceding the title |
| `breadcrumbs` | `array` | `[]` | List of breadcrumb items: `[['label' => '...', 'url' => '...', 'icon' => '...']]` |
| `actions` | `array` | `[]` | List of action buttons: `[['label' => '...', 'url' => '...', 'icon' => '...', 'class' => '...']]` |
| `badge` | `string\|array`| `null` | Optional status badge attached to heading |

#### Usage Example:
```php
<?= component('dashboard-header', [
    'title'       => 'Hiring Reports & Placement Analytics',
    'icon'        => 'fas fa-user-check',
    'subtitle'    => 'Track hiring activity, pipeline metrics, and company performance.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Reports', 'url' => url('/admin/reports')],
        ['label' => 'Hiring Statistics']
    ],
    'actions'     => [
        ['label' => 'Job Postings', 'url' => url('/admin/jobs'), 'icon' => 'fas fa-briefcase', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Post Job', 'url' => url('/admin/jobs/create'), 'icon' => 'fas fa-plus', 'class' => 'btn btn-primary btn-sm']
    ]
]) ?>
```

---

### 3. `empty-state` — Empty State Notice

Clean placeholder component displayed when query results, lists, or tables contain zero records.

#### File: `app/Views/components/empty-state.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `icon` | `string` | `'fas fa-folder-open'` | FontAwesome icon for circular placeholder badge |
| `title` | `string` | `'No records found'` | Primary headline |
| `message` | `string` | `''` | Informative guidance or resolution step |
| `actionUrl` | `string` | `''` | Destination URL for Call-to-Action button |
| `actionLabel`| `string` | `''` | Label for CTA button |
| `actionIcon` | `string` | `''` | FontAwesome icon for CTA button |
| `style` | `string` | `''` | Inline CSS overrides |

#### Usage Example:
```php
<?= component('empty-state', [
    'icon'        => 'fas fa-briefcase',
    'title'       => 'No job postings found',
    'message'     => 'You haven’t posted any open vacancies yet.',
    'actionUrl'   => url('/recruiter/jobs/create'),
    'actionLabel' => 'Post Your First Job',
    'actionIcon'  => 'fas fa-plus'
]) ?>
```

---

### 4. `status-badge` — Status Pill

Standardized status badge that automatically applies consistent theme colors and labels.

#### File: `app/Views/components/status-badge.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `status` | `string` | `'default'` | Status slug (e.g. `'active'`, `'applied'`, `'shortlisted'`, `'hired'`, `'rejected'`, `'pending'`, `'paused'`) |
| `label` | `string` | Auto | Overrides default formatted label from `statusLabel($status)` |
| `type` / `class` | `string` | Auto | Overrides CSS class resolved from `statusBadgeClass($status)` |
| `icon` | `string` | `''` | Optional icon within the badge |
| `pill` | `bool` | `true` | Appends rounded pill styling |

#### Usage Example:
```php
<?= component('status-badge', ['status' => $application['status']]) ?>
<?= component('status-badge', ['status' => 'hired', 'icon' => 'fas fa-check']) ?>
```

---

### 5. `pagination` — Page Navigator

Responsive sliding-window page navigator that preserves active query parameters (searches, filters, sorting).

#### File: `app/Views/components/pagination.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `currentPage` | `int` | `1` | Active page index (1-based) |
| `totalPages` | `int` | `1` | Total available pages |
| `baseUrl` | `string` | Current URI | Target URL path (query strings are stripped and rebuilt) |
| `queryParams` | `array` | `[]` | Key-value pairs of active filters to preserve across links |

#### Usage Example:
```php
<?= component('pagination', [
    'currentPage' => $page,
    'totalPages'  => $totalPages,
    'baseUrl'     => url('/admin/hiring-reports'),
    'queryParams' => array_filter($filters)
]) ?>
```

---

### 6. `alert` — Dismissible Flash Banner

Dismissible notification banner for form feedback, success messages, and system alerts.

#### File: `app/Views/components/alert.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `type` | `string` | `'info'` | Alert severity: `'success'`, `'danger'` / `'error'`, `'warning'`, `'info'` |
| `message` | `string` | `''` | Notification content |
| `title` | `string` | `''` | Optional bold header |
| `dismissible` | `bool` | `true` | Whether to display a close button |
| `icon` | `string` | Auto | FontAwesome icon (auto-mapped based on severity) |

#### Usage Example:
```php
<?= component('alert', [
    'type'        => 'success',
    'title'       => 'Changes Saved',
    'message'     => 'Your profile information was updated successfully.',
    'dismissible' => true
]) ?>
```

---

### 7. `modal` — Accessible Dialog Modal

Accessible, dialog-based modal dialog supporting responsive sizing, animated backdrop, keyboard ESC dismissal, and action buttons.

#### File: `app/Views/components/modal.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `string` | Auto | Unique HTML DOM element ID |
| `title` | `string` | `''` | Dialog header title |
| `icon` | `string` | `''` | Icon preceding dialog title |
| `size` | `string` | `'md'` | Size variant: `'sm'` (400px), `'md'` (540px), `'lg'` (720px), `'xl'` (960px) |
| `body` / `content` | `string` | `''` | HTML content of the modal body |
| `footer` | `string` | `''` | HTML content of the action footer |

#### Usage Example:
```php
<?= component('modal', [
    'id'      => 'deleteAccountModal',
    'title'   => 'Delete Account Confirmation',
    'icon'    => 'fas fa-exclamation-triangle',
    'size'    => 'sm',
    'body'    => '<p>Are you sure you want to permanently delete your account?</p>',
    'footer'  => '<button type="button" class="btn btn-outline" onclick="document.getElementById(\'deleteAccountModal\').style.display=\'none\'">Cancel</button><button type="submit" class="btn btn-danger">Yes, Delete</button>'
]) ?>
```

---

### 8. `invoice-summary` — Tax Calculation Card

Structured breakdown for commercial billing, advertising invoices, and subscription receipts.

#### File: `app/Views/components/invoice-summary.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `subtotal` | `string` | `'₹0.00'` | Net taxable amount before taxes |
| `cgst` | `string` | `'₹0.00'` | Central GST amount (9%) |
| `sgst` | `string` | `'₹0.00'` | State GST amount (9%) |
| `total` | `string` | `'₹0.00'` | Grand total payable |
| `discount` | `string` | `null` | Optional coupon or promotional discount applied |

#### Usage Example:
```php
<?= component('invoice-summary', [
    'subtotal' => $inv['formatted_subtotal'],
    'cgst'     => $inv['formatted_cgst'],
    'sgst'     => $inv['formatted_sgst'],
    'total'    => $inv['formatted_total']
]) ?>
```

---

### 9. `faq-accordion` — Accessible Expandable FAQ

WCAG 2.1 AA compliant accordion component with smooth transitions and ARIA attributes (`aria-expanded`, `aria-controls`, `role="region"`).

#### File: `app/Views/components/faq-accordion.php`

#### Properties:
| Property | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `items` | `array` | `[]` | List of items: `[['id' => 1, 'question' => '...', 'answer' => '...', 'category' => '...']]` |
| `openFirst` | `bool` | `true` | Whether the first accordion item is open by default |

#### Usage Example:
```php
<?= component('faq-accordion', [
    'items' => [
        ['id' => 1, 'question' => 'How do I apply for jobs?', 'answer' => 'Create a free profile and click Apply Now.', 'category' => 'Job Seekers'],
        ['id' => 2, 'question' => 'Are candidate applications free?', 'answer' => 'Yes, 100% free forever.', 'category' => 'General']
    ],
    'openFirst' => true
]) ?>
```
