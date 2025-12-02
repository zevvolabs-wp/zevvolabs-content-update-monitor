<?php
/**
 * Uninstall script for Content Freshness Tracker
 *
 * This file is executed when the plugin is deleted via WordPress admin.
 * It cleans up all plugin data including post meta and cron jobs.
 *
 * @package ContentFreshnessTracker
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Clear scheduled cron events
wp_clear_scheduled_hook('cfm_daily_age_update');

// Clear transients
delete_transient('cfm_dashboard_widget_data');

// Remove post meta for all posts
// Use delete_post_meta_by_key for each meta key (WordPress best practice)
delete_post_meta_by_key('_cfm_age_days');
delete_post_meta_by_key('_cfm_age_category');

// Note: We intentionally do NOT delete the plugin files themselves
// WordPress handles that automatically during plugin deletion
