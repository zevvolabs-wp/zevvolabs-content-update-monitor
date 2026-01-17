<?php
/**
 * Tracker Endpoint Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers and handles the REST API endpoint for analytics tracking
 */
class ZCUM_Tracker_Endpoint {

    /**
     * Constructor
     *
     * @since 1.0.1
     */
    public function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    /**
     * Register REST API routes
     *
     * @since 1.0.1
     */
    public function register_routes() {
        register_rest_route('zcum/v1', '/track', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'handle_tracking'),
            'permission_callback' => '__return_true', // Public endpoint, nonces handle security
        ));
    }

    /**
     * Handle incoming tracking data
     *
     * @since 1.0.1
     * @param WP_REST_Request $request The REST request object
     * @return WP_REST_Response|WP_Error
     */
    public function handle_tracking($request) {
        // Simple nonce check for protection (sent in headers)
        // Nonce check is optional for public tracking to support caching
        // We do not enforce 403 here because cached pages might have expired nonces
        $nonce = $request->get_header('X-WP-Nonce');
        if ($nonce && !wp_verify_nonce($nonce, 'wp_rest')) {
             // Optional: Log this if needed, but don't block
        }

        $params = $request->get_json_params();

        if (empty($params['post_id']) || empty($params['event_type'])) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Missing data'), 400);
        }

        // Check if analytics is enabled
        if (!ZCUM_Settings::get('enable_analytics', true)) {
            return new WP_REST_Response(array('status' => 'disabled'), 200);
        }

        // Check for role-based exclusion
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            $exclude_roles = ZCUM_Settings::get('exclude_roles', array('administrator'));
            if (!empty($exclude_roles) && array_intersect((array)$user->roles, (array)$exclude_roles)) {
                return new WP_REST_Response(array('status' => 'excluded'), 200);
            }

            // Check if tracking for all logged-in users is disabled
            if (ZCUM_Settings::get('disable_logged_in_tracking')) {
                return new WP_REST_Response(array('status' => 'logged_in_excluded'), 200);
            }
        }

        // Check for IP blacklisting
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $blacklist_raw = ZCUM_Settings::get('ip_blacklist', '');
        if (!empty($blacklist_raw)) {
            $blacklist = array_map('trim', explode("\n", $blacklist_raw));
            if (in_array($ip, $blacklist)) {
                return new WP_REST_Response(array('status' => 'blocked'), 200); // Silent block
            }
        }

        /**
         * Filter whether to allow tracking for this request.
         *
         * @since 1.0.2
         *
         * @param bool            $should_track Whether tracking is allowed.
         * @param WP_REST_Request $request      The current request object.
         */
        if (!apply_filters('zcum_should_track', true, $request)) {
             return new WP_REST_Response(array('status' => 'blocked_by_custom_filter'), 200);
        }

        $engine = new ZCUM_Analytics_Engine();
        
        $event_data = array(
            'post_id'     => intval($params['post_id']),
            'event_type'  => sanitize_key($params['event_type']),
            'event_value' => sanitize_textarea_field($params['event_value'] ?? ''),
            'session_id'  => sanitize_text_field($params['session_id'] ?? ''),
        );

        /**
         * Filter the event data before recording.
         *
         * @since 1.0.2
         *
         * @param array $event_data The prepared event data.
         * @param array $params     Raw request parameters.
         */
        $event_data = apply_filters('zcum_tracker_event_data', $event_data, $params);

        $result = $engine->record_event($event_data);

        if ($result) {
            return new WP_REST_Response(array('status' => 'success', 'id' => $result), 200);
        }

        return new WP_REST_Response(array('status' => 'error', 'message' => 'Failed to record event'), 500);
    }
}
