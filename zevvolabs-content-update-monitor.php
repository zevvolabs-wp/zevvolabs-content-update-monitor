<?php
/**
 * Plugin Name:       Zevvolabs Content Update Monitor
 * Plugin URI:        https://wordpress.org/plugins/zevvolabs-content-update-monitor/
 * Description:       Monitor content age and track outdated posts needing updates. Dashboard widget shows oldest content with color-coded indicators.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            zevvolabs
 * Author URI:        https://profiles.wordpress.org/zevvolabs/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zevvolabs-content-update-monitor
 * Donate link:       https://ko-fi.com/zevvolabs
 *
 * @package ZevvolabsContentUpdateMonitor
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

// Check WordPress version
if (version_compare(get_bloginfo('version'), '5.8', '<')) {
    add_action('admin_notices', 'zcum_wp_version_notice');
    return;
}

/**
 * Display WordPress version notice
 *
 * @since 1.0.0
 */
function zcum_wp_version_notice() {
    ?>
    <div class="notice notice-error">
        <p><?php esc_html_e('Zevvolabs Content Update Monitor requires WordPress 5.8 or higher. Please update WordPress.', 'zevvolabs-content-update-monitor'); ?></p>
    </div>
    <?php
}

// Define constants
$zcum_plugin_data = get_file_data(__FILE__, array('Version' => 'Version'));
define('ZCUM_VERSION', $zcum_plugin_data['Version']);
define('ZCUM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ZCUM_PLUGIN_URL', plugin_dir_url(__FILE__));

// Define threshold constants (default values, filterable via zcum_get_threshold functions)
define('ZCUM_THRESHOLD_FRESH', 180);      // 6 months
define('ZCUM_THRESHOLD_AGING', 365);      // 12 months  
define('ZCUM_THRESHOLD_STALE', 730);      // 24 months

/**
 * Get threshold value (filterable)
 *
 * @param string $type Threshold type: 'fresh', 'aging', or 'stale'
 * @return int Threshold value in days
 * @since 1.0.0
 */
function zcum_get_threshold($type) {
    $defaults = array(
        'fresh' => ZCUM_THRESHOLD_FRESH,
        'aging' => ZCUM_THRESHOLD_AGING,
        'stale' => ZCUM_THRESHOLD_STALE,
    );
    
    $default = isset($defaults[$type]) ? $defaults[$type] : 180;
    return apply_filters("zcum_threshold_{$type}", $default);
}

// Include class files
require_once ZCUM_PLUGIN_DIR . 'includes/class-age-calculator.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-dashboard-widget.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-list-table.php';

// Initialize classes
new ZCUM_Age_Calculator();
new ZCUM_Dashboard_Widget();
new ZCUM_List_Table();

// Activation hook
register_activation_hook(__FILE__, 'zcum_activate');

/**
 * Plugin activation callback
 *
 * @since 1.0.0
 */
function zcum_activate() {
    if (!wp_next_scheduled('zcum_daily_age_update')) {
        wp_schedule_event(time(), 'daily', 'zcum_daily_age_update');
    }
    
    if (class_exists('ZCUM_Age_Calculator')) {
        $calculator = new ZCUM_Age_Calculator();
        $calculator->update_all_ages();
    }
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'zcum_deactivate');

/**
 * Plugin deactivation callback
 *
 * @since 1.0.0
 */
function zcum_deactivate() {
    wp_clear_scheduled_hook('zcum_daily_age_update');
}

