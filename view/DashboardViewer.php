<?php defined( 'ABSPATH' ) || die( 'Cheating uh?' );
if ( ! isset( $view ) ) {
	return;
}

// Read-only widget: the gauge block prints no link when this is set
$hmwp_viewer = true;
$do_check    = ! get_option( HMWP_SECURITY_CHECK );

$hmwp_threats = false;
if ( HMWP_Classes_Tools::getOption( 'hmwp_threats_log' ) ) {
	$hmwp_threats = HMWP_Classes_ObjController::getClass( 'HMWP_Models_ThreatsLog' )->getThreatStatsByDay( 7 );
}
?>
<div class="hmwp_widget_content" style="text-align: center">
	<div style="max-width: 280px; margin: 10px auto;">
		<?php include _HMWP_THEME_DIR_ . 'blocks/Speedometer.php'; ?>
	</div>
	<?php if ( isset( $hmwp_threats['blocked'] ) ) { ?>
		<div style="padding: 10px 0; font-size: 1.1rem;">
			<?php echo esc_html__( 'Threats Prevented (7d)', 'hide-my-wp' ); ?>: <strong><?php echo esc_html( number_format_i18n( array_sum( $hmwp_threats['blocked'] ) ) ); ?></strong>
		</div>
	<?php } ?>
</div>
