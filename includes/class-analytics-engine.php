<?php
/**
 * Analytics Engine Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles data collection, aggregation, and retrieval for analytics
 */
class ZCUM_Analytics_Engine {

    /**
     * Constructor
     *
     * @since 1.0.1
     */
    public function __construct() {
        add_action('zcum_cleanup_analytics', array($this, 'purge_old_data'));
        
        // Check and create table if needed (runs once)
        $this->ensure_table_exists();
    }
    
    /**
     * Ensure analytics table exists (auto-create if missing)
     * Only runs once per installation
     * 
     * @since 1.0.1
     */
    private function ensure_table_exists() {
        // Check if we've already verified the table exists
        $table_checked = get_option('zcum_analytics_table_checked', false);
        
        if ($table_checked) {
            return; // Already checked, skip
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';
        
        // Check if table exists
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        
        if (!$table_exists) {
            self::create_table();
        }
        
        // Mark as checked so we don't run this again
        update_option('zcum_analytics_table_checked', true, false);
    }

    /**
     * Create the analytics database table
     *
     * @since 1.0.1
     */
    public static function create_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id bigint(20) UNSIGNED NOT NULL,
            event_type varchar(20) NOT NULL,
            event_value text,
            session_id varchar(64),
            user_id bigint(20) UNSIGNED NULL,
            ip_address varchar(45),
            user_agent varchar(255),
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Record an analytics event
     *
     * @since 1.0.1
     * @param array $data Event data
     * @return int|bool Insert ID or false on failure
     */
    public function record_event($data) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';

        $defaults = array(
            'post_id'     => 0,
            'event_type'  => '',
            'event_value' => '',
            'session_id'  => '',
            'user_id'     => get_current_user_id(),
            'ip_address'  => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent'  => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
            'created_at'  => current_time('mysql', true),
        );

        $record = wp_parse_args($data, $defaults);

        // Basic validation
        if (empty($record['post_id']) || empty($record['event_type'])) {
            return false;
        }

        // Sanitize data
        $record['post_id']     = absint($record['post_id']);
        $record['event_type']  = sanitize_key($record['event_type']);
        $record['event_value'] = sanitize_textarea_field($record['event_value']);
        $record['session_id']  = sanitize_text_field($record['session_id']);
        $record['user_id']     = absint($record['user_id']);
        $record['ip_address']  = sanitize_text_field($record['ip_address']);
        $record['user_agent']  = sanitize_text_field($record['user_agent']);
        $record['created_at']  = sanitize_text_field($record['created_at']);

        // Anonymize IP if setting enabled
        if (ZCUM_Settings::get('anonymize_ip')) {
            $record['ip_address'] = wp_privacy_anonymize_ip($record['ip_address']);
        }

        $result = $wpdb->insert($table_name, $record); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        if ($result) {
            $insert_id = $wpdb->insert_id;
            // Note: Cache is cleared during scheduled purges, not on every event for performance
            $this->update_post_meta_aggregates($record['post_id'], $record['event_type'], $record['event_value']);
            return $insert_id;
        }

        return false;
    }

    /**
     * Update post meta aggregates for quick access
     *
     * @since 1.0.1
     * @param int $post_id Post ID
     * @param string $type Event type (view, click, time)
     * @param mixed $value Event value
     */
    private function update_post_meta_aggregates($post_id, $type, $value) {
        switch ($type) {
            case 'view':
                $count = (int) get_post_meta($post_id, '_zcum_total_views', true);
                update_post_meta($post_id, '_zcum_total_views', $count + 1);
                break;
            case 'click':
                $count = (int) get_post_meta($post_id, '_zcum_total_clicks', true);
                update_post_meta($post_id, '_zcum_total_clicks', $count + 1);
                break;
            case 'time':
                $total = get_post_meta($post_id, '_zcum_time_total', true);
                if ('' === $total) {
                    // The log already includes this event
                    $total = $this->rebuild_time_total($post_id);
                } else {
                    $total = (int) $total + absint($value);
                }
                update_post_meta($post_id, '_zcum_time_total', $total);
                break;
        }

        // Average per visit, since one visit can send several time events
        $views = (int) get_post_meta($post_id, '_zcum_total_views', true);
        $total = get_post_meta($post_id, '_zcum_time_total', true);
        if ('' !== $total && $views > 0) {
            update_post_meta($post_id, '_zcum_avg_time', round((int) $total / $views, 2));
        }

        // Re-calculate engagement score
        $this->update_engagement_score($post_id);
    }

    /**
     * Estimate total reading time, scaling logged visits to lifetime views
     *
     * @since 1.1.0
     * @param int $post_id Post ID
     * @return int Seconds
     */
    private function rebuild_time_total($post_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT SUM(CASE WHEN event_type = 'time' THEN LEAST(CAST(event_value AS UNSIGNED), 3600) ELSE 0 END) as seconds,
                    SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) as views
             FROM $table_name WHERE post_id = %d",
            $post_id
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $views = max((int) $row->views, (int) get_post_meta($post_id, '_zcum_total_views', true));
        return $row->views > 0 ? (int) round($row->seconds / $row->views * $views) : (int) $row->seconds;
    }

    /**
     * Update engagement score for a post
     * Formula: (Views * 1) + (Clicks * 5) + (AvgTime * 0.1)
     *
     * @since 1.0.1
     * @param int $post_id Post ID
     */
    private function update_engagement_score($post_id) {
        $views = (int) get_post_meta($post_id, '_zcum_total_views', true);
        $clicks = (int) get_post_meta($post_id, '_zcum_total_clicks', true);
        $avg_time = (float) get_post_meta($post_id, '_zcum_avg_time', true);

        $score = ($views * 1) + ($clicks * 5) + ($avg_time * 0.1);

        /**
         * Filter the engagement score calculation.
         *
         * @since 1.0.2
         *
         * @param float $score    The calculated score.
         * @param int   $views    Total views.
         * @param int   $clicks   Total clicks.
         * @param float $avg_time Average time on page.
         * @param int   $post_id  The post ID.
         */
        $score = apply_filters('zcum_engagement_score', $score, $views, $clicks, $avg_time, $post_id);

        update_post_meta($post_id, '_zcum_engagement_score', round($score, 2));
    }

    /**
     * Get analytics statistics
     *
     * @since 1.0.1
     * @param array $args Filter arguments
     * @return array Analytics data
     */
    public function get_stats($args = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';

        $days = isset($args['days']) ? absint($args['days']) : 30;
        $post_type = isset($args['post_type']) ? sanitize_key($args['post_type']) : 'any';
        
        // Check cache first
        $cache_key = self::cache_key($days . '_' . $post_type);
        $cached = get_transient($cache_key);
        if (false !== $cached) {
            return $cached;
        }

        $date_limit = gmdate('Y-m-d H:i:s', strtotime("-$days days"));

        $where = array($wpdb->prepare("a.created_at >= %s", $date_limit));
        
        if ($post_type !== 'any') {
            $where[] = $wpdb->prepare("p.post_type = %s", $post_type);
        }
        
        $where_sql = implode(' AND ', $where);

        /**
         * Filter the WHERE clause for analytics stats query.
         *
         * @since 1.0.2
         *
         * @param string $where_sql The WHERE clause string.
         * @param array  $args      Original arguments passed to get_stats.
         */
        $where_sql = apply_filters('zcum_analytics_query_where', $where_sql, $args);

        $stats = array(
            'summary' => array(
                'views'        => 0,
                'unique_views' => 0,
                'clicks'       => 0,
                'time'         => 0,
            ),
            'timeline' => array(),
            'health'   => array(),
        );

        // Get summary counts
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $summary = $wpdb->get_results("SELECT a.event_type, COUNT(*) as count, SUM(CASE WHEN a.event_type = 'time' THEN CAST(a.event_value AS UNSIGNED) ELSE 0 END) as total_time, COUNT(DISTINCT a.session_id) as distinct_users
             FROM {$table_name} a 
             JOIN {$wpdb->posts} p ON a.post_id = p.ID
             WHERE $where_sql 
             GROUP BY a.event_type", ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $total_time = 0;
        foreach ($summary as $row) {
            if ($row['event_type'] === 'view') {
                $stats['summary']['views'] = (int) $row['count'];
                $stats['summary']['unique_views'] = (int) $row['distinct_users'];
            } elseif ($row['event_type'] === 'click') {
                $stats['summary']['clicks'] = (int) $row['count'];
            } elseif ($row['event_type'] === 'time') {
                $total_time = (int) $row['total_time'];
            }
        }
        if ($stats['summary']['views'] > 0) {
            $stats['summary']['time'] = round($total_time / $stats['summary']['views'], 1);
        }

        // Get timeline data
        // Count per minute in UTC, then group by day in the site's timezone
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $minutes = $wpdb->get_results("SELECT LEFT(a.created_at, 16) as minute, COUNT(*) as total
             FROM {$table_name} a 
             JOIN {$wpdb->posts} p ON a.post_id = p.ID
             WHERE a.event_type = 'view' AND $where_sql 
             GROUP BY minute
             ORDER BY minute ASC", ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $timeline_data = array();
        foreach ($minutes as $row) {
            $day = get_date_from_gmt($row['minute'] . ':00', 'Y-m-d');
            if (!isset($timeline_data[$day])) {
                $timeline_data[$day] = 0;
            }
            $timeline_data[$day] += (int) $row['total'];
        }

        $timeline = array();
        foreach ($timeline_data as $date => $count) {
            $timeline[] = array('date' => $date, 'count' => $count);
        }
        
        // Get health distribution (Real Data)
        $threshold_fresh = zcum_get_threshold('fresh');
        $threshold_aging = zcum_get_threshold('aging');
        $threshold_stale = zcum_get_threshold('stale');
        
        $post_types_arr = ZCUM_Settings::get_post_types();
        $health_counts = array();

        if ($post_types_arr) {
            $placeholders = implode(',', array_fill(0, count($post_types_arr), '%s'));
            $sql = "SELECT SUM(age <= %d) AS fresh, SUM(age > %d AND age <= %d) AS aging,
                    SUM(age > %d AND age <= %d) AS stale, SUM(age > %d) AS very_stale
                FROM (
                    SELECT " . ZCUM_Age_Calculator::age_sql('p') . " AS age
                    FROM {$wpdb->posts} p" . ZCUM_Age_Calculator::review_join('p') . "
                    WHERE p.post_status = 'publish' AND p.post_type IN ($placeholders)
                ) ages";
            $params = array($threshold_fresh, $threshold_fresh, $threshold_aging, $threshold_aging, $threshold_stale, $threshold_stale);

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $health_counts = $wpdb->get_row($wpdb->prepare($sql, array_merge($params, $post_types_arr)), ARRAY_A);
        }

        $stats['health'] = array(
            (int)($health_counts['fresh'] ?? 0),
            (int)($health_counts['aging'] ?? 0),
            (int)($health_counts['stale'] ?? 0),
            (int)($health_counts['very_stale'] ?? 0)
        );

        $stats['timeline'] = $timeline;

        /**
         * Filter the final analytics stats.
         *
         * @since 1.0.2
         *
         * @param array $stats Calculated stats.
         * @param array $args  Original arguments passed to get_stats.
         */
        $stats = apply_filters('zcum_analytics_stats_result', $stats, $args);

        set_transient($cache_key, $stats, HOUR_IN_SECONDS);

        return $stats;
    }

    /**
     * Get health score (0-100) based on content freshness.
     * Used for determining if we should ask for feedback.
     * 
     * @return float Score (0-100)
     * @since 1.0.2
     */
    public function get_health_score() {
        // Use existing stats cache (defaults to 30 days) to avoid new DB queries
        $stats = $this->get_stats(array('days' => 30));
        
        // $stats['health'] = [fresh, aging, stale, very_stale]
        $fresh      = isset($stats['health'][0]) ? (int)$stats['health'][0] : 0;
        $aging      = isset($stats['health'][1]) ? (int)$stats['health'][1] : 0;
        $stale      = isset($stats['health'][2]) ? (int)$stats['health'][2] : 0;
        $very_stale = isset($stats['health'][3]) ? (int)$stats['health'][3] : 0;
        
        $total = $fresh + $aging + $stale + $very_stale;
        
        if ($total === 0) {
            return 100.0; // Benefit of the doubt for new installs
        }

        // Formula: Fresh (100%), Aging (50%), Stale/Very Stale (0%)
        // Score = ( (Fresh * 1) + (Aging * 0.5) ) / Total
        $raw_score = (($fresh * 1.0) + ($aging * 0.5));
        $percentage = ($raw_score / $total) * 100;
        
        return round($percentage, 2);
    }

    /**
     * Get top content based on views/score
     */
    public function get_top_content($args = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';
        
        $days = isset($args['days']) ? absint($args['days']) : 30;
        $post_type = isset($args['post_type']) ? sanitize_key($args['post_type']) : 'any';
        $date_limit = gmdate('Y-m-d H:i:s', strtotime("-$days days"));

        $where = array($wpdb->prepare("a.created_at >= %s", $date_limit));
        if ($post_type !== 'any') {
            $where[] = $wpdb->prepare("p.post_type = %s", $post_type);
        }
        $where_sql = implode(' AND ', $where);

        /**
         * Filter the WHERE clause for top content query.
         *
         * @since 1.0.2
         *
         * @param string $where_sql The WHERE clause string.
         * @param array  $args      Original arguments passed to get_top_content.
         */
        $where_sql = apply_filters('zcum_top_content_query_where', $where_sql, $args);

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $sql = "SELECT 
                a.post_id, 
                COUNT(CASE WHEN a.event_type = 'view' THEN 1 END) as views,
                COUNT(DISTINCT CASE WHEN a.event_type = 'view' THEN a.session_id END) as unique_views,
                COUNT(CASE WHEN a.event_type = 'click' THEN 1 END) as clicks,
                SUM(CASE WHEN a.event_type = 'time' THEN CAST(a.event_value AS UNSIGNED) ELSE 0 END) / NULLIF(COUNT(CASE WHEN a.event_type = 'view' THEN 1 END), 0) as avg_time
             FROM {$table_name} a 
             JOIN {$wpdb->posts} p ON a.post_id = p.ID
             WHERE $where_sql 
             GROUP BY a.post_id 
             HAVING views > 0
             ORDER BY views DESC 
             LIMIT 5";
             
        $results = $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ($results as &$row) {
            $row['title'] = get_the_title($row['post_id']);
            $row['views'] = (int)$row['views'];
            $row['unique_views'] = (int)$row['unique_views'];
            $row['clicks'] = (int)$row['clicks'];
            $row['avg_time'] = round((float)$row['avg_time'], 1);
            
            // Calculate slice score dynamically for this period
            // Score = Views + (Clicks * 5) + (Avg Time * 0.1)
            $score_val = ($row['views'] * 1) + ($row['clicks'] * 5) + ($row['avg_time'] * 0.1);

            /**
             * Filter the engagement score calculation (display context).
             *
             * @since 1.0.2
             *
             * @param float $score    The calculated score.
             * @param int   $views    Total views.
             * @param int   $clicks   Total clicks.
             * @param float $avg_time Average time on page.
             * @param int   $post_id  The post ID.
             */
            $row['score'] = round(apply_filters('zcum_engagement_score', $score_val, $row['views'], $row['clicks'], $row['avg_time'], $row['post_id']), 1);
            
            $row['age'] = ZCUM_Age_Calculator::format_age_display(ZCUM_Age_Calculator::calculate_age($row['post_id']));
        }

        return apply_filters('zcum_top_content_result', $results, $args);
    }

    /**
     * Purge old analytics data based on retention setting
     * 
     * @since 1.0.1
     */
    public function purge_old_data() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';
        
        $retention_days = max(1, absint(ZCUM_Settings::get('retention_days', 90)));
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $table_name WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)",
            $retention_days
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery
        
        // Clear cache after purge
        self::clear_stats_cache();
    }

    /**
     * SQL join for one meta value per post, exposed as $alias.meta_value
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @param string $alias Alias for the joined value
     * @param string $key   Meta key
     * @param string $type  SQL type to cast to
     * @return string
     */
    public static function meta_join($posts, $alias, $key, $type) {
        global $wpdb;
        // Grouped so that duplicate meta rows cannot repeat posts
        return " LEFT JOIN (SELECT post_id, MAX(CAST(meta_value AS $type)) AS meta_value FROM {$wpdb->postmeta} WHERE meta_key = '$key' GROUP BY post_id) $alias ON $alias.post_id = $posts.ID";
    }

    /**
     * Build a cache key that clear_stats_cache() invalidates
     *
     * @since 1.1.0
     * @param string $name Name of the cached data
     * @return string
     */
    public static function cache_key($name) {
        return 'zcum_stats_' . get_option('zcum_stats_version', '0') . '_' . $name;
    }

    /**
     * Clear all analytics stats caches
     * 
     * @since 1.0.1
     */
    public static function clear_stats_cache() {
        global $wpdb;
        
        // Also invalidates copies in a persistent object cache
        update_option('zcum_stats_version', uniqid(), false);

        // Delete all zcum_stats transients
        // phpcs:disable WordPress.DB.DirectDatabaseQuery
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '%transient_zcum_stats_%' 
             OR option_name LIKE '%transient_timeout_zcum_stats_%'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Reset/Truncate all analytics data
     * 
     * @since 1.0.1
     * @return bool|int False on failure, number of rows affected (or true) on success
     */
    public static function reset_analytics() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'zcum_analytics';
        
        // Truncate table
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $result = $wpdb->query("TRUNCATE TABLE $table_name"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        self::clear_stats_cache();
        
        // Keep review dates: they are not analytics
        foreach (array('_zcum_total_views', '_zcum_total_clicks', '_zcum_time_total', '_zcum_avg_time', '_zcum_engagement_score') as $key) {
            delete_post_meta_by_key($key);
        }
        
        return $result;
    }
}
