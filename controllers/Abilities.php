<?php
/**
 * Abilities Class
 * Read-only WP Ghost information for AI assistants, through the WordPress Abilities API
 * (WordPress 6.9+). MCP plugins and the REST API read the same registry.
 *
 * Nothing is registered unless the owner switches it on in WP Ghost > Overview.
 * Everything returned comes from an allow list. These never leave the site through here:
 * the Safe URL parameter, tokens, licence and account data, keys, emails, IP addresses.
 *
 * @file The Abilities controller file
 * @package HMWP/Abilities
 * @since 9.3.01
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Controllers_Abilities {

	const CATEGORY = 'wp-ghost';

	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'registerCategory' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'registerAbilities' ) );
	}

	/**
	 * Is the feature on? Needs the Abilities API of WordPress 6.9 or later.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		return function_exists( 'wp_register_ability' ) && HMWP_Classes_Tools::getOption( 'hmwp_ai_abilities' );
	}

	/**
	 * Only people who can manage WP Ghost
	 *
	 * @return bool
	 */
	public function canRead() {
		return is_user_logged_in() && ( HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) || current_user_can( 'manage_options' ) );
	}

	public function registerCategory() {
		if ( ! self::isEnabled() || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category( self::CATEGORY, array(
			'label'       => esc_html__( 'WP Ghost', 'hide-my-wp' ),
			'description' => esc_html__( 'Read-only information about the WP Ghost security settings of this website.', 'hide-my-wp' ),
		) );
	}

	public function registerAbilities() {
		if ( ! self::isEnabled() ) {
			return;
		}

		$abilities = array(
			'wp-ghost/get-status'         => array(
				'label'       => esc_html__( 'Get WP Ghost status', 'hide-my-wp' ),
				'description' => esc_html__( 'Returns the WP Ghost version, edition, security mode, firewall strength and which protections are on.', 'hide-my-wp' ),
				'callback'    => 'getStatus',
			),
			'wp-ghost/get-settings'       => array(
				'label'       => esc_html__( 'Get WP Ghost settings', 'hide-my-wp' ),
				'description' => esc_html__( 'Returns the main WP Ghost settings as on/off values and numbers. Custom paths, keys, tokens and addresses are never included.', 'hide-my-wp' ),
				'callback'    => 'getSettings',
			),
			'wp-ghost/get-security-check' => array(
				'label'       => esc_html__( 'Get WP Ghost Security Check result', 'hide-my-wp' ),
				'description' => esc_html__( 'Returns how many checks of the last Security Check passed and failed, and the names of the failed ones.', 'hide-my-wp' ),
				'callback'    => 'getSecurityCheck',
			),
			'wp-ghost/get-threats'        => array(
				'label'       => esc_html__( 'Get WP Ghost threat statistics', 'hide-my-wp' ),
				'description' => esc_html__( 'Returns how many requests WP Ghost logged or blocked in the last 7 days, by rule. No IP addresses.', 'hide-my-wp' ),
				'callback'    => 'getThreats',
			),
		);

		// Only when the owner also allows it: the addresses the owner may have forgotten
		if ( HMWP_Classes_Tools::getOption( 'hmwp_ai_abilities_paths' ) ) {
			$abilities['wp-ghost/get-access-addresses'] = array(
				'label'       => esc_html__( 'Get WP Ghost login and admin addresses', 'hide-my-wp' ),
				'description' => esc_html__( 'Returns the login and admin addresses of this website, for an owner who forgot them. Never the Safe URL.', 'hide-my-wp' ),
				'callback'    => 'getAccessAddresses',
			);
		}

		foreach ( $abilities as $name => $ability ) {
			wp_register_ability( $name, array(
				'label'               => $ability['label'],
				'description'         => $ability['description'],
				'category'            => self::CATEGORY,
				'execute_callback'    => array( $this, $ability['callback'] ),
				'permission_callback' => array( $this, 'canRead' ),
				'meta'                => array(
					'show_in_rest' => true,
					'public'       => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			) );
		}
	}

	/**
	 * Mode name as the user sees it
	 *
	 * @return string
	 */
	private function modeName() {
		$mode = HMWP_Classes_Tools::getOption( 'hmwp_mode' );
		$map  = array( 'default' => 'Deactivated', 'lite' => 'Lite Mode', 'ninja' => 'Ghost Mode' );

		return isset( $map[ $mode ] ) ? $map[ $mode ] : (string) $mode;
	}

	/**
	 * Firewall strength name
	 *
	 * @return string
	 */
	private function firewallName() {
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_sqlinjection' ) ) {
			return 'Off';
		}
		$map = array( 1 => 'Minimal', 2 => 'Medium (6G)', 3 => '7G Firewall', 4 => '8G Firewall', 5 => '2026 Ghost Firewall' );
		$lvl = (int) HMWP_Classes_Tools::getOption( 'hmwp_sqlinjection_level' );

		return isset( $map[ $lvl ] ) ? $map[ $lvl ] : (string) $lvl;
	}

	private function captchaName() {
		if ( ! HMWP_Classes_Tools::getOption( 'hmwp_bruteforce' ) ) {
			return 'Off';
		}
		foreach ( array( 'brute_use_math' => 'Math', 'brute_use_turnstile' => 'Cloudflare Turnstile', 'brute_use_google' => 'Google reCAPTCHA', 'brute_use_captcha' => 'Google reCAPTCHA V2', 'brute_use_captcha_v3' => 'Google reCAPTCHA V3' ) as $key => $label ) {
			if ( HMWP_Classes_Tools::getOption( $key ) ) {
				return $label;
			}
		}

		return 'None';
	}

	public function getStatus() {
		return array(
			'plugin_version'      => HMWP_VERSION,
			'edition'             => ( HMWP_CLASS_CTA === '' ? 'premium' : 'free' ),
			'security_mode'       => $this->modeName(),
			'firewall_strength'   => $this->firewallName(),
			'captcha'             => $this->captchaName(),
			'protections'         => array(
				'brute_force'          => (bool) HMWP_Classes_Tools::getOption( 'hmwp_bruteforce' ),
				'two_factor_login'     => (bool) HMWP_Classes_Tools::getOption( 'hmwp_2falogin' ),
				'security_headers'     => (bool) HMWP_Classes_Tools::getOption( 'hmwp_security_header' ),
				'xml_rpc_disabled'     => (bool) HMWP_Classes_Tools::getOption( 'hmwp_disable_xmlrpc' ),
				'rest_api_restricted'  => (bool) HMWP_Classes_Tools::getOption( 'hmwp_disable_rest_api' ),
				'threats_log'          => (bool) HMWP_Classes_Tools::getOption( 'hmwp_threats_log' ),
				'wp_cli_commands'      => (bool) HMWP_Classes_Tools::getOption( 'hmwp_wpcli' ),
			),
			'server_type'         => (string) HMWP_Classes_Tools::getOption( 'hmwp_server_type' ),
		);
	}

	public function getSettings() {
		// Allow list: only on/off values, numbers and names. Never paths, keys, tokens, emails or IP lists.
		$keys = array(
			'hmwp_mode', 'hmwp_hide_admin', 'hmwp_hide_login', 'hmwp_hide_wplogin', 'hmwp_hide_newadmin', 'hmwp_hide_newlogin',
			'hmwp_hide_oldpaths', 'hmwp_hide_commonfiles', 'hmwp_hide_rest_api', 'hmwp_disable_rest_api', 'hmwp_disable_xmlrpc',
			'hmwp_hide_rsd', 'hmwp_hide_authors', 'hmwp_hide_author_enumeration', 'hmwp_hide_all_plugins', 'hmwp_hide_themes',
			'hmwp_hide_version', 'hmwp_hide_loggedusers', 'hmwp_fix_relative',
			'hmwp_sqlinjection', 'hmwp_sqlinjection_level', 'hmwp_hide_unsafe_headers', 'hmwp_security_header', 'hmwp_detectors_block',
			'hmwp_geoblock', 'hmwp_bot_throttle', 'hmwp_bot_throttle_limit',
			'hmwp_threats_log', 'hmwp_threats_log_retention', 'hmwp_threats_auto', 'hmwp_threats_auto_tries', 'hmwp_threats_auto_interval', 'hmwp_threats_auto_timeout',
			'hmwp_bruteforce', 'hmwp_bruteforce_login', 'hmwp_bruteforce_register', 'hmwp_bruteforce_lostpassword', 'hmwp_bruteforce_comments',
			'hmwp_bruteforce_woocommerce', 'hmwp_bruteforce_username', 'brute_max_attempts', 'brute_max_timeout',
			'brute_use_math', 'brute_use_turnstile', 'brute_use_google', 'brute_use_captcha', 'brute_use_captcha_v3',
			'hmwp_2falogin', 'hmwp_2fa_totp', 'hmwp_2fa_email', 'hmwp_2fa_passkey', 'hmwp_2fa_forced', 'hmwp_2falogin_max_attempts', 'hmwp_2falogin_max_timeout',
			'hmwp_templogin', 'hmwp_wpcli', 'prevent_slow_loading', 'hmwp_server_type',
			'hmwp_disable_click', 'hmwp_disable_inspect', 'hmwp_disable_source', 'hmwp_disable_copy_paste', 'hmwp_disable_drag_drop',
		);

		$options = HMWP_Classes_Tools::getOptions();
		$out     = array();
		foreach ( $keys as $key ) {
			if ( is_array( $options ) && array_key_exists( $key, $options ) ) {
				$value = HMWP_Classes_Tools::getOption( $key );
				if ( is_scalar( $value ) || $value === null ) {
					$out[ $key ] = $value;
				}
			}
		}

		return array( 'settings' => $out );
	}

	public function getSecurityCheck() {
		$report = get_option( HMWP_SECURITY_CHECK );
		if ( ! is_array( $report ) || empty( $report ) ) {
			return array( 'scanned' => false, 'message' => 'No Security Check result yet. Run it in WP Ghost > Security Check.' );
		}

		$names = array();
		$check = HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_SecurityCheck' );
		if ( is_object( $check ) ) {
			foreach ( $check->getTasks() as $key => $task ) {
				$names[ $key ] = isset( $task['name'] ) ? wp_strip_all_tags( $task['name'] ) : $key;
			}
		}

		$passed = 0;
		$failed = array();
		foreach ( $report as $key => $row ) {
			if ( ! is_array( $row ) || ! array_key_exists( 'valid', $row ) ) {
				continue;
			}
			if ( $row['valid'] ) {
				$passed ++;
			} else {
				$failed[] = isset( $names[ $key ] ) ? $names[ $key ] : (string) $key;
			}
		}

		$time = get_option( HMWP_SECURITY_CHECK_TIME );

		return array(
			'scanned'        => true,
			'last_scan'      => ( is_array( $time ) && ! empty( $time['timestamp'] ) ) ? gmdate( 'c', (int) $time['timestamp'] ) : null,
			'checks_passed'  => $passed,
			'checks_failed'  => count( $failed ),
			'failed_checks'  => $failed,
		);
	}

	public function getThreats() {
		global $wpdb;

		$database = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Firewall_Database' );
		if ( ! is_object( $database ) ) {
			return array( 'available' => false );
		}

		$table = $database->tableName();
		$since = time() - 7 * DAY_IN_SECONDS;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array( 'available' => false );
		}

		$total   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE stamp >= %d", $since ) );
		$blocked = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE stamp >= %d AND blocked = 1", $since ) );
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT event, COUNT(*) AS hits FROM {$table} WHERE stamp >= %d GROUP BY event ORDER BY hits DESC LIMIT 10", $since ), ARRAY_A );
		// phpcs:enable

		$top = array();
		foreach ( (array) $rows as $row ) {
			$top[] = array( 'rule' => (string) $row['event'], 'requests' => (int) $row['hits'] );
		}

		return array(
			'available'       => true,
			'period_days'     => 7,
			'logged_requests' => $total,
			'blocked'         => $blocked,
			'top_rules'       => $top,
		);
	}

	/**
	 * Login and admin addresses. Only registered when the owner allows it. Never the Safe URL.
	 */
	public function getAccessAddresses() {
		$mode = HMWP_Classes_Tools::getOption( 'hmwp_mode' );
		if ( $mode === 'default' ) {
			return array( 'custom_paths' => false, 'login_address' => wp_login_url(), 'admin_address' => admin_url() );
		}

		return array(
			'custom_paths'  => true,
			'login_address' => site_url( HMWP_Classes_Tools::getOption( 'hmwp_login_url' ) ),
			'admin_address' => site_url( HMWP_Classes_Tools::getOption( 'hmwp_admin_url' ) . '/' ),
			'note'          => 'The Safe URL is not shared through AI assistants. Find it in WP Ghost > Advanced.',
		);
	}

}
