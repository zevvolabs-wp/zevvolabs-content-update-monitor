<?php
/**
 * Floating Feedback Button Class
 *
 * Renders a beautiful round bubble button on every admin page.
 * Clicking it opens the Smart Feedback Popup.
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since   1.0.2
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the floating feedback button on this plugin's admin pages.
 */
class ZCUM_Feedback_Button {

	/**
	 * The admin hook suffix of the current page.
	 *
	 * @since 1.0.2
	 * @var string
	 */
	private $current_hook = '';

	/**
	 * Constructor: register hooks.
	 *
	 * @since 1.0.2
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( $this, 'render_button_and_popup' ) );
	}

	/**
	 * Enqueue the button CSS and JS on every admin page
	 * when the setting is enabled.
	 *
	 * @since 1.0.2
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		$this->current_hook = $hook;

		if ( ! $this->is_plugin_page() || ! $this->should_show() ) {
			return;
		}

		// Signal NOW (before render_page() runs) that the floating button owns popup
		// rendering. This prevents render_feedback_popup() from adding a second
		// wp_localize_script call that would overwrite our autoShow:false flag.
		global $zcum_popup_rendered;
		$zcum_popup_rendered = true;

		// Dashicons are always available in admin, but explicitly request them.
		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'zcum-feedback-button',
			ZCUM_PLUGIN_URL . 'assets/css/feedback-button.css',
			array(),
			ZCUM_VERSION
		);

		// Feedback popup styles & logic (required for the popup to work).
		wp_enqueue_style(
			'zcum-feedback',
			ZCUM_PLUGIN_URL . 'assets/css/admin-feedback.css',
			array(),
			ZCUM_VERSION
		);

		wp_enqueue_script(
			'zcum-feedback',
			ZCUM_PLUGIN_URL . 'assets/js/admin-feedback.js',
			array( 'jquery' ),
			ZCUM_VERSION,
			true
		);

		// Ask the main dashboard class if the popup should auto-show (handles time, health, and dev filters).
		$auto_show = false;
		if ( class_exists( 'ZCUM_Analytics_Dashboard' ) && method_exists( 'ZCUM_Analytics_Dashboard', 'should_auto_show_popup' ) ) {
			$auto_show = ZCUM_Analytics_Dashboard::should_auto_show_popup();
		}

		wp_localize_script(
			'zcum-feedback',
			'zcumFeedback',
			array(
				'nonce'    => wp_create_nonce( 'zcum_analytics_nonce' ),
				'autoShow' => $auto_show,
			)
		);

		// Button trigger JS — depends on the feedback popup JS.
		wp_enqueue_script(
			'zcum-feedback-button',
			ZCUM_PLUGIN_URL . 'assets/js/feedback-button.js',
			array( 'jquery', 'zcum-feedback' ),
			ZCUM_VERSION,
			true
		);
	}

	/**
	 * Render the floating button and the feedback popup HTML
	 * in the admin footer on every page.
	 *
	 * We flag a global so that the popup is not double-rendered
	 * on the Dashboard and Settings pages (which also call
	 * render_feedback_popup() from their own render methods).
	 *
	 * @since 1.0.2
	 */
	public function render_button_and_popup() {
		if ( ! $this->is_plugin_page() || ! $this->should_show() ) {
			return;
		}

		// Render the floating bubble button.
		?>
		<div class="zcum-fab-wrap" id="zcum-fab-wrap" role="complementary" aria-label="<?php esc_attr_e( 'Feedback', 'zevvolabs-content-update-monitor' ); ?>">
			<span class="zcum-fab-tooltip" aria-hidden="true">
				<?php esc_html_e( 'Send Feedback', 'zevvolabs-content-update-monitor' ); ?>
			</span>
			<button
				type="button"
				id="zcum-fab-btn"
				aria-label="<?php esc_attr_e( 'Open feedback form', 'zevvolabs-content-update-monitor' ); ?>"
			>
				<span class="zcum-fab-pulse" aria-hidden="true"></span>
				<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
			</button>
		</div>
		<?php

		// Render the feedback popup (self-contained, always fresh state).
		$this->render_popup_html();
	}

	/**
	 * Render the Smart Feedback Popup HTML.
	 *
	 * Intentionally does NOT apply the 45/90-day time gate here —
	 * the floating button shows the popup on demand, regardless of
	 * install duration. The time-gated auto-show logic remains in
	 * ZCUM_Analytics_Dashboard::render_feedback_popup().
	 *
	 * @since 1.0.2
	 */
	private function render_popup_html() {
		$review_url = 'https://wordpress.org/support/plugin/zevvolabs-content-update-monitor/reviews/#new-post';
		?>
		<div id="zcum-feedback-popup" class="zcum-feedback-popup" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="zcum-feedback-title">
			<button id="zcum-feedback-close" class="zcum-feedback-close" aria-label="<?php esc_attr_e( 'Close', 'zevvolabs-content-update-monitor' ); ?>">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
			</button>

			<!-- Step 1: Question -->
			<div class="zcum-feedback-step" id="zcum-step-1">
				<div class="zcum-feedback-header">
					<span class="dashicons dashicons-heart zcum-feedback-icon" aria-hidden="true"></span>
					<h3 class="zcum-feedback-title" id="zcum-feedback-title"><?php esc_html_e( 'Quick Question', 'zevvolabs-content-update-monitor' ); ?></h3>
				</div>
				<p class="zcum-feedback-message">
					<?php esc_html_e( "You've been keeping your content fresh! If you find this plugin helpful, would you mind leaving a quick review?", 'zevvolabs-content-update-monitor' ); ?>
				</p>
				<div class="zcum-feedback-actions">
					<a href="<?php echo esc_url( $review_url ); ?>" target="_blank" rel="noopener noreferrer" id="zcum-feedback-rate" class="zcum-btn-review">
						<?php esc_html_e( 'Sure, no problem', 'zevvolabs-content-update-monitor' ); ?>
					</a>
					<button type="button" id="zcum-feedback-dismiss" class="zcum-btn-dismiss">
						<?php esc_html_e( 'No thanks', 'zevvolabs-content-update-monitor' ); ?>
					</button>
				</div>
				<div class="zcum-feedback-footer">
					<button type="button" id="zcum-feedback-suggestion" class="zcum-link-btn">
						<?php esc_html_e( 'I have a suggestion instead', 'zevvolabs-content-update-monitor' ); ?>
					</button>
				</div>
			</div>

			<!-- Step 2: Suggestion Form -->
			<div class="zcum-feedback-step" id="zcum-step-2" style="display:none;">
				<div class="zcum-feedback-header">
					<span class="dashicons dashicons-lightbulb zcum-feedback-icon" style="color:#eab308;" aria-hidden="true"></span>
					<h3 class="zcum-feedback-title"><?php esc_html_e( "We're Listening!", 'zevvolabs-content-update-monitor' ); ?></h3>
				</div>
				<p class="zcum-feedback-message">
					<?php esc_html_e( 'What feature would make this plugin perfect for you?', 'zevvolabs-content-update-monitor' ); ?>
				</p>
				<textarea
					id="zcum-feedback-text"
					class="zcum-feedback-textarea"
					rows="3"
					placeholder="<?php esc_attr_e( 'Type your idea here...', 'zevvolabs-content-update-monitor' ); ?>"
				></textarea>
				<input
					type="email"
					id="zcum-feedback-email"
					class="zcum-feedback-input"
					placeholder="<?php esc_attr_e( 'Email (Optional)', 'zevvolabs-content-update-monitor' ); ?>"
					style="margin-bottom:12px;width:100%;"
				/>
				<div class="zcum-feedback-actions">
					<button type="button" id="zcum-feedback-submit" class="zcum-btn-review">
						<?php esc_html_e( 'Send Feedback', 'zevvolabs-content-update-monitor' ); ?>
					</button>
					<button type="button" id="zcum-feedback-back" class="zcum-link-btn" style="margin-left:auto;">
						<?php esc_html_e( 'Back', 'zevvolabs-content-update-monitor' ); ?>
					</button>
				</div>
			</div>

			<!-- Step 3: Thank You -->
			<div class="zcum-feedback-step" id="zcum-step-3" style="display:none;text-align:center;padding:20px 0;">
				<span class="dashicons dashicons-yes-alt" style="font-size:40px;color:#166534;height:40px;width:40px;" aria-hidden="true"></span>
				<h3 class="zcum-feedback-title" style="margin-top:10px;"><?php esc_html_e( 'Thank You!', 'zevvolabs-content-update-monitor' ); ?></h3>
				<p class="zcum-feedback-message"><?php esc_html_e( 'We appreciate your input.', 'zevvolabs-content-update-monitor' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Check whether the current admin page belongs to this plugin.
	 *
	 * Plugin pages use the following hook suffixes:
	 * - toplevel_page_zcum-analytics  (main dashboard)
	 * - content-insights_page_zcum-settings (settings submenu)
	 *
	 * @since 1.0.2
	 * @return bool
	 */
	private function is_plugin_page() {
		return ( false !== strpos( $this->current_hook, 'zcum-' ) );
	}

	/**
	 * Determine whether the floating button should be displayed.
	 *
	 * Returns true when the `show_feedback_button` setting is enabled
	 * (which defaults to 1/true) and the current user can manage options.
	 *
	 * @since 1.0.2
	 * @return bool
	 */
	private function should_show() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Always show if developer filters are active
		if ( apply_filters( 'zcum_force_feedback_popup', false ) || apply_filters( 'zcum_ignore_feedback_dismissal', false ) ) {
			return true;
		}

		return (bool) ZCUM_Settings::get( 'show_feedback_button', 1 );
	}
}
