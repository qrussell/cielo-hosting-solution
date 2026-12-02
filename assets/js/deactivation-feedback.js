/**
 * Deactivation Feedback Modal for SkyHS Hosting Solution
 */
jQuery(document).ready(function($) {
    var $overlay = null;
    var deactivateUrl = '';

    function showModal() {
        if ($overlay === null) {
            $overlay = $('#skyhshoso-deactivation-overlay');
        }
        $overlay.addClass('active');
        $('body').addClass('skyhshoso-modal-open');
    }

    function closeModal() {
        if ($overlay) {
            $overlay.removeClass('active');
            $('body').removeClass('skyhshoso-modal-open');
            $('#skyhshoso-deactivation-form')[0].reset();
            $('#skyhshoso-deactivation-form .notice').remove();
            $('#skyhshoso-deactivation-submit').prop('disabled', false).text('Submit & Deactivate');
        }
    }

    function getSelectedReason() {
        return $('#skyhshoso-deactivation-form input[name="reason"]:checked').val();
    }

    function proceedDeactivation() {
        if (deactivateUrl) {
            window.location.href = deactivateUrl;
        }
    }

    $('.skyhshoso-deactivate-trigger').on('click', function(e) {
        e.preventDefault();
        deactivateUrl = $(this).data('href');
        showModal();
    });

    $('.skyhshoso-modal-close, .skyhshoso-modal-skip').on('click', function(e) {
        e.preventDefault();
        proceedDeactivation();
    });

    $('.skyhshoso-modal-cancel').on('click', function(e) {
        e.preventDefault();
        closeModal();
    });

    $(document).on('click', function(e) {
        if ($(e.target).hasClass('skyhshoso-modal-overlay')) {
            closeModal();
        }
    });

    $('#skyhshoso-deactivation-form').on('submit', function(e) {
        e.preventDefault();

        var reason = getSelectedReason();
        if (!reason) {
            if (!$('#skyhshoso-deactivation-form .notice-error').length) {
                $('<div class="notice notice-error"><p>Please select a reason for deactivation.</p></div>')
                    .insertAfter('#skyhshoso-deactivation-form h3');
            }
            return;
        }

        $('#skyhshoso-deactivation-submit').prop('disabled', true).text('Submitting...');

        var data = {
            plugin: 'skyhs-hosting-solution',
            version: skyhshosoFeedback.version,
            reason: reason,
            details: $('#skyhshoso-deactivation-details').val()
        };

        if ($('#skyhshoso-consent-email').is(':checked')) {
            data.admin_email = skyhshosoFeedback.adminEmail;
        }

        if ($('#skyhshoso-consent-siteurl').is(':checked')) {
            data.site_url = skyhshosoFeedback.siteUrl;
        }

        $.ajax({
            url: skyhshosoFeedback.apiUrl,
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(data),
            timeout: 5000
        }).always(function() {
            proceedDeactivation();
        });
    });
});
