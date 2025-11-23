<?php
/**
 * Plugin Name:       Content Freshness Monitor
 * Plugin URI:        https://wordpress.org/plugins/content-freshness-monitor/
 * Description:       Monitor content age and track outdated posts needing updates. Dashboard widget shows oldest content with color-coded indicators.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            zevvolabs
 * Author URI:        https://profiles.wordpress.org/zevvolabs/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       content-freshness-monitor
 * Domain Path:       /languages
 * Donate link:       https://ko-fi.com/zevvolabs
 *
 * @package ContentFreshnessMonitor
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

// Define constants
$plugin_data = get_file_data(__FILE__, array('Version' => 'Version'));
define('CFM_VERSION', $plugin_data['Version']);
define('CFM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CFM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CFM_THRESHOLD_FRESH', 180);      // 6 months
define('CFM_THRESHOLD_AGING', 365);      // 12 months  
define('CFM_THRESHOLD_STALE', 730);      // 24 months

// Include class files
require_once CFM_PLUGIN_DIR . 'includes/class-age-calculator.php';
require_once CFM_PLUGIN_DIR . 'includes/class-dashboard-widget.php';
require_once CFM_PLUGIN_DIR . 'includes/class-list-table.php';

// Initialize classes
new CFM_Age_Calculator();
new CFM_Dashboard_Widget();
new CFM_List_Table();

// Activation hook
register_activation_hook(__FILE__, 'cfm_activate');

function cfm_activate() {
    if (!wp_next_scheduled('cfm_daily_age_update')) {
        wp_schedule_event(time(), 'daily', 'cfm_daily_age_update');
    }
    
    if (class_exists('CFM_Age_Calculator')) {
        $calculator = new CFM_Age_Calculator();
        $calculator->update_all_ages();
    }
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'cfm_deactivate');

function cfm_deactivate() {
    wp_clear_scheduled_hook('cfm_daily_age_update');
}

