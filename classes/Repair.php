<?php
/**
 * Keeps the WordPress admin working when a plugin file is missing or damaged
 *
 * @file The Repair Class file
 * @package HMWP/Repair
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Classes_Repair {

	const OPTION = 'hmwp_damaged_files';

	/**
	 * @var bool|null Is a file missing now
	 */
	private static $on = null;

	/**
	 * Look for missing files when PHP stops inside this plugin
	 *
	 * @return void
	 */
	public static function watch() {
		$check = function ( $error ) {
			if ( is_array( $error ) && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR ), true ) && 0 === strpos( $error['file'], _HMWP_ROOT_DIR_ ) ) {
				self::stopped( E_PARSE === $error['type'] ? ltrim( str_replace( _HMWP_ROOT_DIR_, '', $error['file'] ), '/' ) : '' );
			}
		};
		register_shutdown_function( function () use ( $check ) {
			$check( error_get_last() );
		} );
		// WordPress ends the request with its own error page before the function above
		add_filter( 'wp_php_error_args', function ( $args, $error = null ) use ( $check ) {
			$check( $error );

			return $args;
		}, 10, 2 );
	}

	/**
	 * PHP stopped: when files are missing, the next page opens without them. On the website, or the second time, WP Ghost stays off.
	 *
	 * @param string $broken A file PHP can't read
	 *
	 * @return void
	 */
	public static function stopped( $broken = '' ) {
		$files = $broken ? array( $broken ) : self::find();
		if ( ! $files ) {
			return;
		}
		$saved = self::saved();
		$off   = ! is_admin() || $saved;
		foreach ( $files as $file ) {
			$saved[ $file ] = self::sign( $file );
		}
		if ( $off ) {
			$saved['off'] = self::sign( $files[0] );
		}
		update_option( self::OPTION, $saved );
	}

	/**
	 * The files of the classes this plugin names in its code, that are empty or not on the disk
	 *
	 * @return array
	 */
	public static function find() {
		$missing = array();
		foreach ( array( 'classes', 'controllers', 'models' ) as $folder ) {
			if ( ! is_dir( _HMWP_ROOT_DIR_ . '/' . $folder ) ) {
				continue;
			}
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( _HMWP_ROOT_DIR_ . '/' . $folder, FilesystemIterator::SKIP_DOTS ) ) as $path ) {
				if ( '.php' !== substr( $path, -4 ) || ! preg_match_all( '/[\'" (]HMWP_((?:Classes|Controllers|Models)(?:_[A-Za-z0-9]+)+)(?=[\'" ({:]|$)/m', (string) file_get_contents( $path ), $names ) ) { //phpcs:ignore WordPress.WP.AlternativeFunctions
					continue;
				}
				foreach ( array_unique( $names[1] ) as $name ) {
					$parts = explode( '_', $name );
					$last  = array_pop( $parts );
					$file  = strtolower( implode( '/', $parts ) ) . '/' . $last . '.php';
					if ( ! is_file( _HMWP_ROOT_DIR_ . '/' . $file ) || filesize( _HMWP_ROOT_DIR_ . '/' . $file ) < 30 ) {
						$missing[ $file ] = $file;
					}
				}
			}
		}

		return array_values( $missing );
	}

	/**
	 * What was remembered. Read from the options WordPress has in memory, so it costs no query.
	 *
	 * @return array
	 */
	private static function saved() {
		$all   = wp_load_alloptions();
		$files = isset( $all[ self::OPTION ] ) ? maybe_unserialize( $all[ self::OPTION ] ) : array();

		return is_array( $files ) ? $files : array();
	}

	/**
	 * Does WP Ghost have to stay off, because the website stops with it
	 *
	 * @return bool
	 */
	public static function isOff() {
		return self::isOn() && array_key_exists( 'off', self::saved() );
	}

	/**
	 * Remember a class file that could not be loaded. In admin the page opens again, without the WP Ghost pages.
	 *
	 * @param string $file Path inside the plugin folder
	 *
	 * @return void
	 */
	public static function report( $file ) {
		$files = self::saved();
		if ( ! array_key_exists( $file, $files ) ) {
			$files[ $file ] = self::sign( $file );
			update_option( self::OPTION, $files );
			error_log( 'WP Ghost: this plugin file is missing or damaged: ' . $file ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			if ( is_admin() && ! wp_doing_ajax() && ! headers_sent() && isset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ) && 'GET' === $_SERVER['REQUEST_METHOD'] ) {
				header( 'Location: ' . str_replace( array( "\r", "\n" ), '', $_SERVER['REQUEST_URI'] ), true, 302 ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				exit;
			}
		}
	}

	/**
	 * What is on the disk now, to know when the file is back
	 *
	 * @param string $file
	 *
	 * @return string
	 */
	private static function sign( $file ) {
		clearstatcache( true, _HMWP_ROOT_DIR_ . '/' . $file );

		return is_file( _HMWP_ROOT_DIR_ . '/' . $file ) ? (string) md5_file( _HMWP_ROOT_DIR_ . '/' . $file ) : '';
	}

	/**
	 * Is a file missing or damaged. Ends by itself when the file is back.
	 *
	 * @return bool
	 */
	public static function isOn() {
		if ( null === self::$on ) {
			self::$on = false;
			$files    = self::saved();
			$left     = array();
			foreach ( $files as $file => $sign ) {
				if ( 'off' !== $file && self::sign( $file ) === $sign ) {
					$left[ $file ] = $sign;
				}
			}
			if ( $files && ! $left ) {
				delete_option( self::OPTION );
			}
			self::$on = (bool) $left;
		}

		return self::$on;
	}

	/**
	 * Show the alert, one page in the menu and take the click on the button
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ), 1 );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'network_admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_hmwp_repair', array( __CLASS__, 'install' ) );
	}

	/**
	 * Keep WP Ghost in the menu, also for a link to one of its pages
	 *
	 * @return void
	 */
	public static function menu() {
		$name = HMWP_Classes_Tools::getOption( 'hmwp_plugin_menu' );
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; //phpcs:ignore WordPress.Security.NonceVerification
		add_menu_page( $name, $name, 'manage_options', 'hmwp_settings', array( __CLASS__, 'page' ), 'dashicons-shield-alt' );
		if ( 0 === strpos( $page, 'hmwp_' ) && 'hmwp_settings' !== $page ) {
			add_submenu_page( 'hmwp_settings', $name, $name, 'manage_options', $page, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * The page holds only the alert
	 *
	 * @return void
	 */
	public static function page() {
		echo '<div class="wrap"><h1>' . esc_html( HMWP_Classes_Tools::getOption( 'hmwp_plugin_name' ) ) . '</h1></div>';
	}

	/**
	 * The alert
	 *
	 * @return void
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$name  = HMWP_Classes_Tools::getOption( 'hmwp_plugin_name' );
		$files = array_values( array_diff( array_keys( self::saved() ), array( 'off' ) ) );
		$error = get_transient( 'hmwp_repair_error' );
		delete_transient( 'hmwp_repair_error' );

		/* translators: 1: Plugin name. */
		echo '<div class="notice notice-error"><p><strong>' . esc_html( sprintf( __( '%1$s has to be installed again', 'hide-my-wp' ), $name ) ) . '</strong></p>';
		/* translators: 1: Name of the plugin file. */
		echo '<p>' . esc_html( sprintf( __( 'This plugin file is missing or damaged: %1$s. Your settings are kept.', 'hide-my-wp' ), implode( ', ', array_slice( $files, 0, 3 ) ) ) ) . '</p>';
		if ( $error ) {
			echo '<p>' . esc_html( $error ) . '</p>';
		}
		echo '<p>';
		if ( current_user_can( 'install_plugins' ) && ( ! defined( 'DISALLOW_FILE_MODS' ) || ! DISALLOW_FILE_MODS ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 10px 10px 0"><input type="hidden" name="action" value="hmwp_repair"/>';
			wp_nonce_field( 'hmwp_repair', 'hmwp_nonce' );
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Install Again', 'hide-my-wp' ) . '</button></form>';
		}
		echo '<a href="' . esc_url( is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ) . '" class="button">' . esc_html__( 'Plugins', 'hide-my-wp' ) . '</a></p></div>';
	}

	/**
	 * Install the plugin over itself. It stays active and keeps its settings.
	 *
	 * @return void
	 */
	public static function install() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hide-my-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hmwp_repair', 'hmwp_nonce' );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$result  = false;
		$package = self::getPackage();
		if ( $package ) {
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->install( $package, array( 'overwrite_package' => true ) );
			$result   = $skin->get_errors()->has_errors() ? $skin->get_errors() : $result;
		}

		self::$on = null;
		if ( true !== $result || self::isOn() ) {
			set_transient( 'hmwp_repair_error', trim( esc_html__( "The plugin can't be downloaded or written here. Upload its zip file in Plugins > Add Plugin and choose Replace current with uploaded.", 'hide-my-wp' ) . ' ' . ( is_wp_error( $result ) ? wp_strip_all_tags( $result->get_error_message() ) : '' ) ), 300 );
		}

		wp_safe_redirect( is_multisite() ? network_admin_url( 'admin.php?page=hmwp_settings' ) : admin_url( 'admin.php?page=hmwp_settings' ) );
		exit;
	}

	/**
	 * Where the plugin zip is
	 *
	 * @return string
	 */
	private static function getPackage() {
		$url  = 'https://downloads.wordpress.org/plugin/hide-my-wp.' . HMWP_VERSION . '.zip';
		$head = wp_remote_head( $url, array( 'timeout' => 10 ) );

		return 200 === (int) wp_remote_retrieve_response_code( $head ) ? $url : 'https://downloads.wordpress.org/plugin/hide-my-wp.zip';
	}
}
