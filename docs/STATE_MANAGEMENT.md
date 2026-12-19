# 🌐 NexHire State Management Architecture

NexHire employs a dual-tier state management architecture designed to provide seamless data flow, zero-flicker UI hydration, persistent user preferences, and real-time frontend reactivity.

```mermaid
flowchart TD
    subgraph Backend["Backend State (PHP 8.3)"]
        SM["App\\Core\\StateManager"]
        SESS["Session Store / Redis"]
        DRAFTS["Multi-Step Form Drafts"]
        PREFS["User UI Preferences"]
        DEHYDRATE["StateManager::renderHydrationScript()"]
        
        SM <--> SESS
        SM <--> DRAFTS
        SM <--> PREFS
        SM --> DEHYDRATE
    end

    subgraph Hydration["Page Delivery"]
        DEHYDRATE -->|"window.__APP_INITIAL_STATE__"| CLIENT_BOOT["Client Bootstrap"]
    end

    subgraph Frontend["Frontend Reactive Store (JS)"]
        CLIENT_BOOT --> STORE["window.AppState / window.Store"]
        STORE <--> LS["LocalStorage (Theme, Sidebars, Drafts)"]
        STORE --> PUBSUB["Observable Event Dispatcher"]
        
        PUBSUB --> THEME["Theme Controller"]
        PUBSUB --> NOTIFS["Notification Badges"]
        PUBSUB --> AUTOSAVE["data-autosave Engine"]
        PUBSUB --> MODALS["Modal Dialog Manager"]
        PUBSUB --> NET["Network Online / Offline"]
    end
```

---

## 🐘 1. Backend State Architecture (`App\Core\StateManager`)

Located at `app/Core/StateManager.php` and globally aliased as `StateManager`.

### Core Features

#### Dot-Notation State Access
Read and write deeply nested session data using dot notation:
```php
use App\Core\StateManager;

// Set state
StateManager::set('user.preferences.dashboard_tab', 'reports');

// Get state with fallback
$tab = StateManager::get('user.preferences.dashboard_tab', 'overview');

// Check existence & remove
if (StateManager::has('user.preferences.dashboard_tab')) {
    StateManager::remove('user.preferences.dashboard_tab');
}
```

#### Multi-Step Form Draft Persistence
Safely save and restore form drafts (such as job postings, candidate applications, and KYC identity submissions) across user navigations:
```php
// Save draft with 24-hour TTL
StateManager::saveDraft('job_post_draft', [
    'title'       => 'Staff Backend Engineer',
    'category_id' => 4,
    'description' => '...'
], 86400);

// Retrieve active draft
$draft = StateManager::getDraft('job_post_draft');

// Clear draft upon successful creation
StateManager::clearDraft('job_post_draft');
```

#### Global Helper Functions
Convenience helpers registered in `app/Core/Helpers/ViewHelpers.php`:
```php
// Read state
$val = state('user.preferences.theme', 'light');

// Write state
setState('user.preferences.theme', 'dark');

// Inject hydration script in layouts (<head>)
<?= renderInitialStateScript() ?>
```

---

## ⚡ 2. Frontend Reactive Store (`window.AppState` / `window.Store`)

Located in `public/js/app.js` (and synchronized with `public/js/app.min.js`), the `AppStateStore` provides an observable pub/sub state manager for all client-side UI interactions.

### Store State Slices
```javascript
{
    theme: 'light' | 'dark',
    user: {
        id: 12,
        role: 'recruiter',
        name: 'Jane Doe',
        email: 'jane@company.com',
        isLoggedIn: true
    },
    csrf: {
        name: '_csrf_token',
        token: '...'
    },
    notifications: {
        unreadCount: 4,
        soundEnabled: true,
        panelOpen: false
    },
    sidebar: {
        collapsed: false,
        mobileOpen: false
    },
    network: {
        isOnline: true
    },
    activeModal: null,
    flashes: [],
    custom: {}
}
```

### API Methods

#### `AppState.get(path = null)`
Retrieves the full state or a specific nested property:
```javascript
const user = AppState.get('user');
const isOnline = AppState.get('network.isOnline');
```

#### `AppState.setState(updates, persist = false)`
Atomically updates state and triggers subscribers:
```javascript
// Object update
AppState.setState({
    notifications: { unreadCount: 0 }
});

// Functional updater
AppState.setState(prev => ({
    notifications: { unreadCount: prev.notifications.unreadCount + 1 }
}));
```

#### `AppState.subscribe(keyOrFn, callback)`
Subscribes to specific state slices or all state mutations. Returns an unsubscribe function:
```javascript
// Subscribe to a specific slice
const unsubTheme = AppState.subscribe('theme', (newTheme, oldTheme) => {
    console.log(`Theme flipped from ${oldTheme} to ${newTheme}`);
});

// Subscribe to all state mutations
const unsubAll = AppState.subscribe((newState, prevState, changedKeys) => {
    console.log('State changed:', changedKeys);
});

// To stop listening:
unsubTheme();
```

#### `AppState.toggleTheme()`
Toggles between `'light'` and `'dark'`, updates `localStorage`, and updates `document.documentElement[data-theme]`:
```javascript
const current = AppState.toggleTheme();
```

#### `AppState.setNotificationCount(count)`
Updates notification count reactively and synchronizes all `.notification-badge` elements across the DOM:
```javascript
AppState.setNotificationCount(5); // Badges show 5
AppState.setNotificationCount(0); // Badges auto-hide
```

---

## 💾 3. Client-Side Form Draft Auto-Save (`data-autosave`)

Forms annotated with `data-autosave="draftKey"` automatically persist field values into `localStorage` as the user types (debounced by 400ms), protecting users from data loss.

### HTML Declaration
```html
<form method="POST" action="/jobs/create" data-autosave="recruiter_job_create">
    <input type="text" name="title" placeholder="Job Title">
    <textarea name="description" placeholder="Job Description"></textarea>
    <button type="submit">Publish Job</button>
</form>
```

### Auto-Save Lifecycle
1. **Restore**: On page load, if draft values exist and form fields are empty, values are automatically restored.
2. **Debounced Capture**: Listens to input and change events, ignoring sensitive fields (`password`, `file`, `_csrf_token`).
3. **Auto-Clear**: When the form is submitted (or upon `window.showFormSuccessState`), the draft is automatically purged.

### Manual Draft API
```javascript
// Save manual draft
AppState.saveDraft('my_draft_key', { step: 2, notes: '...' });

// Retrieve draft (defaults to 7-day expiration)
const draft = AppState.getDraft('my_draft_key');

// Clear draft
AppState.clearDraft('my_draft_key');
```

---

## 🧪 4. Automated Testing & Verification

The state management architecture is verified by both backend PHP regression tests and Playwright E2E browser tests:
```bash
# Run the Playwright State Management test suite
node scratch/test_state_management_e2e.js

# Output:
# ✓ [PASS] window.AppState and window.Store are globally defined
# ✓ [PASS] Initial state contains user, theme, and csrf
# ✓ [PASS] Subscriber received updated theme "dark"
# ✓ [PASS] AppState.get("theme") updated to "dark"
# ✓ [PASS] document data-theme synchronized with state
# ✓ [PASS] AppState updated notification count to 7
# ✓ [PASS] AppState saved and restored form draft
# ✓ [PASS] AppState cleared draft cleanly
# ✓ [PASS] AppState.toggleTheme() toggles state between light and dark
# ========================================================
# STATE MANAGEMENT TESTS: 9 Passed, 0 Failed
# ========================================================
```
