/**
 * Zevvolabs Content Update Monitor - Analytics Tracker
 * 
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

(function () {
    'use strict';

    if (typeof zcumTracker === 'undefined') {
        return;
    }

    let { postId, restUrl, nonce, sessionId, enableClickTracking, enableTimeTracking, respectDNT } = zcumTracker;

    // Respect Do Not Track header
    if (respectDNT && (navigator.doNotTrack === '1' || window.doNotTrack === '1')) {
        return; // Exit tracking completely
    }

    // Fallback if sessionId is empty or we want to persist across browser closure
    if (!sessionId) {
        sessionId = localStorage.getItem('zcum_session_id');
        if (!sessionId) {
            sessionId = 'sess_' + Math.random().toString(36).substr(2, 9) + Date.now();
            localStorage.setItem('zcum_session_id', sessionId);
        }
    }

    let startTime = Date.now();
    let isVisible = !document.hidden;

    /**
     * Send tracking event payload
     * 
     * @param {string} type 
     * @param {string|number} value 
     * @param {boolean} useBeacon 
     */
    function sendTracking(type, value = '', useBeacon = false) {
        const payload = JSON.stringify({
            post_id: postId,
            event_type: type,
            event_value: value,
            session_id: sessionId
        });

        // Use fetch with keepalive for reliable delivery (replaces sendBeacon)
        fetch(restUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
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
            if (link) {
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
                        sendTracking('time', duration, true);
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
                const duration = Math.floor((Date.now() - startTime) / 1000);
                if (duration > 0) {
                    sendTracking('time', duration, true);
                }
            }
        });
    }

})();
