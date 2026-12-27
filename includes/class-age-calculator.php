<?php
/**
 * Age Calculator Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles age calculation, categorization, and formatting for posts
 */
class ZCUM_Age_Calculator {

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    public function __construct() {
        add_action('save_post', array($this, 'clear_cache'));
        add_action('delete_post', array($this, 'clear_cache'));
    }

    /**
     * Calculate age in days for a post
     *
     * @since 1.0.0
     * @param int $post_id Post ID
     * @return int Age in days
     */
    public static function calculate_age($post_id) {
        $post = get_post($post_id);
        if (!$post || 'publish' !== $post->post_status) {
            return 0;
        }

        // Freshness counts from the last edit or review; both are 'Y-m-d H:i:s', so the later one sorts higher
        $date = max($post->post_modified_gmt, (string) get_post_meta($post->ID, '_zcum_reviewed_at', true));

        return max(0, (int) floor((time() - strtotime($date . ' UTC')) / DAY_IN_SECONDS));
    }

    /**
     * Record that a post was reviewed and is still accurate
     *
     * @since 1.1.0
     * @param int $post_id Post ID
     */
    public static function mark_reviewed($post_id) {
        update_post_meta($post_id, '_zcum_reviewed_at', current_time('mysql', true));
        ZCUM_Settings::clear_caches();
    }

    /**
     * SQL join that exposes the review date as zcum_r.meta_value
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @return string
     */
    public static function review_join($posts) {
        return ZCUM_Analytics_Engine::meta_join($posts, 'zcum_r', '_zcum_reviewed_at', 'DATETIME');
    }

    /**
     * SQL for the date freshness counts from. Needs review_join().
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @return string
     */
    public static function date_sql($posts) {
        return "GREATEST($posts.post_modified_gmt, COALESCE(zcum_r.meta_value, $posts.post_modified_gmt))";
    }

    /**
     * SQL for the age in whole days, matching calculate_age(). Needs review_join().
     *
     * @since 1.1.0
     * @param string $posts Alias or name of the posts table
     * @return string
     */
    public static function age_sql($posts) {
        return 'TIMESTAMPDIFF(DAY, ' . self::date_sql($posts) . ', UTC_TIMESTAMP())';
    }

    /**
     * Label for a category including its range in days
     *
     * @since 1.1.0
     * @param string $category Category identifier
     * @return string
     */
    public static function get_range_label($category) {
        $fresh = zcum_get_threshold('fresh');
        $aging = zcum_get_threshold('aging');
        $stale = zcum_get_threshold('stale');

        switch ($category) {
            case 'fresh':
                // translators: %d: Number of days.
                return sprintf(__('Fresh (0-%d days)', 'zevvolabs-content-update-monitor'), $fresh);
            case 'aging':
                // translators: %1$d: First day, %2$d: Last day.
                return sprintf(__('Aging (%1$d-%2$d days)', 'zevvolabs-content-update-monitor'), $fresh + 1, $aging);
            case 'stale':
                // translators: %1$d: First day, %2$d: Last day.
                return sprintf(__('Stale (%1$d-%2$d days)', 'zevvolabs-content-update-monitor'), $aging + 1, $stale);
            default:
                // translators: %d: Number of days.
                return sprintf(__('Very Stale (over %d days)', 'zevvolabs-content-update-monitor'), $stale);
        }
    }

    /**
     * Get age category based on days
     *
     * @since 1.0.0
     * @param int $days Age in days
     * @return string Category identifier
     */
    public static function get_age_category($days) {
        if ($days <= zcum_get_threshold('fresh')) {
            return 'fresh';
        } elseif ($days <= zcum_get_threshold('aging')) {
            return 'aging';
        } elseif ($days <= zcum_get_threshold('stale')) {
            return 'stale';
        } else {
            return 'very-stale';
        }
    }

    /**
     * Format age for display
     *
     * @since 1.0.0
     * @param int $days Age in days
     * @return string Formatted age string
     */
    public static function format_age_display($days) {
        if ($days === 0) {
            return __('Today', 'zevvolabs-content-update-monitor');
        } elseif ($days === 1) {
            return __('1 day ago', 'zevvolabs-content-update-monitor');
        } elseif ($days < 30) {
            // translators: %d: Number of days.
            $days_text = _n('%d day ago', '%d days ago', $days, 'zevvolabs-content-update-monitor');
            return sprintf($days_text, $days);
        } elseif ($days < 365) {
            $months = floor($days / 30);
            // translators: %d: Number of months.
            $months_text = _n('%d month ago', '%d months ago', $months, 'zevvolabs-content-update-monitor');
            return sprintf($months_text, $months);
        } else {
            $years = round($days / 365, 1);
            $years_formatted = number_format_i18n($years, 1);
            // translators: %s: Number of years (formatted with decimals).
            $years_text = __('%s years ago', 'zevvolabs-content-update-monitor');
            return sprintf($years_text, $years_formatted);
        }
    }

    /**
     * Get color for age category
     *
     * @since 1.0.0
     * @param string $category Age category
     * @return string CSS color value
     */
    public static function get_category_color($category) {
        $colors = array(
            'fresh' => '#2E7D32',      // Darker green for WCAG AA compliance
            'aging' => '#B8860B',      // Darker yellow for WCAG AA compliance
            'stale' => '#E65100',      // Darker orange for WCAG AA compliance
            'very-stale' => '#C62828', // Darker red for WCAG AA compliance
        );
        
        return isset($colors[$category]) ? $colors[$category] : '#666666';
    }

    /**
     * Clear the widget cache when content is saved or deleted
     *
     * @since 1.0.0
     * @param int $post_id Post ID
     */
    public function clear_cache($post_id) {
        if (!wp_is_post_revision($post_id)) {
            delete_transient('zcum_dashboard_widget_data');
        }
    }
}
