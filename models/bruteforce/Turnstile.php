<?php
/**
 * Brute Force Protection Model
 * Called from Brute Force Class
 *
 * @file  The Brute Force Cloudflare Turnstile file
 * @package HMWP/BruteForce/Turnstile
 * @since 7.1.01
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Bruteforce_Turnstile extends HMWP_Models_Bruteforce_Abstract {

	/**
	 * @var bool Prevent from loading the Cloudflare script more than once
	 */
	private $loaded = false;

	/**
	 * Verifies Turnstile while logging in.
	 *
	 * @param mixed $user
	 * @param mixed $response
	 *
	 * @return mixed $user The user, or WP_Error when the check fails
	 */
	public function authenticate( $user, $response ) {

		$error_message = $this->call();

		if ( $error_message ) {
			$user = new WP_Error( 'authentication_failed', $error_message );
		}

		return $user;
	}

	/**
	 * Check the Turnstile token sent by the form
	 *
	 * @return false|string The error message, or false when the visitor passes
	 */
	public function call() {
		$secret = HMWP_Classes_Tools::getOption( 'brute_turnstile_secret_key' );

		// With a key missing no widget is printed, so nothing can be asked from the visitor
		if ( $secret == '' || HMWP_Classes_Tools::getOption( 'brute_turnstile_site_key' ) == '' || $this->coveredByOtherPlugin() ) {
			return false;
		}

		$response = $this->checkToken( $secret, HMWP_Classes_Tools::getValue( 'cf-turnstile-response', '' ) );

		// No answer from Cloudflare must not close the login, like with reCAPTCHA
		// A wrong or missing secret key is the site's own mistake: let people in
		$codes = isset( $response['error-codes'] ) ? (array) $response['error-codes'] : array();
		if ( array_intersect( $codes, array( 'invalid-input-secret', 'missing-input-secret' ) ) ) {
			return false;
		}

		if ( isset( $response['success'] ) && ! $response['success'] ) {
			/* translators: 1: Opening <strong> tag, 2: Closing </strong> tag. */
			return wp_kses_post( sprintf( __( '%1$sThe security check failed%2$s. Please try again.', 'hide-my-wp' ), '<strong>', '</strong>' ) );
		}

		return false;
	}

	/**
	 * Ask Cloudflare to verify a token. A plain request on purpose,
	 * the licence headers added by hmwp_remote_* must not reach a third party.
	 *
	 * @param string $secret  The Turnstile secret key
	 * @param string $captcha The token sent by the form
	 *
	 * @return string The raw answer, empty on connection error
	 */
	protected function siteVerify( $secret, $captcha ) {
		$response = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
			'timeout' => 10,
			'body'    => array(
				'secret'   => (string) $secret,
				'response' => (string) $captcha,
			),
		) );

		return is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Load the Turnstile script
	 */
	public function head() {

		if ( $this->loaded || HMWP_Classes_Tools::getOption( 'brute_turnstile_site_key' ) == '' ) {
			return;
		}

		?><script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><?php //phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		// The widget is at least 300px wide, wider than the default WordPress login box
		?><style> #login { min-width: 354px; } </style><?php

		$this->loaded = true;
	}

	/**
	 * Show the Turnstile widget
	 */
	public function form() {
		if ( HMWP_Classes_Tools::getOption( 'brute_turnstile_site_key' ) <> '' && HMWP_Classes_Tools::getOption( 'brute_turnstile_secret_key' ) <> '' && ! $this->coveredByOtherPlugin() ) {
			// The head hook runs only with login protection on: load here too, once
			$this->head();

			?><div class="cf-turnstile" data-sitekey="<?php echo esc_attr( HMWP_Classes_Tools::getOption( 'brute_turnstile_site_key' ) ) ?>" data-size="flexible" style="margin: 12px 0 24px 0;"></div><?php
		}
	}

	/**
	 * Simple Cloudflare Turnstile already adds its own widget to this form: two widgets
	 * would send two tokens under the same field name, so this one steps aside
	 *
	 * @return bool
	 */
	private function coveredByOtherPlugin() {
		if ( ! HMWP_Classes_Tools::isPluginActive( 'simple-cloudflare-turnstile/simple-cloudflare-turnstile.php' ) || ! get_option( 'cfturnstile_key' ) || ! get_option( 'cfturnstile_secret' ) ) {
			return false;
		}

		$forms = array(
			'login_form'                      => 'login',
			'login_form_middle'               => 'login',
			'register_form'                   => 'register',
			'registration_errors'             => 'register',
			'lostpassword_form'               => 'reset',
			'lostpassword_errors'             => 'reset',
			'woocommerce_login_form'          => 'woo_login',
			'woocommerce_register_form'       => 'woo_register',
			'woocommerce_registration_errors' => 'woo_register',
			'woocommerce_lostpassword_form'   => 'woo_reset',
		);

		$hook = current_filter();
		if ( $hook === 'authenticate' ) {
			$form = HMWP_Classes_Tools::getIsset( 'woocommerce-login-nonce' ) ? 'woo_login' : 'login';
		} elseif ( isset( $forms[ $hook ] ) ) {
			$form = $forms[ $hook ];
			if ( $form === 'reset' && HMWP_Classes_Tools::getIsset( 'wc_reset_password' ) ) {
				$form = 'woo_reset';
			}
		} else {
			return false;
		}

		return (bool) get_option( 'cfturnstile_' . $form );
	}

}
