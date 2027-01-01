<?php
/**
 * Cloud Connect
 * Called for the Token Activation
 *
 * @package HMWP/Connect
 * @file The Cloud Connect file
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Controllers_Connect extends HMWP_Classes_FrontController {

	/**
	 * Call Account API Server
	 *
	 * @param  string  $email
	 * @param  string  $redirect_to
	 *
	 * @return array|mixed|void
	 */
	public static function checkAccountApi( $email = null, $redirect_to = '' ) {

		$check   = array();
		$howtolessons = HMWP_Classes_Tools::getValue( 'howtolessons', 1 );
		$domain  = ( HMWP_Classes_Tools::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) ? get_home_url( BLOG_ID_CURRENT_SITE ) : home_url();

		if ( isset( $email ) && $email <> '' ) {
			$args     = array(
				'email'        => $email,
				'url'          => $domain,
				'howtolessons' => (int) $howtolessons,
				'monitor'      => 0,
				'source'       => 'hide-my-wp'
			);
			$response = HMWP_Classes_Tools::hmwp_remote_get( _HMWP_API_SITE_ . '/api/free/token', $args, array( 'timeout' => 10 ) );
		} elseif ( HMWP_Classes_Tools::getOption( 'hmwp_token' ) ) {
			$args     = array(
				'token'        => HMWP_Classes_Tools::getOption( 'hmwp_token' ),
				'url'          => $domain,
				'howtolessons' => (int) $howtolessons,
				'source'       => 'hide-my-wp'
			);
			$response = HMWP_Classes_Tools::hmwp_remote_get( _HMWP_API_SITE_ . '/api/free/token', $args, array( 'timeout' => 10 ) );
		} else {
			return $check;
		}

		if ( $response && $response = json_decode( $response, true ) ) {

			if ( ! isset( $response['error'] ) ) {
				// Save the connection only on success. An API error must not
				// clear it or switch the path changes off.
				HMWP_Classes_Tools::saveOptions( 'hmwp_token', ( $response['token'] ?? 0 ) );
				HMWP_Classes_Tools::saveOptions( 'api_token', ( $response['api_token'] ?? false ) );
				HMWP_Classes_Tools::saveOptions( 'error', false );

				// Back up the current login path right away
				HMWP_Classes_Tools::sendLoginPathsApi();

				if ( $redirect_to <> '' ) {
					wp_safe_redirect( $redirect_to );
					exit();
				}
			} elseif ( isset( $response['message'] ) && is_string( $response['message'] ) ) {
				HMWP_Classes_Error::setNotification( $response['message'], 'notice', false );
			}
		} else {
			HMWP_Classes_Error::setNotification(
				sprintf(
				/* translators: %s: Account URL link. */
					esc_html__( 'CONNECTION ERROR! Make sure your website can access: %s', 'hide-my-wp' ),
					'<a href="' . esc_url( _HMWP_ACCOUNT_SITE_ ) . '" target="_blank">' . esc_html( _HMWP_ACCOUNT_SITE_ ) . '</a>'
				)
				. '<br />'
				. sprintf(
				/* translators: 1: Opening strong tag, 2: Closing strong tag, 3: Opening link tag, 4: Closing link tag. */
					esc_html__( 'Ask your host to check outbound blocks and whitelist IP %1$s 116.203.193.175 %2$s for remote access! %3$s Read More %4$s', 'hide-my-wp' ),
					'<strong>',
					'</strong>',
					'<a href="' . esc_url( HMWP_Classes_Tools::getOption( 'hmwp_plugin_website' ) . '/kb/connection-error-make-sure-your-website-can-access-https-account-wpghost-com/' ) . '" target="_blank">',
					'</a>'
				)
				. HMWP_Classes_Tools::getConnectionDetails(),
				'notice',
				false
			);
		}

		return $response;

	}

	/**
	 * The settings work from the first open: without a token, use the local one the Skip button sets
	 *
	 * @return void
	 */
	public static function ensureLocalToken() {
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_token' ) ) {
			HMWP_Classes_Tools::saveOptions( 'hmwp_token', md5( home_url() ) );
			HMWP_Classes_Tools::saveOptions( 'error', false );
			HMWP_Classes_Tools::saveOptionsBackup();

			// Only new installs get the banner; sites that chose Skip before stay as they are
			HMWP_Classes_Tools::saveOptions( 'hmwp_connect_banner', 1 );
		}
	}

	/**
	 * Show the activation page only when the user asks for it and the account server has no sign-in.
	 * Otherwise the connect window opens on the same page.
	 *
	 * @return bool
	 */
	public static function showActivation() {
		return ! HMWP_Classes_Tools::getOption( 'api_token' ) && HMWP_Classes_Tools::getValue( 'hmwp_connect' )
		       && ! HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' )->isReady();
	}

	/**
	 * New installs see the connect window until they connect or close it.
	 * Not on websites prepared by a hosting company, they have the banner.
	 *
	 * @return bool
	 */
	public static function showWindow() {
		return (int) HMWP_Classes_Tools::getOption( 'hmwp_connect_banner' ) === 1 && ! HMWP_Classes_Tools::getOption( 'api_token' ) && ! HMWP_Classes_Tools::getHostName();
	}

	/**
	 * Small banner that can be closed, instead of the full activation page
	 *
	 * @return void
	 */
	public static function activationBanner() {
		// The window behind every Activate Now button
		if ( ! HMWP_Classes_Tools::getOption( 'api_token' ) && HMWP_Classes_Tools::getOption( 'hmwp_plugin_account_show' ) ) {
			add_action( 'admin_footer', function () {
				HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Connect' )->show( 'blocks/ConnectModal' );
			} );
		}

		// Lite Mode or a new login path was saved without the backup: ask once, right after the save
		if ( ! HMWP_Classes_Tools::getOption( 'api_token' ) && get_transient( 'hmwp_backup_notice_' . get_current_user_id() ) ) {
			delete_transient( 'hmwp_backup_notice_' . get_current_user_id() );
			HMWP_Classes_Error::setNotification( self::activationMessage(), 'notice', false );

			return;
		}

		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_connect_banner' ) || HMWP_Classes_Tools::getOption( 'api_token' ) || HMWP_Classes_Tools::getValue( 'hmwp_connect' ) ) {
			return;
		}

		// Installed by the hosting company: say what already works
		if ( $host = HMWP_Classes_Tools::getHostName() ) {
			// Say that the protection is on only while it is
			$text = ( HMWP_Classes_Tools::getOption( 'hmwp_sqlinjection' ) && HMWP_Classes_Tools::getOption( 'hmwp_bruteforce' ) ) ?
				/* translators: 1: Hosting company name. */
				__( '%1$s installed WP Ghost on your website. The firewall and the login limit are on. Connect your free account, and a custom login path you choose later is backed up for you.', 'hide-my-wp' ) :
				/* translators: 1: Hosting company name. */
				__( '%1$s installed WP Ghost on your website. Connect your free account, and a custom login path you choose later is backed up for you.', 'hide-my-wp' );
			HMWP_Classes_Error::setNotification( self::activationMessage( esc_html( sprintf( $text, $host ) ), esc_html__( 'Connect Account', 'hide-my-wp' ) ), 'notice', true );

			return;
		}

		// First open is still in Default mode, so the text offers the backup for the path the user will choose
		HMWP_Classes_Error::setNotification( self::activationMessage( esc_html__( 'Activate free protection to back up your custom login path. If you forget it, you won\'t lose access to your dashboard.', 'hide-my-wp' ) ), 'notice', true );
	}

	/**
	 * The login path backup message with the activation button
	 *
	 * @param  string  $text  Escaped text before the button (default: the "not backed up yet" sentence)
	 * @param  string  $button  Escaped button text (default: Activate Now)
	 *
	 * @return string
	 */
	public static function activationMessage( $text = '', $button = '' ) {
		return ( $text ? $text : esc_html__( 'Your custom login path is not backed up yet. If you forget it, you may lose access to your dashboard.', 'hide-my-wp' ) ) .
		       ' <a href="' . esc_url( add_query_arg( 'hmwp_connect', 1, HMWP_Classes_Tools::getSettingsUrl() ) ) . '" class="btn btn-success btn-sm rounded-0 ml-3 hmwp_connect_open">' . ( $button ? $button : esc_html__( 'Activate Now', 'hide-my-wp' ) ) . '</a>';
	}

	/**
	 * Called when an action is triggered
	 *
	 * @throws Exception
	 */
	public function action() {
		parent::action();

		// Check user permission.
		if ( ! HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			return;
		}

		switch ( HMWP_Classes_Tools::getValue( 'action' ) ) {

			case 'hmwp_connect':
				// Connect to API with the Email
				$email = sanitize_email( HMWP_Classes_Tools::getValue( 'hmwp_email', '' ) );

				if ( $email <> '' ) {
					$redirect_to = HMWP_Classes_Tools::getSettingsUrl();
					$this->checkAccountApi( $email, $redirect_to );
				} else {
					HMWP_Classes_Error::setNotification( __( 'ERROR! Please make sure you use the right email to activate the plugin.', 'hide-my-wp' ) . " <br /> " );
				}
				break;

			case 'hmwp_link':
				// Sign in on the account website and come back connected
				nocache_headers();
				if ( ! HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' )->isReady() ) {
					wp_safe_redirect( add_query_arg( 'hmwp_connect', 1, HMWP_Classes_Tools::getSettingsUrl() ) );
					exit();
				}
				wp_redirect( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' )->getStartUrl( sanitize_email( HMWP_Classes_Tools::getValue( 'hmwp_email', '' ) ), (bool) HMWP_Classes_Tools::getValue( 'hmwp_popup' ) ) ); //phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
				exit();

			case 'hmwp_disconnect':
				HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' )->disconnect();
				wp_safe_redirect( HMWP_Classes_Tools::getSettingsUrl() );
				exit();

			case 'hmwp_reconnect':

				// Open the activation page; the settings keep working with the local token
				$redirect_to = add_query_arg( 'hmwp_connect', 1, HMWP_Classes_Tools::getSettingsUrl() );

				HMWP_Classes_Tools::saveOptions( 'error', false );

				wp_safe_redirect( $redirect_to );
				exit();

			case 'hmwp_dont_connect':

				// If skipped activation, generate a random local token
				$redirect_to = HMWP_Classes_Tools::getSettingsUrl();

				HMWP_Classes_Tools::saveOptions( 'hmwp_token', md5( home_url() ) );
				HMWP_Classes_Tools::saveOptions( 'error', false );

				// The banner stays, the window doesn't open by itself again
				if ( HMWP_Classes_Tools::getOption( 'hmwp_connect_banner' ) ) {
					HMWP_Classes_Tools::saveOptions( 'hmwp_connect_banner', 2 );
				}

				// Save the working options into backup
				HMWP_Classes_Tools::saveOptionsBackup();

				wp_safe_redirect( $redirect_to );
				exit();

		}


	}

}
