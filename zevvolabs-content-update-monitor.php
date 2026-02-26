<?php
/**
 * Plugin Name:       Content Freshness Monitor
 * Plugin URI:        https://wordpress.org/plugins/zevvolabs-content-update-monitor/
 * Description:       Monitor content age and track outdated posts needing updates. Dashboard widget shows oldest content with color-coded indicators.
 * Version:           1.0.2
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
        <p><?php esc_html_e('Content Freshness Monitor requires WordPress 5.8 or higher. Please update WordPress.', 'zevvolabs-content-update-monitor'); ?></p>
    </div>
    <?php
}

// Define constants
define('ZCUM_VERSION', '1.0.2');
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
require_once ZCUM_PLUGIN_DIR . 'includes/class-analytics-engine.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-tracker-endpoint.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-analytics-dashboard.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-settings.php';
require_once ZCUM_PLUGIN_DIR . 'includes/class-feedback-button.php';

// Initialize classes
new ZCUM_Age_Calculator();
new ZCUM_Dashboard_Widget();
new ZCUM_List_Table();
new ZCUM_Analytics_Engine();
new ZCUM_Tracker_Endpoint();
new ZCUM_Analytics_Dashboard();
new ZCUM_Settings();
new ZCUM_Feedback_Button();

// Activation hook
register_activation_hook(__FILE__, 'zcum_activate');

/**
 * Plugin activation callback
 *
 * @since 1.0.0
 */
function zcum_activate() {
    // 1. Schedule daily age update
    if (!wp_next_scheduled('zcum_daily_age_update')) {
        wp_schedule_event(time(), 'daily', 'zcum_daily_age_update');
    }
    
    // 2. Initial age calculation
    if (class_exists('ZCUM_Age_Calculator')) {
        $calculator = new ZCUM_Age_Calculator();
        $calculator->update_all_ages();
    }

    // 3. Analytics setup
    if (class_exists('ZCUM_Analytics_Engine')) {
        ZCUM_Analytics_Engine::create_table();
        
        if (!wp_next_scheduled('zcum_cleanup_analytics')) {
            wp_schedule_event(time(), 'daily', 'zcum_cleanup_analytics');
        }
    }
    
    // 4. Set install date if not present (for feedback system)
    if (false === get_option('zcum_install_date')) {
        add_option('zcum_install_date', time());
    }

    // 5. Flush rewrite rules for REST API
    // This fixes "rest_no_route" errors immediately upon activation
    // We do NOT need to register routes here, just flushing is enough to ensure wp-json works
    flush_rewrite_rules();
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'zcum_deactivate');

// Check for updates on init (safer for rewrite rules than plugins_loaded)
add_action('init', 'zcum_check_version');

/**
 * Check version and run upgrade routine if needed
 * 
 * @since 1.0.1
 */
function zcum_check_version() {
    $installed_version = get_option('zcum_version');
    
    // If version changed (or first run with this check)
    if ($installed_version !== ZCUM_VERSION) {
        // Run activation logic (handles table creation, rewrite flush)
        zcum_activate();
        
        // Ensure install date is set for upgraders (backfill)
        if (false === get_option('zcum_install_date')) {
             update_option('zcum_install_date', time());
        }
        
        // Update version in DB
        update_option('zcum_version', ZCUM_VERSION);
    }
}

/**
 * Enqueue frontend analytics tracker
 *
 * @since 1.0.1
 */
function zcum_enqueue_tracker() {
    $post_types = ZCUM_Settings::get('post_types', array('post', 'page'));
    if (!is_singular($post_types)) {
        return;
    }

    // Check for user role exclusion
    if (is_user_logged_in()) {
        $user = wp_get_current_user();
        $exclude_roles = ZCUM_Settings::get('exclude_roles', array('administrator'));
        if (array_intersect((array)$user->roles, (array)$exclude_roles)) {
            return;
        }
    }

    wp_enqueue_script(
        'zcum-tracker',
        ZCUM_PLUGIN_URL . 'assets/js/analytics-tracker.js',
        array(),
        ZCUM_VERSION,
        true
    );

    wp_localize_script('zcum-tracker', 'zcumTracker', array(
        'postId'               => get_the_ID(),
        'restUrl'              => esc_url_raw(rest_url('zcum/v1/track')),
        'nonce'                => wp_create_nonce('wp_rest'),
        'sessionId'            => wp_hash(
            (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '') . 
            (isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '')
        ),
        'enableClickTracking'  => (bool) ZCUM_Settings::get('enable_click_tracking', true),
        'enableTimeTracking'   => (bool) ZCUM_Settings::get('enable_time_tracking', true),
        'respectDNT'           => (bool) ZCUM_Settings::get('respect_dnt', false),
    ));
}
add_action('wp_enqueue_scripts', 'zcum_enqueue_tracker');

/**
 * Plugin deactivation callback
 *
 * @since 1.0.0
 */
function zcum_deactivate() {
    wp_clear_scheduled_hook('zcum_daily_age_update');
    wp_clear_scheduled_hook('zcum_cleanup_analytics');
}

// Add plugin action links
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'zcum_plugin_action_links');

/**
 * Add Dashboard/Settings links to plugin page
 * 
 * @since 1.0.1
 * @param array $links Existing links
 * @return array Modified links
 */
function zcum_plugin_action_links($links) {
    $action_links = array(
        'dashboard' => '<a href="' . admin_url('admin.php?page=zcum-analytics') . '" style="font-weight:bold;">' . __('Dashboard', 'zevvolabs-content-update-monitor') . '</a>',
        'settings'  => '<a href="' . admin_url('admin.php?page=zcum-settings') . '">' . __('Settings', 'zevvolabs-content-update-monitor') . '</a>',
    );
    return array_merge($action_links, $links);
}
