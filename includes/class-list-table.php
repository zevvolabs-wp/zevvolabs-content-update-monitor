<?php
/**
 * List Table Class
 *
 * @package ZevvolabsContentUpdateMonitor
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles list table column integration for posts and pages
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.0
 */
class ZCUM_List_Table {

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    public function __construct() {
        // Posts
        add_filter('manage_posts_columns', array($this, 'add_column'));
        add_action('manage_posts_custom_column', array($this, 'render_column'), 10, 2);
        add_filter('manage_edit-post_sortable_columns', array($this, 'make_sortable'));
        
        // Pages
        add_filter('manage_pages_columns', array($this, 'add_column'));
        add_action('manage_pages_custom_column', array($this, 'render_column'), 10, 2);
        add_filter('manage_edit-page_sortable_columns', array($this, 'make_sortable'));
        
        // Admin styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    /**
     * Add Content Age column to list table
     *
     * @since 1.0.0
     * @param array $columns Existing columns
     * @return array Modified columns
     */
    public function add_column($columns) {
        $new_columns = array();
        
        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;
            if ($key === 'date') {
                $new_columns['content_age'] = __('Content Age', 'zevvolabs-content-update-monitor');
            }
        }
        
        return $new_columns;
    }

    /**
     * Render Content Age column content
     *
     * @since 1.0.0
     * @param string $column Column name
     * @param int $post_id Post ID
     */
    public function render_column($column, $post_id) {
        if ($column !== 'content_age') {
            return;
        }
        
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            echo '<span class="zcum-age-draft">—</span>';
            return;
        }
        
        // Try to get cached age data first
        $age_days = get_post_meta($post_id, '_zcum_age_days', true);
        $category = get_post_meta($post_id, '_zcum_age_category', true);
        
        // If no cached data, calculate on the fly
        if ($age_days === '' || $category === '') {
            $age_days = ZCUM_Age_Calculator::calculate_age($post_id);
            $category = ZCUM_Age_Calculator::get_age_category($age_days);
            
            // Cache for future use
            update_post_meta($post_id, '_zcum_age_days', $age_days);
            update_post_meta($post_id, '_zcum_age_category', $category);
        }
        
        $display = ZCUM_Age_Calculator::format_age_display($age_days);
        $modified_date = get_the_modified_date('', $post_id);
        
        // Get category label for ARIA
        $category_labels = array(
            'fresh'      => __('Fresh content', 'zevvolabs-content-update-monitor'),
            'aging'      => __('Aging content', 'zevvolabs-content-update-monitor'),
            'stale'      => __('Stale content', 'zevvolabs-content-update-monitor'),
            'very-stale' => __('Very stale content', 'zevvolabs-content-update-monitor'),
        );
        $category_label = isset($category_labels[$category]) ? $category_labels[$category] : '';
        
        // translators: %s: The date when the post was last modified.
        $title_text = __('Last modified: %s', 'zevvolabs-content-update-monitor');
        $title_text = sprintf($title_text, $modified_date);
        
        // translators: %1$s: Age category label, %2$s: Formatted age display.
        $aria_label = sprintf(__('%1$s: %2$s', 'zevvolabs-content-update-monitor'), $category_label, $display);
        printf(
            '<span class="zcum-age-%s" title="%s" aria-label="%s">%s</span>',
            esc_attr($category),
            esc_attr($title_text),
            esc_attr($aria_label),
            esc_html($display)
        );
    }

    /**
     * Make Content Age column sortable
     *
     * @since 1.0.0
     * @param array $columns Sortable columns
     * @return array Modified sortable columns
     */
    public function make_sortable($columns) {
        $columns['content_age'] = 'modified'; // Sort by post_modified
        return $columns;
    }

    /**
     * Enqueue admin styles
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook
     */
    public function enqueue_styles($hook) {
        // Only on dashboard and list table pages
        if ($hook === 'index.php' || $hook === 'edit.php') {
            wp_enqueue_style(
                'zcum-admin-styles',
                ZCUM_PLUGIN_URL . 'assets/css/admin-styles.css',
                array(),
                ZCUM_VERSION
            );
        }
    }
}
