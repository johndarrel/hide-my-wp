<?php
/**
 * Connect this website with an account on account.wpghost.com
 * The owner signs in there and presses Connect. The keys come in a call between the two servers, never through the browser.
 *
 * @file The Account Link model file
 * @package HMWP/Link
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Link {

	/**
	 * Minutes the owner has to sign in
	 */
	const MINUTES = 60;

	/**
	 * The message of the last try
	 *
	 * @var string
	 */
	protected $message = '';

	/**
	 * free or premium
	 *
	 * @return string
	 */
	protected function getEdition() {
		return 'free';
	}

	/**
	 * The address of this website, the same one the activation has always sent, so it never counts twice
	 *
	 * @return string
	 */
	public function getSite() {
		$blog = ( HMWP_Classes_Tools::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) ? BLOG_ID_CURRENT_SITE : null;

		if ( $blog ) {
			return get_home_url( $blog );
		}

		return ( $this->getEdition() === 'premium' ) ? site_url() : home_url();
	}

	/**
	 * Check if the account server has this way in. Without it the screens stay as they were.
	 *
	 * @return bool
	 */
	public function isReady() {
		// White label without the account: the client of the agency doesn't see our account
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_plugin_account_show' ) ) {
			return false;
		}

		$ready = get_site_transient( 'hmwp_link_ready' );
		if ( $ready === false ) {
			$answer = json_decode( (string) HMWP_Classes_Tools::hmwp_remote_get( _HMWP_API_SITE_ . '/api/connect', array(), array( 'timeout' => 5, 'redirection' => 0 ) ), true );
			$ready  = ( is_array( $answer ) && ! empty( $answer['connect'] ) ) ? 1 : 0;
			set_site_transient( 'hmwp_link_ready', $ready, $ready ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		}

		return (bool) $ready;
	}

	/**
	 * Random text of letters and digits
	 *
	 * @return string 64 characters
	 */
	protected function getRandom() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * The name of the saved request, the secret itself is not in the name
	 *
	 * @param string $state
	 *
	 * @return string
	 */
	protected function getName( $state ) {
		return 'hmwp_link_' . md5( $state );
	}

	/**
	 * Start: keep the secret here and give the address where the owner signs in
	 *
	 * @param string $email Only fills in the sign-in form
	 * @param bool   $popup The sign-in is in a small window, which closes at the end
	 *
	 * @return string
	 */
	public function getStartUrl( $email = '', $popup = false ) {
		$state    = $this->getRandom();
		$verifier = $this->getRandom();

		set_site_transient( $this->getName( $state ), array(
			'user'     => get_current_user_id(),
			'verifier' => $verifier,
			'site'     => $this->getSite(),
			'popup'    => $popup ? 1 : 0,
		), self::MINUTES * MINUTE_IN_SECONDS );

		// The account sends the browser to the front of the website: it never sees the custom admin path
		$args = array(
			'url'       => $this->getSite(),
			'return'    => add_query_arg( 'hmwp_link', 'back', trailingslashit( $this->getSite() ) ),
			'state'     => $state,
			'challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), //phpcs:ignore
			'edition'   => $this->getEdition(),
			'ver'       => HMWP_VERSION,
		);
		if ( is_email( $email ) ) {
			$args['email'] = $email;
		}

		return _HMWP_ACCOUNT_SITE_ . '/connect?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Read a value of the answer from the address
	 *
	 * @param string $name
	 *
	 * @return string
	 */
	protected function getParam( $name ) {
		$value = ( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) ? wp_unslash( $_GET[ $name ] ) : ''; //phpcs:ignore

		return preg_match( '/^[A-Za-z0-9_\-]{1,200}$/', $value ) ? $value : '';
	}

	/**
	 * Back from the account, on the front of the website: send the owner to the settings.
	 * Only for a request this website started, so nobody learns the admin path here.
	 *
	 * @return void
	 */
	public function goBack() {
		if ( $this->getParam( 'hmwp_link' ) !== 'back' || is_admin() ) {
			return;
		}

		$state = $this->getParam( 'state' );
		if ( $state === '' || ! is_array( get_site_transient( $this->getName( $state ) ) ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		$args = array( 'state' => $state );
		foreach ( array( 'hmwp_code', 'hmwp_error' ) as $name ) {
			if ( $this->getParam( $name ) !== '' ) {
				$args[ $name ] = $this->getParam( $name );
			}
		}
		wp_safe_redirect( add_query_arg( $args, HMWP_Classes_Tools::getSettingsUrl() ) );
		exit();
	}

	/**
	 * In the settings: change the code for the keys
	 *
	 * @return bool|null True: connected. False: not connected, the reason is on the screen. Null: nothing to do.
	 */
	public function finish() {
		$state = $this->getParam( 'state' );
		$code  = $this->getParam( 'hmwp_code' );
		$error = $this->getParam( 'hmwp_error' );
		if ( $state === '' || ( $code === '' && $error === '' ) || ! HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			return null;
		}

		$request = get_site_transient( $this->getName( $state ) );
		// The same administrator who started it
		if ( ! is_array( $request ) || (int) $request['user'] !== get_current_user_id() ) {
			return $this->stop( esc_html__( 'The connection took too long or was started by another user. Please try again.', 'hide-my-wp' ) );
		}
		delete_site_transient( $this->getName( $state ) );

		if ( $code === '' ) {
			return $this->stop( esc_html__( 'The website was not connected.', 'hide-my-wp' ) );
		}

		$response = HMWP_Classes_Tools::hmwp_wpcall( _HMWP_API_SITE_ . '/api/connect', array(
			'code'     => $code,
			'verifier' => $request['verifier'],
			'url'      => $request['site'],
			'edition'  => $this->getEdition(),
		), array( 'method' => 'POST', 'timeout' => 30, 'redirection' => 0, 'headers' => array( 'USER-URL' => $request['site'] ) ) );

		$body   = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$answer = json_decode( $body, true );
		if ( ! is_array( $answer ) ) {
			return $this->stop( sprintf( /* translators: %s: Account URL link. */ esc_html__( 'CONNECTION ERROR! Make sure your website can access: %s', 'hide-my-wp' ), '<a href="' . esc_url( _HMWP_ACCOUNT_SITE_ ) . '" target="_blank">' . esc_html( _HMWP_ACCOUNT_SITE_ ) . '</a>' ) . HMWP_Classes_Tools::getConnectionDetails() );
		}
		// The keys are only taken from a signed answer
		$signature = (string) wp_remote_retrieve_header( $response, 'X-WPG-Signature' );
		if ( $signature === '' || ! HMWP_Classes_Tools::verifyApiSignature( $body, $signature ) ) {
			return $this->stop( esc_html__( 'The answer could not be checked. Please try again.', 'hide-my-wp' ) );
		}
		if ( isset( $answer['error'] ) ) {
			$text = ( isset( $answer['message'] ) && is_string( $answer['message'] ) && $answer['message'] !== '' ) ? $answer['message'] : __( 'The website was not connected.', 'hide-my-wp' );

			return $this->stop( wp_kses( $text, array( 'a' => array( 'href' => array(), 'target' => array() ), 'br' => array(), 'strong' => array() ) ) );
		}

		return $this->save( $answer ) ? true : $this->stop( esc_html__( 'The website was not connected.', 'hide-my-wp' ) );
	}

	/**
	 * In the small window: finish before the dashboard loads, tell the page behind and close
	 *
	 * @return void
	 */
	public function finishWindow() {
		$state   = $this->getParam( 'state' );
		$request = $state === '' ? false : get_site_transient( $this->getName( $state ) );
		if ( wp_doing_ajax() || ! is_array( $request ) || empty( $request['popup'] ) ) {
			return;
		}

		$done = $this->finish();
		if ( $done === null ) {
			return;
		}

		// The page behind shows the message after it reloads
		$text = $done ? esc_html__( 'Your website is connected.', 'hide-my-wp' ) : $this->message;
		set_transient( 'hmwp_link_message_' . get_current_user_id(), array( 'done' => (int) $done, 'text' => $text ), 5 * MINUTE_IN_SECONDS );

		// A browser that keeps the window open goes on to the settings
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html__( 'Loading...', 'hide-my-wp' ) . '</title></head>'
		     . '<body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;background:#fff;color:#1c2733;font:18px sans-serif">' . ( $done ? esc_html__( 'Connected. Loading...', 'hide-my-wp' ) : esc_html__( 'Loading...', 'hide-my-wp' ) )
		     . '<script>try { new BroadcastChannel("hmwp_link").postMessage("' . ( $done ? 'connected' : 'stopped' ) . '"); } catch (e) {}'
		     . 'setTimeout(function () { window.close(); }, 150); setTimeout(function () { window.location.replace(' . wp_json_encode( HMWP_Classes_Tools::getSettingsUrl() ) . '); }, 2000);</script></body></html>';
		exit();
	}

	/**
	 * Finish on a WP Ghost screen, and take the used code out of the address
	 *
	 * @return void
	 */
	public function showResult() {
		$done = $this->finish();
		$name = 'hmwp_link_message_' . get_current_user_id();

		// The page behind the small window shows the message after it reloads
		if ( $done === null ) {
			$saved = get_transient( $name );
			if ( ! is_array( $saved ) || empty( $saved['text'] ) ) {
				return;
			}
			delete_transient( $name );
			HMWP_Classes_Error::setNotification( $saved['text'], empty( $saved['done'] ) ? 'notice' : 'success', false );
		} elseif ( $done ) {
			$this->message = esc_html__( 'Your website is connected.', 'hide-my-wp' );
			HMWP_Classes_Error::setNotification( $this->message, 'success', false );
		}

		if ( $done === null ) {
			return;
		}

		echo '<script>if (window.history.replaceState) { window.history.replaceState(null, "", ' . wp_json_encode( HMWP_Classes_Tools::getSettingsUrl() ) . '); }</script>';
	}

	/**
	 * Save the keys
	 *
	 * @param array $answer
	 *
	 * @return bool
	 */
	protected function save( $answer ) {
		// Only the two keys, nothing else in the answer changes a setting
		foreach ( array( 'token', 'api_token' ) as $name ) {
			if ( ! isset( $answer[ $name ] ) || ! is_string( $answer[ $name ] ) || ! preg_match( '/^[a-z0-9\-]{20,64}$/i', $answer[ $name ] ) ) {
				return false;
			}
		}

		HMWP_Classes_Tools::saveOptions( 'hmwp_token', $answer['token'] );
		HMWP_Classes_Tools::saveOptions( 'api_token', $answer['api_token'] );
		HMWP_Classes_Tools::saveOptions( 'hmwp_account', $this->getMasked( $answer ) );
		HMWP_Classes_Tools::saveOptions( 'error', false );

		// Back up the current login path right away
		HMWP_Classes_Tools::sendLoginPathsApi();

		return true;
	}

	/**
	 * The masked email for the screen: c***@example.com
	 *
	 * @param array $answer
	 *
	 * @return string
	 */
	protected function getMasked( $answer ) {
		$account = ( isset( $answer['account'] ) && is_string( $answer['account'] ) ) ? sanitize_text_field( $answer['account'] ) : '';

		return ( strpos( $account, '*' ) !== false && strlen( $account ) <= 120 ) ? $account : '';
	}

	/**
	 * Take this website out of the account. Settings, paths and protection stay.
	 *
	 * @return void
	 */
	public function disconnect() {
		// The plugin lets go also when the account does not answer
		HMWP_Classes_Tools::hmwp_remote_post( _HMWP_API_SITE_ . '/api/disconnect', array( 'url' => $this->getSite() ), array( 'timeout' => 15, 'headers' => array( 'USER-URL' => $this->getSite() ) ) );

		HMWP_Classes_Tools::saveOptions( 'hmwp_token', $this->getLocalToken() );
		HMWP_Classes_Tools::saveOptions( 'api_token', false );
		HMWP_Classes_Tools::saveOptions( 'hmwp_account', '' );
	}

	/**
	 * What stays in place of the token: the local one, as after Skip for now
	 *
	 * @return string
	 */
	protected function getLocalToken() {
		return md5( home_url() );
	}

	/**
	 * Show the reason
	 *
	 * @param string $message
	 *
	 * @return bool
	 */
	protected function stop( $message ) {
		$this->message = $message;
		HMWP_Classes_Error::setNotification( $message, 'notice', false );

		return false;
	}
}
