<?php
/**
 * Features Model
 * What the Overview says about each feature
 *
 * @file The Features Model file
 * @package HMWP/FeaturesModel
 */
defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Features {

	/**
	 * @var array|null The last Security Check, null when it is missing or older than the last saved settings
	 */
	protected $report = null;

	/**
	 * @var array The rows of the feature that is read now
	 */
	protected $rows = array();

	/**
	 * @var array|false The link that replaces "see feature": text and URL
	 */
	protected $link = false;

	/**
	 * Add the status rows to the active features
	 *
	 * @param array $features
	 *
	 * @return array
	 */
	public function addStatus( $features ) {
		$check  = HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_SecurityCheck' );
		$report = $check->initSecurity();
		if ( is_array( $report ) && get_option( HMWP_SECURITY_CHECK_TIME ) ) {
			$this->report = $report;
		}

		foreach ( $features as &$feature ) {
			$this->rows = array();
			$this->link = false;
			// Premium features have no switch in the free version
			if ( isset( $feature['free'] ) && ! $feature['free'] ) {
				$feature['active'] = false;
			}
			$name       = isset( $feature['id'] ) ? $feature['id'] : ( ! empty( $feature['option'] ) ? $feature['option'] : '' );

			if ( ! empty( $feature['active'] ) && ( ! isset( $feature['show'] ) || $feature['show'] ) ) {
				try {
					$this->read( $name );
				} catch ( Exception $e ) {
					$this->rows = array();
				}
			}

			$feature['status']    = $this->rows; // The description shows when there is nothing to report
			$feature['attention'] = in_array( 'warn', array_column( $feature['status'], 0 ), true );
			$feature['fix']       = $this->link;
		}

		return $features;
	}

	/**
	 * Add a row
	 *
	 * @param string $state ok|warn|info
	 * @param string $text
	 *
	 * @return void
	 */
	protected function add( $state, $text ) {
		$this->rows[] = array( $state, $text );
	}

	/**
	 * Add a row from the last Security Check. No row when the task was not checked or is ignored.
	 *
	 * @param string|array $tasks All of them have to pass
	 * @param string $good
	 * @param string $bad
	 *
	 * @return void
	 */
	protected function check( $tasks, $good, $bad ) {
		$valid = null;
		foreach ( (array) $tasks as $task ) {
			if ( isset( $this->report[ $task ]['valid'] ) ) {
				$valid = ( null === $valid ? true : $valid ) && $this->report[ $task ]['valid'];
			}
		}
		if ( null !== $valid ) {
			$this->add( $valid ? 'ok' : 'warn', $valid ? $good : $bad );
			if ( ! $valid && ! $this->link ) {
				$this->link = array( esc_html__( 'fix it', 'hide-my-wp' ), HMWP_Classes_Tools::getSettingsUrl( 'hmwp_securitycheck', true ) );
			}
		}
	}

	/**
	 * How many entries a mapping option has
	 *
	 * @param string $option
	 *
	 * @return int
	 */
	protected function countMapping( $option ) {
		$list = json_decode( (string) HMWP_Classes_Tools::getOption( $option ), true );
		$list = is_array( $list ) && isset( $list['from'] ) ? $list['from'] : $list;

		return is_array( $list ) ? count( array_filter( $list ) ) : 0;
	}

	/**
	 * Read what is known about one feature
	 *
	 * @param string $name
	 *
	 * @return void
	 * @throws Exception
	 */
	protected function read( $name ) {

		switch ( $name ) {
			case 'paths':
				$this->add( 'ok', 'lite' === HMWP_Classes_Tools::getOption( 'hmwp_mode' ) ? esc_html__( 'Lite Mode is on', 'hide-my-wp' ) : esc_html__( 'Ghost Mode is on', 'hide-my-wp' ) );
				$this->check( 'checkOldLogin', esc_html__( 'wp-login.php is closed to visitors', 'hide-my-wp' ), esc_html__( 'wp-login.php opens for visitors', 'hide-my-wp' ) );
				$this->check( array( 'checkUsersById', 'checkUsersEnumeration' ), esc_html__( "User names can't be listed", 'hide-my-wp' ), esc_html__( 'User names can be listed', 'hide-my-wp' ) );
				break;

			case 'hmwp_hide_oldpaths':
				$this->check( 'checkOldPaths', esc_html__( 'Old paths are closed', 'hide-my-wp' ), esc_html__( 'Old paths still open', 'hide-my-wp' ) );
				$this->check( 'checkCommonPaths', esc_html__( 'Old paths are not in the page source', 'hide-my-wp' ), esc_html__( 'Old paths are in the page source', 'hide-my-wp' ) );
				$this->check( 'checkVersionDisplayed', esc_html__( 'Version numbers are hidden', 'hide-my-wp' ), esc_html__( 'Version numbers are visible', 'hide-my-wp' ) );
				$this->check( 'checkXmlrpc', esc_html__( 'XML-RPC is closed', 'hide-my-wp' ), esc_html__( 'XML-RPC is open', 'hide-my-wp' ) );
				break;

			case 'hmwp_hide_commonfiles':
				$this->check( 'checkConfig', esc_html__( 'wp-config.php is closed', 'hide-my-wp' ), esc_html__( 'wp-config.php can be reached', 'hide-my-wp' ) );
				$this->check( 'checkReadme', esc_html__( 'readme.html is closed', 'hide-my-wp' ), esc_html__( 'readme.html can be read', 'hide-my-wp' ) );
				$this->check( 'checkInstall', esc_html__( 'install.php is closed', 'hide-my-wp' ), esc_html__( 'install.php can be reached', 'hide-my-wp' ) );
				$this->check( 'checkUploadsBrowsable', esc_html__( "The uploads folder can't be listed", 'hide-my-wp' ), esc_html__( 'The uploads folder can be listed', 'hide-my-wp' ) );
				break;

			case 'malware':
				$row   = HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_SecurityCheck' )->checkMalwareScan();
				$state = in_array( $row['state'], array( 'running', 'partly' ), true ) ? 'info' : ( $row['valid'] ? 'ok' : 'warn' );
				$this->add( $state, $row['value'] );
				if ( 'warn' === $state || 'partly' === $row['state'] ) {
					$this->link = array( in_array( $row['state'], array( 'never', 'old' ), true ) ? esc_html__( 'scan now', 'hide-my-wp' ) : esc_html__( 'see the results', 'hide-my-wp' ), HMWP_Classes_Tools::getSettingsUrl( 'hmwp_malwarescan', true ) );
				}
				break;

			case 'hmwp_2falogin':
				$this->readTwofactor();
				break;

			case 'hmwp_bruteforce':
				$this->readBruteforce();
				break;

			case 'hmwp_bruteforce_woocommerce':
				$this->add( 'ok', esc_html__( 'Protects the My Account login', 'hide-my-wp' ) );
				break;

			case 'hmwp_sqlinjection':
				$levels = array( 1 => esc_html__( 'Minimal', 'hide-my-wp' ), 2 => esc_html__( 'Medium', 'hide-my-wp' ), 3 => esc_html__( '7G Firewall', 'hide-my-wp' ), 4 => esc_html__( '8G Firewall', 'hide-my-wp' ), 5 => esc_html__( '2026 Ghost Firewall', 'hide-my-wp' ) );
				$level  = (int) HMWP_Classes_Tools::getOption( 'hmwp_sqlinjection_level' );
				$this->add( 'ok', isset( $levels[ $level ] ) ? $levels[ $level ] : esc_html__( 'On', 'hide-my-wp' ) );
				if ( HMWP_Classes_Tools::getOption( 'hmwp_threats_log' ) ) {
					$stats = HMWP_Classes_ObjController::getClass( 'HMWP_Models_ThreatsLog' )->getThreatStatsByDay( 7 );
					if ( isset( $stats['blocked'] ) ) {
						/* translators: 1: Number of threats. */
						$this->add( 'ok', esc_html( sprintf( __( 'Threats stopped in 7 days: %1$s', 'hide-my-wp' ), number_format_i18n( (int) array_sum( $stats['blocked'] ) ) ) ) );
					}
				}
				break;

			case 'hmwp_geoblock':
				$list  = json_decode( (string) ( is_string( HMWP_Classes_Tools::getOption( 'hmwp_geoblock_countries' ) ) ? HMWP_Classes_Tools::getOption( 'hmwp_geoblock_countries' ) : '' ), true );
				$count = is_array( $list ) ? count( $list ) : 0;
				/* translators: 1: Number of countries. */
				$this->add( $count ? 'ok' : 'info', $count ? esc_html( sprintf( __( 'Countries selected: %1$s', 'hide-my-wp' ), number_format_i18n( $count ) ) ) : esc_html__( 'No country selected yet', 'hide-my-wp' ) );
				break;

			case 'hmwp_templogin':
				// On networks this would read every site
				if ( ! is_multisite() ) {
					$count = count( (array) HMWP_Classes_ObjController::getClass( 'HMWP_Models_Templogin' )->getTempUsers() );
					/* translators: 1: Number of temporary logins. */
					$this->add( 'ok', esc_html( sprintf( __( 'Temporary logins: %1$s', 'hide-my-wp' ), number_format_i18n( $count ) ) ) );
				}
				break;

			case 'hmwp_wpcli':
				$this->add( 'ok', esc_html__( 'The wp hmwp commands work', 'hide-my-wp' ) );
				break;

			case 'hmwp_login_page':
				$this->add( 'ok', HMWP_Classes_Tools::getOption( 'hmwp_login_page_logo' ) ? esc_html__( 'Your logo is on the login page', 'hide-my-wp' ) : esc_html__( 'Your colors are on the login page', 'hide-my-wp' ) );
				break;

			case 'hmwp_mapping_text_show':
			case 'hmwp_mapping_url_show':
			case 'hmwp_mapping_cdn_show':
				$options = array( 'hmwp_mapping_text_show' => 'hmwp_text_mapping', 'hmwp_mapping_url_show' => 'hmwp_url_mapping', 'hmwp_mapping_cdn_show' => 'hmwp_cdn_urls' );
				$count   = $this->countMapping( $options[ $name ] );
				/* translators: 1: Number of entries in the list. */
				$this->add( $count ? 'ok' : 'info', $count ? esc_html( sprintf( __( 'In your list: %1$s', 'hide-my-wp' ), number_format_i18n( $count ) ) ) : esc_html__( 'Your list is empty', 'hide-my-wp' ) );
				break;

			case 'hmwp_threats_log':
				/* translators: 1: Number of days. */
				$this->add( 'ok', esc_html( sprintf( __( 'Keeps the last %1$s days', 'hide-my-wp' ), max( 7, (int) HMWP_Classes_Tools::getOption( 'hmwp_threats_log_retention' ) ) ) ) );
				break;

			case 'hmwp_security_header':
				$this->check( 'checkSecurityHeaders', esc_html__( 'The headers reach the browser', 'hide-my-wp' ), esc_html__( "The headers don't reach the browser", 'hide-my-wp' ) );
				break;

			case 'hmwp_hide_in_feed':
				$this->add( 'ok', esc_html__( 'Paths are changed in the feed', 'hide-my-wp' ) );
				break;

			case 'hmwp_hide_in_sitemap':
				$this->add( 'ok', esc_html__( 'Paths are changed in the sitemap', 'hide-my-wp' ) );
				break;

			case 'hmwp_robots':
				$this->add( 'ok', esc_html__( 'WordPress paths are not in robots.txt', 'hide-my-wp' ) );
				break;
		}
	}

	/**
	 * Two factor: the methods and the administrators without it
	 *
	 * @return void
	 * @throws Exception
	 */
	protected function readTwofactor() {
		$methods = array_filter( array(
			HMWP_Classes_Tools::getOption( 'hmwp_2fa_totp' ) ? esc_html__( '2FA Code', 'hide-my-wp' ) : '',
			HMWP_Classes_Tools::getOption( 'hmwp_2fa_email' ) ? esc_html__( 'Email Code', 'hide-my-wp' ) : '',
			HMWP_Classes_Tools::getOption( 'hmwp_2fa_passkey' ) ? esc_html__( 'Passkey', 'hide-my-wp' ) : '',
		) );
		if ( ! $methods ) {
			$this->add( 'warn', esc_html__( 'No method is on', 'hide-my-wp' ) );

			return;
		}
		$this->add( 'ok', implode( ', ', $methods ) );

		$admins = get_users( array( 'role' => 'administrator', 'number' => 21 ) );
		if ( ! $admins || count( $admins ) > 20 ) {
			return;
		}
		$model   = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Twofactor' );
		$without = 0;
		foreach ( $admins as $admin ) {
			$without += $model->hasConfiguredTwoFactor( $admin ) ? 0 : 1;
		}
		if ( $without ) {
			/* translators: 1: Number of administrators without 2FA, 2: Number of administrators. */
			$this->add( 'warn', esc_html( sprintf( __( 'Administrators without 2FA: %1$s of %2$s', 'hide-my-wp' ), number_format_i18n( $without ), number_format_i18n( count( $admins ) ) ) ) );
		} else {
			$this->add( 'ok', esc_html__( 'All administrators use it', 'hide-my-wp' ) );
		}
	}

	/**
	 * Brute force: the check on the login page, the user names and the blocked addresses
	 *
	 * @return void
	 * @throws Exception
	 */
	protected function readBruteforce() {
		$keys = array();
		if ( HMWP_Classes_Tools::getOption( 'brute_use_turnstile' ) ) {
			$name = 'Cloudflare Turnstile';
			$keys = array( 'brute_turnstile_site_key', 'brute_turnstile_secret_key' );
		} elseif ( HMWP_Classes_Tools::getOption( 'brute_use_captcha_v3' ) ) {
			$name = 'Google reCAPTCHA V3';
			$keys = array( 'brute_captcha_site_key_v3', 'brute_captcha_secret_key_v3' );
		} elseif ( HMWP_Classes_Tools::getOption( 'brute_use_captcha' ) ) {
			$name = 'Google reCAPTCHA V2';
			$keys = array( 'brute_captcha_site_key', 'brute_captcha_secret_key' );
		} elseif ( HMWP_Classes_Tools::getOption( 'brute_use_google' ) ) {
			$name = 'Google reCAPTCHA';
		} else {
			$name = esc_html__( 'Math reCAPTCHA', 'hide-my-wp' );
		}

		$missing = false;
		foreach ( $keys as $key ) {
			$missing = $missing || '' === trim( (string) HMWP_Classes_Tools::getOption( $key ) );
		}
		/* translators: 1: Name of the captcha service. */
		$this->add( $missing ? 'warn' : 'ok', $missing ? esc_html( sprintf( __( '%1$s has no keys yet', 'hide-my-wp' ), $name ) ) : esc_html( $name ) );
		$this->check( 'checkAdminUsers', esc_html__( 'No user is named admin', 'hide-my-wp' ), esc_html__( 'A user is named admin', 'hide-my-wp' ) );

		$count = count( (array) HMWP_Classes_ObjController::getClass( 'HMWP_Models_Bruteforce_Database' )->getBlockedIps() );
		/* translators: 1: Number of IP addresses. */
		$this->add( 'ok', esc_html( sprintf( __( 'IPs blocked now: %1$s', 'hide-my-wp' ), number_format_i18n( $count ) ) ) );
	}

	/**
	 * The names of the active plugins and themes WP Ghost has compatibility settings for
	 *
	 * @return array
	 */
	public function getCompatiblePlugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$names     = array();
		$installed = get_plugins();
		foreach ( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Compatibility' )->getSupportedPlugins() as $plugin ) {
			if ( isset( $installed[ $plugin ] ) && HMWP_Classes_Tools::isPluginActive( $plugin ) ) {
				// Without the slogan some plugins add to their name
				$names[] = trim( preg_replace( '/\s+[-\x{2013}|:]\s.*$/u', '', wp_strip_all_tags( $installed[ $plugin ]['Name'] ) ) );
			}
		}
		if ( HMWP_Classes_Tools::isThemeActive( 'Bricks' ) ) {
			$names[] = 'Bricks';
		}
		$names = array_unique( $names );
		natcasesort( $names );

		return $names;
	}
}
