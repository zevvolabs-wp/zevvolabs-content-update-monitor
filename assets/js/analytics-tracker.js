/**
 * Content Freshness Monitor - Analytics Tracker
 * 
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

(function () {
    'use strict';

    if (typeof zcumTracker === 'undefined') {
        return;
    }

    const { postId, restUrl, restNonce, enableClickTracking, enableTimeTracking, respectDNT } = zcumTracker;

    // Respect Do Not Track header
    if (respectDNT && (navigator.doNotTrack === '1' || window.doNotTrack === '1')) {
        return; // Exit tracking completely
    }

    let startTime = Date.now();
    let isVisible = !document.hidden;

    /**
     * Send tracking event payload
     * 
     * @param {string} type 
     * @param {string|number} value 
     */
    function sendTracking(type, value = '') {
        const payload = JSON.stringify({
            post_id: postId,
            event_type: type,
            event_value: value
        });

        const headers = { 'Content-Type': 'application/json' };
        if (restNonce) {
            headers['X-WP-Nonce'] = restNonce;
        }

        // keepalive lets the request finish after the page closes
        fetch(restUrl, {
            method: 'POST',
            headers,
            body: payload,
            keepalive: true
        }).catch(() => { }); // Fail silently
    }

    // 1. Page View Tracking (Session storage to avoid multi-tracking per session)
    if (!sessionStorage.getItem('zcum_viewed_' + postId)) {
        sendTracking('view');
        sessionStorage.setItem('zcum_viewed_' + postId, '1');
    }

    // 2. Click Tracking on links (if enabled)
    if (enableClickTracking) {
        document.addEventListener('click', (e) => {
            const link = e.target.closest('a');
            if (link && link.href) {
                sendTracking('click', link.href);
            }
        });
    }

    // 3. Time on Page Tracking (if enabled)
    if (enableTimeTracking) {
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                if (isVisible) {
                    const duration = Math.floor((Date.now() - startTime) / 1000);
                    if (duration > 0) {
                        sendTracking('time', duration);
                    }
                    isVisible = false;
                }
            } else {
                startTime = Date.now();
                isVisible = true;
            }
        });

        // Final duration on unload
        window.addEventListener('pagehide', () => {
            if (isVisible) {
                isVisible = false; // visibilitychange fires next
                const duration = Math.floor((Date.now() - startTime) / 1000);
                if (duration > 0) {
                    sendTracking('time', duration);
                }
            }
        });
    }

})();
