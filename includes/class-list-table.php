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
        $post_types = ZCUM_Settings::get_post_types();
        
        foreach ($post_types as $type) {
            add_filter("manage_{$type}_posts_columns", array($this, 'add_column'));
            add_action("manage_{$type}_posts_custom_column", array($this, 'render_column'), 10, 2);
            add_filter("manage_edit-{$type}_sortable_columns", array($this, 'make_sortable'));
        }
        
        // Admin styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
        
        // Sorting logic
        add_filter('posts_clauses', array($this, 'handle_sorting'), 10, 2);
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
                    $new_columns['zcum_priority'] = __('Priority', 'zevvolabs-content-update-monitor');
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
            
            $age_days = ZCUM_Age_Calculator::calculate_age($post_id);
            $category = ZCUM_Age_Calculator::get_age_category($age_days);
            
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
        } elseif ($column === 'zcum_priority') {
            if ('publish' !== get_post_status($post_id)) {
                echo '<span class="zcum-age-draft">—</span>';
                return;
            }
            ZCUM_Priority::render_badge($post_id);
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
        $columns['content_age'] = 'zcum_age';
        $columns['zcum_priority'] = 'zcum_priority';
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
     * Handle sorting for custom columns, keeping posts without data
     * 
     * @since 1.0.1
     * @param array    $clauses Query clauses
     * @param WP_Query $query   Current query
     * @return array
     */
    public function handle_sorting($clauses, $query) {
        if (!is_admin() || !$query->is_main_query()) {
            return $clauses;
        }

        global $wpdb;
        $posts = $wpdb->posts;
        $order = 'DESC' === strtoupper((string) $query->get('order')) ? 'DESC' : 'ASC';

        switch ($query->get('orderby')) {
            case 'zcum_age':
                $clauses['join'] .= ZCUM_Age_Calculator::review_join($posts);
                $orderby = ZCUM_Age_Calculator::date_sql($posts);
                break;
            case 'zcum_priority':
                $clauses['join'] .= ZCUM_Age_Calculator::review_join($posts) . ZCUM_Priority::views_join($posts);
                // Unpublished posts rank last
                $orderby = "CASE WHEN $posts.post_status = 'publish' THEN " . ZCUM_Priority::rank_sql($posts) . ' ELSE 5 END';
                break;
            case 'zcum_views':
                $clauses['join'] .= ZCUM_Priority::views_join($posts);
                $orderby = 'COALESCE(zcum_v.meta_value, 0)';
                break;
            case 'zcum_score':
                $clauses['join'] .= ZCUM_Analytics_Engine::meta_join($posts, 'zcum_s', '_zcum_engagement_score', 'DECIMAL(20,2)');
                $orderby = 'COALESCE(zcum_s.meta_value, 0)';
                break;
            default:
                return $clauses;
        }

        $clauses['orderby'] = "$orderby $order, $posts.ID $order";
        return $clauses;
    }
}
