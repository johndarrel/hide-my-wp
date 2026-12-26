<?php defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' ); ?>
<?php if ( ! isset( $view ) ) { return; } ?>
<div class="card col-sm-12 m-0 mb-2 p-0 rounded-0">
    <div class="card-body f-gray-dark text-center">
        <h4 class="card-title"><?php echo esc_html__( 'Activate Protection', 'hide-my-wp' ); ?></h4>
        <div class="border-top mt-3 pt-3"></div>
        <div class="card-text text-muted">
			<?php echo ( HMWP_Classes_Tools::getHostName() && HMWP_Classes_Tools::getOption( 'hmwp_mode' ) == 'default' ) ? esc_html__( 'Add your email for free, and a custom login path you choose later is backed up for you.', 'hide-my-wp' ) : esc_html__( 'Your custom login path is not backed up yet. If you forget it, you may lose access to your dashboard.', 'hide-my-wp' ) ?>
        </div>

        <div class="text-center my-4">
            <form method="POST">
				<?php wp_nonce_field( 'hmwp_reconnect', 'hmwp_nonce' ) ?>
                <input type="hidden" name="action" value="hmwp_reconnect"/>

                <div class="col-sm-12 my-3 p-0">
                    <button type="submit" class="btn rounded-0 btn-success px-5 save"><?php echo esc_html__( 'Activate Now', 'hide-my-wp' ); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
