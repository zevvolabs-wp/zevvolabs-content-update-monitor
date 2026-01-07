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
    }

    /**
     * Render post types checkboxes
     */
    public function render_post_types_field($args) {
        $options = get_option($this->option_name);
        $saved_types = isset($options['post_types']) ? (array)$options['post_types'] : array('post', 'page');
        
        $post_types = get_post_types(array('public' => true), 'objects');
        
        foreach ($post_types as $type) {
            if ($type->name === 'attachment') continue;
            echo '<label style="margin-right: 15px;">';
            echo '<input type="checkbox" name="' . esc_attr($this->option_name) . '[post_types][]" value="' . esc_attr($type->name) . '" ' . checked(in_array($type->name, $saved_types), true, false) . ' /> ';
            echo esc_html($type->label);
            echo '</label>';
        }
    }

    /**
     * Render roles checkboxes
     */
    public function render_roles_field($args) {
        $options = get_option($this->option_name);
        $saved_roles = isset($options['exclude_roles']) ? (array)$options['exclude_roles'] : array('administrator');
        
        $roles = wp_roles()->get_names();
        
        foreach ($roles as $role_key => $role_name) {
            echo '<label style="margin-right: 15px;">';
            echo '<input type="checkbox" name="' . esc_attr($this->option_name) . '[exclude_roles][]" value="' . esc_attr($role_key) . '" ' . checked(in_array($role_key, $saved_roles), true, false) . ' /> ';
            echo esc_html($role_name);
            echo '</label>';
        }
    }

    /**
     * Render textarea field
     */
    public function render_textarea_field($args) {
        $options = get_option($this->option_name);
        $id = $args['label_for'];
        $value = isset($options[$id]) ? $options[$id] : '';
        echo '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($this->option_name) . '[' . esc_attr($id) . ']" rows="5" class="large-text">' . esc_textarea($value) . '</textarea>';
        if (isset($args['description'])) {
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
        echo '<input type="number" id="' . esc_attr($id) . '" name="' . esc_attr($this->option_name) . '[' . esc_attr($id) . ']" value="' . esc_attr($value) . '" class="small-text" />';
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('ZCUM Settings', 'zevvolabs-content-update-monitor'); ?></h1>
            <form action="options.php" method="post">
                <?php
                settings_fields($this->option_name);
                do_settings_sections('zcum-settings');
                submit_button();
                ?>
            </form>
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
        return isset($options[$key]) ? $options[$key] : $default;
    }

    /**
     * Sanitize settings
     *
     * @param array $input
     * @return array
     */
    public function sanitize_settings($input) {
        // Basic sanitization not handled by register_setting automatically
        if (isset($input['ip_blacklist'])) {
            $input['ip_blacklist'] = sanitize_textarea_field($input['ip_blacklist']);
        }
        
        // Sanitize array items if needed
        // post_types and exclude_roles are usually safe as they come from checkboxes but good to be sure
        if (isset($input['post_types']) && is_array($input['post_types'])) {
            $input['post_types'] = array_map('sanitize_key', $input['post_types']);
        }

        if (isset($input['exclude_roles']) && is_array($input['exclude_roles'])) {
            $input['exclude_roles'] = array_map('sanitize_key', $input['exclude_roles']);
        }
        
        return $input;
    }
}
