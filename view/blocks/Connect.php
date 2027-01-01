<?php defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' ); ?>
<?php if ( ! isset( $view ) ) { return; } ?>
<div class="card col-sm-12 m-0 mb-2 p-0 rounded-0">
    <div class="card-body f-gray-dark text-center">
        <h4 class="card-title"><?php echo esc_html__( 'Activate Protection', 'hide-my-wp' ); ?></h4>
        <div class="border-top mt-3 pt-3"></div>
        <div class="card-text text-muted">
			<?php echo ( HMWP_Classes_Tools::getHostName() && HMWP_Classes_Tools::getOption( 'hmwp_mode' ) == 'default' ) ? esc_html__( 'Connect your free account, and a custom login path you choose later is backed up for you.', 'hide-my-wp' ) : esc_html__( 'Your custom login path is not backed up yet. If you forget it, you may lose access to your dashboard.', 'hide-my-wp' ) ?>
        </div>

        <div class="text-center my-4">
            <a href="<?php echo esc_url( add_query_arg( 'hmwp_connect', 1, HMWP_Classes_Tools::getSettingsUrl() ) ); ?>" class="btn rounded-0 btn-success px-5 my-3 hmwp_connect_open"><?php echo esc_html__( 'Activate Now', 'hide-my-wp' ); ?></a>
        </div>
    </div>
</div>
