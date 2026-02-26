/**
 * Content Freshness Monitor - Analytics UI JS
 * 
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.0.1
 */

(function ($) {
    'use strict';

    // Debug flag - set to true to see logs
    const DEBUG = false;
    const debugLog = (msg, data) => {
        if (DEBUG) {
            console.log('[ZCUM Analytics]', msg, data || '');
        }
    };

    $(document).ready(function () {
        debugLog('Document ready, initializing...');

        if (typeof zcumAnalytics === 'undefined') {
            debugLog('ERROR: zcumAnalytics not defined!');
            return;
        }

        debugLog('zcumAnalytics loaded:', zcumAnalytics);

        const { stats } = zcumAnalytics;

        // Update Stat Cards
        $('#zcum-total-views').text(stats.summary.total_views);
        $('#zcum-unique-views').text(stats.summary.unique_views);
        $('#zcum-total-clicks').text(stats.summary.total_clicks);
        $('#zcum-avg-time').text(stats.summary.avg_time);

        updateTopContentTable(stats.topContent);

        // Initialize Charts
        initEngagementChart(stats.timeline);
        initHealthChart();
        updateHealthChart(stats.health); // Populate with initial data

        // Handle Filter Change
        $('#zcum-date-range, #zcum-post-type-filter').on('change', function () {
            debugLog('Filter changed:', {
                dateRange: $('#zcum-date-range').val(),
                postType: $('#zcum-post-type-filter').val()
            });
            refreshStats();
        });

        function refreshStats() {
            const days = $('#zcum-date-range').val();
            const postType = $('#zcum-post-type-filter').val();

            debugLog('refreshStats called', { days, postType });

            $('.zcum-stat-card').css('opacity', '0.5');

            $.ajax({
                url: zcumAnalytics.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'zcum_get_stats',
                    nonce: zcumAnalytics.nonce,
                    days: days,
                    post_type: postType
                },
                success: function (response) {
                    debugLog('AJAX response received:', response);
                    if (response.success) {
                        const newStats = response.data;
                        debugLog('Updating stats with:', newStats);
                        $('#zcum-total-views').text(newStats.summary.total_views);
                        $('#zcum-unique-views').text(newStats.summary.unique_views);
                        $('#zcum-total-clicks').text(newStats.summary.total_clicks);
                        $('#zcum-avg-time').text(newStats.summary.avg_time);

                        updateEngagementChart(newStats.timeline);
                        updateTopContentTable(newStats.topContent);
                        updateHealthChart(newStats.health);
                        updateExportLink(days, postType);
                        updateDateLabel(days);
                    }
                },
                complete: function () {
                    $('.zcum-stat-card').css('opacity', '1');
                }
            });
        }
    });

    let engagementChart;

    function initEngagementChart(timeline) {
        debugLog('initEngagementChart called, chart exists:', !!engagementChart);

        const ctx = document.getElementById('zcum-engagement-chart');
        if (!ctx) {
            debugLog('ERROR: Chart canvas not found!');
            return;
        }

        // CRITICAL: Destroy existing chart to prevent multiple instances
        if (engagementChart) {
            debugLog('Destroying existing engagement chart');
            engagementChart.destroy();
        }

        engagementChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: timeline.map(row => row.date),
                datasets: [{
                    label: 'Impressions',
                    data: timeline.map(row => row.count),
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    fill: true,
                    tension: 0.4,
                    pointRadius: 4,
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                animation: {
                    duration: 750
                },
                onResize: function (chart, size) {
                    debugLog('Chart resize event', size);
                }
            }
        });

        debugLog('Engagement chart initialized');
    }

    function updateEngagementChart(timeline) {
        if (!engagementChart) return;
        engagementChart.data.labels = timeline.map(row => row.date);
        engagementChart.data.datasets[0].data = timeline.map(row => row.count);
        engagementChart.update();
    }

    function updateTopContentTable(topContent) {
        const body = $('#zcum-top-content-body');
        body.empty();

        if (!topContent || topContent.length === 0) {
            body.append('<tr><td colspan="5" style="text-align:center; padding: 40px;">No data available for the selected period.</td></tr>');
            return;
        }

        topContent.forEach(item => {
            const row = $('<tr>');
            row.append($('<td>').append($('<strong>').text(item.title))); // Secure text insertion

            // Combined Impressions / Unique Views / Age cell
            const combinedCell = $('<td>');
            combinedCell.append(
                $('<div class="zcum-combined-cell">').append(
                    $('<span class="zcum-combined-label">').text('Impressions: '),
                    $('<span>').text(item.views)
                )
            );
            combinedCell.append(
                $('<div class="zcum-combined-cell">').append(
                    $('<span class="zcum-combined-label">').text('Unique Views: '),
                    $('<span>').text(item.unique_views || 0)
                )
            );
            combinedCell.append(
                $('<div class="zcum-combined-cell">').append(
                    $('<span class="zcum-combined-label">').text('Age: '),
                    $('<span>').text(item.age)
                )
            );
            row.append(combinedCell);

            row.append($('<td>').text(item.clicks || 0));
            row.append($('<td>').text((item.avg_time || 0) + 's'));
            row.append($('<td>').append($('<span class="zcum-score-pill">').text(item.score || 0)));

            body.append(row);
        });
    }

    function updateExportLink(days, postType) {
        const link = $('.zcum-header-actions a.button-secondary');
        const baseUrl = link.attr('href').split('&days=')[0].split('&post_type=')[0];
        link.attr('href', `${baseUrl}&days=${days}&post_type=${postType}`);
    }

    function updateDateLabel(days) {
        const labels = {
            '7': zcumAnalytics.i18n.last7Days || 'Last 7 days',
            '30': zcumAnalytics.i18n.last30Days || 'Last 30 days',
            '90': zcumAnalytics.i18n.last90Days || 'Last 90 days'
        };
        $('#zcum-date-label').text(labels[days] || `Last ${days} days`);
    }

    let healthChart; // Add variable to track health chart

    function initHealthChart() {
        debugLog('initHealthChart called, chart exists:', !!healthChart);

        const ctx = document.getElementById('zcum-health-chart');
        if (!ctx) {
            debugLog('ERROR: Health chart canvas not found!');
            return;
        }

        // CRITICAL: Destroy existing chart to prevent multiple instances
        if (healthChart) {
            debugLog('Destroying existing health chart');
            healthChart.destroy();
        }

        healthChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Fresh', 'Aging', 'Stale', 'Very Stale'],
                datasets: [{
                    data: [0, 0, 0, 0], // Initialize empty, will update via AJAX
                    backgroundColor: [
                        zcumAnalytics.colors.fresh,
                        zcumAnalytics.colors.aging,
                        zcumAnalytics.colors.stale,
                        zcumAnalytics.colors.veryStale
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }

    // Reset Data Handler
    $('#zcum-reset-data').on('click', function (e) {
        e.preventDefault();

        if (confirm(zcumAnalytics.i18n.confirmReset || 'Are you definitely sure? This will delete ALL analytics data and cannot be undone.')) {
            const btn = $(this);
            btn.prop('disabled', true).text('Resetting...');

            $.post(zcumAnalytics.ajaxUrl, {
                action: 'zcum_reset_data',
                nonce: zcumAnalytics.nonce
            }, function (response) {
                if (response.success) {
                    alert('Analytics data has been reset.');
                    location.reload();
                } else {
                    alert('Error: ' + (response.data || 'Unknown error'));
                    btn.prop('disabled', false).text('Reset Data');
                }
            });
        }
    });

    function updateHealthChart(healthData) {
        if (!healthChart || !healthData) return;

        debugLog('Updating health chart:', healthData);
        healthChart.data.datasets[0].data = healthData;
        healthChart.update();
    }

})(jQuery);
