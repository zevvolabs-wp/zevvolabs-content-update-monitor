/**
 * Content Freshness Monitor - "Mark as reviewed" editor button
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since 1.1.0
 */

(function ($) {
    'use strict';

    $(document).on('click', '#zcum-review-button', function () {
        const button = $(this).prop('disabled', true);
        const status = $('#zcum-review-status');

        $.post(window.ajaxurl, {
            action: 'zcum_mark_reviewed',
            post: zcumReview.postId,
            nonce: zcumReview.nonce
        }).done(function (response) {
            if (response && response.success) {
                status.html(response.data);
            } else {
                status.text(zcumReview.error);
            }
        }).fail(function () {
            status.text(zcumReview.error);
        }).always(function () {
            button.prop('disabled', false);
        });
    });
})(jQuery);
