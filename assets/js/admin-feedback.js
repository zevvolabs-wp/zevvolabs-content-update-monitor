/**
 * Admin Feedback Popup Logic
 */
jQuery(document).ready(function ($) {
    var $popup = $('#zcum-feedback-popup');

    // Safety check
    if ($popup.length === 0) {
        return;
    }

    // Auto-show after a delay — but only when the floating button is NOT
    // in control (i.e. the time-gated popup, not the FAB-triggered popup).
    if (typeof zcumFeedback !== 'undefined' && zcumFeedback.autoShow === true) {
        setTimeout(function () {
            $popup.fadeIn();
        }, 2000);
    }

    // --- NAVIGATION HANDLERS ---

    // 1. "Sure, no problem" -> Opens Review URL & Dismisses
    $('#zcum-feedback-rate').on('click', function (e) {
        dismissFeedback();
    });

    // 2. "I have a suggestion" -> Switch to Form View
    $('#zcum-feedback-suggestion').on('click', function (e) {
        e.preventDefault();
        $('#zcum-step-1').hide();
        $('#zcum-step-2').fadeIn();
    });

    // 3. "Back" from Form View -> Switch to Question View
    $('#zcum-feedback-back').on('click', function (e) {
        e.preventDefault();
        $('#zcum-step-2').hide();
        $('#zcum-step-1').fadeIn();
    });

    // 4. "Dismiss" / "No thanks" / Close -> Close Popup & Dismiss
    $('#zcum-feedback-dismiss, #zcum-feedback-close').on('click', function (e) {
        e.preventDefault();
        $popup.fadeOut();
        dismissFeedback();
    });

    // --- SUBMISSION HANDLER ---

    $('#zcum-feedback-submit').on('click', function (e) {
        e.preventDefault();

        var message = $('#zcum-feedback-text').val().trim();
        var email = $('#zcum-feedback-email').val().trim();

        if (!message) {
            $('#zcum-feedback-text').focus().css('border-color', '#d63638');
            return;
        }

        var $btn = $(this);
        $btn.prop('disabled', true).text('Sending...');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'zcum_submit_feedback',
                message: message,
                email: email,
                nonce: zcumFeedback.nonce
            },
            success: function (response) {
                // Show Thank You Step
                $('#zcum-step-2').hide();
                $('#zcum-step-3').fadeIn();

                // Auto-close after 3 seconds
                setTimeout(function () {
                    $popup.fadeOut();
                }, 3000);
            },
            error: function () {
                // Determine error, maybe enable button
                $btn.prop('disabled', false).text('Try Again');
            }
        });
    });

    function dismissFeedback() {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'zcum_dismiss_feedback',
                nonce: zcumFeedback.nonce
            },
            success: function (response) {
                // Console log for debug if needed, but silent fail is fine
                console.log('ZCUM: Feedback dismissed');
            }
        });
    }
});
