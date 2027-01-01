<?php defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' ); ?>
<?php if ( ! isset( $view ) ) { return; } ?>
<div id="hmwp_connect_modal" class="modal" tabindex="-1" role="dialog" aria-labelledby="hmwp_connect_title">
    <div class="modal-dialog" role="document" style="margin-top: 14vh;">
        <div class="modal-content rounded-0">
            <div class="modal-body p-4 text-center">
                <button type="button" class="close" data-dismiss="modal" aria-label="<?php echo esc_attr__( 'Close', 'hide-my-wp' ); ?>"><span aria-hidden="true">&times;</span></button>
                <h3 id="hmwp_connect_title" class="mt-4 mb-3"><?php echo esc_html__( 'Connect Your Free Account', 'hide-my-wp' ); ?></h3>
                <p class="mb-4"><?php echo esc_html__( 'Your custom login path is backed up, in case you forget it.', 'hide-my-wp' ); ?></p>
                <form method="POST" id="hmwp_link_form">
                    <?php wp_nonce_field( 'hmwp_link', 'hmwp_nonce' ); ?>
                    <input type="hidden" name="action" value="hmwp_link"/>
                    <input type="hidden" name="hmwp_popup" value="0"/>
                    <button type="submit" class="btn rounded-0 btn-success btn-lg px-5"><?php echo esc_html__( 'Connect Account', 'hide-my-wp' ); ?></button>
                </form>
                <button type="button" class="btn btn-link mt-3" data-dismiss="modal"><?php echo esc_html__( 'Skip for now', 'hide-my-wp' ); ?></button>
                <p class="small text-black-50 mt-3 mb-0"><?php echo sprintf( /* translators: 1: Opening link tag for Terms of Use. 2: Closing link tag. 3: Opening link tag for Privacy Policy. 4: Closing link tag. */ esc_html__( 'By activating, you agree to our %1$s Terms of Use %2$s and %3$sPrivacy Policy%4$s', 'hide-my-wp' ), '<a href="' . esc_url( HMWP_Classes_Tools::getOption( 'hmwp_plugin_website' ) ) . '/terms-of-use/" target="_blank" rel="noopener">', '</a>', '<a href="' . esc_url( HMWP_Classes_Tools::getOption( 'hmwp_plugin_website' ) ) . '/privacy-policy/" target="_blank" rel="noopener">', '</a>' ); ?></p>
            </div>
        </div>
    </div>
</div>
<?php $view->show( 'blocks/LinkWindow' ); ?>
<?php $hmwp_auto = HMWP_Controllers_Connect::showWindow(); ?>
<script>
    (function ($) {
        var modal = $('#hmwp_connect_modal');
        $(document).on('click', '.hmwp_connect_open', function (e) {
            e.preventDefault();
            modal.modal('show');
        });
        <?php if ( $hmwp_auto || HMWP_Classes_Tools::getValue( 'hmwp_connect' ) ) { ?>
        $(function () { modal.modal('show'); });
        <?php } ?>
        <?php if ( $hmwp_auto ) { ?>
        // Closed once: it opens again only from Activate Now
        modal.one('hidden.bs.modal', function () {
            $.post(window.location.href, { action: 'hmwp_dont_connect', hmwp_nonce: '<?php echo esc_js( wp_create_nonce( 'hmwp_dont_connect' ) ); ?>' });
        });
        <?php } ?>
    })(jQuery);
</script>
