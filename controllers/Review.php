<?php
/**
 * Review Class
 * Asks the administrator for a WordPress.org review after two weeks of use
 *
 * @file The Review controller file
 * @package HMWP/Review
 * @since 7.1.01
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Controllers_Review {

	/** Time to show the request, or -1 when the user doesn't want to see it again */
	const OPTION = 'hmwp_review';

	public function __construct() {
		add_action( 'admin_init', array( $this, 'action' ) );
		add_action( 'admin_notices', array( $this, 'show' ), 20 );
		add_action( 'network_admin_notices', array( $this, 'show' ), 20 );
	}

	/**
	 * Start the two weeks and handle the three buttons
	 */
	public function action() {
		if ( ! HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			return;
		}

		// New installs and updates both count from the first admin visit
		if ( ! get_site_option( self::OPTION ) ) {
			update_site_option( self::OPTION, time() + 14 * DAY_IN_SECONDS );
		}

		$choice = isset( $_GET['hmwp_review'] ) ? sanitize_key( wp_unslash( $_GET['hmwp_review'] ) ) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $choice, array( 'write', 'later', 'done' ), true ) ) {
			return;
		}

		check_admin_referer( 'hmwp_review' );

		update_site_option( self::OPTION, ( $choice === 'later' ? time() + 30 * DAY_IN_SECONDS : - 1 ) );

		if ( $choice === 'write' ) {
			wp_redirect( 'https://wordpress.org/support/plugin/hide-my-wp/reviews/#new-post' ); //phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		} else {
			wp_safe_redirect( remove_query_arg( array( 'hmwp_review', '_wpnonce' ) ) );
		}
		exit();
	}

	/**
	 * Show the request on the plugin's own pages
	 */
	public function show() {
		$page = HMWP_Classes_Tools::getValue( 'page', '' );
		if ( ! is_string( $page ) || strpos( $page, 'hmwp_' ) !== 0 || ! HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			return;
		}

		// Never on white label websites
		if ( HMWP_Classes_Tools::getOption( 'hmwp_plugin_name' ) !== _HMWP_PLUGIN_FULL_NAME_ ) {
			return;
		}

		$due = (int) get_site_option( self::OPTION );
		if ( $due <= 0 || $due > time() ) {
			return;
		}

		$url = function ( $choice ) {
			return wp_nonce_url( add_query_arg( 'hmwp_review', $choice ), 'hmwp_review' );
		};

		// Own class: the settings pages hide the standard WordPress notices
		?>
		<div class="hmwp_review_box" style="margin:12px 20px 12px 2px;padding:14px 18px;background:#fff;color:#1d2327;border:1px solid #c3c4c7;border-left:4px solid #2271b1;clear:both">
			<p style="margin:0 0 6px;font-size:15px;font-weight:600"><?php echo esc_html__( 'Has WP Ghost been useful on your site?', 'hide-my-wp' ); ?></p>
			<p style="margin:0 0 10px;font-size:14px"><?php echo esc_html__( 'Your review on WordPress.org really matters. It helps other site owners find WP Ghost, so the plugin can grow and stay free. If you have a minute, please share your honest experience.', 'hide-my-wp' ); ?></p>
			<p style="margin:0">
				<a href="<?php echo esc_url( $url( 'write' ) ); ?>" target="_blank" rel="noopener" class="button button-primary" onclick="var b=this.closest('.hmwp_review_box');setTimeout(function(){b.remove();},100)"><?php echo esc_html__( 'Write a review', 'hide-my-wp' ); ?></a>
				<a href="<?php echo esc_url( $url( 'later' ) ); ?>" class="button" style="margin-left:6px"><?php echo esc_html__( 'Maybe later', 'hide-my-wp' ); ?></a>
				<a href="<?php echo esc_url( $url( 'done' ) ); ?>" style="margin-left:12px;line-height:30px"><?php echo esc_html__( "I've already reviewed it", 'hide-my-wp' ); ?></a>
			</p>
		</div>
		<?php
	}

}
