<?php
/**
 * Change Salts Values
 *
 * @file  The Salts  file
 * @package HMWP/Salts
 * @since 7.3.0
 */
defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Salts {

	protected $defines = array();


	public function __construct() {

		$defines = array(
			'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT',
			'LOGGED_IN_SALT', 'NONCE_SALT',
		);

		$this->defines = apply_filters( 'hmwp_salts', $defines );
	}


	/**
	 * Add new keys in wp-config.php. Missing and default keys are added or replaced.
	 * Keys that come from another place (server settings, another file) are left as they are.
	 *
	 * @return bool
	 * @throws Exception
	 */
	public function generateSalts() {
		/** @var HMWP_Models_Configfile $config */
		$config = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Configfile' );
		if ( ! $config->load() ) {
			return false;
		}

		$salts = array_values( array_filter( (array) $this->getNewSalts(), function ( $salt ) {
			return is_string( $salt ) && strlen( $salt ) >= 60;
		} ) );

		foreach ( array_values( $this->defines ) as $index => $define ) {
			$salt = isset( $salts[ $index ] ) ? $salts[ $index ] : wp_generate_password( 64, true, true );

			if ( ! $config->setConstant( $define, $config->quote( $salt ), true ) ) {
				return false;
			}
		}

		return $config->save();
	}

	/**
	 * Generate new salt values
	 *
	 * @return array|string[]
	 */
	public function getNewSalts() {

		try {
			$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_ []{}<>~`+=,.;:/?|';
			$max   = strlen( $chars ) - 1;
			for ( $i = 0; $i < 8; $i ++ ) {
				$key = '';
				for ( $j = 0; $j < 64; $j ++ ) {
					$key .= substr( $chars, random_int( 0, $max ), 1 );
				}
				$secret_keys[] = $key;
			}
		} catch ( Exception $ex ) {
			$secret_keys = wp_remote_get( 'https://api.wordpress.org/secret-key/1.1/salt/' );

			if ( is_wp_error( $secret_keys ) ) {
				$secret_keys = array();
				for ( $i = 0; $i < 8; $i ++ ) {
					$secret_keys[] = wp_generate_password( 64, true, true );
				}
			} else {
				$secret_keys = explode( "\n", wp_remote_retrieve_body( $secret_keys ) );
				foreach ( $secret_keys as $k => $v ) {
					$secret_keys[ $k ] = substr( $v, 28, 64 );
				}
			}
		}

		return $secret_keys;
	}

}
