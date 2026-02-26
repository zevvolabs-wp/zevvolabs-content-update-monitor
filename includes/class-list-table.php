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
        $post_types = ZCUM_Settings::get('post_types', array('post', 'page'));
        
        foreach ($post_types as $type) {
            add_filter("manage_{$type}_posts_columns", array($this, 'add_column'));
            add_action("manage_{$type}_posts_custom_column", array($this, 'render_column'), 10, 2);
            add_filter("manage_edit-{$type}_sortable_columns", array($this, 'make_sortable'));
        }
        
        // Admin styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
        
        // Sorting logic
        add_action('pre_get_posts', array($this, 'handle_sorting'));
    }

    /**
     * Add Content Age column to list table
     *
     * @since 1.0.0
     * @param array $columns Existing columns
     * @return array Modified columns
     */
    public function add_column($columns) {
        $new_columns  = array();
        $screen       = get_current_screen();
        $is_product   = $screen && $screen->post_type === 'product';

        foreach ($columns as $key => $value) {
            if ($key === 'date') {
                $new_columns['content_age'] = __('Age', 'zevvolabs-content-update-monitor');
                if (!$is_product) {
                    $new_columns['zcum_views'] = __('Views', 'zevvolabs-content-update-monitor');
                    $new_columns['zcum_score'] = __('Engagement', 'zevvolabs-content-update-monitor');
                }
            }
            $new_columns[$key] = $value;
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
        if ($column === 'content_age') {
            $post = get_post($post_id);
            if (!$post || $post->post_status !== 'publish') {
                echo '<span class="zcum-age-draft">—</span>';
                return;
            }
            
            $age_days = get_post_meta($post_id, '_zcum_age_days', true);
            $category = get_post_meta($post_id, '_zcum_age_category', true);
            
            if ($age_days === '' || $category === '') {
                $age_days = ZCUM_Age_Calculator::calculate_age($post_id);
                $category = ZCUM_Age_Calculator::get_age_category($age_days);
                update_post_meta($post_id, '_zcum_age_days', $age_days);
                update_post_meta($post_id, '_zcum_age_category', $category);
            }
            
            $display = ZCUM_Age_Calculator::format_age_display($age_days);
            $category_labels = array(
                'fresh'      => __('Fresh', 'zevvolabs-content-update-monitor'),
                'aging'      => __('Aging', 'zevvolabs-content-update-monitor'),
                'stale'      => __('Stale', 'zevvolabs-content-update-monitor'),
                'very-stale' => __('Very Stale', 'zevvolabs-content-update-monitor'),
            );
            $category_label = isset($category_labels[$category]) ? $category_labels[$category] : '';
            
            printf(
                '<span class="zcum-age-%s" title="%s">%s</span>',
                esc_attr($category),
                esc_attr($category_label),
                esc_html($display)
            );
        } elseif ($column === 'zcum_views') {
            $views = get_post_meta($post_id, '_zcum_total_views', true);
            echo esc_html(number_format_i18n((int)$views));
        } elseif ($column === 'zcum_score') {
            $score = get_post_meta($post_id, '_zcum_engagement_score', true);
            echo esc_html(number_format_i18n((float)$score, 1));
        }
    }

    /**
     * Make Content Age column sortable
     *
     * @since 1.0.0
     * @param array $columns Sortable columns
     * @return array Modified sortable columns
     */
    public function make_sortable($columns) {
        $columns['content_age'] = 'modified';
        $columns['zcum_views']  = 'zcum_views';
        $columns['zcum_score']  = 'zcum_score';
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

    /**
     * Handle sorting for custom columns
     * 
     * @since 1.0.1
     * @param WP_Query $query
     */
    public function handle_sorting($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        $orderby = $query->get('orderby');

        if ('zcum_views' === $orderby) {
            $query->set('meta_key', '_zcum_total_views');
            $query->set('orderby', 'meta_value_num');
        } elseif ('zcum_score' === $orderby) {
            $query->set('meta_key', '_zcum_engagement_score');
            $query->set('orderby', 'meta_value_num');
        }
    }
}
