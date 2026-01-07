<?php
/**
 * Dashboard Widget Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles dashboard widget registration and rendering
 *
 * @since 1.0.0
 */
class ZCUM_Dashboard_Widget {

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    public function __construct() {
        add_action('wp_dashboard_setup', array($this, 'register_widget'));
    }

    /**
     * Register the dashboard widget
     *
     * @since 1.0.0
     */
    public function register_widget() {
        // Check if user can edit posts and access dashboard
        if (current_user_can('edit_posts') && current_user_can('read')) {
            wp_add_dashboard_widget(
                'zcum_oldest_content',
                __('Zevvolabs Content Update Monitor', 'zevvolabs-content-update-monitor'),
                array($this, 'render_widget'),
                null,
                null,
                'side', // Sidebar placement
                'high'  // Top of sidebar
            );
        }
    }

    /**
     * Render the dashboard widget
     *
     * @since 1.0.0
     */
    public function render_widget() {
        // Verify user capabilities before rendering
        if (!current_user_can('edit_posts') || !current_user_can('read')) {
            return;
        }
        $posts = $this->get_oldest_posts();
        
        // Show top action bar
        echo '<div class="zcum-widget-header-action">';
        echo '<a href="' . esc_url(admin_url('admin.php?page=zcum-analytics')) . '" class="zcum-minimal-link">' . esc_html__('View Content Insights →', 'zevvolabs-content-update-monitor') . '</a>';
        echo '</div>';
        
        // Show help text and instructions
        $this->render_help_section();
        
        if (empty($posts)) {
            echo '<div class="zcum-empty-state">';
            echo '<p>' . esc_html__('No posts found. Publish content to start monitoring.', 'zevvolabs-content-update-monitor') . '</p>';
            echo '<p><a href="' . esc_url(admin_url('post-new.php')) . '" class="button button-primary">' . esc_html__('Create Your First Post', 'zevvolabs-content-update-monitor') . '</a></p>';
            echo '</div>';
            return;
        }
        
        // Show quick stats
        $this->render_quick_stats($posts);
        
        echo '<ul class="zcum-post-list">';
        
        foreach ($posts as $post) {
            $this->render_post_item($post);
        }
        
        echo '</ul>';
        
        // Show action buttons
        $this->render_action_buttons();
    }

    /**
     * Get the 25 oldest published posts
     *
     * @since 1.0.0
     * @return array Array of post objects
     */
    private function get_oldest_posts() {
        $cache_key = 'zcum_dashboard_widget_data';
        $post_ids = get_transient($cache_key);
        
        if (false === $post_ids) {
            $args = array(
                'post_type'      => array('post', 'page'),
                'post_status'    => 'publish',
                'posts_per_page' => 25,
                'orderby'        => 'modified',
                'order'          => 'ASC',
                'fields'         => 'ids', // Only get IDs for caching
                'no_found_rows'  => true, // Performance optimization
                'update_post_meta_cache'  => false,
                'update_post_term_cache'  => false,
            );
            
            $query = new WP_Query($args);
            $post_ids = $query->posts;
            
            // Cache post IDs instead of full objects
            set_transient($cache_key, $post_ids, HOUR_IN_SECONDS);
        }
        
        // Convert IDs to post objects
        if (empty($post_ids)) {
            return array();
        }
        
        $posts = array();
        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            if ($post) {
                $posts[] = $post;
            }
        }
        
        return $posts;
    }

    /**
     * Render a single post item in the widget
     *
     * @since 1.0.0
     * @param WP_Post $post Post object
     */
    private function render_post_item($post) {
        $age_days = ZCUM_Age_Calculator::calculate_age($post->ID);
        $category = ZCUM_Age_Calculator::get_age_category($age_days);
        $display = ZCUM_Age_Calculator::format_age_display($age_days);
        
        // Truncate title if too long
        $title = $post->post_title;
        if (mb_strlen($title) > 50) {
            $title = mb_substr($title, 0, 50) . '...';
        }
        
        $edit_link = get_edit_post_link($post->ID);
        $modified_date = get_the_modified_date('', $post->ID);
        
        // Get category label for ARIA
        $category_labels = array(
            'fresh'      => __('Fresh content', 'zevvolabs-content-update-monitor'),
            'aging'      => __('Aging content', 'zevvolabs-content-update-monitor'),
            'stale'      => __('Stale content', 'zevvolabs-content-update-monitor'),
            'very-stale' => __('Very stale content', 'zevvolabs-content-update-monitor'),
        );
        $category_label = isset($category_labels[$category]) ? $category_labels[$category] : '';
        
        printf(
            '<li class="zcum-age-%s">',
            esc_attr($category)
        );
        
        // translators: %s: The date when the post was last modified.
        $title_text = __('Last modified: %s', 'zevvolabs-content-update-monitor');
        $title_text = sprintf($title_text, $modified_date);
        
        if ($edit_link) {
            printf(
                '<a href="%s" title="%s">%s</a>',
                esc_url($edit_link),
                esc_attr($title_text),
                esc_html($title)
            );
        } else {
            printf(
                '<span title="%s">%s</span>',
                esc_attr($title_text),
                esc_html($title)
            );
        }
        
        // translators: %1$s: Age category label, %2$s: Formatted age display.
        $aria_label = sprintf(__('%1$s: %2$s', 'zevvolabs-content-update-monitor'), $category_label, $display);
        printf(
            ' <span class="zcum-age-text" aria-label="%s">(%s)</span>',
            esc_attr($aria_label),
            esc_html($display)
        );
        
        echo '</li>';
    }
    
    /**
     * Render help section with instructions
     *
     * @since 1.0.0
     */
    private function render_help_section() {
        echo '<div class="zcum-help-section">';
        echo '<p class="zcum-help-text">';
        echo '<strong>' . esc_html__('What is this?', 'zevvolabs-content-update-monitor') . '</strong><br>';
        echo esc_html__('This widget shows your oldest content that may need updating. Click any post to edit it.', 'zevvolabs-content-update-monitor');
        echo '</p>';
        
        echo '<div class="zcum-legend">';
        echo '<span class="zcum-legend-item"><span class="zcum-age-fresh" aria-label="' . esc_attr__('Fresh content indicator', 'zevvolabs-content-update-monitor') . '">●</span> ' . esc_html__('Fresh (0-6 months)', 'zevvolabs-content-update-monitor') . '</span> ';
        echo '<span class="zcum-legend-item"><span class="zcum-age-aging" aria-label="' . esc_attr__('Aging content indicator', 'zevvolabs-content-update-monitor') . '">●</span> ' . esc_html__('Aging (6-12 months)', 'zevvolabs-content-update-monitor') . '</span><br>';
        echo '<span class="zcum-legend-item"><span class="zcum-age-stale" aria-label="' . esc_attr__('Stale content indicator', 'zevvolabs-content-update-monitor') . '">●</span> ' . esc_html__('Stale (1-2 years)', 'zevvolabs-content-update-monitor') . '</span> ';
        echo '<span class="zcum-legend-item"><span class="zcum-age-very-stale" aria-label="' . esc_attr__('Very stale content indicator', 'zevvolabs-content-update-monitor') . '">●</span> ' . esc_html__('Very Stale (2+ years)', 'zevvolabs-content-update-monitor') . '</span>';
        echo '</div>';
        echo '</div>';
    }
    
    /**
     * Render quick stats summary
     *
     * @since 1.0.0
     * @param array $posts Array of post objects
     */
    private function render_quick_stats($posts) {
        $stats = array(
            'fresh' => 0,
            'aging' => 0,
            'stale' => 0,
            'very-stale' => 0
        );
        
        foreach ($posts as $post) {
            $age_days = ZCUM_Age_Calculator::calculate_age($post->ID);
            $category = ZCUM_Age_Calculator::get_age_category($age_days);
            $stats[$category]++;
        }
        
        echo '<div class="zcum-stats">';
        
        // Show total posts displayed
        echo '<div class="zcum-stats-item">';
        echo '<span class="zcum-stats-number">' . absint(count($posts)) . '</span>';
        echo '<span class="zcum-stats-label">' . esc_html__('Posts Shown', 'zevvolabs-content-update-monitor') . '</span>';
        echo '</div>';
        
        // Show urgent updates needed (very stale)
        if ($stats['very-stale'] > 0) {
            echo '<div class="zcum-stats-item zcum-stats-warning">';
            echo '<span class="zcum-stats-number">' . absint($stats['very-stale']) . '</span>';
            echo '<span class="zcum-stats-label">' . esc_html__('Need Urgent Update', 'zevvolabs-content-update-monitor') . '</span>';
            echo '</div>';
        }
        
        // Show aging content
        if ($stats['aging'] > 0) {
            echo '<div class="zcum-stats-item zcum-stats-info">';
            echo '<span class="zcum-stats-number">' . absint($stats['aging']) . '</span>';
            echo '<span class="zcum-stats-label">' . esc_html__('Aging Content', 'zevvolabs-content-update-monitor') . '</span>';
            echo '</div>';
        }
        
        echo '</div>';
    }
    
    /**
     * Render action buttons
     *
     * @since 1.0.0
     */
    private function render_action_buttons() {
        echo '<div class="zcum-action-buttons">';
        echo '<a href="' . esc_url(admin_url('admin.php?page=zcum-analytics')) . '" class="button button-primary">' . esc_html__('View Content Insights', 'zevvolabs-content-update-monitor') . '</a> ';
        echo '<a href="' . esc_url(admin_url('edit.php')) . '" class="button button-secondary">' . esc_html__('View All Posts', 'zevvolabs-content-update-monitor') . '</a>';
        echo '</div>';
    }
}
