<?php
/**
 * WP-CLI Controller
 *
 * @file  The WP-CLI commands file
 * @package HMWP/Cli
 * @since 7.1.01
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

/**
 * Set up WP Ghost from the command line, on one site or many.
 *
 * Commands that write server rules need to know the web server. WP-CLI can't see it,
 * so add --server=apache, litespeed, nginx, caddy, lighttpd or iis.
 */
class HMWP_Controllers_Cli {

	/**
	 * Show the current mode, paths and protection.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or yaml. Default table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp status
	 *     wp hmwp status --format=json
	 */
	public function status( $args, $assoc_args ) {
		$modes = array( 'default' => 'Deactivated', 'lite' => 'Lite Mode', 'ninja' => 'Ghost Mode' );
		$mode  = HMWP_Classes_Tools::getOption( 'hmwp_mode' );
		$onoff = function ( $key ) {
			return HMWP_Classes_Tools::getOption( $key ) ? 'on' : 'off';
		};

		$rows = array(
			'version'     => HMWP_VERSION,
			'mode'        => isset( $modes[ $mode ] ) ? $modes[ $mode ] : $mode,
			'login_path'  => HMWP_Classes_Tools::getOption( 'hmwp_login_url' ),
			'admin_path'  => HMWP_Classes_Tools::getOption( 'hmwp_admin_url' ),
			'firewall'    => $onoff( 'hmwp_sqlinjection' ),
			'brute_force' => $onoff( 'hmwp_bruteforce' ),
			'2fa'         => $onoff( 'hmwp_2falogin' ),
			'host'        => HMWP_Classes_Tools::getHostName() ? HMWP_Classes_Tools::getHostName() : '-',
			'server_type' => HMWP_Classes_Tools::getOption( 'hmwp_server_type' ),
			'error'       => HMWP_Classes_Tools::getOption( 'error' ) ? 'yes: the last save did not finish' : 'no',
		);

		$items = array();
		foreach ( $rows as $name => $value ) {
			$items[] = array( 'setting' => $name, 'value' => (string) $value );
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		\WP_CLI\Utils\format_items( $format, $items, array( 'setting', 'value' ) );
	}

	/**
	 * Switch the level of security, the same way the Change Paths page does.
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : default or lite. Ghost Mode is in WP Ghost Premium.
	 *
	 * [--login=<path>]
	 * : Custom login path. Not for the default mode.
	 *
	 * [--admin=<path>]
	 * : Custom admin path. Not for the default mode.
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp mode lite --login=team-door --server=litespeed
	 *     wp hmwp mode default --server=apache
	 */
	public function mode( $args, $assoc_args ) {
		$modes = array( 'default' => 'default', 'lite' => 'lite' );
		$name  = strtolower( $args[0] );
		if ( ! isset( $modes[ $name ] ) ) {
			WP_CLI::error( 'Unknown mode. Use default or lite. Ghost Mode is in WP Ghost Premium.' );
		}

		$set = (array) HMWP_Classes_Tools::$default;
		if ( $name === 'lite' ) {
			$set = array_merge( $set, HMWP_Classes_Tools::$lite );
		}
		$set['hmwp_mode'] = $modes[ $name ];

		foreach ( array( 'login' => 'hmwp_login_url', 'admin' => 'hmwp_admin_url' ) as $flag => $key ) {
			if ( isset( $assoc_args[ $flag ] ) ) {
				if ( $name === 'default' ) {
					WP_CLI::error( "--$flag only works with lite." );
				}
				$set[ $key ] = $assoc_args[ $flag ];
			}
		}

		$this->apply( $set, $assoc_args );
		WP_CLI::success( 'Mode set to ' . $name . '. Login path: ' . HMWP_Classes_Tools::getOption( 'hmwp_login_url' ) );
	}

	/**
	 * Load one of the presets from the Change Paths page.
	 *
	 * ## OPTIONS
	 *
	 * <number>
	 * : 1 (Minimal, no config rewrites), 2 (Lite with firewall), 3 (Lite with firewall, brute force, logs, 2FA).
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp preset 2 --server=apache
	 */
	public function preset( $args, $assoc_args ) {
		/** @var HMWP_Models_Presets $presets */
		$presets = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Presets' );
		$number  = (int) $args[0];
		if ( ! array_key_exists( $number, $presets->getPresetsSelect() ) ) {
			WP_CLI::error( 'Unknown preset. Use ' . join( ', ', array_keys( $presets->getPresetsSelect() ) ) . '.' );
		}

		$this->apply( call_user_func( array( $presets, 'getPreset' . $number ) ), $assoc_args );
		WP_CLI::success( 'Preset ' . $number . ' loaded. Login path: ' . HMWP_Classes_Tools::getOption( 'hmwp_login_url' ) );
	}

	/**
	 * Change the custom login path. Needs Lite Mode.
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : The new login path.
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp login team-door --server=nginx
	 */
	public function login( $args, $assoc_args ) {
		if ( HMWP_Classes_Tools::getOption( 'hmwp_mode' ) === 'default' ) {
			WP_CLI::error( 'Paths are off. Run: wp hmwp mode lite --login=' . $args[0] );
		}

		$this->apply( array( 'hmwp_mode' => HMWP_Classes_Tools::getOption( 'hmwp_mode' ), 'hmwp_login_url' => $args[0] ), $assoc_args );
		WP_CLI::success( 'Login path: ' . HMWP_Classes_Tools::getOption( 'hmwp_login_url' ) );
	}

	/**
	 * Turn two-factor login on or off for the site.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on or off.
	 *
	 * [--method=<method>]
	 * : totp (authenticator app) or email.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp 2fa on --method=email
	 *
	 * @subcommand 2fa
	 */
	public function twofactor( $args, $assoc_args ) {
		$state = strtolower( $args[0] );
		if ( ! in_array( $state, array( 'on', 'off' ), true ) ) {
			WP_CLI::error( 'Use on or off.' );
		}

		if ( isset( $assoc_args['method'] ) ) {
			if ( ! in_array( $assoc_args['method'], array( 'totp', 'email' ), true ) ) {
				WP_CLI::error( 'Use --method=totp or --method=email.' );
			}
			HMWP_Classes_Tools::saveOptions( 'hmwp_2fa_totp', (int) ( $assoc_args['method'] === 'totp' ) );
			HMWP_Classes_Tools::saveOptions( 'hmwp_2fa_email', (int) ( $assoc_args['method'] === 'email' ) );
		}

		HMWP_Classes_Tools::saveOptions( 'hmwp_2falogin', (int) ( $state === 'on' ) );
		HMWP_Classes_Tools::saveOptionsBackup();
		WP_CLI::success( 'Two-factor login is ' . $state . '.' );
	}

	/**
	 * For hosting companies: protect a new site from the start, without changing its paths or server files.
	 *
	 * Turns on the firewall and the login limit inside WordPress and turns off the Weekly Email Summary.
	 * The login address stays the same. A site its owner already set up is left alone.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on or off. Off removes the host name and keeps the protection as it is.
	 *
	 * [--name=<name>]
	 * : Name of the hosting company, shown to the site owner. Needed for on.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp host on --name="Example Hosting"
	 *     wp hmwp host off
	 */
	public function host( $args, $assoc_args ) {
		$state = strtolower( $args[0] );
		if ( ! in_array( $state, array( 'on', 'off' ), true ) ) {
			WP_CLI::error( 'Use on or off.' );
		}

		if ( $state === 'off' ) {
			HMWP_Classes_Tools::saveOptions( 'hmwp_host', '' );
			WP_CLI::success( 'The host name is removed. The protection stays as it is.' );

			return;
		}

		$name = isset( $assoc_args['name'] ) && is_string( $assoc_args['name'] ) ? trim( sanitize_text_field( $assoc_args['name'] ) ) : '';
		if ( $name === '' || strlen( $name ) > 80 ) {
			WP_CLI::error( 'Add the name of the hosting company, up to 80 characters: --name="Example Hosting"' );
		}

		if ( is_multisite() ) {
			WP_CLI::error( 'Host mode is for single sites, not for a WordPress network.' );
		}

		// Never change what the owner chose. A token means the WP Ghost page was already opened
		if ( ! HMWP_Classes_Tools::getHostName() && ( HMWP_Classes_Tools::getOption( 'hmwp_token' ) || HMWP_Classes_Tools::getOption( 'api_token' ) || HMWP_Classes_Tools::getOption( 'hmwp_mode' ) !== 'default' ) ) {
			WP_CLI::warning( 'WP Ghost is already in use on this site. Nothing changed.' );

			return;
		}

		if ( HMWP_Classes_Tools::getHostName() ) {
			HMWP_Classes_Tools::saveOptions( 'hmwp_host', $name );
			WP_CLI::success( 'Host mode was already on. Only the name is saved.' );

			return;
		}

		HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Connect' );
		HMWP_Controllers_Connect::ensureLocalToken();
		foreach (
			array(
				'hmwp_host'                  => $name,
				'hmwp_sqlinjection'          => 1,
				'hmwp_sqlinjection_location' => 'onload',
				'hmwp_bruteforce'            => 1,
				'brute_max_timeout'          => 15 * MINUTE_IN_SECONDS,
				'brute_lockout_steps'        => 1,
				'hmwp_weekly_digest'         => 0,
			) as $key => $value
		) {
			HMWP_Classes_Tools::saveOptions( $key, $value );
		}
		HMWP_Classes_Tools::saveOptionsBackup();

		WP_CLI::success( 'Host mode is on: firewall and login limit are active, paths and server files are unchanged.' );
	}

	/**
	 * Save the settings to a file, in the same format as Backup/Restore.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Where to write the backup.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp export settings.txt
	 */
	public function export( $args, $assoc_args ) {
		$options = HMWP_Classes_Tools::getOptions();
		// The account token and the safe URL key belong to this site only
		unset( $options['hmwp_token'], $options['api_token'], $options['hmwp_disable_name'] );

		if ( ! is_dir( dirname( $args[0] ) ) || ! is_writable( dirname( $args[0] ) ) ) {
			WP_CLI::error( 'Could not write ' . $args[0] . ': the folder does not exist or is not writable.' );
		}

		// Only the owner of the file may read it, from the first byte
		$mask    = umask( 0077 );
		$written = file_put_contents( $args[0], base64_encode( wp_json_encode( $options ) ) ); //phpcs:ignore
		umask( $mask );
		if ( $written === false ) {
			WP_CLI::error( 'Could not write ' . $args[0] );
		}
		chmod( $args[0], 0600 ); //phpcs:ignore

		WP_CLI::success( 'Settings saved to ' . $args[0] . '. The file holds your custom paths and captcha keys: keep it private.' );
	}

	/**
	 * Load settings from a backup file. Use it to set up many sites the same way.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : A file from "wp hmwp export" or from Backup/Restore.
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp import settings.txt --server=litespeed
	 */
	public function import( $args, $assoc_args ) {
		if ( ! is_readable( $args[0] ) ) {
			WP_CLI::error( 'Cannot read ' . $args[0] );
		}

		$content = (string) file_get_contents( $args[0] ); //phpcs:ignore
		$decoded = base64_decode( $content, true ); //phpcs:ignore
		$options = json_decode( $decoded !== false ? $decoded : $content, true );
		if ( ! is_array( $options ) || ! isset( $options['hmwp_ver'] ) ) {
			WP_CLI::error( 'This file is not a WP Ghost settings backup.' );
		}

		$this->useServer( $assoc_args );
		$previous = HMWP_Classes_Tools::getOptions();
		HMWP_Classes_Error::clearErrors();
		unset( $options['hmwp_disable_name'] );

		/** @var HMWP_Controllers_Settings $controller */
		$controller = HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Settings' );
		$skipped    = $controller->restoreOptions( $options );

		// The plugin and theme names in the backup belong to the other site
		if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_plugins' ) ) {
			HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->hidePluginNames();
		}
		if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_themes' ) ) {
			HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->hideThemeNames();
		}
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Settings' )->saveRules();

		$this->finish( $previous );

		if ( $skipped ) {
			WP_CLI::warning( 'Left as they were, not valid for this site: ' . join( ', ', $skipped ) );
		}
		if ( ! empty( $options['brute_use_turnstile'] ) || ! empty( $options['brute_use_captcha'] ) || ! empty( $options['brute_use_captcha_v3'] ) || ! empty( $options['brute_use_google'] ) ) {
			WP_CLI::warning( 'Captcha keys were imported. Add this site\'s domain to the key in Cloudflare or Google, or the login will fail. To go back to the math check: wp hmwp recover' );
		}
		WP_CLI::success( 'Settings loaded. Login path: ' . HMWP_Classes_Tools::getOption( 'hmwp_login_url' ) );
	}

	/**
	 * Write the server rules again.
	 *
	 * ## OPTIONS
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp rules --server=litespeed
	 */
	public function rules( $args, $assoc_args ) {
		$this->useServer( $assoc_args );
		$previous = HMWP_Classes_Tools::getOptions();
		HMWP_Classes_Error::clearErrors();
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Settings' )->saveRules();
		$this->finish( $previous );
		WP_CLI::success( 'Server rules written.' );
	}

	/**
	 * Get back in: default paths, WP Ghost rules removed, blocked IPs cleared, math captcha.
	 *
	 * ## OPTIONS
	 *
	 * [--server=<server>]
	 * : apache, litespeed, nginx, caddy, lighttpd or iis.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hmwp recover --server=apache
	 */
	public function recover( $args, $assoc_args ) {
		$set              = (array) HMWP_Classes_Tools::$default;
		$set['hmwp_mode'] = 'default';

		$this->apply( $set, $assoc_args );
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Bruteforce_Database' )->clearBlockedIPs();
		// Wrong captcha keys can close the login too: go back to the math check
		foreach ( array( 'brute_use_math' => 1, 'brute_use_turnstile' => 0, 'brute_use_google' => 0, 'brute_use_captcha' => 0, 'brute_use_captcha_v3' => 0 ) as $key => $value ) {
			HMWP_Classes_Tools::saveOptions( $key, $value );
		}
		HMWP_Classes_Tools::saveOptionsBackup();
		delete_transient( 'hmwp_disable' );

		WP_CLI::success( 'Default paths are back and blocked IPs are cleared. Log in at wp-login.php.' );
		if ( HMWP_Classes_Tools::getOption( 'hmwp_2falogin' ) ) {
			WP_CLI::log( 'Two-factor login is still on. To turn it off: wp hmwp 2fa off' );
		}
	}

	/**
	 * Save path settings through the same checks as the Change Paths page.
	 *
	 * @param array $set        Settings to save.
	 * @param array $assoc_args Command flags.
	 */
	private function apply( $set, $assoc_args ) {
		$this->useServer( $assoc_args );

		/** @var HMWP_Models_Settings $settings */
		$settings = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Settings' );
		$previous = HMWP_Classes_Tools::getOptions();

		// The form always sends these three: keep the current value unless this command sets it
		foreach ( array( 'hmwp_lostpassword_url', 'hmwp_register_url', 'hmwp_logout_url' ) as $key ) {
			if ( ! isset( $set[ $key ] ) ) {
				$set[ $key ] = (string) HMWP_Classes_Tools::getOption( $key );
			}
		}

		$set = array_filter( $set, 'is_scalar' );

		// Check the paths before anything is saved
		HMWP_Classes_Error::clearErrors();
		if ( isset( $set['hmwp_mode'] ) && $set['hmwp_mode'] !== 'default' ) {
			$seen = array();
			foreach ( $settings->getValidateKeys() as $key ) {
				$value = isset( $set[ $key ] ) ? (string) $set[ $key ] : (string) HMWP_Classes_Tools::getOption( $key );
				if ( isset( $set[ $key ] ) && $value !== '' && $value !== (string) HMWP_Classes_Tools::getDefault( $key ) ) {
					// WordPress's own names stay with WordPress
					foreach ( $settings->getValidateKeys() as $other ) {
						if ( $other !== $key && strcasecmp( $value, (string) HMWP_Classes_Tools::getDefault( $other ) ) === 0 ) {
							WP_CLI::error( 'WordPress already uses this name: ' . $value );
						}
					}
					if ( ! preg_match( '/^[a-z0-9\-_\/.]+$/i', $value ) || ! $settings->checkValidName( $key, $value ) || ! $settings->checkValidPath( $key, $value ) || ! $settings->checkWeakName( $key, $value ) ) {
						WP_CLI::error( $this->errorText( 'Not a usable path: ' . $value ) );
					}
				}
				if ( $value !== '' && ! in_array( $key, array( 'hmwp_themes_style', 'hmwp_wp-comments-post' ), true ) ) {
					if ( isset( $seen[ strtolower( $value ) ] ) ) {
						WP_CLI::error( 'Two paths use the same name: ' . $value );
					}
					$seen[ strtolower( $value ) ] = true;
				}
			}
		}

		// The save reads its values from the request, like the form post it comes from
		$post  = $_POST; //phpcs:ignore WordPress.Security.NonceVerification
		$_POST = $set;
		$settings->savePermalinks( $set );
		$_POST = $post;

		$this->finish( $previous );
	}

	/**
	 * Apply the saved settings, or put the previous ones back when something failed.
	 *
	 * @param array $previous Settings before the command.
	 */
	private function finish( $previous ) {
		/** @var HMWP_Models_Settings $settings */
		$settings = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Settings' );

		if ( ! HMWP_Classes_Error::isError() && ! HMWP_Classes_Tools::getOption( 'error' ) ) {
			$settings->applyPermalinksChanged( true, false );
		}

		if ( HMWP_Classes_Error::isError() || HMWP_Classes_Tools::getOption( 'error' ) ) {
			$message = $this->errorText( 'The server rules could not be written.' );

			// Put the old settings back and write their rules again, if the config file allows it
			HMWP_Classes_Tools::$options = $previous;
			HMWP_Classes_Tools::saveOptions();
			HMWP_Classes_Error::clearErrors();
			if ( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->isConfigWritable() ) {
				$settings->saveRules();
				$settings->applyPermalinksChanged( true, false );
			}
			// The failed attempt must not leave its flags behind
			HMWP_Classes_Tools::$options = $previous;
			HMWP_Classes_Tools::saveOptions();

			if ( HMWP_Classes_Tools::isIIS() || HMWP_Classes_Tools::isWpengine() ) {
				$message .= "\nOn IIS and WP Engine some rules are added by hand: make this change in the dashboard.";
			}

			WP_CLI::error( $message . "\nNothing was changed." );
		}

		// The same as confirming the paths in the dashboard
		foreach ( array( 'error', 'logout', 'test_frontend' ) as $key ) {
			HMWP_Classes_Tools::saveOptions( $key, false );
		}
		// Page caches keep the old paths. This also empties file_mappings
		HMWP_Classes_Tools::emptyCache();
		HMWP_Classes_Tools::saveOptionsBackup();

		if ( HMWP_Classes_Tools::isNginx() && HMWP_Classes_Tools::getOption( 'hmwp_mode' ) !== 'default' ) {
			$file = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getConfFile();
			WP_CLI::warning( 'Nginx: add "include ' . $file . ';" to the server block once, then reload Nginx to apply the rules.' );
		}

		if ( ( HMWP_Classes_Tools::isCaddy() || HMWP_Classes_Tools::isLighttpd() ) && HMWP_Classes_Tools::getOption( 'hmwp_mode' ) !== 'default' ) {
			$file = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getConfFile();
			WP_CLI::warning( HMWP_Classes_Tools::isCaddy() ? 'Caddy: add "import ' . $file . '*" to the site block once, above php_fastcgi, then reload Caddy to apply the rules.' : 'Lighttpd: add \'include "' . $file . '*"\' to lighttpd.conf once, then restart Lighttpd to apply the rules.' );
		}
	}

	/**
	 * Tell WordPress and WP Ghost which web server runs the site, for this command only.
	 *
	 * @param array $assoc_args Command flags.
	 */
	private function useServer( $assoc_args ) {
		global $is_apache, $is_nginx, $is_IIS, $is_iis7;

		$names = array( 'apache' => 'Apache', 'litespeed' => 'LiteSpeed', 'nginx' => 'nginx', 'iis' => 'Microsoft-IIS/10', 'caddy' => 'Caddy', 'lighttpd' => 'lighttpd' );

		if ( isset( $assoc_args['server'] ) ) {
			$server = strtolower( $assoc_args['server'] );
			if ( ! isset( $names[ $server ] ) ) {
				WP_CLI::error( 'Use --server=apache, litespeed, nginx, caddy, lighttpd or iis.' );
			}

			$_SERVER['SERVER_SOFTWARE'] = $names[ $server ];
			$is_apache                  = in_array( $server, array( 'apache', 'litespeed' ), true );
			$is_nginx                   = ( $server === 'nginx' );
			$is_IIS                     = ( $server === 'iis' );
			$is_iis7                    = ( $server === 'iis' );
		} elseif ( empty( $_SERVER['SERVER_SOFTWARE'] ) && HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) === 'auto' && ! defined( 'HMWP_SERVER_TYPE' ) ) {
			WP_CLI::error( 'WP-CLI can\'t see which web server this site runs. Add --server=apache, litespeed, nginx, caddy, lighttpd or iis.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		// The rules model may already be loaded for the unknown server: point it at the right file
		/** @var HMWP_Models_Rules $rules */
		$rules = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' );
		$root  = HMWP_Classes_Tools::getRootPath();
		if ( HMWP_Classes_Tools::isIncludeServer() ) {
			$rules->config_file = $root . 'hidemywp.conf';
		} elseif ( HMWP_Classes_Tools::isIIS() ) {
			$rules->config_file = $root . 'web.config';
		} elseif ( HMWP_Classes_Tools::isApache() || HMWP_Classes_Tools::isLitespeed() ) {
			$rules->config_file = $root . '.htaccess';
		}
	}

	/**
	 * The plugin's own error messages as plain text.
	 *
	 * @param string $fallback Used when there is no message.
	 *
	 * @return string
	 */
	private function errorText( $fallback ) {
		$text = array();
		foreach ( HMWP_Classes_Error::getErrors() as $error ) {
			if ( $error['type'] !== 'success' ) {
				// Leave out the long block of rules shown in the dashboard
				$parts  = explode( '<pre', $error['text'] );
				$text[] = rtrim( trim( html_entity_decode( wp_strip_all_tags( $parts[0] ), ENT_QUOTES ) ), ':' );
			}
		}

		return $text ? join( "\n", $text ) : $fallback;
	}
}
