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
		<style>
			.hmwp_review_box { display: flex; align-items: center; gap: 18px; margin: 5px 5px 8px 0; padding: 16px 20px; clear: both; font-size: 1rem; line-height: 1.5; background: var(--hmwp-color-background); color: var(--hmwp-color-text); border-left: 4px solid var(--hmwp-color-primary); }
			.hmwp_review_box img { width: 52px; height: 52px; object-fit: cover; object-position: left center; flex: none; }
			.hmwp_review_box .hmwp_review_text { color: var(--hmwp-color-text-muted); }
			.hmwp_review_box .hmwp_review_title { font-size: 1.15rem; margin-bottom: 4px; }
			.hmwp_review_box .hmwp_review_buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 12px; }
			@media (max-width: 600px) { .hmwp_review_box img { display: none; } }
		</style>
		<div class="hmwp_review_box">
			<img src="<?php echo esc_url( _HMWP_ASSETS_URL_ . 'img/logo.svg' ); ?>" alt=""/>
			<div>
				<div class="hmwp_review_title"><?php echo esc_html__( 'Has WP Ghost been useful on your site?', 'hide-my-wp' ); ?></div>
				<div class="hmwp_review_text"><?php echo esc_html__( 'Your review on WordPress.org really matters. It helps other site owners find WP Ghost, so the plugin can grow and stay free. If you have a minute, please share your honest experience.', 'hide-my-wp' ); ?></div>
				<div class="hmwp_review_buttons">
					<a href="<?php echo esc_url( $url( 'write' ) ); ?>" target="_blank" rel="noopener" class="btn btn-success rounded-0 px-3" onclick="var b=this.closest('.hmwp_review_box');setTimeout(function(){b.remove();},100)"><?php echo esc_html__( 'Write a review', 'hide-my-wp' ); ?></a>
					<a href="<?php echo esc_url( $url( 'later' ) ); ?>" class="btn btn-default rounded-0 px-3"><?php echo esc_html__( 'Maybe later', 'hide-my-wp' ); ?></a>
					<a href="<?php echo esc_url( $url( 'done' ) ); ?>" class="btn btn-link px-2"><?php echo esc_html__( "I've already reviewed it", 'hide-my-wp' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

}
