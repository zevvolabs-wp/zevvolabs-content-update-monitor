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

// Check WordPress version
global $wp_version;
if (version_compare($wp_version, '5.8', '<')) {
    add_action('admin_notices', 'cfm_wp_version_notice');
    return;
}

/**
 * Display WordPress version notice
 *
 * @since 1.0.0
 */
function cfm_wp_version_notice() {
    ?>
    <div class="notice notice-error">
        <p><?php esc_html_e('Content Freshness Monitor requires WordPress 5.8 or higher. Please update WordPress.', 'content-freshness-monitor'); ?></p>
    </div>
    <?php
}

// Define constants
$plugin_data = get_file_data(__FILE__, array('Version' => 'Version'));
define('CFM_VERSION', $plugin_data['Version']);
define('CFM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CFM_PLUGIN_URL', plugin_dir_url(__FILE__));

// Define threshold constants (default values, filterable via cfm_get_threshold functions)
define('CFM_THRESHOLD_FRESH', 180);      // 6 months
define('CFM_THRESHOLD_AGING', 365);      // 12 months  
define('CFM_THRESHOLD_STALE', 730);      // 24 months

/**
 * Get threshold value (filterable)
 *
 * @param string $type Threshold type: 'fresh', 'aging', or 'stale'
 * @return int Threshold value in days
 * @since 1.0.0
 */
function cfm_get_threshold($type) {
    $defaults = array(
        'fresh' => CFM_THRESHOLD_FRESH,
        'aging' => CFM_THRESHOLD_AGING,
        'stale' => CFM_THRESHOLD_STALE,
    );
    
    $default = isset($defaults[$type]) ? $defaults[$type] : 180;
    return apply_filters("cfm_threshold_{$type}", $default);
}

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

/**
 * Plugin activation callback
 *
 * @since 1.0.0
 */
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

/**
 * Plugin deactivation callback
 *
 * @since 1.0.0
 */
function cfm_deactivate() {
    wp_clear_scheduled_hook('cfm_daily_age_update');
}

// Uninstall hook
register_uninstall_hook(__FILE__, 'cfm_uninstall');

/**
 * Uninstall callback - WordPress will call uninstall.php
 * This registration ensures proper cleanup
 *
 * @since 1.0.0
 */
function cfm_uninstall() {
    // The actual uninstall logic is in uninstall.php
    // This hook ensures WordPress calls it properly
}

