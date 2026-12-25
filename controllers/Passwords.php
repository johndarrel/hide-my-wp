<?php
/**
 * Password checks
 * A new password is checked when it is set. Logins are never blocked.
 *
 * @file The Passwords file
 * @package HMWP/Passwords
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Controllers_Passwords extends HMWP_Classes_FrontController {

	/**
	 * User meta: when the password was last checked at login, and if it was on the leaked list
	 */
	const META = '_hmwp_password_checked';

	public function __construct() {
		parent::__construct();

		add_action( 'user_profile_update_errors', array( $this, 'checkProfile' ), 20, 3 );
		add_action( 'validate_password_reset', array( $this, 'checkReset' ), 20, 2 );
		add_action( 'woocommerce_save_account_details_errors', array( $this, 'checkAccount' ), 20, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'checkRest' ), 20, 3 );
		add_filter( 'woocommerce_registration_errors', array( $this, 'checkRegister' ), 20, 3 );

		if ( HMWP_Classes_Tools::getOption( 'hmwp_password_leaked' ) ) {
			// Last, when the login is already accepted
			add_filter( 'authenticate', array( $this, 'checkLogin' ), PHP_INT_MAX, 3 );
			add_action( 'admin_notices', array( $this, 'showNotice' ) );
			add_action( 'network_admin_notices', array( $this, 'showNotice' ) );
		}
	}

	/**
	 * Password set in the dashboard: own profile, another user, a new user
	 *
	 * @param WP_Error $errors
	 * @param bool $update
	 * @param object $user
	 *
	 * @return void
	 */
	public function checkProfile( $errors, $update, $user ) {
		if ( ! empty( $user->user_pass ) ) {
			$saved = ! empty( $user->ID ) ? get_userdata( $user->ID ) : false;
			$roles = array_filter( array_merge( $saved ? (array) $saved->roles : array(), isset( $user->role ) ? array( $user->role ) : array() ) );
			$this->addError( $errors, $user->user_pass, $roles, array( isset( $user->user_login ) ? $user->user_login : ( $saved ? $saved->user_login : '' ), isset( $user->user_email ) ? $user->user_email : '' ), 'pass1' );
		}
	}

	/**
	 * Password chosen after "Lost your password?", in WordPress and in WooCommerce
	 *
	 * @param WP_Error $errors
	 * @param WP_User|WP_Error $user
	 *
	 * @return void
	 */
	public function checkReset( $errors, $user ) {
		foreach ( array( 'pass1', 'password_1' ) as $name ) {
			// WordPress and WooCommerce checked the reset key before this. The password stays as typed.
			if ( $user instanceof WP_User && ! empty( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ) { //phpcs:ignore
				$this->addError( $errors, wp_unslash( $_POST[ $name ] ), (array) $user->roles, array( $user->user_login, $user->user_email ), $name ); //phpcs:ignore

				return;
			}
		}
	}

	/**
	 * Password changed in WooCommerce My Account
	 *
	 * @param WP_Error $errors
	 * @param object $user
	 *
	 * @return void
	 */
	public function checkAccount( $errors, $user ) {
		$saved = wp_get_current_user();
		if ( ! empty( $user->user_pass ) && $saved->exists() ) {
			$this->addError( $errors, $user->user_pass, (array) $saved->roles, array( $saved->user_login, $saved->user_email ), 'password_1' );
		}
	}

	/**
	 * New account from WooCommerce My Account. The checkout is left alone, so no order is lost.
	 *
	 * @param WP_Error $errors
	 * @param string $username
	 * @param string $email
	 *
	 * @return WP_Error
	 */
	public function checkRegister( $errors, $username, $email ) {
		if ( isset( $_POST['register'] ) && ! empty( $_POST['password'] ) && is_string( $_POST['password'] ) && is_wp_error( $errors ) ) { //phpcs:ignore
			$this->addError( $errors, wp_unslash( $_POST['password'] ), array( 'customer' ), array( $username, $email ), 'password' ); //phpcs:ignore
		}

		return $errors;
	}

	/**
	 * Password set through the REST API
	 *
	 * @param WP_REST_Response|WP_Error|mixed $response
	 * @param array $handler
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error|mixed
	 */
	public function checkRest( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || 'GET' === $request->get_method() || ! is_user_logged_in() || ! preg_match( '#^/wp/v2/users(?:/(\d+|me))?/?$#', $request->get_route(), $match ) ) {
			return $response;
		}
		$password = $request->get_param( 'password' );
		if ( ! is_string( $password ) || '' === $password ) {
			return $response;
		}

		$id    = isset( $match[1] ) ? ( 'me' === $match[1] ? get_current_user_id() : (int) $match[1] ) : 0;
		// WordPress refuses the others itself
		if ( ! ( $id ? current_user_can( 'edit_user', $id ) : current_user_can( 'create_users' ) ) ) {
			return $response;
		}
		$saved = $id ? get_userdata( $id ) : false;
		$roles = array_merge( $saved ? (array) $saved->roles : array(), (array) $request->get_param( 'roles' ) );
		$names = $saved ? array( $saved->user_login, $saved->user_email ) : array( (string) $request->get_param( 'username' ), (string) $request->get_param( 'email' ) );
		$error = $this->model->getError( $password, $roles, $names );

		return '' === $error ? $response : new WP_Error( 'rest_user_invalid_password', $error, array( 'status' => 400 ) );
	}

	/**
	 * Add the reason to the form
	 *
	 * @param WP_Error $errors
	 * @param string $password
	 * @param array $roles
	 * @param array $names
	 * @param string $field
	 *
	 * @return void
	 */
	protected function addError( $errors, $password, $roles, $names, $field ) {
		$error = $this->model->getError( $password, $roles, $names );
		if ( '' !== $error ) {
			$errors->add( 'hmwp_password', $error, array( 'form-field' => $field ) );
		}
	}

	/**
	 * After an accepted login: check the password once a month and remember only the answer
	 *
	 * @param WP_User|WP_Error|null $user
	 * @param string $username
	 * @param string $password
	 *
	 * @return WP_User|WP_Error|null
	 */
	public function checkLogin( $user, $username, $password ) {
		if ( $user instanceof WP_User && is_string( $password ) && '' !== $password && ! HMWP_Classes_Tools::isApi() && ! HMWP_Classes_Tools::isXmlRpc() && $this->model->isChecked( (array) $user->roles ) ) {
			$last = (array) get_user_meta( $user->ID, self::META, true );
			// Only the password of the account itself, not a temporary or application one
			if ( ( empty( $last['time'] ) || time() - (int) $last['time'] > MONTH_IN_SECONDS || empty( $last['mark'] ) || $last['mark'] !== $this->getMark( $user->ID ) ) && ! get_transient( 'hmwp_password_wait' ) && wp_check_password( $password, $user->user_pass, $user->ID ) ) {
				$leaked = $this->model->isLeaked( $password, 2 );
				if ( null !== $leaked ) {
					update_user_meta( $user->ID, self::META, array( 'time' => time(), 'leaked' => $leaked ? 1 : 0, 'mark' => $this->getMark( $user->ID ) ) );
				} else {
					// No answer from the service: don't slow down the next logins
					set_transient( 'hmwp_password_wait', 1, HOUR_IN_SECONDS );
				}
			}
		}

		return $user;
	}

	/**
	 * The answer belongs to one password: this changes when the password does
	 *
	 * @param int $user_id
	 *
	 * @return string
	 */
	protected function getMark( $user_id ) {
		$user = get_userdata( $user_id );

		return $user ? substr( wp_hash( $user->user_pass ), 0, 12 ) : '';
	}

	/**
	 * Ask this person to change a leaked password
	 *
	 * @return void
	 */
	public function showNotice() {
		$last = (array) get_user_meta( get_current_user_id(), self::META, true );
		if ( ! empty( $last['leaked'] ) && ! empty( $last['mark'] ) && $last['mark'] === $this->getMark( get_current_user_id() ) ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Your password is on a public list of leaked passwords.', 'hide-my-wp' ) . '</strong> ' . esc_html__( 'Attackers try these first.', 'hide-my-wp' ) . ' <a href="' . esc_url( self_admin_url( 'profile.php#password' ) ) . '">' . esc_html__( 'Choose a new password', 'hide-my-wp' ) . '</a></p></div>';
		}
	}
}
