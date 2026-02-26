<?php
/**
 * Settings Class
 * 
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles plugin settings and configuration
 */
class ZCUM_Settings {

    /**
     * Option name
     * @var string
     */
    private $option_name = 'zcum_settings';

    /**
     * Constructor
     * 
     * @since 1.0.1
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
    }

    /**
     * Enqueue assets for settings page
     * 
     * @param string $hook
     */
    public function enqueue_assets($hook) {
        // Double check the hook name for submenu pages
        // usually it is 'content-insights_page_zcum-settings' (parent_slug . '_page_' . menu_slug)
        // or just check if strpos contains 'zcum-settings'
        if (strpos($hook, 'zcum-settings') === false) {
            return;
        }

        wp_enqueue_style(
            'zcum-analytics-ui',
            ZCUM_PLUGIN_URL . 'assets/css/analytics-ui.css',
            array(),
            ZCUM_VERSION
        );
        
        // Also enqueue dashicons if not already (though usually it is)
        wp_enqueue_style('dashicons');
    }

    /**
     * Add settings page
     * 
     * @since 1.0.1
     */
    public function add_settings_page() {
        add_submenu_page(
            'zcum-analytics',
            __('ZCUM Settings', 'zevvolabs-content-update-monitor'),
            __('Settings', 'zevvolabs-content-update-monitor'),
            'manage_options',
            'zcum-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register settings
     * 
     * @since 1.0.1
     */
    public function register_settings() {
        register_setting($this->option_name, $this->option_name, array(
            'sanitize_callback' => array($this, 'sanitize_settings')
        ));

        add_settings_section(
            'zcum_general_section',
            __('General Settings', 'zevvolabs-content-update-monitor'),
            null,
            'zcum-settings'
        );

        add_settings_field(
            'post_types',
            __('Monitor Post Types', 'zevvolabs-content-update-monitor'),
            array($this, 'render_post_types_field'),
            'zcum-settings',
            'zcum_general_section',
            array('label_for' => 'post_types')
        );

        add_settings_section(
            'zcum_analytics_section',
            __('Analytics & Tracking', 'zevvolabs-content-update-monitor'),
            null,
            'zcum-settings'
        );

        add_settings_field(
            'enable_analytics',
            __('Enable Analytics', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'enable_analytics')
        );

        add_settings_field(
            'retention_days',
            __('Data Retention (Days)', 'zevvolabs-content-update-monitor'),
            array($this, 'render_number_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'retention_days', 'default' => 90)
        );

        add_settings_field(
            'exclude_roles',
            __('Exclude Roles from Tracking', 'zevvolabs-content-update-monitor'),
            array($this, 'render_roles_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'exclude_roles')
        );

        add_settings_field(
            'ip_blacklist',
            __('IP Blacklist', 'zevvolabs-content-update-monitor'),
            array($this, 'render_textarea_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'ip_blacklist', 'description' => __('One IP per line.', 'zevvolabs-content-update-monitor'))
        );

        add_settings_field(
            'anonymize_ip',
            __('Anonymize IP Addresses', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'anonymize_ip')
        );

        add_settings_field(
            'disable_logged_in_tracking',
            __('Disable Tracking for Logged-in Users', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'disable_logged_in_tracking', 'description' => __('Disable tracking for all logged-in users (overrides role exclusions).', 'zevvolabs-content-update-monitor'))
        );

        add_settings_field(
            'respect_dnt',
            __('Respect "Do Not Track"', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'respect_dnt', 'description' => __('Respect browser Do Not Track header.', 'zevvolabs-content-update-monitor'))
        );

        add_settings_field(
            'enable_click_tracking',
            __('Enable Click Tracking', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'enable_click_tracking', 'description' => __('Track when users click on links within content.', 'zevvolabs-content-update-monitor'))
        );

        add_settings_field(
            'enable_time_tracking',
            __('Enable Time Tracking', 'zevvolabs-content-update-monitor'),
            array($this, 'render_checkbox_field'),
            'zcum-settings',
            'zcum_analytics_section',
            array('label_for' => 'enable_time_tracking', 'description' => __('Track how much time users spend on each page.', 'zevvolabs-content-update-monitor'))
        );

        add_settings_section(
            'zcum_interface_section',
            __('Interface', 'zevvolabs-content-update-monitor'),
            null,
            'zcum-settings'
        );

        add_settings_field(
            'show_feedback_button',
            __('Floating Feedback Button', 'zevvolabs-content-update-monitor'),
            array($this, 'render_toggle_option_field'),
            'zcum-settings',
            'zcum_interface_section',
            array(
                'id'          => 'show_feedback_button',
                'title'       => __('Show Floating Feedback Button', 'zevvolabs-content-update-monitor'),
                'description' => __('Show a floating button on Content Freshness Monitor pages so you can send feedback or feature requests to the plugin team at any time.', 'zevvolabs-content-update-monitor'),
            )
        );
    }

    /**
     * Render post types checkboxes
     */
    /**
     * Render post types checkboxes (Pills)
     */
    public function render_post_types_field($args) {
        $options = get_option($this->option_name);
        $saved_types = isset($options['post_types']) ? (array)$options['post_types'] : array('post', 'page');
        
        $post_types = get_post_types(array('public' => true), 'objects');
        
        echo '<div class="zcum-checkbox-list">';
        foreach ($post_types as $type) {
            if ($type->name === 'attachment') continue;
            echo '<div class="zcum-checkbox-pill">';
            echo '<input type="checkbox" id="pt_'. esc_attr($type->name) .'" name="' . esc_attr($this->option_name) . '[post_types][]" value="' . esc_attr($type->name) . '" ' . checked(in_array($type->name, $saved_types), true, false) . ' />';
            echo '<label for="pt_'. esc_attr($type->name) .'">' . esc_html($type->label) . '</label>';
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Render roles checkboxes (Pills)
     */
    public function render_roles_field($args) {
        $options = get_option($this->option_name);
        $saved_roles = isset($options['exclude_roles']) ? (array)$options['exclude_roles'] : array('administrator');
        
        $roles = wp_roles()->get_names();
        
        echo '<div class="zcum-checkbox-list">';
        foreach ($roles as $role_key => $role_name) {
             echo '<div class="zcum-checkbox-pill">';
            echo '<input type="checkbox" id="role_'. esc_attr($role_key) .'" name="' . esc_attr($this->option_name) . '[exclude_roles][]" value="' . esc_attr($role_key) . '" ' . checked(in_array($role_key, $saved_roles), true, false) . ' />';
            echo '<label for="role_'. esc_attr($role_key) .'">' . esc_html($role_name) . '</label>';
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Render textarea field
     */
    public function render_textarea_field($args) {
        $options = get_option($this->option_name);
        $id = $args['label_for'];
        $value = isset($options[$id]) ? $options[$id] : '';
        echo '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($this->option_name) . '[' . esc_attr($id) . ']" rows="5" class="zcum-textarea">' . esc_textarea($value) . '</textarea>';
        if (isset($args['description']) && !empty($args['description'])) { // Check empty to avoid duplicate helper text if handled by card
            echo '<p class="description">' . esc_html($args['description']) . '</p>';
        }
    }

    /**
     * Render checkbox field
     */
    public function render_checkbox_field($args) {
        $options = get_option($this->option_name);
        $id = $args['label_for'];
        $checked = isset($options[$id]) ? $options[$id] : '';
        echo '<input type="checkbox" id="' . esc_attr($id) . '" name="' . esc_attr($this->option_name) . '[' . esc_attr($id) . ']" value="1" ' . checked(1, $checked, false) . ' />';
        if (isset($args['description'])) {
            echo '<p class="description">' . esc_html($args['description']) . '</p>';
        }
    }

    /**
     * Render number field
     */
    public function render_number_field($args) {
        $options = get_option($this->option_name);
        $id = $args['label_for'];
        $value = isset($options[$id]) ? $options[$id] : ($args['default'] ?? '');
        echo '<input type="number" id="' . esc_attr($id) . '" name="' . esc_attr($this->option_name) . '[' . esc_attr($id) . ']" value="' . esc_attr($value) . '" class="zcum-input" style="max-width:100px;" />';
    }

    /**
     * Render settings page
     */
    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap zcum-analytics-wrap">
            <header class="zcum-analytics-header">
                <h1><?php esc_html_e('Settings', 'zevvolabs-content-update-monitor'); ?></h1>
                <div class="zcum-header-actions">
                     <span class="zcum-badge"><?php esc_html_e('Content Freshness Monitor', 'zevvolabs-content-update-monitor'); ?> v<?php echo esc_html(ZCUM_VERSION); ?></span>
                </div>
            </header>

            <form action="options.php" method="post">
                <?php settings_fields($this->option_name); ?>
                
                <div class="zcum-settings-grid">
                    
                    <!-- Card 1: Monitoring Rules -->
                    <div class="zcum-settings-card">
                        <div class="zcum-card-header">
                            <span class="dashicons dashicons-visibility"></span>
                            <h2><?php esc_html_e('Monitoring Rules', 'zevvolabs-content-update-monitor'); ?></h2>
                        </div>
                        <div class="zcum-card-body">
                            <div class="zcum-form-group">
                                <label class="zcum-form-label"><?php esc_html_e('Monitored Post Types', 'zevvolabs-content-update-monitor'); ?></label>
                                <p class="zcum-helper-text"><?php esc_html_e('Select the content types you want to track for freshness. Unchecked types will not appear in reports.', 'zevvolabs-content-update-monitor'); ?></p>
                                <?php $this->render_post_types_field(array()); ?>
                            </div>
                            
                            <div class="zcum-form-group">
                                <label class="zcum-form-label"><?php esc_html_e('Excluded User Roles', 'zevvolabs-content-update-monitor'); ?></label>
                                <p class="zcum-helper-text"><?php esc_html_e('Activity from these user roles will NOT be counted in analytics. Excluding Administrators is recommended to keep data accurate.', 'zevvolabs-content-update-monitor'); ?></p>
                                <?php $this->render_roles_field(array()); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2: Analytics & Privacy -->
                    <div class="zcum-settings-card">
                        <div class="zcum-card-header">
                            <span class="dashicons dashicons-shield"></span>
                            <h2><?php esc_html_e('Privacy & Tracking', 'zevvolabs-content-update-monitor'); ?></h2>
                        </div>
                        <div class="zcum-card-body">
                             <?php
                             $this->render_toggle_option('enable_analytics', __('Enable Analytics Engine', 'zevvolabs-content-update-monitor'), __('Turn off to stop all data collection. Existing data will remain.', 'zevvolabs-content-update-monitor'));
                             
                             $this->render_toggle_option('anonymize_ip', __('Anonymize IP Addresses', 'zevvolabs-content-update-monitor'), __('Complies with GDPR by masking the last octet of user IP addresses before storage.', 'zevvolabs-content-update-monitor'));
                             
                             $this->render_toggle_option('respect_dnt', __('Respect "Do Not Track"', 'zevvolabs-content-update-monitor'), __('If a visitor\'s browser sends a DNT request, ignore them completely.', 'zevvolabs-content-update-monitor'));
                             
                             $this->render_toggle_option('disable_logged_in_tracking', __('Disable for Logged-in Users', 'zevvolabs-content-update-monitor'), __('Stop tracking anyone who is logged in, regardless of their role.', 'zevvolabs-content-update-monitor'));
                             ?>
                        </div>
                    </div>

                    <!-- Card 3: Advanced Scope -->
                    <div class="zcum-settings-card">
                        <div class="zcum-card-header">
                            <span class="dashicons dashicons-admin-settings"></span>
                            <h2><?php esc_html_e('Advanced Scope', 'zevvolabs-content-update-monitor'); ?></h2>
                        </div>
                        <div class="zcum-card-body">
                             <?php
                             $this->render_toggle_option('enable_click_tracking', __('Track Link Clicks', 'zevvolabs-content-update-monitor'), __('Monitor which internal links users are clicking on your pages.', 'zevvolabs-content-update-monitor'));
                             
                             $this->render_toggle_option('enable_time_tracking', __('Track Time on Page', 'zevvolabs-content-update-monitor'), __('Measure how long users stay on your content (User Attention).', 'zevvolabs-content-update-monitor'));
                             ?>
                             
                             <div class="zcum-form-group">
                                <label class="zcum-form-label" for="retention_days"><?php esc_html_e('Data Retention (Days)', 'zevvolabs-content-update-monitor'); ?></label>
                                <?php $this->render_number_field(array('label_for' => 'retention_days', 'default' => 90)); ?>
                                <p class="zcum-helper-text"><?php esc_html_e('Automatically delete analytics data older than this many days to keep your database lean.', 'zevvolabs-content-update-monitor'); ?></p>
                            </div>
                            
                            <div class="zcum-form-group">
                                <label class="zcum-form-label" for="ip_blacklist"><?php esc_html_e('IP Blacklist', 'zevvolabs-content-update-monitor'); ?></label>
                                <?php $this->render_textarea_field(array('label_for' => 'ip_blacklist', 'description' => '')); ?>
                                <p class="zcum-helper-text"><?php esc_html_e('Enter one IP address per line to block them from tracking (e.g., office IP).', 'zevvolabs-content-update-monitor'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Card 4: Interface -->
                    <div class="zcum-settings-card">
                        <div class="zcum-card-header">
                            <span class="dashicons dashicons-admin-appearance"></span>
                            <h2><?php esc_html_e('Interface', 'zevvolabs-content-update-monitor'); ?></h2>
                        </div>
                        <div class="zcum-card-body">
                             <?php
                             $this->render_toggle_option('show_feedback_button', __('Show Floating Feedback Button', 'zevvolabs-content-update-monitor'), __('Show a floating button on Content Freshness Monitor pages so you can send feedback or feature requests to the plugin team at any time.', 'zevvolabs-content-update-monitor'));
                             ?>
                        </div>
                    </div>

                </div>

                <div class="zcum-save-bar">
                    <span class="zcum-helper-text" style="display:inline-block; margin:0; margin-right:auto;"><?php esc_html_e('Changes save to database immediately.', 'zevvolabs-content-update-monitor'); ?></span>
                    <?php submit_button(__('Save Settings', 'zevvolabs-content-update-monitor'), 'primary', 'submit', false); ?>
                </div>

            </form>
        </div>
        <?php
        // The floating button class renders the popup globally; skip here to avoid duplication.
        global $zcum_popup_rendered;
        if (!$zcum_popup_rendered && class_exists('ZCUM_Analytics_Dashboard')) {
            ZCUM_Analytics_Dashboard::render_feedback_popup();
        }
    }

    /**
     * Helper to render a toggle switch option
     */
    /**
     * Adapter: render_toggle_option_field() bridges the settings_fields API
     * (which passes an $args array) to the private render_toggle_option().
     *
     * @param array $args Field arguments containing 'id', 'title', 'description'.
     */
    public function render_toggle_option_field($args) {
        $this->render_toggle_option(
            $args['id'],
            $args['title'],
            $args['description']
        );
    }

    private function render_toggle_option($id, $title, $description) {
        $options = get_option($this->option_name);
        $value = isset($options[$id]) ? $options[$id] : 0; // Default to 0/False if not set, unless logic dictates otherwise
        
        // Handle defaults for specific fields that should be true by default
        if (!isset($options[$id])) {
            $defaults = array('enable_analytics' => 1, 'enable_click_tracking' => 1, 'enable_time_tracking' => 1, 'show_feedback_button' => 1);
            if (isset($defaults[$id])) {
                $value = 1;
            }
        }
        ?>
        <div class="zcum-form-group zcum-toggle-wrapper">
            <div>
                <label class="zcum-form-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($title); ?></label>
                <p class="zcum-helper-text"><?php echo esc_html($description); ?></p>
            </div>
            <label class="zcum-toggle">
                <input type="checkbox" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($this->option_name); ?>[<?php echo esc_attr($id); ?>]" value="1" <?php checked(1, $value); ?>>
                <span class="zcum-slider"></span>
            </label>
        </div>
        <?php
    }

    /**
     * Get a setting value
     * 
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get($key, $default = null) {
        $options = get_option('zcum_settings');
        $value = isset($options[$key]) ? $options[$key] : $default;

        /**
         * Filter a specific setting value.
         *
         * @since 1.0.2
         *
         * @param mixed  $value   The setting value.
         * @param string $key     The setting key.
         * @param mixed  $default The default value.
         */
        return apply_filters('zcum_get_setting', $value, $key, $default);
    }

    /**
     * Sanitize settings
     *
     * @param array $input
     * @return array
     */
    public function sanitize_settings($input) {
        // Boolean (checkbox) fields. Unchecked checkboxes are NOT sent in POST,
        // so we must explicitly save them as 0 when missing — otherwise
        // ZCUM_Settings::get() falls back to its default (1) and the toggle
        // can never be turned off.
        $boolean_fields = array(
            'enable_analytics',
            'anonymize_ip',
            'respect_dnt',
            'disable_logged_in_tracking',
            'enable_click_tracking',
            'enable_time_tracking',
            'show_feedback_button',
        );
        foreach ($boolean_fields as $field) {
            $input[$field] = isset($input[$field]) ? 1 : 0;
        }

        // Text / textarea sanitization.
        if (isset($input['ip_blacklist'])) {
            $input['ip_blacklist'] = sanitize_textarea_field($input['ip_blacklist']);
        }

        // Array fields (multi-checkboxes).
        if (isset($input['post_types']) && is_array($input['post_types'])) {
            $input['post_types'] = array_map('sanitize_key', $input['post_types']);
        } else {
            $input['post_types'] = array();
        }

        if (isset($input['exclude_roles']) && is_array($input['exclude_roles'])) {
            $input['exclude_roles'] = array_map('sanitize_key', $input['exclude_roles']);
        } else {
            $input['exclude_roles'] = array();
        }

        return $input;
    }
}
