/**
 * Floating Feedback Button Logic
 *
 * @package ZevvolabsContentUpdateMonitor
 * @since   1.0.2
 */
jQuery(document).ready(function ($) {
    var $btn = $('#zcum-fab-btn');
    var $popup = $('#zcum-feedback-popup');

    if (!$btn.length) {
        return;
    }

    /**
     * Open the feedback popup.
     * Resets to step-1 in case it was previously on step-2 or step-3.
     */
    $btn.on('click', function () {
        // Make sure step-1 is visible and others hidden.
        $popup.find('.zcum-feedback-step').hide();
        $popup.find('#zcum-step-1').show();

        // Show the popup.
        $popup.fadeIn(220);
    });
});
