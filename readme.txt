=== Content Freshness Monitor ===
Contributors: zevvolabs
Tags: content audit, seo analytics, content freshness, update monitor, stale content
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://ko-fi.com/zevvolabs

Find stale posts, see which ones matter most, and track engagement from one dashboard. Audit your content and keep it fresh.

== Description ==

> **"Freshness is a Query Dependent Ranking Factor." - Google**

Are you losing organic traffic to **Content Decay**? Search engines like Google prioritize fresh, continuously updated content. However, manually tracking the age and performance of hundreds of blog posts is practically impossible. 

**Content Freshness Monitor** is the ultimate "set it and forget it" WordPress SEO tool for serious bloggers, niche site owners, agencies, and content marketers. We turn your WordPress dashboard into a comprehensive **Content Audit Command Center**.

Stop guessing why your SEO rankings dropped. Instantly spot which old, stale posts are hurting your search visibility and know exactly what content to update next to regain lost traffic.

### 🚀 Why You Need This WordPress Content Audit Plugin
*   **Stop SEO Traffic Leaks**: Automatically identify "Stale" and "Very Stale" content before it drops off Google page one.
*   **Boost User Engagement**: Fresh, relevant content keeps visitors on your site longer. Track real metrics with our built-in engagement dashboard.
*   **Save Hours on Manual Audits**: Stop checking publish dates in spreadsheets. See the SEO health of your entire WordPress website in seconds.
*   **Data-Driven SEO Decisions**: Use our proprietary "Engagement Score" to prioritize high-value content updates that drive real revenue.

### 🔥 Key Features to Grow Your Traffic

#### 1. Smart Content Age Monitoring
*   **Visual Color-Coded Dashboard**: See your content health at a glance to plan your content calendar.
    *   🟢 **Fresh (0-6 months)**: SEO Safe.
    *   🟡 **Aging (6-12 months)**: Watch list.
    *   🟠 **Stale (1-2 years)**: Needs Attention.
    *   🔴 **Very Stale (2+ years)**: **Urgent Update Needed!**
*   **Your Own Limits**: Set how many days count as Fresh, Aging and Stale.
*   **Update Priority**: Critical, High, Medium or Low, based on age and views, so you know what to update first.
*   **Mark as Reviewed**: Confirm that content is still accurate. This resets its freshness without changing the public modified date.
*   **Weekly Email**: Optional list of stale content, most urgent first. Off by default.
*   **Automatic Background Tracking**: Runs silently. Automatically resets a post's status to "Fresh" the moment you edit and update it.

#### 2. Built-in SEO Analytics & Engagement Tracking
Don't just update *old* posts; update *important* posts. Our lightweight, privacy-focused analytics engine tracks:
*   **Real User Engagement**: See which posts are actually being read, not just clicked.
*   **Time on Page / Dwell Time**: Identify thin content that causes high bounce rates and hurts SEO.
*   **Internal Click Tracking**: Monitor how well your internal links are performing.
*   **Proprietary Engagement Score**: A smart metric combining pageviews, clicks, and reading time to highlight your true top-performing content.

#### 3. Seamless WordPress Workflow Integrations
*   **Admin Columns**: Sort your standard "All Posts" list by Content Age or Engagement Score.
*   **Dashboard Widget**: Get your top 25 "Update Candidates" displayed right on your main admin screen upon login.
*   **CSV Data Export**: Download full SEO content audit reports for client presentations, team meetings, or spreadsheet analysis.
*   **Filterable Reports**: Slice and analyze data by Post Type (Posts, Pages, WooCommerce Products, Custom Post Types) or specific Date Ranges.

### 🏆 Perfect For:
*   **Content Marketers & Bloggers**: Manage your editorial and update calendar much more effectively.
*   **SEO Agencies**: Offer instant "Content Audit" services to clients with zero manual data entry.
*   **Niche Site & Affiliate Owners**: Quickly revive your oldest affiliate posts to maintain high rankings and boost revenue.
*   **News & Magazine Sites**: Ensure evergreen content remains highly relevant to readers.

### 🔐 Privacy-First & High Performance
*   **Role-Based Exclusion**: Keep your analytics accurate. Easily exclude Administrators, Editors, or any specific user role from being tracked.
*   **Total Data Control**: One-click "Reset Data" button completely wipes all analytics records for testing or strict privacy compliance.
*   **Zero Bloat for Speed**: Heavily optimized database tables ensure your site stays lightning fast. We don't slow down WordPress.
*   **100% GDPR Friendly**: Built-in options for IP anonymization and "Do Not Track" browser support.
*   **No 3rd Party Data Selling**: All analytics data stays securely on YOUR own server. We have zero access to your traffic data.

== Installation ==

1.  **Install**: Go to Plugins > Add New > Search for "Content Freshness Monitor".
2.  **Activate**: Click Activate to enable the plugin.
3.  **Done!**: Check your main WordPress Dashboard. The "Need Updates" widget is already analyzing your content.
4.  *(Optional)*: Go to **Content Insights > Settings** to customize your monitoring rules, tracked post types, and privacy settings.

== Frequently Asked Questions ==

= Will this plugin slow down my WordPress site? =
**No.** We built this with performance in mind. We use a separate, ultra-lightweight database table specifically for analytics. Content age is calculated only in the admin area. Your frontend page load times and Core Web Vitals remain completely unaffected.

= How does finding stale content improve my Google rankings? =
Google's "Freshness Algorithm" heavily prioritizes up-to-date, relevant content. By continuously identifying and updating your stale posts, you signal to search engines that your website is actively maintained, which often leads directly to ranking boosts and higher organic traffic.

= Can I track WooCommerce Products or Custom Post Types? =
**Yes!** Simply go to the plugin's Settings page. You can select any registered public post type (e.g., WooCommerce Products, Job Listings, Portfolio items, Events) to start auditing and monitoring them immediately.

= Is the built-in analytics block compliant with GDPR / CCPA? =
Yes. We include simple toggle options to anonymize visitor IP addresses and exclude specific user roles (like Admins and Editors) from tracking. Most importantly, you own your data 100%—no third-party cloud services are used.

= Can I export my content audit data? =
Yes. You can export a comprehensive CSV report containing all your content age statuses and performance metrics directly from the "Content Insights" dashboard to use in Excel or Google Sheets.

= Does "Mark as reviewed" change my post's modified date? =
No. The review date is stored separately. Your published and modified dates stay as they are.

= How is the update priority worked out? =
It combines age with views. Very stale content with above-average views is Critical, and priority drops as content gets newer or has fewer views.

== External services ==

This plugin sends data to Google Forms only when an administrator submits the feedback form in the plugin's admin pages. It sends the message and, if entered, the email address, to the plugin authors. Nothing is sent otherwise. Google's [terms of service](https://policies.google.com/terms) and [privacy policy](https://policies.google.com/privacy) apply.

== Credits ==

This plugin bundles [Chart.js](https://www.chartjs.org) 4.4.1, released under the MIT License. Source: https://github.com/chartjs/Chart.js

== Screenshots ==

1. **Content Insights Dashboard**: Comprehensive overview of site health, traffic trends, and engagement metrics.
2. **Post List Integration**: SorTable "Content Age" and "Engagement" columns added to your standard WordPress post list.
3. **Dashboard Widget**: The "Need Updates" list right on your generic admin dashboard.
4. **Settings Panel**: Granular control over what to monitor and how to track.

== Changelog ==

= 1.1.0 =
*   **NEW:** Set your own Fresh, Aging and Stale limits.
*   **NEW:** Update priority (Critical, High, Medium, Low) in the post list, dashboard widget and editor.
*   **NEW:** "Mark as reviewed" resets freshness without changing the modified date.
*   **NEW:** Optional weekly email listing stale content.
*   **FIXED:** Dashboard charts and filters did not work because the chart library was missing.
*   **FIXED:** Tracking stopped on cached pages, and cached pages merged visitors.
*   **FIXED:** Average time on page is now per visit, so figures may differ from earlier versions.
*   **FIXED:** Analytics dates ignored the site timezone. Existing data is converted once.
*   **FIXED:** Sorting by Views or Engagement hid posts without data.
*   **FIXED:** The first settings save turned every option on.
*   **FIXED:** The dashboard widget now covers all monitored post types.
*   **FIXED:** A data retention of 0 days deleted all analytics.
*   **SECURITY:** Stricter checks and a rate limit for tracking requests, safe CSV exports, and verified connections for feedback.
*   **IMPROVEMENT:** Removed the daily job that rewrote every post's age.
*   **IMPROVEMENT:** Uninstalling now removes all plugin data. IPv6 addresses are anonymized more strongly.
*   Tested with WordPress 7.2.

= 1.0.2 =
*   **NEW:** Smart Feedback System - We now kindly ask for feedback only when your site health is great, ensuring a polite experience.
*   **IMPROVEMENT:** Optimized analytics health scoring logic.

= 1.0.1 =
*   **NEW:** Premium UI Redesign - Completely overhauled Settings and Dashboard with card layouts, icons, and smooth toggle switches.
*   **NEW:** Smart Hourly Caching - Analytics data is now cached for 1 hour to ensure zero impact on site performance.
*   **NEW:** Live Data Badge - Added indicator with tooltip explaining data freshness.
*   **FIXED:** Resolved data discrepancy between graphs and tables.
*   **FIXED:** Settings now correctly save unchecked states (Role exclusions).
*   **FIXED:** "Reset Data" button now works reliably.

= 1.0.0 =
*   Initial Release.

== Upgrade Notice ==

= 1.1.0 =
Fixes the dashboard charts and tracking on cached pages. Converts existing analytics dates once, so back up first.
