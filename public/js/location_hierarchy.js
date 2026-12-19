/**
 * location_hierarchy.js - Forwarding stub consolidated into location-selector.js
 * Provides backward-compatible initialization of the India administrative hierarchy.
 */
(function() {
    'use strict';
    if (typeof window.initLocationSelector === 'function') {
        document.querySelectorAll('.location-selector').forEach(window.initLocationSelector);
    }
})();
