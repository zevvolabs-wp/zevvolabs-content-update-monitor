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
            'permission_callback' => '__return_true', // Public: input is validated instead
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
        $params = $request->get_json_params();

        if (empty($params['post_id']) || empty($params['event_type'])) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Missing data'), 400);
        }

        if (!ZCUM_Settings::get('enable_analytics', true)) {
            return new WP_REST_Response(array('status' => 'disabled'), 200);
        }

        $post_id    = is_scalar($params['post_id']) ? absint($params['post_id']) : 0;
        $event_type = is_scalar($params['event_type']) ? sanitize_key($params['event_type']) : '';
        $value      = $this->clean_value($event_type, $params['event_value'] ?? '');

        if (false === $value
            || 'publish' !== get_post_status($post_id)
            || !in_array(get_post_type($post_id), ZCUM_Settings::get_post_types(), true)
        ) {
            return new WP_REST_Response(array('status' => 'error', 'message' => 'Invalid data'), 400);
        }

        if (('click' === $event_type && !ZCUM_Settings::get('enable_click_tracking', true))
            || ('time' === $event_type && !ZCUM_Settings::get('enable_time_tracking', true))
        ) {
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

        if ($this->is_rate_limited($ip)) {
            return new WP_REST_Response(array('status' => 'rate_limited'), 429);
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
            'post_id'     => $post_id,
            'event_type'  => $event_type,
            'event_value' => $value,
            // Built here so that cached pages do not merge visitors
            'session_id'  => wp_hash($ip . (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '')),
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

    /**
     * Validate an event value
     *
     * @since 1.1.0
     * @param string $type  Event type
     * @param mixed  $value Raw value
     * @return string|int|false Clean value, or false if the event is not valid
     */
    private function clean_value($type, $value) {
        if (!is_scalar($value)) {
            return false;
        }

        switch ($type) {
            case 'view':
                return '';
            case 'click':
                $url = esc_url_raw(substr((string) $value, 0, 2000), array('http', 'https', 'mailto', 'tel'));
                return '' === $url ? false : $url;
            case 'time':
                $seconds = min(HOUR_IN_SECONDS, (int) $value);
                return $seconds > 0 ? $seconds : false;
            default:
                return false;
        }
    }

    /**
     * Whether an address has sent too many events in the last minute
     *
     * @since 1.1.0
     * @param string $ip Visitor IP address
     * @return bool
     */
    private function is_rate_limited($ip) {
        /**
         * Filter how many events one IP address may send per minute (0 = no limit).
         *
         * @since 1.1.0
         *
         * @param int $limit Events per minute.
         */
        $limit = (int) apply_filters('zcum_rate_limit', 300);
        if ($limit <= 0 || '' === $ip) {
            return false;
        }

        if (ZCUM_Settings::get('anonymize_ip')) {
            $ip = wp_privacy_anonymize_ip($ip);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'zcum_analytics';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE created_at > %s AND ip_address = %s",
            gmdate('Y-m-d H:i:s', time() - MINUTE_IN_SECONDS),
            $ip
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $count >= $limit;
    }
}
