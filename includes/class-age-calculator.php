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
        add_action('zcum_daily_age_update', array($this, 'update_all_ages'));
        add_action('save_post', array($this, 'update_single_post'));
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
        // Validate input
        if (!is_numeric($post_id) || $post_id <= 0) {
            return 0;
        }
        
        $post = get_post($post_id);
        
        if (!$post || $post->post_status !== 'publish') {
            return 0;
        }
        
        // Use WordPress date functions for better reliability
        $modified_timestamp = mysql2date('U', $post->post_modified_gmt, false);
        $current_timestamp = time(); // Current GMT timestamp
        
        // Validate timestamps
        if (false === $modified_timestamp || false === $current_timestamp) {
            return 0;
        }
        
        $diff_seconds = $current_timestamp - $modified_timestamp;
        $age_days = floor($diff_seconds / DAY_IN_SECONDS);
        
        return max(0, $age_days); // Never negative
    }

    /**
     * Get age category based on days
     *
     * @since 1.0.0
     * @param int $days Age in days
     * @return string Category identifier
     */
    public static function get_age_category($days) {
        if ($days <= ZCUM_THRESHOLD_FRESH) {
            return 'fresh';
        } elseif ($days <= ZCUM_THRESHOLD_AGING) {
            return 'aging';
        } elseif ($days <= ZCUM_THRESHOLD_STALE) {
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
     * Update all posts' age data via cron
     * Uses batch processing to avoid memory issues on large sites
     *
     * @since 1.0.0
     */
    public function update_all_ages() {
        $batch_size = 100; // Process 100 posts at a time
        $processed_count = 0;
        $error_count = 0;
        $page = 1;
        
        do {
            $post_types = ZCUM_Settings::get('post_types', array('post', 'page'));
            
            $args = array(
                'post_type'      => $post_types,
                'post_status'    => 'publish',
                'posts_per_page' => $batch_size,
                'paged'          => $page,
                'fields'         => 'ids', // Only IDs
                'no_found_rows'  => false, // Need found_rows for pagination
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            );
            
            $post_ids = get_posts($args);
            
            // Error handling for get_posts
            if (is_wp_error($post_ids)) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('CFM: Failed to get posts for age update - ' . $post_ids->get_error_message());
                }
                break;
            }
            
            if (empty($post_ids)) {
                break; // No more posts to process
            }
            
            foreach ($post_ids as $post_id) {
                try {
                    $age_days = self::calculate_age($post_id);
                    $category = self::get_age_category($age_days);
                    
                    $meta_result1 = update_post_meta($post_id, '_zcum_age_days', $age_days);
                    $meta_result2 = update_post_meta($post_id, '_zcum_age_category', $category);
                    
                    if ($meta_result1 !== false && $meta_result2 !== false) {
                        $processed_count++;
                    } else {
                        $error_count++;
                    }
                } catch (Exception $e) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                        error_log(sprintf('CFM: Error updating post %d - %s', $post_id, $e->getMessage()));
                    }
                    $error_count++;
                }
            }
            
            $page++;
            
            // Prevent infinite loops
            if ($page > 1000) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('CFM: Batch processing stopped after 1000 pages to prevent infinite loop');
                }
                break;
            }
            
        } while (count($post_ids) === $batch_size);
        
        // Log results
        if ($error_count > 0 && defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log(sprintf('CFM: Age update completed - %d successful, %d errors', $processed_count, $error_count));
        }
        
        // Clear dashboard cache to reflect updates
        delete_transient('zcum_dashboard_widget_data');
    }

    /**
     * Update single post age data on save
     *
     * @since 1.0.0
     * @param int $post_id Post ID
     */
    public function update_single_post($post_id) {
        // Validate input
        if (!is_numeric($post_id) || $post_id <= 0) {
            return;
        }
        
        if (wp_is_post_revision($post_id)) {
            return;
        }
        
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }
        
        try {
            $age_days = self::calculate_age($post_id);
            $category = self::get_age_category($age_days);
            
            update_post_meta($post_id, '_zcum_age_days', $age_days);
            update_post_meta($post_id, '_zcum_age_category', $category);
            
            // Clear dashboard cache
            delete_transient('zcum_dashboard_widget_data');
        } catch (Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log(sprintf('CFM: Error updating single post %d - %s', $post_id, $e->getMessage()));
            }
        }
    }

    /**
     * Clear cache on post deletion
     *
     * @since 1.0.0
     * @param int $post_id Post ID
     */
    public function clear_cache($post_id) {
        // Validate input
        if (!is_numeric($post_id) || $post_id <= 0) {
            return;
        }
        
        if (wp_is_post_revision($post_id)) {
            return;
        }
        
        delete_transient('zcum_dashboard_widget_data');
    }
}
