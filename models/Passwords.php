<?php
/**
 * Password checks
 *
 * @file The Passwords model file
 * @package HMWP/PasswordsModel
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Passwords {

	/**
	 * Are the passwords of these roles checked
	 *
	 * @param array $roles
	 *
	 * @return bool
	 */
	public function isChecked( $roles ) {
		$chosen = array_filter( (array) HMWP_Classes_Tools::getOption( 'hmwp_password_roles' ) );
		if ( $chosen ) {
			return (bool) array_intersect( $chosen, $roles );
		}

		// Staff only by default, so customers are not asked for more at the checkout
		foreach ( $roles as $role ) {
			$object = is_string( $role ) ? get_role( $role ) : null;
			if ( $object && $object->has_cap( 'edit_posts' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Why a new password is refused
	 *
	 * @param string $password
	 * @param array $roles
	 * @param array $names The username and the email
	 *
	 * @return string '' when it is fine
	 */
	public function getError( $password, $roles, $names ) {
		if ( ! $this->isChecked( $roles ) ) {
			return '';
		}

		$error = '';
		if ( HMWP_Classes_Tools::getOption( 'hmwp_password_strong' ) && ! $this->isStrong( $password, $names ) ) {
			$error = __( 'Choose a stronger password: at least 12 characters, without your username, your email or the name of this site.', 'hide-my-wp' );
		} elseif ( HMWP_Classes_Tools::getOption( 'hmwp_password_leaked' ) && $this->isLeaked( $password, 4 ) ) {
			$error = __( 'This password is on a public list of leaked passwords. Choose another one.', 'hide-my-wp' );
		}

		return (string) apply_filters( 'hmwp_password_error', $error, $roles );
	}

	/**
	 * Is it long enough and not made of a known name
	 *
	 * @param string $password
	 * @param array $names
	 *
	 * @return bool
	 */
	public function isStrong( $password, $names ) {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $password, 'UTF-8' ) : strlen( $password );
		if ( $length < (int) apply_filters( 'hmwp_password_length', 12 ) || count( array_unique( str_split( $password ) ) ) < 5 ) {
			return false;
		}

		foreach ( $names as $name ) {
			$names[] = (string) strtok( (string) $name, '@' );
		}
		$names[] = (string) get_bloginfo( 'name' );
		foreach ( $names as $name ) {
			$name = trim( (string) $name );
			if ( strlen( $name ) > 3 && false !== stripos( str_replace( ' ', '', $password ), str_replace( ' ', '', $name ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Ask Have I Been Pwned. Only the first 5 of the 40 characters of the fingerprint are sent.
	 *
	 * @param string $password
	 * @param int $timeout
	 *
	 * @return bool|null Null when there is no answer: then the password is accepted
	 */
	public function isLeaked( $password, $timeout ) {
		$hash     = strtoupper( sha1( $password ) );
		$response = wp_safe_remote_get( 'https://api.pwnedpasswords.com/range/' . substr( $hash, 0, 5 ), array(
			'timeout'    => $timeout,
			// Hides from the network how many answers there are
			'headers'    => array( 'Add-Padding' => 'true' ),
			'user-agent' => 'WP Ghost',
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		// Added lines have the count 0
		return (bool) preg_match( '/^' . substr( $hash, 5 ) . ':0*[1-9]/mi', wp_remote_retrieve_body( $response ) );
	}
}
