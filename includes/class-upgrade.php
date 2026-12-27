<?php
/**
 * Upgrade Class
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.1.0
 */

// Prevent direct file access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * One-time data migrations
 */
class ZCUM_Upgrade {

    /**
     * Run all migrations. Each must be safe to run again.
     *
     * @since 1.1.0
     */
    public static function run() {
        self::convert_dates_to_utc();

        // Ages are calculated live since 1.1.0
        wp_clear_scheduled_hook('zcum_daily_age_update');
        delete_post_meta_by_key('_zcum_age_days');
        delete_post_meta_by_key('_zcum_age_category');
    }

    /**
     * Convert analytics dates from site time, used before 1.1.0, to UTC
     *
     * @since 1.1.0
     * @return bool Whether this call converted the data
     */
    public static function convert_dates_to_utc() {
        global $wpdb;
        $table = $wpdb->prefix . 'zcum_analytics';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        // Flag and dates change together: once only, even if requests overlap or crash
        $wpdb->query('START TRANSACTION');
        $done = 1 === $wpdb->query("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES ('zcum_dates_utc', '1', 'no')");
        $range = $done ? $wpdb->get_row("SELECT MIN(created_at) AS first, MAX(created_at) AS last FROM $table") : null;
        if ($range && $range->first) {
            $offset = self::offset_sql($range->first, $range->last);
            $done   = false !== $wpdb->query("UPDATE $table SET created_at = DATE_SUB(created_at, INTERVAL ($offset) SECOND)");
        }
        $wpdb->query($done ? 'COMMIT' : 'ROLLBACK');
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $done;
    }

    /**
     * SQL giving the site's UTC offset in seconds for each row, across DST changes
     *
     * @since 1.1.0
     * @param string $first Earliest site-time date
     * @param string $last  Latest site-time date
     * @return string
     */
    private static function offset_sql($first, $last) {
        $timezone = wp_timezone();
        $start    = new DateTime($first, $timezone);
        $offset   = $timezone->getOffset($start);
        $end      = (new DateTime($last, $timezone))->getTimestamp() + DAY_IN_SECONDS;

        // Fixed offsets have no transitions
        $transitions = $timezone->getTransitions($start->getTimestamp(), $end);
        $cases       = '';
        foreach (array_slice(is_array($transitions) ? $transitions : array(), 1) as $transition) {
            // Rows before the change use the previous offset
            $local  = gmdate('Y-m-d H:i:s', $transition['ts'] + $offset);
            $cases .= " WHEN created_at < '$local' THEN " . (int) $offset;
            $offset = $transition['offset'];
        }

        return $cases ? "CASE$cases ELSE " . (int) $offset . ' END' : (string) (int) $offset;
    }
}
