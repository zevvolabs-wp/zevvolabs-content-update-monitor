<?php
/**
 * Analytics Dashboard Class
 * 
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles the analytics dashboard page and its data
 */
class ZCUM_Analytics_Dashboard {

    /**
     * Constructor
     * 
     * @since 1.0.1
     */
    public function __construct() {

        add_action('admin_menu', array($this, 'add_menu_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_zcum_export_csv', array($this, 'handle_csv_export'));
        add_action('wp_ajax_zcum_get_stats', array($this, 'ajax_get_stats'));
        add_action('wp_ajax_zcum_reset_data', array($this, 'handle_reset_data'));
        add_action('wp_ajax_zcum_dismiss_feedback', array($this, 'handle_dismiss_feedback'));
        add_action('wp_ajax_zcum_submit_feedback', array($this, 'handle_submit_feedback'));
    }

    /**
     * Add the analytics menu page
     * 
     * @since 1.0.1
     */
    public function add_menu_page() {
        add_menu_page(
            __('Content Insights', 'zevvolabs-content-update-monitor'),
            __('Content Insights', 'zevvolabs-content-update-monitor'),
            'manage_options',
            'zcum-analytics',
            array($this, 'render_page'),
            'dashicons-chart-bar',
            30
        );
    }

    /**
     * Enqueue dashboard assets
     * 
     * @since 1.0.1
     * @param string $hook The current admin page hook
     */
    public function enqueue_assets($hook) {
        if ('toplevel_page_zcum-analytics' !== $hook) {
            return;
        }

        // Enqueue Chart.js from CDN
        // Enqueue Chart.js from Local
        wp_enqueue_script('chart-js', ZCUM_PLUGIN_URL . 'assets/js/chart.min.js', array(), '4.4.1', true);

        // Enqueue custom assets
        wp_enqueue_style(
            'zcum-analytics-ui',
            ZCUM_PLUGIN_URL . 'assets/css/analytics-ui.css',
            array(),
            ZCUM_VERSION
        );

        wp_enqueue_script(
            'zcum-analytics-ui',
            ZCUM_PLUGIN_URL . 'assets/js/analytics-ui.js',
            array('chart-js', 'jquery'),
            ZCUM_VERSION,
            true
        );

        // Localize data for JS
        wp_localize_script('zcum-analytics-ui', 'zcumAnalytics', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('zcum_analytics_nonce'),
            'stats' => $this->get_initial_stats(),
'i18n' => array(
                'last7Days'  => __('Last 7 days', 'zevvolabs-content-update-monitor'),
                'last30Days' => __('Last 30 days', 'zevvolabs-content-update-monitor'),
                'last90Days' => __('Last 90 days', 'zevvolabs-content-update-monitor'),
            ),
            'colors' => array(
                'fresh'     => '#166534',
                'aging'     => '#854d0e',
                'stale'     => '#9a3412',
                'veryStale' => '#991b1b',
            ),
        ));
    }

    /**
     * Get initial stats for the dashboard
     * 
     * @since 1.0.1
     * @return array
     */
    private function get_initial_stats() {
        $engine = new ZCUM_Analytics_Engine();
        $stats = $engine->get_stats(array('days' => 30));
        $top_content = $engine->get_top_content(array('days' => 30));
        
        $result = array(
            'summary' => array(
                'total_views'  => number_format_i18n($stats['summary']['views']),
                'unique_views' => number_format_i18n($stats['summary']['unique_views']),
                'total_clicks' => number_format_i18n($stats['summary']['clicks']),
                'avg_time'     => $stats['summary']['time'] . 's',
            ),
            'timeline' => $stats['timeline'],
            'health' => $stats['health'],
            'topContent' => $top_content,
        );
        
        return $result;
    }

    /**
     * Render the dashboard page
     * 
     * @since 1.0.1
     */
    public function render_page() {
        $stats = $this->get_initial_stats();
        ?>
        <div class="wrap zcum-analytics-wrap">
            <header class="zcum-analytics-header">
                <h1><?php esc_html_e('Content Insights', 'zevvolabs-content-update-monitor'); ?></h1>
                <div class="zcum-header-actions">
                    <select id="zcum-post-type-filter" class="zcum-select">
                        <option value="any"><?php esc_html_e('All Post Types', 'zevvolabs-content-update-monitor'); ?></option>
                        <?php
                        $monitored_types = ZCUM_Settings::get('post_types', array('post', 'page'));
                        foreach ($monitored_types as $type) {
                            $obj = get_post_type_object($type);
                            if ($obj) {
                                printf('<option value="%s">%s</option>', esc_attr($type), esc_html($obj->labels->name));
                            }
                        }
                        ?>
                    </select>
                    <div id="zcum-date-range-container">
                        <select id="zcum-date-range" class="zcum-select">
                            <option value="7"><?php esc_html_e('Last 7 Days', 'zevvolabs-content-update-monitor'); ?></option>
                            <option value="30" selected><?php esc_html_e('Last 30 Days', 'zevvolabs-content-update-monitor'); ?></option>
                            <option value="90"><?php esc_html_e('Last 90 Days', 'zevvolabs-content-update-monitor'); ?></option>
                        </select>
                    </div>
                     <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-ajax.php?action=zcum_export_csv'), 'zcum_export_csv')); ?>" id="zcum-export-csv" class="button button-secondary"><?php esc_html_e('Export CSV', 'zevvolabs-content-update-monitor'); ?></a>
                    <button type="button" id="zcum-reset-data" class="button button-link-delete" style="text-decoration:none; color:#b32d2e; border-color:#b32d2e;"><?php esc_html_e('Reset Data', 'zevvolabs-content-update-monitor'); ?></button>
                    <span class="zcum-badge zcum-live-badge zcum-tooltip" data-tooltip="<?php esc_attr_e('Data updates hourly for performance.', 'zevvolabs-content-update-monitor'); ?>">⚡ <?php esc_html_e('Live Data', 'zevvolabs-content-update-monitor'); ?></span>
                </div>
            </header>

            <div class="zcum-stats-grid">
                <div class="zcum-stat-card view-card">
                    <h3><?php esc_html_e('Total Impressions', 'zevvolabs-content-update-monitor'); ?> <span class="dashicons dashicons-visibility"></span></h3>
                    <div class="stat-value" id="zcum-total-views"><?php echo esc_html($stats['summary']['total_views']); ?></div>
                    <div class="stat-label" id="zcum-date-label"><?php esc_html_e('Last 30 days', 'zevvolabs-content-update-monitor'); ?></div>
                </div>
                <div class="zcum-stat-card user-card">
                    <h3><?php esc_html_e('Unique Visitors', 'zevvolabs-content-update-monitor'); ?> <span class="dashicons dashicons-admin-users"></span></h3>
                    <div class="stat-value" id="zcum-unique-views"><?php echo esc_html($stats['summary']['unique_views']); ?></div>
                    <div class="stat-label"><?php esc_html_e('Distinct people', 'zevvolabs-content-update-monitor'); ?></div>
                </div>
                <div class="zcum-stat-card click-card">
                    <h3><?php esc_html_e('Total Clicks', 'zevvolabs-content-update-monitor'); ?> <span class="dashicons dashicons-networking"></span></h3>
                    <div class="stat-value" id="zcum-total-clicks"><?php echo esc_html($stats['summary']['total_clicks']); ?></div>
                    <div class="stat-label"><?php esc_html_e('Engagement events', 'zevvolabs-content-update-monitor'); ?></div>
                </div>
                <div class="zcum-stat-card time-card">
                    <h3><?php esc_html_e('Avg. Time on Page', 'zevvolabs-content-update-monitor'); ?> <span class="dashicons dashicons-clock"></span></h3>
                    <div class="stat-value" id="zcum-avg-time"><?php echo esc_html($stats['summary']['avg_time']); ?></div>
                    <div class="stat-label"><?php esc_html_e('User attention', 'zevvolabs-content-update-monitor'); ?></div>
                </div>
            </div>

            <!-- Charts Section -->
            <div class="zcum-settings-grid zcum-grid-2-1 zcum-mb-30">
                <!-- Main Chart -->
                <div class="zcum-settings-card">
                    <div class="zcum-card-header">
                        <span class="dashicons dashicons-chart-area"></span>
                        <h2><?php esc_html_e('Engagement Trends', 'zevvolabs-content-update-monitor'); ?></h2>
                    </div>
                    <div class="zcum-card-body zcum-chart-body">
                        <canvas id="zcum-engagement-chart"></canvas>
                    </div>
                </div>

                <!-- Side Chart -->
                <div class="zcum-settings-card">
                    <div class="zcum-card-header">
                        <span class="dashicons dashicons-chart-pie"></span>
                        <h2><?php esc_html_e('Content Health', 'zevvolabs-content-update-monitor'); ?></h2>
                    </div>
                    <div class="zcum-card-body zcum-chart-body">
                         <canvas id="zcum-health-chart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Monitoring Section -->
            <div class="zcum-settings-card zcum-mb-30">
                <div class="zcum-card-header">
                    <span class="dashicons dashicons-warning"></span>
                    <h2><?php esc_html_e('Content Update Monitor', 'zevvolabs-content-update-monitor'); ?></h2>
                </div>
                <div class="zcum-card-body">
                    <p class="zcum-helper-text" style="margin-bottom: 20px; margin-top:0;"><?php esc_html_e('Content that hasn\'t been updated recently. Keep your content fresh for better engagement.', 'zevvolabs-content-update-monitor'); ?></p>
                    
                    <div class="zcum-monitor-grid">
                        <?php
                        $monitored_posts = $this->get_monitored_content();
                        if (empty($monitored_posts)) {
                            echo '<p>' . esc_html__('Great job! All your content is fresh.', 'zevvolabs-content-update-monitor') . '</p>';
                        } else {
                            ?>
                            <table class="zcum-table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Title', 'zevvolabs-content-update-monitor'); ?></th>
                                        <th><?php esc_html_e('Last Modified', 'zevvolabs-content-update-monitor'); ?></th>
                                        <th><?php esc_html_e('Status', 'zevvolabs-content-update-monitor'); ?></th>
                                        <th><?php esc_html_e('Action', 'zevvolabs-content-update-monitor'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($monitored_posts as $post) : 
                                        $age_days = ZCUM_Age_Calculator::calculate_age($post->ID);
                                        $category = ZCUM_Age_Calculator::get_age_category($age_days);
                                        $display = ZCUM_Age_Calculator::format_age_display($age_days);
                                        $status_label = ucfirst(str_replace('-', ' ', $category));
                                        $edit_link = get_edit_post_link($post->ID);
                                    ?>
                                        <tr>
                                            <td>
                                                <a href="<?php echo esc_url($edit_link); ?>" class="zcum-post-title">
                                                    <?php echo esc_html($post->post_title); ?>
                                                </a>
                                            </td>
                                            <td><?php echo esc_html(get_the_modified_date('', $post->ID)); ?></td>
                                            <td>
                                                <span class="zcum-status-pill zcum-status-<?php echo esc_attr($category); ?>">
                                                    <?php echo esc_html($status_label); ?>
                                                </span>
                                                <span class="zcum-age-text">(<?php echo esc_html($display); ?>)</span>
                                            </td>
                                            <td>
                                                <a href="<?php echo esc_url($edit_link); ?>" class="button button-small">
                                                    <?php esc_html_e('Update', 'zevvolabs-content-update-monitor'); ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- Top Content Section -->
            <div class="zcum-settings-card">
                 <div class="zcum-card-header">
                    <span class="dashicons dashicons-star-filled"></span>
                    <h2><?php esc_html_e('Top Performing Content', 'zevvolabs-content-update-monitor'); ?></h2>
                </div>
                <div class="zcum-card-body">
                    <table class="zcum-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Content Title', 'zevvolabs-content-update-monitor'); ?></th>
                                <th><?php esc_html_e('Impressions / Views / Age', 'zevvolabs-content-update-monitor'); ?> <span class="zcum-tooltip" data-tooltip="<?php esc_attr_e('Impressions: total page views. Unique Views: distinct visitors. Age: time since last update.', 'zevvolabs-content-update-monitor'); ?>"><span class="dashicons dashicons-info"></span></span></th>
                                <th><?php esc_html_e('Clicks', 'zevvolabs-content-update-monitor'); ?> <span class="zcum-tooltip" data-tooltip="<?php esc_attr_e('Total clicks on internal links within this page.', 'zevvolabs-content-update-monitor'); ?>"><span class="dashicons dashicons-info"></span></span></th>
                                <th><?php esc_html_e('Avg. Time', 'zevvolabs-content-update-monitor'); ?> <span class="zcum-tooltip" data-tooltip="<?php esc_attr_e('Average time spent on page per visit.', 'zevvolabs-content-update-monitor'); ?>"><span class="dashicons dashicons-info"></span></span></th>
                                <th><?php esc_html_e('Engagement', 'zevvolabs-content-update-monitor'); ?> <span class="zcum-tooltip" data-tooltip="<?php esc_attr_e('Proprietary score: Views + (Clicks x 5) + (Time x 0.1)', 'zevvolabs-content-update-monitor'); ?>"><span class="dashicons dashicons-info"></span></span></th>
                            </tr>
                        </thead>
                        <tbody id="zcum-top-content-body">
                            <!-- Loaded via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
        // The floating button class renders the popup globally; skip here to avoid duplication.
        global $zcum_popup_rendered;
        if ( ! $zcum_popup_rendered ) {
            self::render_feedback_popup();
        }
    }

    /**
     * Handle CSV export AJAX request
     * 
     * @since 1.0.1
     */
    public function handle_csv_export() {
        check_admin_referer('zcum_export_csv');
        
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized', 'zevvolabs-content-update-monitor'));
        }

        global $wpdb;
    $table_name = $wpdb->prefix . 'zcum_analytics';
    
    $days = isset($_GET['days']) ? absint($_GET['days']) : 30;
    $post_type = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : 'any';
    $date_limit = gmdate('Y-m-d H:i:s', strtotime("-$days days"));

    $where = array($wpdb->prepare("a.created_at >= %s", $date_limit));
    if ($post_type !== 'any') {
        $where[] = $wpdb->prepare("p.post_type = %s", $post_type);
    }
    $where_sql = implode(' AND ', $where);

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
    $results = $wpdb->get_results("SELECT a.post_id, a.event_type, a.event_value, a.created_at 
         FROM {$table_name} a 
         JOIN {$wpdb->posts} p ON a.post_id = p.ID
         WHERE $where_sql 
         ORDER BY a.created_at DESC", ARRAY_A);
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=zcum-analytics-' . $post_type . '-' . $days . 'days-' . gmdate('Y-m-d') . '.csv');

        $output = fopen('php://output', 'w');
        fputcsv($output, array('Post ID', 'Title', 'Event Type', 'Value', 'Date'));

        foreach ($results as $row) {
            $post_title = get_the_title($row['post_id']);
            fputcsv($output, array(
                $row['post_id'],
                $post_title,
                $row['event_type'],
                $row['event_value'],
                $row['created_at']
            ));
        }

        fclose($output); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }

    /**
     * Get monitored content that needs updates
     * 
     * @since 1.0.1
     * @return array
     */
    private function get_monitored_content() {
        $args = array(
            'post_type'      => ZCUM_Settings::get('post_types', array('post', 'page')),
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            'orderby'        => 'modified',
            'order'          => 'ASC',
            'no_found_rows'  => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        );
        
        $query = new WP_Query($args);
        return $query->posts;
    }

    /**
     * AJAX handler for getting stats
     * 
     * @since 1.0.1
     */
    public function ajax_get_stats() {
        check_ajax_referer('zcum_analytics_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $days = isset($_POST['days']) ? absint($_POST['days']) : 30;
        $post_type = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : 'any';
        
        $post_type = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : 'any';
        $engine = new ZCUM_Analytics_Engine();
        $stats = $engine->get_stats(array(
            'days' => $days,
            'post_type' => $post_type
        ));
        $top_content = $engine->get_top_content(array(
            'days' => $days,
            'post_type' => $post_type
        ));

        wp_send_json_success(array(
            'summary' => array(
                'total_views'  => number_format_i18n($stats['summary']['views']),
                'unique_views' => number_format_i18n($stats['summary']['unique_views']),
                'total_clicks' => number_format_i18n($stats['summary']['clicks']),
                'avg_time'     => $stats['summary']['time'] . 's',
            ),
            'timeline' => $stats['timeline'],
            'health' => $stats['health'],
            'topContent' => $top_content,
        ));
    }

    /**
     * AJAX handler for resetting stats
     * 
     * @since 1.0.1
     */
    public function handle_reset_data() {
        check_ajax_referer('zcum_analytics_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        if (class_exists('ZCUM_Analytics_Engine')) {
            $result = ZCUM_Analytics_Engine::reset_analytics();
            if ($result !== false) {
                wp_send_json_success();
            }
        }
        
        wp_send_json_error('Failed to reset data');
    }

    /**
     * Handle feedback dismissal
     * 
     * @since 1.0.2
     */
    public function handle_dismiss_feedback() {
        check_ajax_referer('zcum_analytics_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        update_option('zcum_feedback_dismissed', true);
        wp_send_json_success();
    }

    /**
     * Handle feedback submission (Proxy to Google Forms)
     * 
     * @since 1.0.2
     */
    public function handle_submit_feedback() {
        check_ajax_referer('zcum_analytics_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
        $email   = isset($_POST['email']) ? sanitize_text_field(wp_unslash($_POST['email'])) : '';
        
        if (empty($message)) {
            wp_send_json_error(__('Message cannot be empty.', 'zevvolabs-content-update-monitor'));
        }

        // --- CONFIGURATION ---
        // Replace these with your actual Google Form Action URL and Entry ID
        // See google-form.txt for instructions
        $google_form_url = 'https://docs.google.com/forms/d/e/1FAIpQLScZFSfMgdTCb9pE2ZRQCR6jWrIHWuu498BZpK6YKv1CwJt_kA/formResponse'; // Placeholder
        $entry_id_message = 'entry.540094845'; // Message Field
        $entry_id_email   = 'entry.1703885511'; // Email Field (Optional)
        // ---------------------

        $body = array(
            $entry_id_message => $message,
        );

        if (!empty($email)) {
            $body[$entry_id_email] = $email;
        }

        $response = wp_remote_post($google_form_url, array(
            'body' => $body,
            'blocking' => true, // Changed to true for debugging
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error('WP Error: ' . $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            wp_send_json_error('Google Error: ' . $code);
        }

        // Mark as dismissed regardless of success (to avoid pestering)
        update_option('zcum_feedback_dismissed', true);
        
        wp_send_json_success(__('Thank you for your feedback!', 'zevvolabs-content-update-monitor'));
    }

    /**
     * Determine if the feedback popup should automatically show.
     * 
     * @since 1.0.2
     * @return bool
     */
    public static function should_auto_show_popup() {
        $force_popup      = apply_filters('zcum_force_feedback_popup', false);
        $ignore_dismissal = apply_filters('zcum_ignore_feedback_dismissal', false);

        // 1. Check if forced (bypasses everything)
        if ($force_popup) {
            return true;
        }

        // 2. Check if already dismissed (unless ignored)
        if (!$ignore_dismissal && get_option('zcum_feedback_dismissed', false)) {
            return false;
        }

        // 3. Checks for Time and Health
        $install_date = (int) get_option('zcum_install_date', time());
        $days_installed = (time() - $install_date) / DAY_IN_SECONDS;

        $engine = new ZCUM_Analytics_Engine();
        $health_score = $engine->get_health_score();

        // Power user fast-track: >80% fresh content after just 45 days
        $is_power_user = $days_installed >= 45 && $health_score > 80;

        // Standard path: >50% fresh content after 90 days
        $is_standard = $days_installed >= 90 && $health_score > 50;

        return ($is_power_user || $is_standard);
    }

    /**
     * Render the Smart Feedback Popup
     * 
     * @since 1.0.2
     */
    public static function render_feedback_popup() {
        if (!self::should_auto_show_popup()) {
            return;
        }

        // Enqueue assets for popup
        wp_enqueue_style('zcum-feedback', ZCUM_PLUGIN_URL . 'assets/css/admin-feedback.css', array(), ZCUM_VERSION);
        wp_enqueue_script('zcum-feedback', ZCUM_PLUGIN_URL . 'assets/js/admin-feedback.js', array('jquery'), ZCUM_VERSION, true);
        wp_localize_script('zcum-feedback', 'zcumFeedback', array(
            'nonce'    => wp_create_nonce('zcum_analytics_nonce'),
            'autoShow' => true, // Time-gated popup: trigger the 2s auto-show timer.
        ));
        
        $review_url = 'https://wordpress.org/support/plugin/zevvolabs-content-update-monitor/reviews/#new-post';
        ?>
        <div id="zcum-feedback-popup" class="zcum-feedback-popup">
            <button id="zcum-feedback-close" class="zcum-feedback-close" aria-label="<?php esc_attr_e('Close', 'zevvolabs-content-update-monitor'); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
            
            <!-- View 1: Question -->
            <div class="zcum-feedback-step" id="zcum-step-1">
                <div class="zcum-feedback-header">
                    <span class="dashicons dashicons-heart zcum-feedback-icon"></span>
                    <h3 class="zcum-feedback-title"><?php esc_html_e('Quick Question', 'zevvolabs-content-update-monitor'); ?></h3>
                </div>
                <p class="zcum-feedback-message">
                    <?php esc_html_e('You\'ve been keeping your content fresh for a while now! If you find this plugin helpful, would you mind leaving a quick review?', 'zevvolabs-content-update-monitor'); ?>
                </p>
                <div class="zcum-feedback-actions">
                    <a href="<?php echo esc_url($review_url); ?>" target="_blank" id="zcum-feedback-rate" class="zcum-btn-review">
                        <?php esc_html_e('Sure, no problem', 'zevvolabs-content-update-monitor'); ?>
                    </a>
                    <button type="button" id="zcum-feedback-dismiss" class="zcum-btn-dismiss">
                        <?php esc_html_e('No thanks', 'zevvolabs-content-update-monitor'); ?>
                    </button>
                </div>
                <div class="zcum-feedback-footer">
                    <button type="button" id="zcum-feedback-suggestion" class="zcum-link-btn">
                        <?php esc_html_e('I have a suggestion instead', 'zevvolabs-content-update-monitor'); ?>
                    </button>
                </div>
            </div>

            <!-- View 2: Suggestion Form -->
            <div class="zcum-feedback-step" id="zcum-step-2" style="display:none;">
                <div class="zcum-feedback-header">
                    <span class="dashicons dashicons-lightbulb zcum-feedback-icon" style="color:#eab308;"></span>
                    <h3 class="zcum-feedback-title"><?php esc_html_e('We\'re Listening!', 'zevvolabs-content-update-monitor'); ?></h3>
                </div>
                <p class="zcum-feedback-message">
                    <?php esc_html_e('What feature would make this plugin perfect for you?', 'zevvolabs-content-update-monitor'); ?>
                </p>
                <textarea id="zcum-feedback-text" class="zcum-feedback-textarea" rows="3" placeholder="<?php esc_attr_e('Type your idea here...', 'zevvolabs-content-update-monitor'); ?>"></textarea>
                <input type="email" id="zcum-feedback-email" class="zcum-feedback-input" placeholder="<?php esc_attr_e('Email (Optional)', 'zevvolabs-content-update-monitor'); ?>" style="margin-bottom: 12px; width: 100%;">
                
                <div class="zcum-feedback-actions">
                    <button type="button" id="zcum-feedback-submit" class="zcum-btn-review">
                        <?php esc_html_e('Send Feedback', 'zevvolabs-content-update-monitor'); ?>
                    </button>
                    <button type="button" id="zcum-feedback-back" class="zcum-link-btn" style="margin-left:auto;">
                        <?php esc_html_e('Back', 'zevvolabs-content-update-monitor'); ?>
                    </button>
                </div>
            </div>

            <!-- View 3: Thank You -->
            <div class="zcum-feedback-step" id="zcum-step-3" style="display:none; text-align:center; padding: 20px 0;">
                <span class="dashicons dashicons-yes-alt" style="font-size: 40px; color: #166534; height: 40px; width: 40px;"></span>
                <h3 class="zcum-feedback-title" style="margin-top:10px;"><?php esc_html_e('Thank You!', 'zevvolabs-content-update-monitor'); ?></h3>
                <p class="zcum-feedback-message"><?php esc_html_e('We appreciate your input.', 'zevvolabs-content-update-monitor'); ?></p>
            </div>
        </div>
        <?php
    }
}
