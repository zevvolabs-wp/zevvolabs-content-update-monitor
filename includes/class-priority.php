<?php
/**
 * Update Priority Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.1.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ranks content by how urgently it needs updating, using age and views
 */
class ZCUM_Priority {

    /**
     * Get the update priority for a post
     *
     * @since 1.1.0
     * @param int $post_id Post ID
     * @return string 'critical', 'high', 'medium' or 'low'
     */
    public static function get($post_id) {
        $category = ZCUM_Age_Calculator::get_age_category(ZCUM_Age_Calculator::calculate_age($post_id));
        $popular  = (int) get_post_meta($post_id, '_zcum_total_views', true) >= self::high_views_threshold();

        switch ($category) {
            case 'very-stale':
                return $popular ? 'critical' : 'high';
            case 'stale':
                return $popular ? 'high' : 'medium';
            case 'aging':
                return $popular ? 'medium' : 'low';
            default:
                return 'low';
        }
    }

    /**
     * Get the translated label for a priority
     *
     * @since 1.1.0
     * @param string $priority Priority identifier
     * @return string
     */
    public static function label($priority) {
        $labels = array(
            'critical' => __('Critical', 'zevvolabs-content-update-monitor'),
            'high'     => __('High', 'zevvolabs-content-update-monitor'),
            'medium'   => __('Medium', 'zevvolabs-content-update-monitor'),
            'low'      => __('Low', 'zevvolabs-content-update-monitor'),
        );
        return isset($labels[$priority]) ? $labels[$priority] : '';
    }

    /**
     * Views from which a post counts as popular: the site average, at least 10
     *
     * @since 1.1.0
     * @return int
     */
    public static function high_views_threshold() {
        $cache_key = ZCUM_Analytics_Engine::cache_key('high_views');
        $threshold = get_transient($cache_key);

        if (false === $threshold) {
            global $wpdb;
            $types   = ZCUM_Settings::get_post_types();
            $average = 0;
            if ($types) {
                $placeholders = implode(',', array_fill(0, count($types), '%s'));
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
                $average = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(CAST(m.meta_value AS UNSIGNED))
                     FROM {$wpdb->postmeta} m
                     JOIN {$wpdb->posts} p ON p.ID = m.post_id
                     WHERE m.meta_key = '_zcum_total_views' AND CAST(m.meta_value AS UNSIGNED) > 0
                     AND p.post_status = 'publish' AND p.post_type IN ($placeholders)",
                    $types
                ));
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
            }
            $threshold = max(10, (int) ceil((float) $average));
            set_transient($cache_key, $threshold, HOUR_IN_SECONDS);
        }

        /**
         * Filter the number of views from which a post counts as popular.
         *
         * @since 1.1.0
         *
         * @param int $threshold View count.
         */
        return (int) apply_filters('zcum_high_views_threshold', (int) $threshold);
    }

    /**
     * SQL rank from 1 (critical) to 4 (low), matching get(). Needs review_join() and views_join().
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @return string
     */
    public static function rank_sql($posts) {
        $age     = ZCUM_Age_Calculator::age_sql($posts);
        $popular = 'COALESCE(zcum_v.meta_value, 0) >= ' . (int) self::high_views_threshold();
        $fresh   = (int) zcum_get_threshold('fresh');
        $aging   = (int) zcum_get_threshold('aging');
        $stale   = (int) zcum_get_threshold('stale');

        return "CASE
            WHEN $age <= $fresh THEN 4
            WHEN $age <= $aging THEN IF($popular, 3, 4)
            WHEN $age <= $stale THEN IF($popular, 2, 3)
            ELSE IF($popular, 1, 2) END";
    }

    /**
     * Print the priority badge for a post
     *
     * @since 1.1.0
     * @param int $post_id Post ID
     */
    public static function render_badge($post_id) {
        $priority = self::get($post_id);
        printf(
            '<span class="zcum-priority zcum-priority-%s">%s</span>',
            esc_attr($priority),
            esc_html(self::label($priority))
        );
    }

    /**
     * SQL join that exposes total views as zcum_v.meta_value
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @return string
     */
    public static function views_join($posts) {
        return ZCUM_Analytics_Engine::meta_join($posts, 'zcum_v', '_zcum_total_views', 'UNSIGNED');
    }

    /**
     * Get published, monitored posts that need attention
     *
     * @since 1.1.0
     * @param int    $limit   Maximum number of posts
     * @param string $orderby 'age' (oldest first) or 'priority' (most urgent first)
     * @param int    $min_age Only include posts older than this many days
     * @return int[] Post IDs
     */
    public static function get_post_ids($limit, $orderby = 'age', $min_age = -1) {
        global $wpdb;
        $types = ZCUM_Settings::get_post_types();
        if (!$types) {
            return array();
        }

        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        $joins = ZCUM_Age_Calculator::review_join('p') . self::views_join('p');
        $age   = ZCUM_Age_Calculator::age_sql('p');
        $date  = ZCUM_Age_Calculator::date_sql('p');
        $order = 'priority' === $orderby ? self::rank_sql('p') . ' ASC, ' : '';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p $joins
             WHERE p.post_status = 'publish' AND p.post_type IN ($placeholders) AND $age > %d
             ORDER BY $order $date ASC, p.ID ASC LIMIT %d",
            array_merge($types, array((int) $min_age, (int) $limit))
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return array_map('intval', $ids);
    }

    /**
     * Load posts and their meta in two queries, skipping deleted ones
     *
     * @since 1.1.0
     * @param int[] $ids Post IDs
     * @return WP_Post[]
     */
    public static function load_posts($ids) {
        _prime_post_caches($ids, false, true);
        return array_filter(array_map('get_post', $ids));
    }
}
