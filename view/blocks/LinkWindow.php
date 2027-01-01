<?php defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' ); ?>
<?php if ( ! isset( $view ) ) { return; } ?>
<script>
    // The sign-in opens in a small window; on phones, or when the browser blocks it, in this tab
    (function ($) {
        var button = $('#hmwp_link_form button[type=submit]'), text = button.text(), finished = false, watch = 0;

        // Loading sign in the button, until the page shows the result
        function wait(message) {
            button.html('<span class="spinner-border spinner-border-sm mr-2" role="status" aria-hidden="true"></span>').append(document.createTextNode(message));
        }

        $(document).on('submit', '#hmwp_link_form', function () {
            var w = null, left = Math.max(0, (window.screen.width - 620) / 2), top = Math.max(0, (window.screen.height - 780) / 2);
            if (window.innerWidth >= 768 && window.BroadcastChannel) {
                w = window.open('', 'hmwp_connect_window', 'popup=yes,width=620,height=780,left=' + left + ',top=' + top);
            }
            $(this).attr('target', w ? 'hmwp_connect_window' : '_self').find('[name=hmwp_popup]').val(w ? 1 : 0);
            wait('<?php echo esc_js( __( 'Waiting for the sign-in...', 'hide-my-wp' ) ); ?>');
            if (!w) { return; }
            w.focus();

            // Closed by hand: the button is ready again
            clearInterval(watch);
            watch = setInterval(function () {
                if (!w.closed) { return; }
                clearInterval(watch);
                setTimeout(function () { if (!finished) { button.text(text); } }, 1500);
            }, 500);
        });

        if (window.BroadcastChannel) {
            new BroadcastChannel('hmwp_link').onmessage = function (e) {
                var url = new URL(window.location.href);
                finished = true;
                wait(e.data === 'connected' ? '<?php echo esc_js( __( 'Connected. Loading...', 'hide-my-wp' ) ); ?>' : '<?php echo esc_js( __( 'Loading...', 'hide-my-wp' ) ); ?>');
                button.prop('disabled', true);
                $('#hmwp_connect_modal [data-dismiss=modal]').css('visibility', 'hidden');
                url.searchParams.delete('hmwp_connect');
                url.hash = '';
                window.location.replace(url.href);
            };
        }
    })(jQuery);
</script>
