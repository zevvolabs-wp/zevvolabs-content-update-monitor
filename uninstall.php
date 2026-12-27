<?php
/**
 * Uninstall script for Content Freshness Monitor
 *
 * Removes the analytics table, options, post meta, transients and cron jobs.
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Remove all plugin data from the current site
 *
 * @since 1.1.0
 */
function zcum_uninstall_site() {
    global $wpdb;

    foreach (array('zcum_daily_age_update', 'zcum_cleanup_analytics', 'zcum_weekly_digest') as $hook) {
        wp_clear_scheduled_hook($hook);
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}zcum_analytics");

    $zcum_keys = $wpdb->get_col($wpdb->prepare(
        "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_zcum_') . '%'
    ));
    array_map('delete_post_meta_by_key', $zcum_keys);

    $zcum_options = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('zcum_') . '%',
        $wpdb->esc_like('_transient_zcum_') . '%',
        $wpdb->esc_like('_transient_timeout_zcum_') . '%'
    ));
    array_map('delete_option', $zcum_options);
    // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $zcum_site_id) {
        switch_to_blog($zcum_site_id);
        zcum_uninstall_site();
        restore_current_blog();
    }
} else {
    zcum_uninstall_site();
}
