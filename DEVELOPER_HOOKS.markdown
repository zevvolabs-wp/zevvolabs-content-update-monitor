# Developer Extensibility Guide

This guide documents the "Hooks" (Filters) available in the **Zevvolabs Content Update Monitor** plugin. 

These filters allow developers to customize the plugin's behavior—such as analytics calculations, tracking rules, and settings—without modifying the plugin's core files. This ensures your changes are "Future Proof" and won't be lost when you update the plugin.

---

## How to Use These Filters

You can add the code snippets provided below to to:
1. Your theme's `functions.php` file.
2. A custom plugin.
3. A code snippets plugin (e.g., WPCode).

---

## 1. Analytics & Scoring

### Modify Engagement Score Formula
**Filter:** `zcum_engagement_score`

Customize how the "Engagement Score" is calculated. By default, the formula is:
`(Views * 1) + (Clicks * 5) + (Avg Time * 0.1)`

**Parameters:**
*   `float $score` - The calculated score (Result).
*   `int $views` - Total number of views.
*   `int $clicks` - Total number of clicks.
*   `float $avg_time` - Average time spent on page (seconds).
*   `int $post_id` - The ID of the post being scored.

**Example: Weight Clicks Higher**
```php
add_filter('zcum_engagement_score', function($score, $views, $clicks, $avg_time, $post_id) {
    // Increase the value of a click from 5 to 10 points
    return ($views * 1) + ($clicks * 10) + ($avg_time * 0.1);
}, 10, 5);
```

### Add Custom Analytics Metrics
**Filter:** `zcum_analytics_stats_result`

Use this to inject new data into the main analytics dashboard response (e.g., add a "Shares" count if you are tracking that separately).

**Parameters:**
*   `array $stats` - The array of stats containing `summary`, `timeline`, and `health`.
*   `array $args` - The filter arguments passed to the stats engine (e.g., date range).

**Example:**
```php
add_filter('zcum_analytics_stats_result', function($stats, $args) {
    // Add a custom metric
    $stats['summary']['custom_metric'] = 123; 
    return $stats;
}, 10, 2);
```

### Filter Analytics Queries
**Filter:** `zcum_analytics_query_where`

Modify the SQL `WHERE` clause used to fetch analytics data. Useful for scoping data to specific authors, categories, or custom fields.

**Parameters:**
*   `string $where_sql` - The current SQL WHERE clause.
*   `array $args` - The query arguments.

**Example: Show data only for 'Editor' users**
```php
/* Advanced Example - requires SQL knowledge */
add_filter('zcum_analytics_query_where', function($where_sql, $args) {
    // Append a condition to the SQL
    return $where_sql . " AND p.post_author IN (1, 2, 3) ";
}, 10, 2);
```

---

## 2. Tracking Control

### Block/Allow Tracking Dynamically
**Filter:** `zcum_should_track`

Control whether a specific visit should be tracked. Return `false` to block tracking.

**Parameters:**
*   `bool $should_track` - Whether to track (Default: `true`).
*   `WP_REST_Request $request` - The incoming request object.

**Example: Block Specific User Agent**
```php
add_filter('zcum_should_track', function($should_track, $request) {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // Don't track if the user agent contains 'BadBot'
    if (strpos($ua, 'BadBot') !== false) {
        return false;
    }
    
    return $should_track;
}, 10, 2);
```

### Modify Tracking Data
**Filter:** `zcum_tracker_event_data`

Modify the data *before* it is saved to the database. Use this to anonymize data further or add custom metadata.

**Parameters:**
*   `array $event_data` - The data array preparing to be inserted.
*   `array $params` - The raw parameters sent from the frontend.

**Example: Force Lowercase Event Types**
```php
add_filter('zcum_tracker_event_data', function($event_data, $params) {
    $event_data['event_type'] = strtolower($event_data['event_type']);
    return $event_data;
}, 10, 2);
```

---

## 3. Settings

### Override Settings
**Filter:** `zcum_get_setting`

Force a specific setting value, regardless of what is saved in the database.

**Parameters:**
*   `mixed $value` - The value recalled from the database.
*   `string $key` - The name of the setting (e.g., `enable_analytics`).
*   `mixed $default` - The default value.

**Example: Always Enable IP Anonymization**
```php
add_filter('zcum_get_setting', function($value, $key) {
    if ($key === 'anonymize_ip') {
        return true; // Force enabled
    }
    return $value;
}, 10, 2);
```

---

## 4. Freshness & Priority (1.1.0)

### Change Freshness Limits
**Filters:** `zcum_threshold_fresh`, `zcum_threshold_aging`, `zcum_threshold_stale`

Override the limits, in days, saved in Settings. Keep them increasing from fresh to stale.

```php
add_filter('zcum_threshold_fresh', function($days) {
    return 90;
});
```

### Change What Counts as Popular
**Filter:** `zcum_high_views_threshold`

Total views from which a post gets a higher update priority. The default is the average for monitored posts that have views, and at least 10.

```php
add_filter('zcum_high_views_threshold', function($views) {
    return 500;
});
```

### Change the Tracking Rate Limit
**Filter:** `zcum_rate_limit`

Events accepted per IP address per minute (Default: `300`). Return `0` for no limit, for example when a proxy makes all visitors share one address.

```php
add_filter('zcum_rate_limit', '__return_zero');
```
