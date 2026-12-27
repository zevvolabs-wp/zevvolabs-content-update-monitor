<?php
/**
 * Email Digest Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.1.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sends an optional weekly email listing content that needs updating
 */
class ZCUM_Digest {

    const HOOK  = 'zcum_weekly_digest';
    const LIMIT = 20;

    /**
     * Constructor
     *
     * @since 1.1.0
     */
    public function __construct() {
        add_action(self::HOOK, array($this, 'send'));
        add_action('add_option_zcum_settings', array(__CLASS__, 'sync_schedule'), 20, 0);
        add_action('update_option_zcum_settings', array(__CLASS__, 'sync_schedule'), 20, 0);
    }

    /**
     * Schedule or unschedule the email to match the setting
     *
     * @since 1.1.0
     */
    public static function sync_schedule() {
        if (!ZCUM_Settings::get('enable_digest', 0)) {
            wp_clear_scheduled_hook(self::HOOK);
        } elseif (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', self::HOOK);
        }
    }

    /**
     * Send the digest. Nothing is sent when no content is stale.
     *
     * @since 1.1.0
     * @return bool Whether an email was sent
     */
    public function send() {
        if (!ZCUM_Settings::get('enable_digest', 0)) {
            return false;
        }

        $ids = ZCUM_Priority::get_post_ids(self::LIMIT, 'priority', zcum_get_threshold('aging'));
        if (!$ids) {
            return false;
        }

        $recipient = ZCUM_Settings::get('digest_email', '');
        if (!is_email($recipient)) {
            $recipient = get_option('admin_email');
        }

        $site  = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $lines = array(
            // translators: %s: Site name.
            sprintf(__('These items on %s have not been updated or reviewed for a while, most urgent first:', 'zevvolabs-content-update-monitor'), $site),
            '',
        );

        foreach (ZCUM_Priority::load_posts($ids) as $post) {
            $title = html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8');
            if ('' === $title) {
                $title = __('(no title)', 'zevvolabs-content-update-monitor');
            }
            $lines[] = sprintf(
                '[%s] %s (%s)',
                ZCUM_Priority::label(ZCUM_Priority::get($post->ID)),
                $title,
                ZCUM_Age_Calculator::format_age_display(ZCUM_Age_Calculator::calculate_age($post->ID))
            );
            // get_edit_post_link() is empty in cron, where no user is logged in
            $lines[] = admin_url('post.php?post=' . $post->ID . '&action=edit');
            $lines[] = '';
        }

        // translators: %s: Settings page URL.
        $lines[] = sprintf(__('Turn this email off: %s', 'zevvolabs-content-update-monitor'), admin_url('admin.php?page=zcum-settings'));

        // translators: %s: Site name.
        $subject = sprintf(__('[%s] Content that needs updating', 'zevvolabs-content-update-monitor'), $site);

        return wp_mail($recipient, $subject, implode("\n", $lines));
    }
}
