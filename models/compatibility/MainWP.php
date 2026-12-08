<?php
/**
 * Compatibility Class
 *
 * @file The MainWP Model file
 * @package HMWP/Compatibility/MainWP
 * @since 7.1.0
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Compatibility_MainWP extends HMWP_Models_Compatibility_Abstract {

	/** @var string MainWP download path and signature from the URL */
	private $mwpdl = '';
	private $sig = '';

	/** @var null|bool Cached result of the signature check */
	private $signed = null;

	public function __construct() {
		parent::__construct();

		// MainWP Dashboard: child sites download uploaded plugins from the admin path with a signed link
		if ( isset( $_GET['mwpdl'], $_GET['sig'] ) && is_string( $_GET['mwpdl'] ) && is_string( $_GET['sig'] ) && ! isset( $_POST['mwpdl'] ) && ! isset( $_POST['sig'] ) && //phpcs:ignore
		     isset( $_SERVER['REQUEST_METHOD'] ) && in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
			// Read before WordPress adds slashes to the request
			$this->mwpdl = $_GET['mwpdl']; //phpcs:ignore
			$this->sig   = $_GET['sig']; //phpcs:ignore
			add_filter( 'hmwp_process_hide_urls', array( $this, 'allowSignedDownload' ) );
		}

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
			if ( isset( $_SERVER['REQUEST_URI'] ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {

				$url   = untrailingslashit( strtok( wp_unslash( $_SERVER["REQUEST_URI"] ), '?' ) ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$agent = wp_unslash( $_SERVER['HTTP_USER_AGENT'] ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

				$paths  = array( 'wp-admin/admin-ajax.php' );
				$agents = array( 'MainWP' );

				// Only a request that really runs admin-ajax.php, not a path that just contains its name
				$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? basename( wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) ) : ''; //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

				if ( $script === 'admin-ajax.php' && defined( 'DOING_AJAX' ) && DOING_AJAX && HMWP_Classes_Tools::searchInString( $url, $paths ) ) {
					if ( HMWP_Classes_Tools::searchInString( $agent, $agents ) ) {

						//The user agent proves nothing on its own, require the signed request
						// Only a POST to a site that is connected to a MainWP dashboard
						// MainWP sends both in the POST body
						if ( ! empty( $_POST['mainwpsignature'] ) && ! empty( $_POST['function'] ) && //phpcs:ignore WordPress.Security.NonceVerification.Missing
						     isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] &&
						     get_option( 'mainwp_child_pubkey' ) ) {
							add_filter( 'hmwp_process_hide_urls', '__return_false' );
							add_filter( 'hmwp_process_init', '__return_false' );
						}
					}
				}
			}

		}

	}

	/**
	 * Let a MainWP Dashboard download link through the hidden admin path, only when MainWP's own signature is valid
	 *
	 * @param bool $process
	 *
	 * @return bool
	 */
	public function allowSignedDownload( $process ) {
		if ( ! $process ) {
			return $process;
		}
		if ( $this->signed === null ) {
			$this->signed = $this->isSignedDownload();

			// MainWP serves the file on init and stops. If it didn't, hide the page as before
			if ( $this->signed ) {
				add_action( 'init', array( $this, 'notServed' ), 11 );
			}
		}

		return $this->signed ? false : $process;
	}

	/**
	 * MainWP didn't send the file, so treat the request like any other hidden path
	 *
	 * @throws Exception
	 */
	public function notServed() {
		$url = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; //phpcs:ignore
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->getNotFound( $url, '404' );
		exit();
	}

	/**
	 * Check the link the same way MainWP does, for uploaded plugins and themes only
	 *
	 * @return bool
	 */
	private function isSignedDownload() {
		$utility = '\\MainWP\\Dashboard\\MainWP_System_Utility';
		if ( ! class_exists( $utility ) || ! method_exists( $utility, 'valid_download_sig' ) || ! method_exists( $utility, 'get_mainwp_specific_dir' ) ) {
			return false;
		}
		if ( strlen( $this->mwpdl ) > 512 || strlen( $this->sig ) > 2048 || isset( $_GET['root'] ) ) { //phpcs:ignore
			return false;
		}

		// Only links on the admin path, as MainWP builds them with admin_url()
		$path  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; //phpcs:ignore
		$admin = trim( HMWP_Classes_Tools::getOption( 'hmwp_admin_url' ), '/' );
		if ( strpos( $path . '/', '/' . $admin . '/' ) === false && strpos( $path . '/', '/wp-admin/' ) === false ) {
			return false;
		}

		// Same file path MainWP builds before it serves the download
		$mwpdl = rawurldecode( $this->mwpdl );
		if ( $mwpdl === '' || strpos( $mwpdl, "\0" ) !== false || strpos( $mwpdl, '..' ) !== false ) {
			return false;
		}

		$dir = call_user_func( array( $utility, 'get_mainwp_dir' ) );
		if ( ! is_array( $dir ) || empty( $dir[0] ) ) {
			return false;
		}
		$file = trailingslashit( $dir[0] ) . $mwpdl;

		// Only uploaded plugins and themes, never backups or other MainWP files
		$bulk = realpath( call_user_func( array( $utility, 'get_mainwp_specific_dir' ), 'bulk' ) );
		$real = realpath( $file );
		if ( ! $bulk || ! $real || ! is_file( $real ) || strpos( $real, trailingslashit( $bulk ) ) !== 0 ) {
			return false;
		}

		return (bool) call_user_func( array( $utility, 'valid_download_sig' ), $file, $this->sig );
	}

}
