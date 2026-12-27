<?php
/**
 * Review Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.1.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lets editors confirm that content is still accurate without changing its modified date
 */
class ZCUM_Review {

    /**
     * Constructor
     *
     * @since 1.1.0
     */
    public function __construct() {
        add_filter('post_row_actions', array($this, 'add_row_action'), 10, 2);
        add_filter('page_row_actions', array($this, 'add_row_action'), 10, 2);
        add_action('admin_post_zcum_mark_reviewed', array($this, 'handle_row_action'));
        add_action('admin_notices', array($this, 'render_notice'));
        add_filter('removable_query_args', array($this, 'add_removable_arg'));
        add_action('add_meta_boxes', array($this, 'add_meta_box'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_zcum_mark_reviewed', array($this, 'handle_ajax'));
    }

    /**
     * Whether the current user can mark this post as reviewed
     *
     * @since 1.1.0
     * @param WP_Post|null $post Post object
     * @return bool
     */
    private function can_review($post) {
        return $post
            && 'publish' === $post->post_status
            && in_array($post->post_type, ZCUM_Settings::get_post_types(), true)
            && current_user_can('edit_post', $post->ID);
    }

    /**
     * Add "Mark as reviewed" to the post list
     *
     * @since 1.1.0
     * @param array   $actions Row actions
     * @param WP_Post $post    Post object
     * @return array
     */
    public function add_row_action($actions, $post) {
        if ($this->can_review($post)) {
            $url = wp_nonce_url(
                admin_url('admin-post.php?action=zcum_mark_reviewed&post=' . $post->ID),
                'zcum_mark_reviewed_' . $post->ID
            );
            $actions['zcum_review'] = sprintf(
                '<a href="%s" aria-label="%s">%s</a>',
                esc_url($url),
                // translators: %s: Post title.
                esc_attr(sprintf(__('Mark &#8220;%s&#8221; as reviewed', 'zevvolabs-content-update-monitor'), get_the_title($post))),
                esc_html__('Mark as reviewed', 'zevvolabs-content-update-monitor')
            );
        }
        return $actions;
    }

    /**
     * Handle the post list action
     *
     * @since 1.1.0
     */
    public function handle_row_action() {
        $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
        check_admin_referer('zcum_mark_reviewed_' . $post_id);

        $post = get_post($post_id);
        if (!$this->can_review($post)) {
            wp_die(esc_html__('You are not allowed to review this content.', 'zevvolabs-content-update-monitor'), 403);
        }

        ZCUM_Age_Calculator::mark_reviewed($post_id);

        $back = wp_get_referer();
        if (!$back) {
            $back = admin_url('edit.php?post_type=' . $post->post_type);
        }
        wp_safe_redirect(add_query_arg('zcum_reviewed', 1, $back));
        exit;
    }

    /**
     * Confirm the post list action
     *
     * @since 1.1.0
     */
    public function render_notice() {
        $screen = get_current_screen();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
        if (!$screen || 'edit' !== $screen->base || empty($_GET['zcum_reviewed'])) {
            return;
        }
        echo '<div class="notice notice-success is-dismissible"><p>';
        esc_html_e('Marked as reviewed. The modified date was not changed.', 'zevvolabs-content-update-monitor');
        echo '</p></div>';
    }

    /**
     * Drop our notice flag from the address bar
     *
     * @since 1.1.0
     * @param array $args Removable query args
     * @return array
     */
    public function add_removable_arg($args) {
        $args[] = 'zcum_reviewed';
        return $args;
    }

    /**
     * Register the editor panel
     *
     * @since 1.1.0
     */
    public function add_meta_box() {
        $types = ZCUM_Settings::get_post_types();
        if ($types) {
            add_meta_box(
                'zcum_review',
                __('Content Freshness', 'zevvolabs-content-update-monitor'),
                array($this, 'render_meta_box'),
                $types,
                'side'
            );
        }
    }

    /**
     * Render the editor panel
     *
     * @since 1.1.0
     * @param WP_Post $post Post object
     */
    public function render_meta_box($post) {
        if (!$this->can_review($post)) {
            echo '<p>' . esc_html__('Freshness is tracked once this content is published.', 'zevvolabs-content-update-monitor') . '</p>';
            return;
        }
        ?>
        <div id="zcum-review-status"><?php $this->render_status($post->ID); ?></div>
        <p>
            <button type="button" class="button" id="zcum-review-button"><?php esc_html_e('Mark as reviewed', 'zevvolabs-content-update-monitor'); ?></button>
        </p>
        <p class="description"><?php esc_html_e('Use this when the content is still accurate. It resets freshness without changing the modified date.', 'zevvolabs-content-update-monitor'); ?></p>
        <?php
    }

    /**
     * Print age, priority and last review
     *
     * @since 1.1.0
     * @param int $post_id Post ID
     */
    private function render_status($post_id) {
        $age      = ZCUM_Age_Calculator::calculate_age($post_id);
        $reviewed = get_post_meta($post_id, '_zcum_reviewed_at', true);

        printf(
            '<p>%s <span class="zcum-age-%s">%s</span></p>',
            esc_html__('Age:', 'zevvolabs-content-update-monitor'),
            esc_attr(ZCUM_Age_Calculator::get_age_category($age)),
            esc_html(ZCUM_Age_Calculator::format_age_display($age))
        );
        echo '<p>' . esc_html__('Update priority:', 'zevvolabs-content-update-monitor') . ' ';
        ZCUM_Priority::render_badge($post_id);
        echo '</p>';
        printf(
            '<p>%s %s</p>',
            esc_html__('Last reviewed:', 'zevvolabs-content-update-monitor'),
            esc_html($reviewed ? get_date_from_gmt($reviewed, get_option('date_format')) : __('Never', 'zevvolabs-content-update-monitor'))
        );
    }

    /**
     * Load editor assets
     *
     * @since 1.1.0
     * @param string $hook Current admin page hook
     */
    public function enqueue_assets($hook) {
        if ('post.php' !== $hook || !$this->can_review(get_post())) {
            return;
        }
        wp_enqueue_style('zcum-admin-styles', ZCUM_PLUGIN_URL . 'assets/css/admin-styles.css', array(), ZCUM_VERSION);
        wp_enqueue_script('zcum-review', ZCUM_PLUGIN_URL . 'assets/js/review.js', array('jquery'), ZCUM_VERSION, true);
        wp_localize_script('zcum-review', 'zcumReview', array(
            'postId' => get_the_ID(),
            'nonce'  => wp_create_nonce('zcum_mark_reviewed_' . get_the_ID()),
            'error'  => __('Could not save the review. Please reload and try again.', 'zevvolabs-content-update-monitor'),
        ));
    }

    /**
     * Handle the editor button
     *
     * @since 1.1.0
     */
    public function handle_ajax() {
        $post_id = isset($_POST['post']) ? absint($_POST['post']) : 0;
        check_ajax_referer('zcum_mark_reviewed_' . $post_id, 'nonce');

        if (!$this->can_review(get_post($post_id))) {
            wp_send_json_error(null, 403);
        }

        ZCUM_Age_Calculator::mark_reviewed($post_id);
        ob_start();
        $this->render_status($post_id);
        wp_send_json_success(ob_get_clean());
    }
}
