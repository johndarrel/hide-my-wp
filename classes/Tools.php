<?php
/**
 * Handles the parameters and URLs
 *
 * @file The Tools file
 * @package HMWP/Tools
 * @since 4.0.0
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Classes_Tools {

	/**
	 * Saved options in database.
	 *
	 * @var array
	 */
	public static $init = array(), $default = array(), $lite = array(), $ninja = array();
	/**
	 * Configuration settings for the application.
	 *
	 * @var array
	 */
	public static $options = array();
	/**
	 * Stores debugging information and configurations.
	 *
	 * @var array
	 */
	public static $debug = array();
	/**
	 * List of active plugins in the system.
	 *
	 * @var array
	 */
	public static $active_plugins;
	/**
	 * Represents the role of the current user.
	 *
	 * @var string
	 */
	static $current_user_role = 'default';

	/**
	 * Plugin constructor to initialize options, load multilanguage support, and handle admin-specific tasks.
	 *
	 * @return void
	 */
	public function __construct() {
		// Get the plugin options from database
		self::$options = self::getOptions();

		// Load multilanguage
		add_action( "init", array( $this, 'loadMultilanguage' ) );

		// Download the GeoIP Database in the background
		add_action( 'hmwp_geoip_download_event', function () {
			HMWP_Classes_ObjController::getClass( 'HMWP_Models_Geoip_GeoLocator' )->downloadDatabase();
		} );

		// After a plugin update, the database is downloaded by WP-Cron
		if ( get_transient( 'hmwp_geoip_download' ) ) {
			add_action( 'init', function () {
				delete_transient( 'hmwp_geoip_download' );
				HMWP_Classes_ObjController::getClass( 'HMWP_Models_Geoip_GeoLocator' )->scheduleDownload();
			} );
		}

		// If it's admin panel
		if ( is_admin() || is_network_admin() ) {

			// Check the Plugin database update
			self::updateDatabase();

			// Add setting link in plugin
			// Warn that deactivating resets the settings and custom paths
			add_action( 'admin_footer-plugins.php', array( $this, 'hookDeactivateWarning' ) );

			add_filter( 'plugin_action_links_' . HMWP_BASENAME, array( $this, 'hookActionlink' ) );
			add_filter( 'network_admin_plugin_action_links_' . HMWP_BASENAME, array( $this, 'hookActionlink' ) );

			// Check plugin license
			add_action( 'request_metadata_http_result', array( $this, 'checkLicenseOnUpdate' ) );
		}

		// Add the required options for the remote calls
		add_filter( 'puc_request_info_options-hide-my-wp', array( $this, 'add_remote_options' ) );
		add_filter( 'hmwp_wpcall_options', array( $this, 'add_remote_options' ), 10, 2 );

	}

	/**
	 * Load the Options from user option table in DB
	 *
	 * @param  bool  $safe
	 *
	 * @return array
	 */
	public static function getOptions( $safe = false ) {
		// Set key metadata based on safe parameter.
		$keymeta = $safe ? HMWP_OPTION_SAFE : HMWP_OPTION;

		// Parse the site URL and plugin/content paths.
		$parsed_home = wp_parse_url( site_url(), PHP_URL_PATH );
		$homepath = $parsed_home ? ltrim( $parsed_home, '/' ) : '';
		$pluginurl  = ltrim( wp_parse_url( plugins_url(), PHP_URL_PATH ), '/' );
		$contenturl = ltrim( wp_parse_url( content_url(), PHP_URL_PATH ), '/' );

		// Get relative paths for plugin and content URLs.
		$plugin_relative_url   = trim( preg_replace( '/' . str_replace( '/', '\/', $homepath ) . '/', '', $pluginurl, 1 ), '/' );
		$content_relative_url  = trim( preg_replace( '/' . str_replace( '/', '\/', $homepath ) . '/', '', $contenturl, 1 ), '/' );
		$includes_relative_url = WPINC;

		// Set default options.
		self::$init = array(
			'hmwp_ver'                       => 0,
			//--
			'api_token'                      => false,
			'hmwp_token'                     => false,
			'hmwp_account'                   => '', //masked email of the connected account
			'hmwp_connect_banner'            => 0,
			// Name of the hosting company that installed the plugin, set by: wp hmwp host on
			'hmwp_host'                      => '',
			//--
			'hmwp_valid'                     => 1,
			'hmwp_expires'                   => 0,
			'hmwp_disable_name'              => HMWP_Classes_Tools::generateRandomString( 32 ),
			//--
			'hmwp_plugin_name'               => _HMWP_PLUGIN_FULL_NAME_,
			'hmwp_plugin_menu'               => _HMWP_PLUGIN_FULL_NAME_,
			'hmwp_plugin_logo'               => false,
			'hmwp_plugin_icon'               => 'dashicons-shield-alt',
			'hmwp_plugin_website'            => 'https://wpghost.com',
			'hmwp_plugin_account_show'       => 1,
			//--
			'logout'                         => 0,
			'error'                          => 0,
			'file_mappings'                  => array(),
			'test_frontend'                  => 0,
			'changes'                        => 0,
			'admin_notice'                   => array(),
			'prevent_slow_loading'           => 1,
			'hmwp_rewrites_in_wp_rules'      => 0,
			'hmwp_server_type'               => 'auto',
			'hmwp_locale'                    => 1,
			//--
			'hmwp_loading_hook'              => array( 'normal' ), //load when the other plugins are initialized
			'hmwp_firstload'                 => 0, //load the plugin as Must Use Plugin
			'hmwp_priorityload'              => 0, //load the plugin on plugin start
			'hmwp_laterload'                 => 0, //load the plugin on template redirect
			//--
			'hmwp_fix_relative'              => 1,
			'hmwp_remove_third_hooks'        => 0,
			'hmwp_activity_log'              => 0,
			'hmwp_weekly_digest'             => 1,
			'hmwp_rules_alert'               => 1,
			'hmwp_widget_roles'              => array(),
			'hmwp_password_leaked'           => 0,
			'hmwp_password_strong'           => 0,
			'hmwp_password_roles'            => array(),
			'hmwp_notification_email'       => '',
			'hmwp_activity_log_cloud'        => 0,
			'hmwp_activity_log_roles'        => array(),
			'hmwp_email_address'             => '',

			//-- Security Threats Log
			'hmwp_threats_log'               => 1,
			'hmwp_threats_log_retention'     => 7,
			'hmwp_threats_log_version'       => 0,
			'hmwp_threats_auto'              => 0,
			'hmwp_threats_auto_tries'        => 5,
			'hmwp_threats_auto_type'         => 'ip',
			'hmwp_threats_auto_interval'     => 60,
			'hmwp_threats_auto_timeout'      => 3600,
			'hmwp_threats_total'             => 0,

			//-- Firewall
			'whitelist_ip'                   => array(),
			'whitelist_level'                => 1,
			'whitelist_urls'                 => array(),
			'whitelist_rules'                => array(),
			'banlist_ip'                     => array(),
			'banlist_hostname'               => array(),
			'banlist_user_agent'             => array(),
			'banlist_referrer'               => array(),
			'block_ai_bots'                  => 0,
			'hmwp_bot_throttle'              => 0,
			'hmwp_bot_throttle_limit'        => 5,
			'hmwp_bot_throttle_retry'        => 120,

			//-- Brute Force
			'hmwp_bruteforce'                => 0,
			'hmwp_bruteforce_login'          => 1,
			'hmwp_bruteforce_register'       => 0,
			'hmwp_bruteforce_lostpassword'   => 0,
			'hmwp_bruteforce_woocommerce'    => 0,
			'hmwp_brute_checkout'            => 0,
			'hmwp_bruteforce_comments'       => 0,
			'hmwp_bruteforce_username'       => 0,
			'hmwp_brute_message'             => false,
			'hmwp_hide_classes'              => wp_json_encode( array() ),
			'trusted_ip_header'              => '',

			//Temporary Login
			'hmwp_wpcli'                     => 1,
			'hmwp_ai_abilities'              => 0, // read-only abilities for AI assistants (WordPress 6.9+)
			'hmwp_ai_abilities_paths'        => 0, // also share the login and admin addresses
			'hmwp_templogin'                 => 0,
			'hmwp_templogin_role'            => 'administrator',
			'hmwp_templogin_redirect'        => false,
			'hmwp_templogin_delete_uninstal' => false,

			//Geoblock Login
			'hmwp_geoblock'                  => 1,
			'hmwp_geoblock_countries'        => array(),
			'hmwp_geoblock_urls'             => array(),

			//Unique Login
			'hmwp_uniquelogin'               => 0,
			'hmwp_uniquelogin_timeout'       => 3600,
			'hmwp_uniquelogin_woocommerce'   => 0,
			'hmwp_uniquelogin_title'         => false,
			'hmwp_uniquelogin_email_subject' => false,
			'hmwp_uniquelogin_email_message' => false,

			// Login Page Customization
			'hmwp_login_page'               => 0,
			'hmwp_login_page_logo'          => false,
			'hmwp_login_page_logo_url'      => false,
			'hmwp_login_page_bg_image'      => false,
			'hmwp_login_page_bg_color'      => 0,
			'hmwp_login_page_form_bg_color' => 0,
			'hmwp_login_page_btn_color'     => 0,
			'hmwp_login_page_text_color'    => 0,
			'hmwp_login_page_link_color'    => 0,
			'hmwp_login_page_layout'        => 'classic_card',
			'hmwp_login_page_bg_overlay'    => 'none',
			'hmwp_login_page_bg_blur'       => 0,

			//2FA Login
			'hmwp_2fa_user'                  => 0,
			'hmwp_2falogin'                  => 0,
			'hmwp_2falogin_status'           => 1,
			'hmwp_2fa_totp'                  => 1,
			'hmwp_2fa_email'                 => 0,
			'hmwp_2falogin_email_subject'    => false,
			'hmwp_2falogin_email_message'    => false,
			'hmwp_2falogin_max_attempts'     => 5,
			'hmwp_2falogin_max_timeout'      => 900,
			'hmwp_2falogin_message'          => false,
			'hmwp_2falogin_fail_message'     => false,
			'hmwp_2falogin_delete_uninstal'  => false,
			'hmwp_2fa_passkey'               => 0,
			'hmwp_2fa_forced'                => 0,
			'hmwp_2fa_forced_roles'          => array(),

			//Math reCaptcha
			'brute_use_math'                 => 1,
			'brute_max_attempts'             => 5,
			'brute_max_timeout'              => 3600,
			// Each new lockout of the same IP lasts longer
			'brute_lockout_steps'            => 0,
			//reCaptcha Google
			'brute_use_google_enterprise'    => 1,
			'brute_use_google'               => 0,
			'brute_google_checkbox'          => 0,
			'brute_google_project_id'        => '',
			'brute_google_api_key'           => '',
			'brute_google_site_key'          => '',
			'brute_google_language'          => '',
			//reCaptcha V2
			'brute_use_captcha'              => 0,
			'brute_captcha_site_key'         => '',
			'brute_captcha_secret_key'       => '',
			'brute_captcha_theme'            => 'light',
			'brute_captcha_language'         => '',
			//reCaptcha V2
			'brute_use_turnstile'            => 0,
			'brute_turnstile_site_key'       => '',
			'brute_turnstile_secret_key'     => '',
			'brute_use_captcha_v3'           => 0,
			'brute_captcha_site_key_v3'      => '',
			'brute_captcha_secret_key_v3'    => '',

			//tweaks
			'hmwp_hide_admin_toolbar'        => 0,
			'hmwp_hide_admin_toolbar_roles'  => array( 'customer', 'subscriber' ),
			//--
			'hmwp_change_in_cache'           => ( ( defined( 'WP_CACHE' ) && WP_CACHE ) ? 1 : 0 ),
			'hmwp_change_in_cache_directory' => '',
			'hmwp_hide_loggedusers'          => 1,
			'hmwp_hide_version'              => 1,
			'hmwp_hide_version_random'       => 1,
			'hmwp_hide_version_type'         => 'file',
			'hmwp_hide_generator'            => 1,
			'hmwp_hide_prefetch'             => 1,
			'hmwp_hide_comments'             => 1,
			'hmwp_hide_source_map'           => 1,
			'hmwp_hide_wp_text'              => 0,
			'hmwp_hide_configfile'           => 0,

			'hmwp_hide_feed'              => 0,
			'hmwp_hide_in_feed'           => 0,
			'hmwp_hide_in_sitemap'        => 0,
			'hmwp_hide_author_in_sitemap' => 1,
			'hmwp_robots'                 => 0,

			'hmwp_disable_emojicons'         => 0,
			'hmwp_disable_manifest'          => 1,
			'hmwp_disable_embeds'            => 0,
			'hmwp_disable_random'            => 0,
			'hmwp_disable_debug'             => 1,
			//--
			'hmwp_disable_click'             => 0,
			'hmwp_disable_click_loggedusers' => 0,
			'hmwp_disable_click_roles'       => array( 'subscriber' ),
			'hmwp_disable_click_message'     => false,

			'hmwp_disable_inspect'             => 0,
			'hmwp_disable_inspect_blank'       => 0,
			'hmwp_disable_inspect_loggedusers' => 0,
			'hmwp_disable_inspect_roles'       => array( 'subscriber' ),
			'hmwp_disable_inspect_message'     => false,

			'hmwp_disable_source'             => 0,
			'hmwp_disable_source_loggedusers' => 0,
			'hmwp_disable_source_roles'       => array( 'subscriber' ),
			'hmwp_disable_source_message'     => false,

			'hmwp_disable_copy_paste'             => 0,
			'hmwp_disable_paste'                  => 1,
			'hmwp_disable_copy_paste_loggedusers' => 0,
			'hmwp_disable_copy_paste_roles'       => array( 'subscriber' ),
			'hmwp_disable_copy_paste_message'     => false,

			'hmwp_disable_drag_drop'             => 0,
			'hmwp_disable_drag_drop_loggedusers' => 0,
			'hmwp_disable_drag_drop_roles'       => array( 'subscriber' ),
			'hmwp_disable_drag_drop_message'     => false,

			//--
			'hmwp_file_cache'                    => 0,
			'hmwp_url_mapping'                   => wp_json_encode( array() ),
			'hmwp_mapping_classes'               => 1,
			'hmwp_mapping_file'                  => 0,
			'hmwp_text_mapping'                  => wp_json_encode( array(
					'from' => array(),
					'to'   => array(),
				) ),
			'hmwp_cdn_urls'                      => wp_json_encode( array() ),
			'hmwp_security_alert'                => 1,
			//--
			'hmwp_hide_plugins_advanced'         => 0,
			'hmw_plugins_mapping'                => array(),
			'hmwp_hide_themes_advanced'          => 0,
			'hmw_themes_mapping'                 => array(),
			//--

			//redirects
			'hmwp_url_redirect'                  => 'NFError',
			'hmwp_do_redirects'                  => 0,
			'hmwp_logged_users_redirect'         => 0,
			'hmwp_url_redirects'                 => array( 'default' => array( 'login' => '', 'logout' => '' ) ),
			'hmwp_signup_template'               => 0,

			'hmwp_mapping_text_show' => 1,
			'hmwp_mapping_url_show'  => 1,
			'hmwp_mapping_cdn_show'  => 1,
		);
		// Set WordPress options when security is disables.
		self::$default = array(
			'hmwp_mode'             => 'default',
			'hmwp_admin_url'        => 'wp-admin',
			'hmwp_login_url'        => 'wp-login.php',
			'hmwp_activate_url'     => 'wp-activate.php',
			'hmwp_lostpassword_url' => '',
			'hmwp_register_url'     => '',
			'hmwp_logout_url'       => '',

			'hmwp_plugin_url'                => $plugin_relative_url,
			'hmwp_plugins'                   => array(),
			'hmwp_themes_url'                => 'themes',
			'hmwp_themes'                    => array(),
			'hmwp_upload_url'                => 'uploads',
			'hmwp_admin-ajax_url'            => 'admin-ajax.php',
			'hmwp_hideajax_paths'            => 0,
			'hmwp_hideajax_admin'            => 0,
			'hmwp_tags_url'                  => 'tag',
			'hmwp_wp-content_url'            => $content_relative_url,
			'hmwp_wp-includes_url'           => $includes_relative_url,
			'hmwp_author_url'                => 'author',
			'hmwp_hide_authors'              => 0,
			'hmwp_hide_author_enumeration'   => 0,
			'hmwp_wp-comments-post'          => 'wp-comments-post.php',
			'hmwp_themes_style'              => 'style.css',
			'hmwp_hide_img_classes'          => 0,
			'hmwp_hide_styleids'             => 0,
			'hmwp_noncekey'                  => '_wpnonce',
			'hmwp_wp-json'                   => 'wp-json',
			'hmwp_hide_rest_api'             => 0,
			'hmwp_disable_rest_api'          => 0,
			'hmwp_disable_rest_api_param'    => 0,
			'hmwp_disable_xmlrpc'            => 0,
			'hmwp_hide_rsd'                  => 0,
			'hmwp_hide_admin'                => 0,
			'hmwp_hide_newadmin'             => 0,
			'hmwp_hide_admin_loggedusers'    => 0,
			'hmwp_hide_login'                => 0,
			'hmwp_hide_wplogin'              => 0,
			'hmwp_hide_newlogin'             => 0,
			'hmwp_disable_language_switcher' => 0,
			'hmwp_hide_plugins'              => 0,
			'hmwp_hide_all_plugins'          => 0,
			'hmwp_hide_themes'               => 0,
			'hmwp_hide_all_themes'           => 0,
			'hmwp_emulate_cms'               => '',

			//--secure headers
			'hmwp_sqlinjection'              => 0,
			'hmwp_sqlinjection_location'     => 'onload',
			'hmwp_sqlinjection_level'        => 5,
			'hmwp_security_header'           => 0,
			'hmwp_hide_unsafe_headers'       => 0,
			'hmwp_security_headers'          => array(
				"Strict-Transport-Security" => "max-age=15768000;includeSubdomains",
				"Content-Security-Policy"   => "object-src 'none'",
			),
			//--
			'hmwp_detectors_block'           => 0,
			'hmwp_hide_commonfiles'          => 0,
			'hmwp_disable_browsing'          => 0,
			'hmwp_hide_oldpaths'             => 0,
			'hmwp_hide_oldpaths_plugins'     => 0,
			'hmwp_hide_oldpaths_themes'      => 0,
			'hmwp_hide_oldpaths_types'       => array( 'php', 'txt', 'html', 'lock' ),
			'hmwp_hide_commonfiles_files'    => array(
				'wp-config.php',
				'wp-config-sample.php',
				'readme.html',
				'readme.txt',
				'changelog.txt',
				'changelog.md',
				'install.php',
				'license.txt',
				'php.ini',
				'upgrade.php',
				'bb-config.php',
				'error_log',
				'debug.log'
			),

		);
		// Set options for "Lite Mode".
		self::$lite = array(
			'hmwp_mode'                      => 'lite',
			'hmwp_login_url'                 => 'newlogin',
			'hmwp_activate_url'              => 'activate',
			'hmwp_lostpassword_url'          => 'lostpass',
			'hmwp_register_url'              => 'register',
			'hmwp_logout_url'                => '',
			'hmwp_admin-ajax_url'            => 'admin-ajax.php',
			'hmwp_hideajax_admin'            => 0,
			'hmwp_hideajax_paths'            => 0,
			'hmwp_plugin_url'                => 'core/modules',
			'hmwp_themes_url'                => 'core/views',
			'hmwp_upload_url'                => 'storage',
			'hmwp_wp-content_url'            => 'core',
			'hmwp_wp-includes_url'           => 'lib',
			'hmwp_author_url'                => 'writer',
			'hmwp_hide_authors'              => 1,
			'hmwp_hide_author_enumeration'   => 1,
			'hmwp_wp-comments-post'          => 'comments',
			'hmwp_themes_style'              => 'design.css',
			'hmwp_wp-json'                   => 'wp-json',
			'hmwp_hide_admin'                => 1,
			'hmwp_hide_newadmin'             => 0,
			'hmwp_hide_admin_loggedusers'    => 0,
			'hmwp_hide_login'                => 1,
			'hmwp_hide_wplogin'              => 1,
			'hmwp_hide_newlogin'             => 1,
			'hmwp_disable_language_switcher' => 0,
			'hmwp_hide_plugins'              => 1,
			'hmwp_hide_all_plugins'          => 0,
			'hmwp_hide_themes'               => 1,
			'hmwp_hide_all_themes'           => 0,
			'hmwp_emulate_cms'               => 'drupal11',
			//
			'hmwp_hide_img_classes'          => 1,
			'hmwp_hide_rest_api'             => 1,
			'hmwp_disable_rest_api'          => 0,
			'hmwp_disable_rest_api_param'    => 0,
			'hmwp_disable_xmlrpc'            => 0,
			'hmwp_hide_rsd'                  => 1,
			'hmwp_hide_styleids'             => 0,
			//
			'hmwp_detectors_block'           => 1,
			'hmwp_sqlinjection'              => 1,
			'hmwp_security_header'           => 1,
			'hmwp_hide_unsafe_headers'       => 1,
			'hmwp_hide_commonfiles'          => 1,
			'hmwp_hide_oldpaths'             => 0,
			'hmwp_hide_oldpaths_plugins'     => 0,
			'hmwp_hide_oldpaths_themes'      => 0,
			'hmwp_disable_browsing'          => 0,
			//
		);
		// Set options for "Ghost Mode".
		self::$ninja = array(
			'hmwp_mode'                      => 'ninja',
			'hmwp_admin_url'                 => 'ghost-admin',
			'hmwp_login_url'                 => 'ghost-login',
			'hmwp_activate_url'              => 'activate',
			'hmwp_lostpassword_url'          => 'lostpass',
			'hmwp_register_url'              => 'register',
			'hmwp_logout_url'                => 'disconnect',
			'hmwp_admin-ajax_url'            => 'ajax-call',
			'hmwp_hideajax_paths'            => 0,
			'hmwp_hideajax_admin'            => 1,
			'hmwp_plugin_url'                => 'core/modules',
			'hmwp_themes_url'                => 'core/views',
			'hmwp_upload_url'                => 'storage',
			'hmwp_wp-content_url'            => 'core',
			'hmwp_wp-includes_url'           => 'lib',
			'hmwp_author_url'                => 'writer',
			'hmwp_hide_authors'              => 1,
			'hmwp_hide_author_enumeration'   => 1,
			'hmwp_wp-comments-post'          => 'comments',
			'hmwp_themes_style'              => 'design.css',
			'hmwp_wp-json'                   => 'wp-json',
			'hmwp_hide_admin'                => 1,
			'hmwp_hide_newadmin'             => 1,
			'hmwp_hide_admin_loggedusers'    => 1,
			'hmwp_hide_login'                => 1,
			'hmwp_hide_wplogin'              => 1,
			'hmwp_hide_newlogin'             => 1,
			'hmwp_disable_language_switcher' => 0,
			'hmwp_hide_plugins'              => 1,
			'hmwp_hide_all_plugins'          => ( self::isMultisites() ? 1 : 0 ),
			'hmwp_hide_themes'               => 1,
			'hmwp_hide_all_themes'           => ( self::isMultisites() ? 1 : 0 ),
			'hmwp_hide_img_classes'          => 1,
			'hmwp_hide_rest_api'             => 1,
			'hmwp_disable_rest_api'          => 0,
			'hmwp_disable_rest_api_param'    => 0,
			'hmwp_disable_xmlrpc'            => 1,
			'hmwp_hide_rsd'                  => 1,
			'hmwp_hide_styleids'             => 0,
			'hmwp_emulate_cms'               => 'drupal11',
			//
			'hmwp_detectors_block'           => 1,
			'hmwp_sqlinjection'              => 1,
			'hmwp_security_header'           => 1,
			'hmwp_hide_unsafe_headers'       => 1,
			'hmwp_hide_commonfiles'          => 1,
			'hmwp_disable_browsing'          => 0,
			'hmwp_hide_oldpaths'             => 1,
			'hmwp_hide_oldpaths_plugins'     => 1,
			'hmwp_hide_oldpaths_themes'      => 1,
			//
			'hmwp_hide_in_feed'              => 1,
			'hmwp_hide_in_sitemap'           => 1,
			'hmwp_robots'                    => 1,
			'hmwp_disable_embeds'            => 1,
			'hmwp_disable_manifest'          => 1,
			'hmwp_disable_emojicons'         => 1,
			'hmwp_disable_random'            => 1,
			//--

		);

		// Fetch the options based on whether it's a multisite and merge with defaults.
		if ( self::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) {
			$options = json_decode( get_blog_option( BLOG_ID_CURRENT_SITE, $keymeta ), true );
		} else {
			$options = json_decode( get_option( $keymeta ), true );
		}

		// Ensure compatibility with WP Client plugin.
		if ( self::isPluginActive( 'wp-client/wp-client.php' ) ) {
			self::$lite['hmwp_wp-content_url']  = 'include';
			self::$ninja['hmwp_wp-content_url'] = 'include';
		}

		// Merge the options with initial and default values.
		if ( is_array( $options ) ) {
			$options = @array_merge( self::$init, self::$default, $options );
		} else {
			$options = @array_merge( self::$init, self::$default, self::getNewInstallOptions() );
		}

		// Validate the custom cache directory and reset if it contains 'wp-content'.
		if ( isset( $options['hmwp_change_in_cache_directory'] ) && $options['hmwp_change_in_cache_directory'] <> '' ) {
			if ( strpos( $options['hmwp_change_in_cache_directory'], 'wp-content' ) !== false ) {
				$options['hmwp_change_in_cache_directory'] = '';
			}
		}

		// Return the final options array.
		return $options;
	}

	/**
	 * Values that differ from the defaults only while nothing is saved yet: new installs and Reset Settings.
	 * Websites with saved settings keep what they have.
	 *
	 * @return array
	 */
	public static function getNewInstallOptions() {
		return array(
			'brute_max_timeout'   => 15 * MINUTE_IN_SECONDS,
			'brute_lockout_steps' => 1,
		);
	}

	/**
	 * Update the database configuration and options for the plugin.
	 *
	 * This method is called during a plugin update to migrate existing settings and set new defaults.
	 * It handles various tasks such as upgrading from a lite version, migrating specific options,
	 * and initializing default values where necessary.
	 *
	 * @return void
	 */
	private static function updateDatabase() {
		// Read before anything below saves the options: a website that never saved the firewall level
		$keep_8g   = false;
		$multisite = ( self::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) );
		$first_run = false;
		if ( self::$options['hmwp_ver'] < HMWP_VERSION_ID ) {
			$saved   = json_decode( (string) ( $multisite ? get_blog_option( BLOG_ID_CURRENT_SITE, HMWP_OPTION ) : get_option( HMWP_OPTION ) ), true );
			$keep_8g = ( is_array( $saved ) && ! isset( $saved['hmwp_sqlinjection_level'] ) );
			// No saved version yet: the plugin never ran its update step on this website
			$first_run = ( ! is_array( $saved ) || empty( $saved['hmwp_ver'] ) );
		}

		// The published example backup gave many sites one Safe URL parameter: this site gets its own (re-packs included) // 01.2027
		if ( ! empty( self::$options['hmwp_disable_name'] ) && self::isPublicSafeName( self::$options['hmwp_disable_name'] ) ) {
			self::$options['hmwp_disable_name'] = self::generateRandomString( 32 );
			self::saveOptions();
			set_transient( 'hmwp_safeurl_changed', 1, MONTH_IN_SECONDS );
			add_action( 'admin_init', array( __CLASS__, 'sendLoginPathsApi' ) );
		}

		// X-XSS-Protection is deprecated and can open XSS holes, stop sending it (any version, re-packs included)
		if ( isset( self::$options['hmwp_security_headers'] ) && is_array( self::$options['hmwp_security_headers'] ) && isset( self::$options['hmwp_security_headers']['X-XSS-Protection'] ) ) {
			unset( self::$options['hmwp_security_headers']['X-XSS-Protection'] );
			self::saveOptions();
			// Rebuild the config file rules on the next admin page
			set_transient( 'hmwp_update', 1 );
		}

		// The help links moved to wpghost.com; older installs saved the old website (any version, re-packs included)
		if ( isset( self::$options['hmwp_plugin_website'] ) && preg_match( '#^https?://(www\.)?hidemywpghost\.com/?$#i', (string) self::$options['hmwp_plugin_website'] ) ) {
			self::$options['hmwp_plugin_website'] = 'https://wpghost.com';
			self::saveOptions();
		}

		// Drop the file fallbacks saved from broken links, like a quote or a backslash in the address (any version, re-packs included)
		if ( ! empty( self::$options['file_mappings'] ) && is_array( self::$options['file_mappings'] ) ) {
			$mappings = array_filter( self::$options['file_mappings'], array( 'HMWP_Classes_Tools', 'isCleanUrlPath' ) );
			if ( count( $mappings ) <> count( self::$options['file_mappings'] ) ) {
				self::saveOptions( 'file_mappings', $mappings );
			}
		}

		// Minimal firewall strength moves to Medium once, Minimal stays available in the Firewall settings
		if ( ! isset( self::$options['hmwp_fw_min_upgraded'] ) ) {
			$raise = ( isset( self::$options['hmwp_sqlinjection_level'] ) && (int) self::$options['hmwp_sqlinjection_level'] === 1 );

			if ( $raise ) {
				self::$options['hmwp_sqlinjection_level'] = 2;
				// Rebuild the config file rules on the next admin page and tell the admin once
				set_transient( 'hmwp_update', 1 );
				if ( ! empty( self::$options['hmwp_sqlinjection'] ) ) {
					set_transient( 'hmwp_fw_medium', 1, WEEK_IN_SECONDS );
				}
			}

			self::saveOptions( 'hmwp_fw_min_upgraded', (int) $raise );

			// The last confirmed settings follow, so Restore Settings doesn't bring Minimal back
			$safe = json_decode( (string) ( $multisite ? get_blog_option( BLOG_ID_CURRENT_SITE, HMWP_OPTION_SAFE ) : get_option( HMWP_OPTION_SAFE ) ), true );
			if ( is_array( $safe ) && ! empty( $safe ) ) {
				$safe['hmwp_fw_min_upgraded'] = (int) $raise;
				if ( isset( $safe['hmwp_sqlinjection_level'] ) && (int) $safe['hmwp_sqlinjection_level'] === 1 ) {
					$safe['hmwp_sqlinjection_level'] = 2;
				}
				if ( $multisite ) {
					update_blog_option( BLOG_ID_CURRENT_SITE, HMWP_OPTION_SAFE, wp_json_encode( $safe ) );
				} else {
					update_option( HMWP_OPTION_SAFE, wp_json_encode( $safe ) );
				}
			}
		}

		// Check if the plugin version is updated
		if ( self::$options['hmwp_ver'] < HMWP_VERSION_ID ) {

			// Settings of the old Lite plugin (hmw_ prefix), left in the database
			if ( get_option( 'hmw_options_safe' ) ) {
				// Import them on the first run only, never over settings saved in the current format
				if ( $first_run ) {
					$old_options = json_decode( get_option( 'hmw_options_safe' ), true );
					if ( ! empty( $old_options ) && is_array( $old_options ) ) {
						foreach ( $old_options as $key => $value ) {
							if ( $key <> 'hmw_ver' ) {
								self::$options[ str_replace( 'hmw_', 'hmwp_', $key ) ] = $value;
							}
						}
					}
				}

				// Delete old options to prevent conflicts
				delete_option( 'hmw_options_safe' );
			}

			// Set default value for hmwp_hide_wplogin if it's not set and hmwp_hide_login is set
			if ( ! isset( self::$options['hmwp_hide_wplogin'] ) && isset( self::$options['hmwp_hide_login'] ) && self::$options['hmwp_hide_login'] ) {
				self::$options['hmwp_hide_wplogin'] = self::$options['hmwp_hide_login'];
			}

			// Initialize the account show option if not set
			if ( ! isset( self::$options['hmwp_plugin_account_show'] ) ) {
				self::$options['hmwp_plugin_account_show'] = 1;
			}

			// Upgrade logout redirect options to the new format
			if ( isset( self::$options['hmwp_logout_redirect'] ) && self::$options['hmwp_logout_redirect'] ) {
				self::$options['hmwp_url_redirects']['default']['logout'] = self::$options['hmwp_logout_redirect'];
				unset( self::$options['hmwp_logout_redirect'] );
			}

			// Upgrade admin toolbar visibility option to the new format
			if ( isset( self::$options['hmwp_in_dashboard'] ) && self::$options['hmwp_in_dashboard'] ) {
				self::$options['hmwp_hide_admin_toolbar'] = self::$options['hmwp_in_dashboard'];
				unset( self::$options['hmwp_in_dashboard'] );
			}

			// Upgrade sitemap visibility option to the new format
			if ( isset( self::$options['hmwp_shutdownload'] ) && self::$options['hmwp_shutdownload'] ) {
				self::$options['hmwp_hide_in_sitemap'] = self::$options['hmwp_shutdownload'];
				unset( self::$options['hmwp_shutdownload'] );
			}

			//Update the new options in version 6.0.00
			if ( self::$options['hmwp_ver'] < 6000 ) {
				if ( ! isset( self::$options['hmwp_security_header'] ) ) {
					self::$options['hmwp_security_header'] = 1;
				}
				if ( ! isset( self::$options['hmwp_hide_unsafe_headers'] ) ) {
					self::$options['hmwp_hide_unsafe_headers'] = 1;
				}
				if ( ! isset( self::$options['hmwp_hide_rsd'] ) ) {
					self::$options['hmwp_hide_rsd'] = 1;
				}

				if ( isset( self::$options['hmwp_hide_oldpaths_themes'] ) && self::$options['hmwp_hide_oldpaths_themes'] ) {
					self::$options['hmwp_hide_oldpaths_themes']  = 1;
					self::$options['hmwp_hide_oldpaths_plugins'] = 1;
				}

				if ( ! isset( self::$options['hmwp_security_headers'] ) ) {
					self::$options['hmwp_security_headers'] = array(
						"Strict-Transport-Security" => "max-age=63072000",
						"Content-Security-Policy"   => "object-src 'none'",
					);
				}
			}

			//Update the options in version 8.3.00
			if ( self::$options['hmwp_ver'] < 8300 ) {
				if ( ! isset( self::$options['hmwp_hide_authors'] ) && self::$options['hmwp_hide_authors'] ) {
					self::$options['hmwp_hide_author_enumeration'] = 1;
				}

				// Update the whitelist level based on whitelist paths setting.
				if ( isset( $options['whitelist_paths'] ) ) {
					$options['whitelist_level'] = $options['whitelist_paths'];
					unset( $options['whitelist_paths'] );
				}

				// Set priority and rewrite rules settings if defined constants are set.
				if ( HMW_PRIORITY ) {
					$options['hmwp_priorityload'] = 1;
				}
				if ( HMW_RULES_IN_WP_RULES ) {
					$options['hmwp_rewrites_in_wp_rules'] = 1;
				}
				if ( HMW_DYNAMIC_FILES ) {
					$options['hmwp_mapping_file'] = 1;
				}

			}

			// Websites that never saved the firewall level keep 8G, the 2026 Ghost Firewall default is for new installs
			if ( $keep_8g ) {
				self::$options['hmwp_sqlinjection_level'] = 4;
			}

			// wp-cron.php is never hidden: drop it from saved lists (imports, older choices)
			if ( isset( self::$options['hmwp_hide_commonfiles_files'] ) && is_array( self::$options['hmwp_hide_commonfiles_files'] ) ) {
				self::$options['hmwp_hide_commonfiles_files'] = array_values( array_diff( self::$options['hmwp_hide_commonfiles_files'], array( 'wp-cron.php' ) ) );
			}

			// Plugin changelog files give away versions like readme.txt does: hide them wherever readme.txt is hidden
			if ( isset( self::$options['hmwp_hide_commonfiles_files'] ) && is_array( self::$options['hmwp_hide_commonfiles_files'] ) && in_array( 'readme.txt', self::$options['hmwp_hide_commonfiles_files'], true ) ) {
				foreach ( array( 'changelog.txt', 'changelog.md' ) as $file ) {
					if ( ! in_array( $file, self::$options['hmwp_hide_commonfiles_files'], true ) ) {
						self::$options['hmwp_hide_commonfiles_files'][] = $file;
					}
				}
			}

			// Download the Geo Country database
			if ( self::$options['hmwp_geoblock'] || self::$options['hmwp_threats_log'] || self::$options['hmwp_activity_log'] ) {
				set_transient( 'hmwp_geoip_download', 1 );
			}

			// Older versions gave a page named "login" the custom login address; Yoast keeps it until rebuilt
			set_transient( 'hmwp_refresh_login_page', 1, DAY_IN_SECONDS );

			// Update the login paths on Cloud when the plugin is updated
			self::sendLoginPathsApi();

			// Rebuild the config file rules on the next admin page, so new firewall rules reach the server
			set_transient( 'hmwp_update', 1 );

			// Set the current version ID
			self::$options['hmwp_ver'] = HMWP_VERSION_ID;
			// Save updated options
			self::saveOptions();
		}
	}

	/**
	 * Retrieve the default value for a given key.
	 *
	 * @param  string  $key  The key whose default value needs to be retrieved.
	 *
	 * @return mixed The default value associated with the given key, or false if the key doesn't exist.
	 * @since 6.0.0
	 */
	public static function getDefault( $key ) {
		if ( isset( self::$default[ $key ] ) ) {
			return self::$default[ $key ];
		}

		return false;
	}

	/**
	 * Get the saved Text Mapping, ready to apply on the content.
	 *
	 * @return array|null The from and to lists
	 */
	public static function getTextMapping() {
		$mapping = json_decode( self::getOption( 'hmwp_text_mapping' ), true );

		if ( ! empty( $mapping['from'] ) && ! in_array( 'wp-embed-responsive', $mapping['from'], true ) ) {
			$index = array_search( 'wp-embed', $mapping['from'], true );

			// Bootstrap 3 and 4 set overflow:hidden on .embed-responsive, so the body class needs its own name.
			if ( $index !== false && isset( $mapping['to'][ $index ] ) && $mapping['to'][ $index ] === 'embed' ) {
				array_unshift( $mapping['from'], 'wp-embed-responsive' );
				array_unshift( $mapping['to'], 'embed-fluid' );
			}
		}

		return $mapping;
	}

	/**
	 * Retrieve the value of a specified option key.
	 *
	 * @param  string  $key  The key of the option to retrieve.
	 *
	 * @return mixed The value of the specified option, or a default value if the key does not exist.
	 */
	public static function getOption( $key ) {
		if ( ! isset( self::$options[ $key ] ) ) {
			self::$options = self::getOptions();

			if ( ! isset( self::$options[ $key ] ) ) {
				self::$options[ $key ] = 0;
			}
		}

		return apply_filters( 'hmwp_option_' . $key, self::$options[ $key ] );
	}

	/**
	 * Save the specified options in the WordPress options table
	 *
	 * @param  string|null  $key  The key of the option to save. If null, no key will be set.
	 * @param  mixed  $value  The value of the option to save.
	 * @param  bool  $safe  Whether to save the option safely or not.
	 *
	 * @return void
	 */
	public static function saveOptions( $key = null, $value = '', $safe = false ) {
		// Default option key
		$keymeta = HMWP_OPTION;

		// Use a different option key if the $safe parameter is true
		if ( $safe ) {
			$keymeta = HMWP_OPTION_SAFE;
		}

		// If a specific key is provided, update the value in the options array
		if ( isset( $key ) ) {
			self::$options[ $key ] = $value;
		}

		// If the site is a multisite and BLOG_ID_CURRENT_SITE is defined
		if ( self::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) {
			// Update the option for the current blog in the network
			update_blog_option( BLOG_ID_CURRENT_SITE, $keymeta, wp_json_encode( self::$options ) );
		} else {
			// Otherwise, update the option normally
			update_option( $keymeta, wp_json_encode( self::$options ) );
		}
	}

	/**
	 * Save the options into backup
	 */
	public static function saveOptionsBackup() {
		//Save the working options into backup
		foreach ( self::$options as $key => $value ) {
			HMWP_Classes_Tools::saveOptions( $key, $value, true );
		}

	}

	/**
	 * Get user metas
	 *
	 * @param null $user_id
	 *
	 * @return array|mixed
	 */
	public static function getUserMetas( $user_id = null ) {
		if ( ! isset( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		return get_user_meta( $user_id );
	}

	/**
	 * Get use meta
	 *
	 * @param $key
	 * @param null|int $user_id
	 *
	 * @return mixed
	 */
	public static function getUserMeta( $key, $user_id = null ) {
		if ( ! isset( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		return apply_filters( 'hmwpp_usermeta_' . $key, get_user_meta( $user_id, $key, true ) );

	}

	/**
	 * Save user meta
	 *
	 * @param $key
	 * @param $value
	 * @param null|int $user_id
	 *
	 * @return int|bool Meta ID if the key didn't exist, true on successful update,
	 *                   false on failure or if the value passed to the function
	 *                   is the same as the one that is already in the database.
	 */
	public static function saveUserMeta( $key, $value, $user_id = null ) {
		if ( ! isset( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		if ( $dbvalue = self::getUserMeta( $key, $user_id ) ) {
			if ( $dbvalue === $value ) {
				return true;
			}
		}

		return update_user_meta( $user_id, $key, $value );
	}

	/**
	 * Delete User meta
	 *
	 * @param $key
	 * @param null $user_id
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function deleteUserMeta( $key, $user_id = null ) {
		if ( ! isset( $user_id ) ) {
			$user_id = get_current_user_id();
		}

		return delete_user_meta( $user_id, $key );
	}

	/**
	 * Ask for confirmation before deactivating, as it resets the settings to default
	 *
	 * @return void
	 */
	public function hookDeactivateWarning() {
		// Nothing to lose when the plugin runs on its default settings
		if ( self::getOption( 'hmwp_mode' ) == 'default' ) {
			return;
		}

		/* translators: %s: Plugin name. */
		$message = sprintf( __( 'Deactivating %s resets its settings and custom paths to default. Deactivate anyway?', 'hide-my-wp' ), self::getOption( 'hmwp_plugin_name' ) );

		if ( HMWP_CLASS_CTA ) {
			$message = __( 'Moving to Premium? Upload it over this plugin instead, so your settings stay.', 'hide-my-wp' ) . "\n\n" . $message;
		}
		?>
		<script>
			document.addEventListener('click', function (e) {
				var link = e.target.closest ? e.target.closest('tr[data-plugin=<?php echo wp_json_encode( HMWP_BASENAME ); ?>] .deactivate a') : null;
				if (link && !window.confirm(<?php echo wp_json_encode( $message, JSON_HEX_TAG ); ?>)) {
					e.preventDefault();
				}
			});
		</script>
		<?php
	}

	/**
	 * Add a link to settings in the plugin list
	 *
	 * @param  array  $links
	 *
	 * @return array
	 */
	public function hookActionlink( $links ) {
		// Check if the current user has the required capability to view the links
		if ( HMWP_Classes_Tools::userCan( HMWP_CAPABILITY ) ) {
			// Check if the transient 'hmwp_disable' exists, offering the option to resume security
			if ( get_transient( 'hmwp_disable' ) ) {
				$links[] = '<a href="' . esc_url(add_query_arg( array( 'hmwp_nonce' => wp_create_nonce( 'hmwp_pause_disable' ), 'action' => 'hmwp_pause_disable' ) ) ). '">' . esc_html__( "Resume Security", 'hide-my-wp' ) . '</a>';
			} else {
				// If 'hmwp_disable' transient does not exist, show the option to pause
				$links[] = '<a href="' . esc_url(add_query_arg( array( 'hmwp_nonce' => wp_create_nonce( 'hmwp_pause_enable' ), 'action' => 'hmwp_pause_enable' ) )) . '">' . esc_html__( "Pause for 5 minutes", 'hide-my-wp' ) . '</a>';
			}
			// Add a Settings link for easy access to the plugin settings page
			$links[] = '<a href="' . esc_url(self::getSettingsUrl()) . '">' . esc_html__( 'Settings', 'hide-my-wp' ) . '</a>';
		}

		// Show the go PRO link
		$links[] = '<a href="https://hidemywpghost.com/hide-my-wp-pricing/" target="_blank" style="font-weight: bold;color: #007cba">' . esc_html__( 'Go PRO', 'hide-my-wp' ) . '</a>';

		// Reverse the order of the links so they appear in a specific order in the plugin list
		return array_reverse( $links );
	}


	/**
	 * Load the plugin text domain for multilanguage support.
	 *
	 * @return void
	 */
	public static function loadMultilanguage() {
		$domain = 'hide-my-wp';
		$locale = function_exists( 'determine_locale' )
			? determine_locale()
			: ( function_exists( 'get_locale' ) ? get_locale() : 'en_US' );

		if ( HMWP_Classes_Tools::getOption( 'hmwp_locale' ) && $locale !== 'en_US' ) {

			// Load the local translation is not public
			$path = WP_PLUGIN_DIR . '/' . dirname( HMWP_BASENAME ) . '/languages/';
			$mofile = $path . $domain . '-' . $locale . '.mo';

			if ( file_exists( $mofile ) ) {
				// Force WordPress to always use the plugin-local file for this domain
				load_textdomain( $domain, $mofile ); //phpcs:ignore
			} else {
				load_plugin_textdomain( $domain, false, dirname( HMWP_BASENAME ) . '/languages/' ); //phpcs:ignore
			}

		} else {
			load_plugin_textdomain( $domain, false, dirname( HMWP_BASENAME ) . '/languages/' ); //phpcs:ignore
		}

	}

	/**
	 * Check if it's Rest Api call
	 *
	 * @return bool
	 */
	public static function isApi() {

		// WordPress sets this once the REST route is matched.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$request_uri = wp_unslash( $_SERVER['REQUEST_URI'] ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Only inspect the path, never the query string. Matching the raw
		// REQUEST_URI allowed /anything?x=/wp-json/ to be seen as an API call
		// and skip the firewall.
		$path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$path = '/' . ltrim( $path, '/' );

		// The REST API can be reached through the renamed prefix, the default
		// wp-json prefix (legacy/cached/external clients), or WordPress' own
		// resolved prefix. Match any of them so a renamed slug or a multilingual
		// language prefix (e.g. /de/wp-json/...) is still recognized as API.
		$prefixes = array(
			HMWP_Classes_Tools::getOption( 'hmwp_wp-json' ),
			HMWP_Classes_Tools::getDefault( 'hmwp_wp-json' ),
		);

		if ( function_exists( 'rest_get_url_prefix' ) ) {
			$prefixes[] = rest_get_url_prefix();
		}

		foreach ( array_unique( array_filter( $prefixes ) ) as $prefix ) {
			$prefix = trim( $prefix, '/' );
			if ( $prefix == '' ) {
				continue;
			}

			// Match the prefix only as a full path segment: /<prefix>/ or a
			// path ending in /<prefix>. Still works when WPML/Polylang prepend
			// a language directory.
			if ( preg_match( '#(?:^|/)' . preg_quote( $prefix, '#' ) . '(?:/|$)#', $path ) ) {
				return true;
			}
		}

		// REST API reached through the ?rest_route= fallback form (used when
		// permalinks are plain, and by core/plugins). Only accept it on the
		// front-controller path (/ or /index.php) so it can't be appended to
		// /wp-login.php, /xmlrpc.php, etc. to skip the firewall.
		if ( HMWP_Classes_Tools::getValue( 'rest_route' ) <> '' ) {
			if ( $path == '/' || preg_match( '#/index\.php$#', $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * MCP sign-in for AI assistants: OAuth authorize with PKCE, as the MCP spec requires
	 *
	 * @return bool
	 */
	public static function isMcpAuthorizeRequest() {
		return self::getValue( 'response_type' ) == 'code' && self::getValue( 'client_id' ) && self::getValue( 'code_challenge' ) && self::getValue( 'code_challenge_method' ) == 'S256';
	}

	/**
	 * MCP server path on the REST API (WordPress MCP Adapter, AI Engine, WordPress MCP and similar).
	 * The MCP endpoint checks access itself; clients first call it without a token to find the sign-in.
	 *
	 * @param string $url Request path
	 *
	 * @return bool
	 */
	public static function isMcpRestRequest( $url ) {
		// No dot segments, so /wp-json/mcp/../wp/v2/users can't use the exception
		if ( preg_match( '#/\.{1,2}(/|$)#', str_replace( '\\', '/', rawurldecode( rawurldecode( (string) $url ) ) ) ) ) {
			return false;
		}

		$prefixes = array_unique( array( 'wp-json', self::getOption( 'hmwp_wp-json' ) ) );
		foreach ( $prefixes as $prefix ) {
			if ( $prefix && preg_match( '#^' . preg_quote( home_url( $prefix, 'relative' ), '#' ) . '/(?:[a-z0-9_-]+/)*(mcp|wpmcp)(/|$)#i', $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if an ActivityPub server asks for a profile, with the ActivityPub plugin active
	 *
	 * @return bool
	 */
	public static function isActivityPubRequest() {
		if ( ! self::isPluginActive( 'activitypub/activitypub.php' ) ) {
			return false;
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) $_SERVER['HTTP_ACCEPT'] : ''; //phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		return (bool) preg_match( '#application/(activity\+json|ld\+json)#i', $accept );
	}

	/**
	 * Check if it's a click or open link of The Newsletter Plugin, which sends them through the REST API
	 *
	 * @param string $url The relative URL.
	 *
	 * @return bool
	 */
	public static function isNewsletterRestRequest( $url ) {
		if ( ! self::isPluginActive( 'newsletter/plugin.php' ) ) {
			return false;
		}

		// No dot segments, so the link route can't open another REST route
		if ( preg_match( '#/\.{1,2}(/|$)#', str_replace( '\\', '/', rawurldecode( rawurldecode( (string) $url ) ) ) ) ) {
			return false;
		}

		$prefixes = array_unique( array( 'wp-json', self::getOption( 'hmwp_wp-json' ) ) );
		foreach ( $prefixes as $prefix ) {
			if ( $prefix && preg_match( '#^' . preg_quote( home_url( $prefix, 'relative' ), '#' ) . '/tnp/(o|l)/#i', $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if it's Ajax call
	 *
	 * @return bool
	 */
	public static function isAjax() {
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if it's Cron call
	 *
	 * @return bool
	 */
	public static function isCron() {
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if it's XML RPC call
	 *
	 * @return bool
	 */
	public static function isXmlRpc() {
		if ( defined( 'XMLRPC_REQUEST' ) && constant( 'XMLRPC_REQUEST' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Determine if the current user is logged in based on cookies
	 *
	 * @return bool
	 */
	public static function isLoggedInUser() {
		/** @var HMWP_Models_Cookies $cookie */
		$cookie = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Cookies' );
		return $cookie->isLoggedInCookie();
	}

	/**
	 * Determines whether paths should be changed based on various conditions.
	 *
	 * @return bool True if paths should be changed, false otherwise.
	 */
	public static function doChangePaths() {

		//If allways change paths admin & frontend
		if ( defined( 'HMW_ALWAYS_CHANGE_PATHS' ) && HMW_ALWAYS_CHANGE_PATHS ) {
			return true;
		}

		// If safe URL is called
		if ( self::calledSafeUrl() ){
			return false;
		}

		if ( HMWP_Classes_Tools::isApi() ) {
			return false;
		}

		//If not admin
		if ( ( ! is_admin() && ! is_network_admin() ) || HMWP_Classes_Tools::isAjax() ) {

			//if process the change paths
			if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_loggedusers' ) || ! HMWP_Classes_Tools::isLoggedInUser() ) {
				return true;
			}

		}

		return false;
	}

	/**
	 * Determine whether to proceed with hiding or disabling functionality
	 *
	 * Applies filters and checks to validate if the process can proceed,
	 * and performs validation on the current context (e.g., AJAX, API, Cron, admin).
	 *
	 * @return bool Returns true if the process should proceed, false otherwise
	 */
	public static function doHideDisable() {

		//Check if is valid for moving on
		if ( ! apply_filters( 'hmwp_process_hide_disable', true ) ) {
			return false;
		}

		// If safe URL is called
		if ( self::calledSafeUrl() ){
			return false;
		}

		if ( HMWP_Classes_Tools::isAjax() || HMWP_Classes_Tools::isApi() || HMWP_Classes_Tools::isCron() ) {
			return false;
		}

		//If not admin
		if ( ! is_admin() && ! is_network_admin() ) {
			//if process the change paths
			if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_loggedusers' ) || ! HMWP_Classes_Tools::isLoggedInUser() ) {
				return true;
			}

		}

		return false;
	}

	/**
	 * Determines whether specific click, inspect, or other actions should be disabled
	 * based on the configuration and context.
	 *
	 * @return bool True if the action should be disabled, false otherwise.
	 */
	public static function doDisableClick() {

		// Check if is valid for moving on
		if ( ! apply_filters( 'hmwp_process_hide_disable', true ) ) {
			return false;
		}

		// If safe URL is called
		if ( self::calledSafeUrl() ){
			return false;
		}

		if ( HMWP_Classes_Tools::isCron() ) {
			return false;
		}

		// If not admin
		if ( ! is_admin() && ! is_network_admin() ) {

			if ( HMWP_Classes_Tools::getOption( 'hmwp_disable_click' ) ||
			     HMWP_Classes_Tools::getOption( 'hmwp_disable_inspect' ) ||
			     HMWP_Classes_Tools::getOption( 'hmwp_disable_source' ) ||
			     HMWP_Classes_Tools::getOption( 'hmwp_disable_copy_paste' ) ||
			     HMWP_Classes_Tools::getOption( 'hmwp_disable_drag_drop' ) ) {

				return true;
			}

		}

		return false;
	}


	/**
	 * Determines if URLs should be hidden based on various conditions and checks.
	 *
	 * @return bool True if URLs should be hidden, false otherwise.
	 */
	public static function doHideURLs() {

		// Check if it's valid for processing according to the 'hmwp_process_hide_urls' filter
		if ( ! apply_filters( 'hmwp_process_hide_urls', true ) ) {
			return false;
		}

		// If safe URL is called
		if ( self::calledSafeUrl() ){
			return false;
		}

		// Verify that the 'REQUEST_URI' server variable is set
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		// Prevent hiding URLs when running a Cron job
		if ( HMWP_Classes_Tools::isCron() ) {
			return false;
		}

		// If all checks passed, return true to allow hiding URLs
		return true;
	}

	/**
	 * Called the Safe URL
	 *
	 * @return bool
	 */
	public static function calledSafeUrl() {

		// If safe parameter is set, clear the banned IPs and let the default paths
		$name = (string) HMWP_Classes_Tools::getOption( 'hmwp_disable_name' );
		if ( $name !== '' && HMWP_Classes_Tools::getIsset( $name ) && ! self::isPublicSafeName( $name ) ) {
			return true;
		}

		return false;
	}

	/**
	 * A Safe URL parameter that was published in an old example backup file works on no site // 01.2027
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	public static function isPublicSafeName( $name ) {
		return hash_equals( '1f490531eb9d0af1dfaedacbcb39c408cccfa4af12d4cba9ed236d12c9c5f9cb', hash( 'sha256', (string) $name ) );
	}


	/**
	 * Get the settings URL for the WordPress admin page.
	 *
	 * @param  string  $page  The slug of the settings page. Default is 'hmwp_settings'.
	 * @param  bool  $relative  Whether to return a relative URL. Default is false.
	 *
	 * @return string  The generated settings URL.
	 */
	public static function getSettingsUrl( $page = 'hmwp_settings', $relative = false ) {
		// Check if the URL is relative
		if ( $relative ) {
			return 'admin.php?page=' . $page; // Return relative admin URL
		} else {
			// Check if it's not a multisite setup
			if ( ! self::isMultisites() ) {
				return admin_url( 'admin.php?page=' . $page ); // Return standard WordPress admin URL
			} else {
				return network_admin_url( 'admin.php?page=' . $page ); // Return network admin URL for multisites
			}
		}
	}

	/**
	 * Generate the cloud URL for the specified page
	 *
	 * @param  string  $page  The page to append to the base URL (default is 'login')
	 *
	 * @return string  The complete cloud URL
	 */
	public static function getCloudUrl( $page = 'login' ) {
		return _HMWP_ACCOUNT_SITE_ . '/user/' . $page;
	}


	/**
	 * Get the absolute filesystem path to the config root of the WordPress installation
	 *
	 * @return string Full filesystem path to the root of the WordPress installation
	 */
	public static function getRootPath() {

		// Get the absolute path by default
		$root_path = str_replace( '\\', '/', ABSPATH );

		if ( _HMWP_CONFIG_DIR_ ) {

			// If it's defined by the user in wp-config.php
			$root_path = str_replace( '\\', '/', _HMWP_CONFIG_DIR_ );

		} elseif ( HMWP_Classes_Tools::isMultisites() && isset( $_SERVER['DOCUMENT_ROOT'] ) ) {

			// Fix the root path on Multisite
			$document_root_fix = str_replace( '\\', '/', realpath( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// A subsite's home holds its site path, not a folder: use the main site's home
			$slashed_home      = trailingslashit( defined( 'BLOG_ID_CURRENT_SITE' ) ? get_blog_option( BLOG_ID_CURRENT_SITE, 'home' ) : get_option( 'home' ) );
			$base              = wp_parse_url( $slashed_home, PHP_URL_PATH );
			$root_path         = ('' === $document_root_fix || 0 === strpos( $root_path, $document_root_fix )) ? $document_root_fix . $base : get_home_path();

			// WP-CLI gives the WordPress folder as document root: don't add the site folder twice
			if ( $base && $base !== '/' && ! is_dir( $root_path ) && substr( trailingslashit( $document_root_fix ), - strlen( $base ) ) === $base ) {
				$root_path = $document_root_fix;
			}

		} elseif ( self::isFlywheel() && defined( 'WP_CONTENT_DIR' ) && dirname( WP_CONTENT_DIR ) ) {

			// If is Flywheel server and the content dir is defined
			$root_path = str_replace( '\\', '/', dirname( WP_CONTENT_DIR ) );

		}

		// Let third party to modify the config root path
		return apply_filters( 'hmwp_root_path', trailingslashit( $root_path ) );

	}

	/**
	 * Get the relative path to the home root of the WordPress installation
	 *
	 * @return string Full filesystem path to the root of the WordPress installation
	 */
	public static function getHomeRootPath() {
		$home_root = '/';

		// If it's multisite amd the main site path is defined
		if ( HMWP_Classes_Tools::isMultisites() && defined( 'PATH_CURRENT_SITE' ) ) {
			// Set the home root path as the main website
			$path = PATH_CURRENT_SITE;
		} else {
			// Set the home root path from the site url
			$path = wp_parse_url( site_url(), PHP_URL_PATH );
		}

		if ( $path ) {
			// If there is a sub-path ...
			$home_root = trailingslashit( $path );
		}

		return apply_filters( 'hmwp_home_root', $home_root );
	}

	/**
	 * Retrieves the WordPress configuration file path if it exists.
	 *
	 * @return string|false Returns the path to the wp-config.php file if found, or false if not found.
	 */
	public static function getConfigFile() {

		//Initialize WordPress Filesystem
		$wp_filesystem = HMWP_Classes_ObjController::initFilesystem();

		// Check config file in the root directory
		if ( $wp_filesystem->exists( trailingslashit(self::getRootPath()) . 'wp-config.php' ) ) {
			return trailingslashit(self::getRootPath()) . 'wp-config.php';
		}

		// Get the absolute path by default
		$abs_path = str_replace( '\\', '/', ABSPATH );

		// Check config file in absolute path
		if ( $wp_filesystem->exists( $abs_path . 'wp-config.php' ) ) {
			return $abs_path . 'wp-config.php' ;
		}

		// Check config file in the parent path
		if ( $wp_filesystem->exists( dirname( $abs_path ) . '/wp-config.php' ) ) {
			return dirname( $abs_path ) . '/wp-config.php' ;
		}

		return false;
	}

	/**
	 * Set the header for the response based on the given type.
	 *
	 * @param  string  $type  The type of header to set (e.g., 'json', 'html', 'text', 'text/xml', 'application/xml').
	 *
	 * @return void
	 */
	public static function setHeader( $type ) {
		switch ( $type ) {
			case 'json':
				header( 'Content-Type: application/json' );
				break;
			case 'html':
				header( "Content-type: text/html" );
				break;
			case 'text':
				header( "Content-type: text/plain" );
				break;
			case 'text/xml':
				header( 'Content-Type: text/xml' );
				break;
			case 'application/xml':
				header( 'Content-Type: application/xml' );
				break;
		}
	}

	/**
	 * Get a value from $_POST / $_GET
	 * if unavailable, take a default value
	 *
	 * @param  string  $key  Value key
	 * @param  mixed  $defaultValue  (optional)
	 * @param  boolean  $keep_newlines  Keep the new lines in variable in case of texareas
	 *
	 * @return array|false|string Value
	 */
	public static function getValue( $key = null, $defaultValue = false, $keep_newlines = false ) {
		if ( ! isset( $key ) || $key == '' ) {
			return false;
		}

		//Get the parameters based on the form method
		//Sanitize each parameter based on the parameter type
		$ret = ( isset( $_POST[ $key ] ) ? $_POST[ $key ] : ( isset( $_GET[ $key ] ) ? $_GET[ $key ] : $defaultValue ) ); //phpcs:ignore

		if ( is_string( $ret ) === true ) {
			if ( $keep_newlines === false ) {

				// Validate the param based on its type
				if ( in_array( $key, array( 'hmwp_email_address', 'email', 'user_email', 'hmwp_email', 'hmwp_notification_email', 'whitelist_ip', 'banlist_ip', 'log', 'ip' ) ) ) {
					// Validate email address, logs and ip addresses
					$ret = preg_replace( '/[^A-Za-z0-9-_.+*#:~@\!\'\/]/', '', $ret );
				} elseif ( strpos( $key , '_message') !== false || in_array( $key, array_keys( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Translate' )->getStrings() ) ) ) {
					// Validate email address, logs and ip addresses
					$ret = preg_replace( '/[^A-Za-z0-9-_.+*#:~\!\'\n\r\s\/]@/', '', $ret );
				} elseif ( $key == 'hmwp_disable_name' ) {
					// Validate plugin disable parameter
					$ret = preg_replace( '/[^A-Za-z0-9-_]/', '', $ret );
				} elseif ( $key == 'hmwp_admin_url' ) {
					// Validate new admin path
					$ret = preg_replace( '/[^A-Za-z0-9-_.]/', '', $ret );
				} elseif ( in_array( $key, array( 'redirect_to', 'hmwp_login_page_logo', 'hmwp_login_page_bg_image', 'hmwp_login_page_logo_url' ) ) ) { //validate url parameter
					$ret = preg_replace( '/[^A-Za-z0-9&.\/?:@\-_=#]/', '', $ret );
				} else {
					// Validate the rest of the fields
					$ret = preg_replace( '/[^A-Za-z0-9-_.\/]/', '', $ret );
				}
				//Sanitize the text field
				$ret = sanitize_text_field( $ret );

			} else {

				//Validate the text areas
				$ret = preg_replace( '/[^A-Za-z0-9-_.+*#:~\!\'\n\r\s\/]@/', '', $ret );

				//Sanitize the textarea
				if ( function_exists( 'sanitize_textarea_field' ) ) {
					$ret = sanitize_textarea_field( $ret );
				}
			}
		}

		//Return the unsplash validated and sanitized value
		return wp_unslash( $ret );
	}

	/**
	 * Determines whether the permalink structure ends with a trailing slash.
	 *
	 * @return bool True if the permalink structure ends with a trailing slash, false otherwise.
	 */
	public static function isTrailingslashit() {
		// Check if the permalink structure ends with a trailing slash and return true or false accordingly
		return ( '/' === substr( get_option( 'permalink_structure' ), - 1, 1 ) );
	}

	/**
	 * Determine if a key is set in the request data
	 *
	 * @param  string|null  $key  The key to check in the POST or GET data
	 *
	 * @return bool
	 */
	public static function getIsset( $key = null ) {
		// Check if the key is not set or is an empty string, return false early
		if ( ! isset( $key ) || $key == '' ) {
			return false;
		}

		return isset( $_POST[ $key ] ) || isset( $_GET[ $key ] ); //phpcs:ignore
	}

	/**
	 * Show the notices to WP
	 *
	 * @param  string  $message
	 * @param  string  $type
	 *
	 * @return string
	 */
	public static function showNotices( $message, $type = '' ) {

		//Initialize WordPress Filesystem
		$wp_filesystem = HMWP_Classes_ObjController::initFilesystem();

		if ( $wp_filesystem->exists( _HMWP_THEME_DIR_ . 'Notices.php' ) ) {
			ob_start();
			include _HMWP_THEME_DIR_ . 'Notices.php';
			$message = ob_get_contents();
			ob_end_clean();
		}

		return $message;
	}

	/**
	 * Perform a remote GET request to the specified URL with optional parameters and options.
	 *
	 * @param  string  $url  The URL to send the GET request to.
	 * @param  array  $params  Optional query parameters to be appended to the URL.
	 * @param  array  $options  Optional request options for customization.
	 *
	 * @return string|false      The cleaned response body on success, or false on failure.
	 */
	public static function hmwp_remote_get( $url, $params = array(), $options = array() ) {

		$parameters = '';
		if ( ! empty( $params ) ) {
			foreach ( $params as $key => $value ) {
				if ( $key <> '' ) {
					// Encode the value: a + or a quote must reach the server as sent
					$parameters .= ( $parameters == "" ? "" : "&" ) . $key . "=" . ( is_scalar( $value ) ? rawurlencode( (string) $value ) : '' );
				}
			}

			if ( $parameters <> '' ) {
				$url .= ( ( strpos( $url, "?" ) === false ) ? "?" : "&" ) . $parameters;
			}
		}

		$response = self::hmwp_wpcall( $url, $params, $options );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return self::cleanResponce( wp_remote_retrieve_body( $response ) ); //clear and get the body

	}


	/**
	 * Perform a remote POST request to the specified URL with given parameters and options.
	 *
	 * @param  string  $url  The URL to which the POST request is sent.
	 * @param  array  $params  The parameters to include in the POST request. Default is an empty array.
	 * @param  array  $options  Additional options for the request. Default is an empty array.
	 *
	 * @return mixed             The cleaned response body on success, or false if an error occurs.
	 */
	public static function hmwp_remote_post( $url, $params = array(), $options = array() ) {
		$options['method'] = 'POST';

		$response = self::hmwp_wpcall( $url, $params, $options );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return self::cleanResponce( wp_remote_retrieve_body( $response ) ); //clear and get the body

	}

	/**
	 * Verify a signed reply from the account server with the baked-in public key.
	 *
	 * Stops a fake "valid" server (a DNS or hosts redirect of account.wpghost.com)
	 * from answering for the real one. Non-breaking during rollout: with no key
	 * set it is a no-op, and an unsigned reply only fails when signing is required.
	 *
	 * @param  string  $body       The raw response body that was signed.
	 * @param  string  $signature  The base64 signature from the response header.
	 *
	 * @return bool True if the reply may be trusted.
	 */
	public static function verifyApiSignature( $body, $signature ) {
		// No key yet: signatures are not enforced (transition).
		if ( ! defined( 'HMWP_API_PUBLIC_KEY' ) || HMWP_API_PUBLIC_KEY === '' ) {
			return true;
		}

		$required = ( defined( 'HMWP_REQUIRE_SIGNED_API' ) && HMWP_REQUIRE_SIGNED_API );

		// No signature on the reply: block only when signing is required.
		if ( ! is_string( $signature ) || $signature === '' ) {
			return ! $required;
		}

		$sig = base64_decode( $signature, true );
		if ( $sig === false ) {
			return false;
		}

		// Ed25519 (libsodium, PHP 7.2+). On PHP 7.0/7.1 without sodium_compat we
		// cannot verify, so defer to the rollout rule instead of locking sites out.
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return ! $required;
		}

		// A wrong-length signature makes sodium throw, so reject it as unverifiable
		// rather than fatal on a malformed or hostile X-WPG-Signature header.
		if ( strlen( $sig ) !== SODIUM_CRYPTO_SIGN_BYTES ) {
			return false;
		}

		// One or more base64 public keys, comma separated, so a key rotation can
		// ship the new key next to the old one. The server signs the raw body.
		foreach ( explode( ',', HMWP_API_PUBLIC_KEY ) as $pub ) {
			$key = base64_decode( trim( $pub ), true );
			if ( $key !== false && strlen( $key ) === 32
			     && sodium_crypto_sign_verify_detached( $sig, (string) $body, $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a URL points at the account server (or the AI endpoint, which a
	 * staging site may move with the hmwp_ai_api filter).
	 *
	 * @param  string  $url  The request URL.
	 *
	 * @return bool
	 */
	public static function isAccountUrl( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host === '' ) {
			return false;
		}

		$trusted = array( _HMWP_API_SITE_, _HMWP_ACCOUNT_SITE_, apply_filters( 'hmwp_ai_api', _HMWP_API_SITE_ ) );
		foreach ( $trusted as $site ) {
			if ( $host === strtolower( (string) wp_parse_url( $site, PHP_URL_HOST ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Merge and set default remote options.
	 *
	 * @param  array  $options  Custom options to merge with the default remote options.
	 *
	 * @return array The merged options array.
	 */
	public function add_remote_options( $options, $url = null ) {

		// The licence and account tokens only go to the account server. Third
		// party calls (e.g. the QUIC.cloud IP list) get the old defaults and no
		// headers. The update checker passes no URL; it only calls the account server.
		if ( $url !== null && ! self::isAccountUrl( $url ) ) {
			return array_replace_recursive( array(
				'sslverify' => _HMWP_CHECK_SSL_,
				'method'    => 'GET',
				'timeout'   => 10,
			), $options );
		}

		return array_replace_recursive( array(
				// Always verify the account server's certificate. This used to follow
				// whether this site runs on HTTPS, which says nothing about the remote
				// server: on an HTTP-only site anyone on the network path could answer
				// for the account server, and its replies set plugin options and the
				// update download URL.
				'sslverify' => true,
				'method'    => 'GET',
				'timeout'   => 10,
				'headers'   => array(
					'TOKEN'     => HMWP_Classes_Tools::getOption( 'hmwp_token' ),
					'API-TOKEN' => HMWP_Classes_Tools::getOption( 'api_token' ),
					'USER-URL'  => site_url(),
					'LANG'      => get_bloginfo( 'language' ),
					'VER'       => HMWP_VERSION
				)
			), $options );
	}

	/**
	 * Makes a remote request to the specified URL using WordPress HTTP API.
	 *
	 * @param  string  $url  The URL to send the request to.
	 * @param  array  $params  The parameters to send with the request.
	 * @param  array  $options  Additional options for the HTTP request.
	 *
	 * @return array|WP_Error   The response or WP_Error on failure.
	 */
	public static function hmwp_wpcall( $url, $params, $options ) {
		// Apply filters to the options array before making the request
		$options = apply_filters( 'hmwp_wpcall_options', $options, $url );

		if ( $options['method'] == 'POST' ) {
			// Check if the method is POST and handle accordingly

			$options['body'] = $params;
			unset( $options['method'] );
			$response = wp_remote_post( $url, $options );

		} else {

			// Make a POST request to the provided URL with the specified options
			unset( $options['method'] );
			$response = wp_remote_get( $url, $options );

		}

		// Trigger debug action to log the remote request details for debugging purposes
		do_action( 'hmwp_debug_request', $url, $options, $response );

		// Keep the result of the last call for the details of the connection notice
		$failed          = is_wp_error( $response );
		self::$last_call = array(
			'code'    => $failed ? (string) $response->get_error_code() : '',
			'message' => $failed ? (string) $response->get_error_message() : '',
			'status'  => $failed ? 0 : (int) wp_remote_retrieve_response_code( $response ),
			'time'    => time(),
		);

		return $response;
	}

	/**
	 * Result of the last remote call: code, message, status and time
	 *
	 * @var array
	 */
	protected static $last_call = array();

	/**
	 * Why the last remote call failed, as a closed block for the connection notice
	 *
	 * @return string
	 */
	public static function getConnectionDetails() {
		if ( empty( self::$last_call ) ) {
			return '';
		}

		$host    = (string) wp_parse_url( _HMWP_API_SITE_, PHP_URL_HOST );
		$message = self::$last_call['message'];
		$status  = self::$last_call['status'];
		$curl    = preg_match( '/cURL error (\d+)/i', $message, $found ) ? (int) $found[1] : 0;

		if ( $status && ( $status < 200 || $status > 299 ) ) {
			/* translators: 1: Website address, 2: HTTP error number. */
			$reason = sprintf( esc_html__( '%1$s answered with error %2$s.', 'hide-my-wp' ), esc_html( $host ), (int) $status );
		} elseif ( $status ) {
			/* translators: %s: Website address. */
			$reason = sprintf( esc_html__( 'The answer from %s could not be read. A proxy or firewall on your server may have changed it.', 'hide-my-wp' ), esc_html( $host ) );
		} elseif ( 'http_request_not_executed' === self::$last_call['code'] || preg_match( '/blocked requests through HTTP/i', $message ) ) {
			$reason = esc_html__( 'Outgoing requests are blocked on this website. Check WP_HTTP_BLOCK_EXTERNAL in wp-config.php.', 'hide-my-wp' );
		} elseif ( 6 === $curl || preg_match( '/resolve host|getaddrinfo|name or service not known/i', $message ) ) {
			/* translators: %s: Website address. */
			$reason = sprintf( esc_html__( 'Your server can\'t look up %s. Ask your host to check the server\'s DNS settings.', 'hide-my-wp' ), esc_html( $host ) );
		} elseif ( in_array( $curl, array( 35, 51, 53, 54, 58, 59, 60, 77, 83 ), true ) || preg_match( '/\bSSL\b|certificate/i', $message ) ) {
			$reason = esc_html__( 'The secure connection failed (SSL). Ask your host to update the server\'s certificate list.', 'hide-my-wp' );
		} else {
			/* translators: %s: Website address. */
			$reason = sprintf( esc_html__( 'Your server can\'t connect to %s. Ask your host to check outgoing connections (firewall).', 'hide-my-wp' ), esc_html( $host ) );
		}

		// No address with parameters in the technical line
		$raw = $status ? 'HTTP ' . $status : trim( self::$last_call['code'] . ': ' . preg_replace( '/\?\S+/', '', wp_strip_all_tags( $message ) ), ': ' );

		return '<details style="margin-top:8px"><summary style="cursor:pointer">' . esc_html__( 'Show details', 'hide-my-wp' ) . '</summary>'
		       . '<p>' . $reason . '</p>'
		       . '<p><code>' . esc_html( substr( $raw, 0, 300 ) ) . '</code> ' . esc_html( wp_date( 'Y-m-d H:i:s', self::$last_call['time'] ) ) . '</p></details>';
	}

	/**
	 * Perform a local HTTP GET request with specific options.
	 *
	 * @param  string  $url  The URL to be requested.
	 * @param  array  $options  Additional options for the HTTP request. Defaults include 'sslverify' as true and 'timeout' as 10 seconds. A loopback self-call retries unverified if the server can't validate its own certificate.
	 *
	 * @return array|WP_Error    The response received from the HTTP request or a WP_Error object in case of an error.
	 */
	public static function hmwp_localcall( $url, $options = array() ) {
		// Verify the SSL certificate by default
		$options = array_merge( array(
			'sslverify' => true,
			'timeout'   => 10,
		), $options );

		// Perform a GET request using the WordPress HTTP API with the provided options
		$response = wp_remote_get( $url, $options );

		// A call to the website's own address may retry without SSL verification when the server
		// can't validate its own certificate on loopback. An external URL is always verified.
		if ( is_wp_error( $response ) && ! empty( $options['sslverify'] ) &&
		     wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$options['sslverify'] = false;
			$response = wp_remote_get( $url, $options );
		}

		// Check if the response has an error
		if ( is_wp_error( $response ) ) {
			// Trigger debug action to log details of the failed local request for debugging purposes
			do_action( 'hmwp_debug_local_request', $url, $options, $response );
		}

		// Return the response received or the error object
		return $response;
	}

	/**
	 * Cleans the provided response by trimming specific characters.
	 *
	 * @param  string  $response  The response string to be cleaned
	 *
	 * @return string  The cleaned response string
	 */
	private static function cleanResponce( $response ) {
		return trim( $response, '()' );
	}

	/**
	 * Determines if the "Content-Type" header matches any of the specified types.
	 *
	 * @param  array  $types  List of content types to check against. Default is ['text/html', 'text/xml'].
	 *
	 * @return bool  Returns true if a "Content-Type" header matching one of the specified types is found, otherwise false.
	 */
	public static function isContentHeader( $types = array( 'text/html', 'text/xml' ) ) {
		// Get the list of headers sent by the server or PHP script
		$headers = headers_list();

		// Check if headers and content types list are not empty
		if ( ! empty( $headers ) && ! empty( $types ) ) {
			// Loop through each header
			foreach ( $headers as $value ) {
				// Check if the header contains a colon (to ensure it's properly formatted)
				if ( strpos( $value, ':' ) !== false ) {
					// Look for "Content-Type" within the header
					if ( stripos( $value, 'Content-Type' ) !== false ) {

						// Loop through the provided list of content types to find a match
						foreach ( $types as $type ) {
							// Check if the header value contains the current content type
							if ( stripos( $value, $type ) !== false ) {
								// Return true if a match is found
								return true;
							}
						}

						// Return false if no match is found within this "Content-Type" header
						return false;

					}
				}
			}
		}

		// Return false if no headers or no matches for any content type are found
		return false;
	}


	/**
	 * Determine if the server is running Apache or a compatible server type.
	 *
	 * This method checks multiple criteria to identify if the server is Apache or
	 * a similar server type, such as LiteSpeed or SiteGround.
	 *
	 * - If a custom server type is set in the options, it validates against predefined types.
	 * - If a custom server type is defined as a constant, it verifies if it matches Apache.
	 * - It excludes Flywheel servers, as they force Nginx.
	 * - Falls back to checking a global variable that indicates if the server is Apache.
	 *
	 * @return bool True if the server is identified as Apache or a similar type, false otherwise.
	 */
	public static function isApache() {
		global $is_apache;

		// Check if custom server type is defined in options
		if ( self::getRulesServerType() <> 'auto' ) {
			// Return true if the custom server type matches Apache or similar types
			return in_array( self::getRulesServerType(), array(
				'apache',
				'litespeed',
				'siteground'
			) );
		}

		// Check if custom server type is defined as a constant and matches Apache
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'apache' ) {
			return true;
		}

		// Check if the server is Flywheel, which forces Nginx, thus not Apache
		if ( self::isFlywheel() ) {
			return false;
		}

		// Return the global variable indicating if the server is Apache
		return $is_apache;
	}

	/**
	 * Determines if the mod_rewrite module is enabled in the server.
	 *
	 * @return bool True if mod_rewrite is active, false otherwise.
	 */
	public static function isModeRewrite() {
		if ( function_exists( 'apache_get_modules' ) ) {
			$modules = apache_get_modules();
			if ( ! empty( $modules ) ) {
				return in_array( 'mod_rewrite', $modules );
			}
		}

		return true;
	}

	/**
	 * Determine if the server environment is running on LiteSpeed.
	 *
	 * This method checks multiple conditions, including custom-defined settings,
	 * server constants, and server-specific headers, to ascertain if the server
	 * environment is using LiteSpeed.
	 *
	 * @return bool True if the server environment is LiteSpeed, false otherwise.
	 */
	public static function isLitespeed() {
		$litespeed = false;
		// Check if server type is custom defined in the options and matches LiteSpeed
		if ( self::getRulesServerType() <> 'auto' ) {
			return ( self::getRulesServerType() == 'litespeed' );
		}
		// Check if server type is custom defined as a constant and matches LiteSpeed
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'litespeed' ) {
			return true;
		}
		// Check server software name for "LiteSpeed"
		if ( isset( $_SERVER['SERVER_SOFTWARE'] ) && stripos( $_SERVER['SERVER_SOFTWARE'], 'LiteSpeed' ) !== false ) { //phpcs:ignore
			$litespeed = true;
			// Check server name for "LiteSpeed"
		} elseif ( isset( $_SERVER['SERVER_NAME'] ) && stripos( $_SERVER['SERVER_NAME'], 'LiteSpeed' ) !== false ) { //phpcs:ignore
			$litespeed = true;
			// Check for LiteSpeed-specific headers
		} elseif ( isset( $_SERVER['X-Litespeed-Cache-Control'] ) ) {
			$litespeed = true;
		}
		// Return false if the server is detected as Flywheel, since it's not LiteSpeed
		if ( self::isFlywheel() ) {
			return false;
		}

		// Return the LiteSpeed detection result
		return $litespeed;
	}

	/**
	 * Determines if the server is using Lighttpd as its server software.
	 *
	 * @return bool True if the server software is Lighttpd, false otherwise.
	 */
	public static function isLighthttp() {
		return ( isset( $_SERVER['SERVER_SOFTWARE'] ) && stripos( $_SERVER['SERVER_SOFTWARE'], 'lighttpd' ) !== false ); //phpcs:ignore
	}

	/**
	 * Check if the environment is running on AWS infrastructure.
	 *
	 * @return bool True if the environment is identified as AWS, false otherwise.
	 */
	public static function isAWS() {
		// Check if a custom-defined server type matches Bitnami (used in AWS infrastructure)
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			return ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'bitnami' );
		}

		// Check if the document root contains '/bitnami/', which is often used in AWS setups
		if ( isset( $_SERVER["DOCUMENT_ROOT"] ) && strpos( $_SERVER["DOCUMENT_ROOT"], "/bitnami/" ) ) { //phpcs:ignore
			return true;
		}

		// Retrieve the list of headers sent by the server
		$headers = headers_list();

		// Loop through the headers to check for the AWS CloudFront header 'x-amz-cf-id'
		foreach ( $headers as $header ) {
			if ( strpos( $header, 'x-amz-cf-id' ) !== false ) {
				return true;
			}
		}

		// Return false if none of the conditions above indicate AWS infrastructure
		return false;
	}

	/**
	 * Check if the current WordPress installation supports multisite.
	 *
	 * @return bool
	 */
	public static function isMultisites() {
		return is_multisite();
	}

	/**
	 * Determines if the current WordPress installation is a multisite setup with path-based rather than subdomain-based URLs.
	 *
	 * @return bool True if the installation is multisite and uses path-based URLs, false otherwise.
	 */
	public static function isMultisiteWithPath() {
		return ( is_multisite() && ( ( defined( 'SUBDOMAIN_INSTALL' ) && ! SUBDOMAIN_INSTALL ) || ( defined( 'VHOST' ) && VHOST == 'no' ) ) );
	}

	/**
	 * Determine if the server is running Nginx.
	 *
	 * @return bool
	 */
	public static function isNginx() {
		global $is_nginx;

		// Check if a custom-defined server type matches Nginx
		$type = self::getRulesServerType();

		// Local can run Nginx or Apache, so it is detected below
		if ( $type <> 'auto' && $type <> 'local' ) {
			// Cloud Panel runs on Nginx
			return in_array( $type, array( 'nginx', 'cloudpanel' ) );
		}

		// Return true if the custom server type constant matches Nginx
		if ( defined( 'HMWP_SERVER_TYPE' ) ) {
			return ( strtolower( HMWP_SERVER_TYPE ) == 'nginx' );
		}

		if ( HMWP_Classes_Tools::isWpengine() ){
			return false;
		}

		return ( $is_nginx || ( isset( $_SERVER['SERVER_SOFTWARE'] ) && ( stripos( $_SERVER['SERVER_SOFTWARE'], 'nginx' ) !== false || stripos( $_SERVER['SERVER_SOFTWARE'], 'TasteWP' ) !== false || preg_match( '/openresty|angie|tengine/i', $_SERVER['SERVER_SOFTWARE'] ) ) ) ); //phpcs:ignore
	}

	/**
	 * Name of the hosting company that installed WP Ghost on this site
	 *
	 * @return string Empty on every other site.
	 */
	public static function getHostName() {
		return trim( (string) self::getOption( 'hmwp_host' ) );
	}

	/**
	 * Check if the website runs on Caddy or on FrankenPHP, which is built on Caddy
	 *
	 * @return bool
	 */
	public static function isCaddy() {
		return self::isServerSoftware( 'caddy', '/caddy|frankenphp/i' );
	}

	/**
	 * Check if the website runs on Lighttpd
	 *
	 * @return bool
	 */
	public static function isLighttpd() {
		return self::isServerSoftware( 'lighttpd', '/lighttpd/i' );
	}

	/**
	 * Servers that read the rules from hidemywp.conf, included once in the server config
	 *
	 * @return bool
	 */
	public static function isIncludeServer() {
		return ( self::isNginx() || self::isCaddy() || self::isLighttpd() );
	}

	/**
	 * Selected Server Type first, then the constant, then the name the server gives
	 *
	 * @param string $type Server Type value.
	 * @param string $pattern Regex for the server name.
	 *
	 * @return bool
	 */
	private static function isServerSoftware( $type, $pattern ) {
		if ( self::getRulesServerType() <> 'auto' ) {
			return ( self::getRulesServerType() == $type );
		}

		if ( defined( 'HMWP_SERVER_TYPE' ) ) {
			return ( strtolower( HMWP_SERVER_TYPE ) == $type );
		}

		return ( isset( $_SERVER['SERVER_SOFTWARE'] ) && preg_match( $pattern, (string) $_SERVER['SERVER_SOFTWARE'] ) ); //phpcs:ignore
	}

	/**
	 * Name of the web server that answers, for the Server Type option
	 *
	 * @return string Empty when the server doesn't give a name.
	 */
	public static function getServerName() {
		$soft  = isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) $_SERVER['SERVER_SOFTWARE'] : ''; //phpcs:ignore
		$names = array( 'openresty' => 'OpenResty', 'angie' => 'Angie', 'tengine' => 'Tengine', 'nginx' => 'Nginx', 'frankenphp' => 'FrankenPHP', 'caddy' => 'Caddy', 'lighttpd' => 'Lighttpd', 'litespeed' => 'LiteSpeed', 'apache' => 'Apache', 'microsoft-iis' => 'IIS Windows' );
		foreach ( $names as $key => $name ) {
			if ( stripos( $soft, $key ) !== false ) {
				return $name;
			}
		}

		return trim( (string) preg_replace( '/[^A-Za-z0-9 _-].*$/', '', $soft ) );
	}

	/**
	 * Get the server the request runs on when it does not fit the selected Server Type.
	 *
	 * @return string Apache, LiteSpeed, Nginx or IIS. Empty when they fit or the server is not sure.
	 */
	public static function getServerMismatch() {
		$type = HMWP_Classes_Tools::getOption( 'hmwp_server_type' );
		$soft = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( (string) $_SERVER['SERVER_SOFTWARE'] ) : ''; //phpcs:ignore

		// Only the plain server choices and WP Engine are checked. Hosting presets can mix servers.
		$selected = array(
			'apache'     => 'htaccess',
			'litespeed'  => 'htaccess',
			'siteground' => 'htaccess',
			'nginx'      => 'nginx',
			'cloudpanel' => 'nginx',
			'iis'        => 'iis',
			'caddy'      => 'caddy',
			'lighttpd'   => 'lighttpd',
			'wpengine'   => 'wpengine',
		);

		if ( $soft === '' || ! isset( $selected[ $type ] ) ) {
			return '';
		}

		// WP Engine sets its own server values on every request
		if ( $type === 'wpengine' && ( isset( $_SERVER['IS_WPE'] ) || isset( $_SERVER['HTTP_X_WPE_SSL'] ) || isset( $_SERVER['HTTP_X_WPENGINE_PHP_VERSION'] ) ) ) { //phpcs:ignore
			return '';
		}

		$found = array();
		$names = array(
			'litespeed'     => array( 'LiteSpeed', 'htaccess' ),
			'apache'        => array( 'Apache', 'htaccess' ),
			'nginx'         => array( 'Nginx', 'nginx' ),
			'angie'         => array( 'Angie', 'nginx' ),
			'openresty'     => array( 'OpenResty', 'nginx' ),
			'tengine'       => array( 'Tengine', 'nginx' ),
			'caddy'         => array( 'Caddy', 'caddy' ),
			'frankenphp'    => array( 'FrankenPHP', 'caddy' ),
			'lighttpd'      => array( 'Lighttpd', 'lighttpd' ),
			'microsoft-iis' => array( 'IIS', 'iis' ),
		);
		foreach ( $names as $key => $server ) {
			if ( strpos( $soft, $key ) !== false ) {
				$found[ $server[0] ] = $server[1];
			}
		}

		// Sure only when the server names one kind, and it is not the selected kind
		if ( count( array_unique( $found ) ) !== 1 || in_array( $selected[ $type ], $found, true ) ) {
			return '';
		}

		$found = array_keys( $found );

		return (string) $found[0];
	}

	/**
	 * The Server Type that decides where the rules are written.
	 * Hosting presets, and a choice the server clearly contradicts, use Autodetect.
	 *
	 * @return string
	 */
	public static function getRulesServerType() {
		$type = HMWP_Classes_Tools::getOption( 'hmwp_server_type' );

		// Hosting presets run on Apache or Nginx: detect the server like Autodetect
		if ( in_array( $type, array( 'local', 'inmotion', 'bitnami', 'godaddy' ), true ) ) {
			return 'auto';
		}

		// The server names another kind than the one selected: write the rules for the server that answers
		if ( self::getServerMismatch() <> '' ) {
			return 'auto';
		}

		return $type;
	}

	/**
	 * Show the warning when the selected Server Type does not fit the server that answers.
	 *
	 * @return void
	 */
	public static function showServerMismatch() {
		if ( $server = self::getServerMismatch() ) {
			$types = array( 'apache' => 'Apache', 'litespeed' => 'LiteSpeed', 'siteground' => 'SiteGround', 'nginx' => 'Nginx', 'cloudpanel' => 'CloudPanel', 'iis' => 'IIS Windows', 'caddy' => 'Caddy', 'lighttpd' => 'Lighttpd', 'wpengine' => 'WP Engine' );
			$type  = self::getOption( 'hmwp_server_type' );
			/* translators: 1: Detected server name. 2: Selected server type. 3: Opening link HTML. 4: Closing link HTML. */
			HMWP_Classes_Error::setNotification( wp_kses_post( sprintf( __( 'This website runs on %1$s, but Server Type is set to %2$s. WP Ghost writes its rules for %1$s, so the paths keep working. Set Server Type to Autodetect in %3$sAdvanced > Compatibility%4$s to remove this notice.', 'hide-my-wp' ), '<strong>' . esc_html( $server ) . '</strong>', '<strong>' . esc_html( isset( $types[ $type ] ) ? $types[ $type ] : $type ) . '</strong>', '<a href="' . esc_url( HMWP_Classes_Tools::getSettingsUrl( 'hmwp_advanced&tab=compatibility' ) ) . '" class="text-white" style="text-decoration: underline">', '</a>' ) ), 'danger', false );
		}
	}

	/**
	 * Returns true if server is Wpengine
	 *
	 * @return boolean
	 */
	public static function isWpengine() {

		// Check if a custom-defined server type matches WPEngine
		if ( self::getRulesServerType() <> 'auto' ) {
			return ( self::getRulesServerType() == 'wpengine' );
		}

		// Return true if the custom server type constant matches WPEngine
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'wpengine' ) {
			return true;
		}

		return ( isset( $_SERVER['IS_WPE'] ) || isset( $_SERVER['HTTP_X_WPE_SSL'] ) || isset( $_SERVER['HTTP_X_WPENGINE_PHP_VERSION'] ) );
	}

	/**
	 * Returns true if server is Local by Flywheel
	 *
	 * @return boolean
	 */
	public static function isLocalFlywheel() {

		// Check if a custom-defined server type matches Local by Flywheel
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			return ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'local' );
		}

		return false;
	}

	/**
	 * Returns true if the site itself runs on localhost
	 *
	 * @return boolean
	 */
	public static function isLocalSite() {
		static $local = null;

		if ( $local === null ) {
			$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$local = ( in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) || substr( $host, - 10 ) === '.localhost' );
		}

		return (bool) apply_filters( 'hmwp_local_site', $local );
	}


	/**
	 * Returns true if server is Wpengine
	 *
	 * @return boolean
	 */
	public static function isFlywheel() {

		// Check if a custom-defined server type matches Flywheel
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			return ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'flywheel' );
		}

		// Return true if the custom server type constant matches Flywheel
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'flywheel' ) {
			return true;
		}

		if ( isset( $_SERVER['SERVER'] ) && stripos( $_SERVER['SERVER'], 'Flywheel' ) !== false ) { //phpcs:ignore
			return true;
		}

		return ( isset( $_SERVER['SERVER_SOFTWARE'] ) && stripos( $_SERVER['SERVER_SOFTWARE'], 'Flywheel' ) !== false ); //phpcs:ignore
	}

	/**
	 * Returns true if server is Inmotion
	 *
	 * @return boolean
	 */
	public static function isInmotion() {

		// Check if a custom-defined server type matches Inmotion
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			return ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'inmotion' );
		}

		// Return true if the custom server type constant matches Inmotion
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'inmotion' ) {
			return true;
		}

		return ( isset( $_SERVER['SERVER_ADDR'] ) && stripos( @gethostbyaddr( $_SERVER['SERVER_ADDR'] ), 'inmotionhosting.com' ) !== false ); //phpcs:ignore
	}

	/**
	 * Returns true if server is Godaddy
	 *
	 * @return boolean
	 */
	public static function isGodaddy() {

		// Check if a custom-defined server type matches Godaddy
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			return ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'godaddy' );
		}

		// Return true if the custom server type constant matches Nginx
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'godaddy' ) {
			return true;
		}

		return ( file_exists( ABSPATH . 'gd-config.php' ) );
	}

	/**
	 * Returns true if server is IIS
	 *
	 * @return boolean
	 */
	public static function isIIS() {
		global $is_IIS, $is_iis7;

		// Check if a custom-defined server type matches IIS Windows
		if ( self::getRulesServerType() <> 'auto' ) {
			return ( self::getRulesServerType() == 'iis' );
		}

		// Return true if the custom server type constant matches IIS
		if ( defined( 'HMWP_SERVER_TYPE' ) && strtolower( HMWP_SERVER_TYPE ) == 'iis' ) {
			return true;
		}

		return ( $is_iis7 || $is_IIS || ( isset( $_SERVER['SERVER_SOFTWARE'] ) && stripos( $_SERVER['SERVER_SOFTWARE'], 'microsoft-iis' ) !== false ) ); //phpcs:ignore
	}

	/**
	 * Determines if the operating system is Windows.
	 *
	 * @return bool True if the operating system is Windows, false otherwise.
	 */
	public static function isWindows() {
		return ( strtoupper( substr( PHP_OS, 0, 3 ) ) === 'WIN' );
	}

	/**
	 * Check if IIS has rewritten 2 structure enabled
	 *
	 * @return bool
	 */
	public static function isPHPPermalink() {
		if ( ! get_option( 'permalink_structure' ) || strpos( get_option( 'permalink_structure' ), 'index.php' ) !== false || stripos( get_option( 'permalink_structure' ), 'index.html' ) !== false || strpos( get_option( 'permalink_structure' ), 'index.htm' ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * Returns true if server is Godaddy
	 *
	 * @return boolean
	 */
	public static function isCloudPanel() {
		global $is_nginx;

		//If custom defined
		if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) <> 'auto' ) {
			if ( HMWP_Classes_Tools::getOption( 'hmwp_server_type' ) == 'cloudpanel' ) {
				$is_nginx = true;

				return true;
			}
		}

		return false;
	}


	/**
	 * Is a cache plugin installed in WordPress?
	 *
	 * @return bool
	 */
	public static function isCachePlugin() {
		return ( HMWP_Classes_Tools::isPluginActive( 'autoptimize/autoptimize.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'beaver-builder-lite-version/fl-builder.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'beaver-builder/fl-builder.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'breeze/breeze.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'cache-enabler/cache-enabler.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'comet-cache/comet-cache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'hummingbird-performance/wp-hummingbird.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'hyper-cache/plugin.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'jch-optimize/jch-optimize.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'litespeed-cache/litespeed-cache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'powered-cache/powered-cache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'sg-cachepress/sg-cachepress.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'w3-total-cache/w3-total-cache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'wp-asset-clean-up/wpacu.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'wp-fastest-cache/wpFastestCache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'wp-rocket/wp-rocket.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'wp-super-cache/wp-cache.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'swift-performance/performance.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'swift-performance-lite/performance.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'wp-core-web-vitals/wpcorewebvitals.php' ) ||
		         HMWP_Classes_Tools::isPluginActive( 'elementor/elementor.php' ) ||
		         WP_CACHE );
	}

	/**
	 * Check whether the plugin is active by checking the active_plugins list.
	 *
	 * @source wp-admin/includes/plugin.php
	 *
	 * @param  string  $plugin  Plugin folder/main file.
	 *
	 * @return boolean
	 */
	public static function isPluginActive( $plugin ) {
		// Initialize the active plugins list if it's not already set
		if ( empty( self::$active_plugins ) ) {

			// Check if it's a multisite setup
			if ( self::isMultisites() ) {

				// Get the list of plugins that are active sitewide, defaults to an empty array if none
				if ( ! $sitewide_plugins = get_site_option( 'active_sitewide_plugins' ) ) {
					$sitewide_plugins = array();
				}

				// Add the sitewide plugins to the active plugins list
				self::$active_plugins = array_keys( $sitewide_plugins );

				// Retrieve all sites in the multisite setup
				$sites = get_sites( array( 'number' => 10000, 'public' => 1, 'deleted' => 0, ) );

				// Loop through each site to collect active plugins
				foreach ( $sites as $site ) {
					// Switch to the current site
					switch_to_blog( $site->blog_id );

					// Retrieve active plugins for this site, defaults to an empty array if none
					$active_plugins = (array) get_option( 'active_plugins', array() );

					// Merge the site's active plugins into the global active plugins list
					self::$active_plugins = array_merge( self::$active_plugins, $active_plugins );

					// Restore to the original site
					restore_current_blog();
				}

				// Remove duplicate entries from the active plugins list
				if ( ! empty( self::$active_plugins ) ) {
					self::$active_plugins = array_unique( self::$active_plugins );
				}

			} else {
				// Regular single site setup - retrieve the active plugins directly
				self::$active_plugins = (array) get_option( 'active_plugins', array() );
			}
		}

		// Return whether the plugin is in the active plugins list
		return in_array( $plugin, self::$active_plugins, true );
	}

	/**
	 * Check whether the theme is active.
	 *
	 * @param  string  $name  Theme folder/main file.
	 *
	 * @return boolean
	 */
	public static function isThemeActive( $name ) {
		$theme = get_option( 'template' );

		if ( $theme ) {
			if ( strtolower( $theme ) == strtolower( $name ) || strtolower( $theme ) == strtolower( $name ) . ' child' || strtolower( $theme ) == strtolower( $name ) . ' child theme' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get all the plugin names
	 *
	 * @return array
	 */
	public static function getAllPlugins() {

		// Check if the HMWP option to hide all plugins is enabled
		if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_all_plugins' ) ) {
			// Ensure the get_plugins() function is included before use
			if ( ! function_exists( 'get_plugins' ) ) {
				include_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			// Retrieve all plugin file paths from WordPress
			$plugins = array_keys( get_plugins() );
		} else {
			// Retrieve only the active plugins from WordPress options
			$plugins = (array) get_option( 'active_plugins', array() );
		}

		// Check if WordPress is running as a multisite
		if ( self::isMultisites() ) {
			// Merge active plugins with any sitewide active plugins
			$plugins = array_merge( array_values( $plugins ), array_keys( get_site_option( 'active_sitewide_plugins' ) ) );
		}

		// Remove duplicate entries from the plugins array
		if ( ! empty( $plugins ) ) {
			$plugins = array_unique( $plugins );
		}

		return $plugins;
	}

	/**
	 * Get all the themes names
	 *
	 * @return array
	 */
	public static function getAllThemes() {

		if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_all_themes' ) ) {
			// Get the all network themes
			$themes = search_theme_directories();
		} else {

			// Get only the active theme
			$theme = wp_get_theme();

			if ( $theme->exists() && $theme->get_stylesheet() <> '' ) {
				$themes[ $theme->get_stylesheet() ] = array(
					'theme_root' => $theme->get_theme_root()
				);

				// If it's a child theme, search and include also the parent
				if( stripos( $theme->get_stylesheet(), '-child' ) !== false ) {
					$parent_theme = str_ireplace( '-child', '', $theme->get_stylesheet() );
					$all_themes = search_theme_directories();

					if (!empty($all_themes)){
						foreach ( $all_themes as $theme => $value ) {
							if( stripos( $theme, $parent_theme ) !== false ) {
								$themes[ $theme ] = $value;
							}
						}
					}

				}
			}
		}

		return $themes;
	}

	/**
	 * Get Relative path for the current blog in case of WP Multisite
	 *
	 * @param $url
	 *
	 * @return string
	 */
	public static function getRelativePath( $url ) {

		if ( $url <> '' ) {
			// Get the relative url path
			$url = wp_make_link_relative( $url );

			// Get the relative domain
			$domain = site_url();

			// f WP Multisite, get the root domain
			if ( self::isMultisiteWithPath() ) {
				$domain = network_site_url();
			}

			// Get relative path and exclude any root domain from URL
			if($domain = wp_make_link_relative( trim($domain , '/') )){
				$url = str_replace( $domain, '', $url );
			}

			//remove the domain path if exists
			if ( self::isMultisiteWithPath() && defined( 'PATH_CURRENT_SITE' ) && PATH_CURRENT_SITE <> '/' ) {
				$url = str_replace( rtrim( PATH_CURRENT_SITE, '/' ), '', $url );
			}
		}

		return trailingslashit( $url );
	}

	/**
	 * Check if wp-content is changed and set in a different location
	 *
	 * @ver 7.0.12
	 *
	 * @return bool
	 */
	public static function isDifferentWPContentPath() {
		$homepath = '';
		if ( wp_parse_url( site_url(), PHP_URL_PATH ) ) {
			$homepath = ltrim( wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		}

		if ( $homepath <> '/' ) {
			$contenturl = ltrim( wp_parse_url( content_url(), PHP_URL_PATH ), '/' );

			return ( strpos( $contenturl, $homepath . '/' ) === false );
		}

		return false;
	}

	/**
	 * Check if the upload file is placed on a different location
	 *
	 * @ver 7.0.12
	 *
	 * @return bool
	 */
	public static function isDifferentUploadPath() {
		return defined( 'UPLOADS' );
	}

	/**
	 * Empty the cache from other cache plugins when save the settings
	 */
	public static function emptyCache() {

		try {
			//Empty WordPress rewrites count for 404 error.
			//This happens when the rules are not saved through config file
			HMWP_Classes_Tools::saveOptions( 'file_mappings', array() );

			//For debugging
			do_action( 'hmwp_debug_cache', '' );

			// Flush WP object cache (works for built-in + many persistent cache drop-ins)
			if ( function_exists( 'wp_cache_flush' ) ) {
				wp_cache_flush();
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}

			// Flush rewrite rules (your stacktrace shows rewrite model involvement)
			if ( function_exists( 'flush_rewrite_rules' ) ) {
				flush_rewrite_rules( true );
			}

			// LiteSpeed Cache (Hostinger commonly uses LiteSpeed)
			if ( class_exists( 'LiteSpeed_Cache_API' ) ) {
				// Purge everything
				LiteSpeed_Cache_API::purge_all();
			} else {
				// Fallback hook used by LSCache
				do_action( 'litespeed_purge_all' );
			}

			// Page caches keep the HTML with the old paths, empty them too
			if ( function_exists( 'WP_Optimize' ) && is_object( WP_Optimize() ) && method_exists( WP_Optimize(), 'get_page_cache' ) ) {
				$wpo = WP_Optimize()->get_page_cache();
				if ( is_object( $wpo ) && method_exists( $wpo, 'purge' ) ) {
					$wpo->purge();
				}
			}
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
			}
			if ( function_exists( 'w3tc_flush_all' ) ) {
				w3tc_flush_all();
			}
			if ( function_exists( 'wp_cache_clear_cache' ) ) {
				wp_cache_clear_cache();
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache();
			}
			// SpinupWP keeps pages in the Nginx cache of the server
			if ( function_exists( 'spinupwp_purge_site' ) ) {
				spinupwp_purge_site();
			}
			if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
				autoptimizeCache::clearall();
			}
			do_action( 'wpfc_clear_all_cache' );
			do_action( 'breeze_clear_all_cache' );
			do_action( 'wphb_clear_page_cache' );
			do_action( 'cache_enabler_clear_complete_cache' );

			// Redis Object Cache (Till Krüss plugin)
			if ( function_exists( 'redis_cache_flush' ) ) {
				redis_cache_flush();
			}
			if ( class_exists( 'RedisCache' ) && method_exists( 'RedisCache', 'flush' ) ) {
				\RedisCache::flush();
			}

			// Redis Cache Pro
			if ( class_exists( '\RedisCachePro\Plugin' ) && method_exists( '\RedisCachePro\Plugin', 'instance' ) ) {
				$plugin = \RedisCachePro\Plugin::instance();
				if ( $plugin && method_exists( $plugin, 'flush' ) ) {
					$plugin->flush();
				}
			}

			// OPcache reset (this is often the “it keeps using old wp-config” fix)
			if ( function_exists( 'opcache_reset' ) ) {
				@opcache_reset();
			}
		} catch ( Exception $e ) {

		}

	}

	/**
	 * Flush the WordPress rewrites
	 */
	public static function flushWPRewrites() {
		if ( HMWP_Classes_Tools::isPluginActive( 'woocommerce/woocommerce.php' ) ) {
			update_option( 'woocommerce_queue_flush_rewrite_rules', 'yes' );
		}

	}

	/**
	 * Called on plugin activation
	 *
	 * @throws Exception
	 */
	public function hmwp_activate() {
		set_transient( 'hmwp_activate', true );

		// Download the Geo Country database in the background
		set_transient( 'hmwp_geoip_download', 1 );

		//set restore settings option on plugin activate
		$lastsafeoptions = self::getOptions( true );
		if ( isset( $lastsafeoptions['hmwp_mode'] ) && ( $lastsafeoptions['hmwp_mode'] == 'ninja' || $lastsafeoptions['hmwp_mode'] == 'lite' ) ) {
			set_transient( 'hmwp_restore', true );
		}

		// Initialize the compatibility with other plugins
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Compatibility' )->install();
	}

	/**
	 * Called on plugin deactivation
	 * Remove all the rewrite rules on deactivation
	 *
	 * @throws Exception
	 */
	public function hmwp_deactivate() {
		//Get the default values
		$options = self::$default;

		//Prevent duplicates
		foreach ( $options as $key => $value ) {
			//set the default params from tools
			self::saveOptions( $key, $value );
		}

		//remove the custom rules
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->writeToFile( '', 'HMWP_VULNERABILITY' );
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->writeToFile( '', 'HMWP_RULES' );
		// WP-CLI can't see the web server, so remove the plugin's blocks from both rules files in any case
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->clearNginxConf();
		// An older version installed over this one with WP-CLI doesn't have this method
		if ( method_exists( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' ), 'clearRulesFile' ) ) {
			HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->clearRulesFile( '.htaccess' );
		}

		//clear the locked ips
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Bruteforce_Database' )->clearBlockedIPs();

		// The flush below must not write the rules back
		remove_filter( 'rewrite_rules_array', array( $this, 'checkRewriteUpdate' ), 11 );

		//Build the redirect table
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->flushChanges();

		//Delete the compatibility with other plugins
		HMWP_Classes_ObjController::getClass( 'HMWP_Models_Compatibility' )->uninstall();

		// Remove the scheduled tasks. They are added again on activation.
		wp_clear_scheduled_hook( HMWP_CRON );
		wp_clear_scheduled_hook( HMWP_CRON_ONCE );
		wp_clear_scheduled_hook( 'hmwp_geoip_download_event' );
	}

	/**
	 * Call this function on rewrite update from other plugins
	 *
	 * @param  array  $wp_rules
	 *
	 * @return array
	 * @throws Exception
	 */
	public function checkRewriteUpdate( $wp_rules = array() ) {
		try {
			if ( ! HMWP_Classes_Tools::getOption( 'error' ) && ! HMWP_Classes_Tools::getOption( 'logout' ) ) {

				//Build the redirect table
				HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rewrite' )->clearRedirect()->setRewriteRules()->flushRewrites();

				//INSERT SECURITY RULES
				if ( ! HMWP_Classes_Tools::isIIS() ) {
					//For Nginx and Apache the rules can be inserted separately
					$rules = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getInjectionRewrite();

					// The firewall rules don't depend on the old paths options
					$rules .= HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getFirewallRewrite();

					if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_oldpaths' ) || HMWP_Classes_Tools::getOption( 'hmwp_hide_commonfiles' ) ) {
						$rules .= HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->getHideOldPathRewrite();
					}

					HMWP_Classes_ObjController::getClass( 'HMWP_Models_Rules' )->writeToFile( $rules, 'HMWP_VULNERABILITY' );

				}
			}

		} catch ( Exception $e ) {

		}

		return $wp_rules;
	}

	/**
	 * Check if new themes or plugins are added in WordPress
	 */
	public function checkPluginsThemesUpdates() {

		try {
			//Check if tere are plugins added to website
			if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_plugins' ) ) {
				$plugins = HMWP_Classes_Tools::getAllPlugins();
				$dbplugins   = HMWP_Classes_Tools::getOption( 'hmwp_plugins' );
				foreach ( $plugins as $plugin ) {
					if ( ! empty( $dbplugins['from'] ) ) {
						if ( ! in_array( plugin_dir_path( $plugin ), $dbplugins['from'] ) ) {
							HMWP_Classes_Tools::saveOptions( 'changes', true );
						}
					}
				}
			}

			//Check if there are themes added to website
			if ( HMWP_Classes_Tools::getOption( 'hmwp_hide_themes' ) ) {
				$themes = HMWP_Classes_Tools::getAllThemes();
				$dbthemes   = HMWP_Classes_Tools::getOption( 'hmwp_themes' );
				foreach ( $themes as $theme => $value ) {
					if ( ! empty( $dbthemes['from'] ) ) {
						if ( ! in_array( $theme . '/', $dbthemes['from'] ) ) {
							HMWP_Classes_Tools::saveOptions( 'changes', true );
						}
					}
				}
			}

			//If there are changed (new plugins, new themes)
			if ( self::getOption( 'changes' ) ) {
				//Initialize the compatibility with other plugins
				HMWP_Classes_ObjController::getClass( 'HMWP_Models_Compatibility' )->install();
			}
		} catch ( Exception $e ) {

		}
	}


	/**
	 * Send the login URL to Cloud for this URL
	 *
	 * @return void
	 */
	public static function sendLoginPathsApi() {

		// Not connected to the API
		if ( ! HMWP_Classes_Tools::getOption( 'api_token' ) ) {
			return;
		}

		$domain  = ( self::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) ? get_home_url( BLOG_ID_CURRENT_SITE ) : site_url();
		$options = array( 'timeout' => 10, 'headers' => array( 'USER-URL' => $domain ) );

		$login = array(
			'path'      => HMWP_Classes_Tools::getOption( 'hmwp_login_url' ),
			'parameter' => HMWP_Classes_Tools::getOption( 'hmwp_disable_name' ),
		);

		self::hmwp_remote_post( _HMWP_API_SITE_ . '/api/settings', array(
				'login' => wp_json_encode( $login ),
				'url'   => $domain
			), $options );

	}



	/**
	 * Verify the API response on update
	 *
	 * @param  $result
	 */
	public function checkLicenseOnUpdate( $result ) {

		// check the token
		if ( ! self::getOption( 'hmwp_token' ) ) {
			return;
		}

		if ( $body = json_decode( wp_remote_retrieve_body( $result ) ) ) {

			//if data received is valid
			HMWP_Classes_Tools::saveOptions( 'hmwp_valid', 1 );

			if ( isset( $body->expires ) && (int) $body->expires > 0 && (int) $body->expires < time() ) {
				HMWP_Classes_Tools::saveOptions( 'hmwp_valid', 0 );
				HMWP_Classes_Tools::saveOptions( 'hmwp_expires', $body->expires );
			} elseif ( isset( $body->download_url ) && ! $body->download_url ) {
				HMWP_Classes_Tools::saveOptions( 'hmwp_valid', 0 );
				HMWP_Classes_Tools::saveOptions( 'hmwp_expires', 0 );
			}

		} else {
			HMWP_Classes_Tools::saveOptions( 'hmwp_valid', 0 );
			HMWP_Classes_Tools::saveOptions( 'hmwp_expires', 0 );
		}

	}

	/**
	 * Set the current user role for later use
	 *
	 * @param  WP_User  $user
	 *
	 * @return string
	 */
	public static function setCurrentUserRole( $user = null ) {
		$roles = array();

		if ( isset( $user ) && isset( $user->roles ) && is_array( $user->roles ) ) {
			$roles = $user->roles;
		} elseif ( function_exists( 'wp_get_current_user' ) ) {
			$user = wp_get_current_user();

			if ( isset( $user->roles ) && is_array( $user->roles ) ) {
				$roles = $user->roles;
			}
		}

		if ( ! empty( $roles ) ) {
			self::$current_user_role = current( $roles );
		}

		return self::$current_user_role;
	}

	/**
	 * Get the user main Role or default
	 *
	 * @return string
	 */
	public static function getUserRole() {
		return self::$current_user_role;
	}

	/**
	 * Check the user capability for the roles attached
	 *
	 * @param  string  $capability  User capability
	 *
	 * @return bool
	 */
	public static function userCan( $capability ) {

		if ( function_exists( 'current_user_can' ) ) {

			if ( current_user_can( $capability ) ) {
				return true;
			}

		}

		return false;
	}

	/**
	 * Search path in array of paths
	 *
	 * @param  string  $haystack The entire string
	 * @param  array  $needles Array of needles
	 *
	 * @return bool
	 */
	/**
	 * Check if the request path matches one of the given paths, anchored at the site root
	 *
	 * Unlike searchInString(), a path appended to another entry point does not match.
	 *
	 * @param  string  $uri  The request path to check
	 * @param  array  $paths  The paths to match against, relative to the site root
	 *
	 * @return bool
	 */
	public static function matchRootPath( $uri, $paths ) {

		if ( ! is_string( $uri ) || $uri == '' ) {
			return false;
		}

		//Read the root from the option to avoid the plugin URL filters
		$root = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$root = ( is_string( $root ) ? untrailingslashit( $root ) : '' );

		$uri = '/' . ltrim( $uri, '/' );

		foreach ( (array) $paths as $path ) {

			if ( ! is_string( $path ) || trim( $path, '/' ) == '' ) {
				continue;
			}

			$path = $root . '/' . trim( $path, '/' );

			if ( $uri === $path || strpos( $uri, $path . '/' ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check that cleaning the URL takes nothing out of its path
	 *
	 * @param  string  $url
	 *
	 * @return bool
	 */
	public static function isCleanUrlPath( $url ) {
		if ( ! is_string( $url ) || $url === '' ) {
			return false;
		}

		// The server picks the file by its path, the query doesn't count
		if ( strpos( $url, '?' ) !== false ) {
			$url = substr( $url, 0, strpos( $url, '?' ) );
		}

		// Browsers resolve the dot segments before they ask, so a real link has none
		if ( preg_match( '#/\.\.?(/|$)#', $url ) ) {
			return false;
		}

		return ( sanitize_url( $url ) === $url );
	}

	/**
	 * Get the path of the current request the way the server reads it
	 *
	 * @return string
	 */
	public static function getRequestPath() {
		$path = (string) strtok( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), '?' ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// The server decodes the path once before it picks the file
		return self::getSubsiteRequestPath( untrailingslashit( rawurldecode( $path ) ) );
	}

	/**
	 * A subdirectory network serves /site/any/folder/wp-login.php from the root file.
	 * Read such a request as /site/wp-login.php, so the hidden paths stay hidden on every site.
	 *
	 * @param string $path Decoded request path
	 *
	 * @return string
	 */
	public static function getSubsiteRequestPath( $path ) {
		if ( ! is_multisite() || ( function_exists( 'is_subdomain_install' ) && is_subdomain_install() ) ) {
			return $path;
		}

		// The file that runs, relative to the WordPress root
		$files = get_included_files();
		$root  = realpath( ABSPATH );
		if ( empty( $files[0] ) || ! $root ) {
			return $path;
		}

		$root   = trailingslashit( wp_normalize_path( $root ) );
		$script = wp_normalize_path( $files[0] );
		if ( strpos( $script, $root ) !== 0 ) {
			return $path;
		}

		$tail = '/' . substr( $script, strlen( $root ) );
		if ( $tail === '/index.php' || strlen( $path ) <= strlen( $tail ) || strcasecmp( substr( $path, - strlen( $tail ) ), $tail ) !== 0 ) {
			return $path;
		}

		$site = isset( $GLOBALS['current_blog']->path ) ? (string) $GLOBALS['current_blog']->path : '/';

		return untrailingslashit( $site ) . $tail;
	}

	public static function searchInString( $haystack, $needles ) {
		foreach ( $needles as $needle ) {
			if ( $haystack && $needle && $haystack <> '' && $needle <> '' ) {

				//add trail slash to make sure the path matches entirely
				$haystack = trailingslashit( $haystack );
				$needle  = trailingslashit( $needle );

				//use mb_stripos is possible
				if ( function_exists( 'mb_stripos' ) ) {
					if ( mb_stripos( $haystack, $needle ) !== false ) {
						return true;
					}
				} elseif ( stripos( $haystack, $needle ) !== false ) {
					return true;
				}
			}
		}

		return false;
	}


	/**
	 * Customize the redirect for the logout process
	 *
	 * @param  $redirect
	 *
	 * @return mixed
	 */
	public static function getCustomLogoutURL( $redirect ) {
		//Get Logout based on user Role
		$role         = HMWP_Classes_Tools::getUserRole();
		$urlRedirects = HMWP_Classes_Tools::getOption( 'hmwp_url_redirects' );
		if ( isset( $urlRedirects[ $role ]['logout'] ) && $urlRedirects[ $role ]['logout'] <> '' ) {
			$redirect = $urlRedirects[ $role ]['logout'];
		} elseif ( isset( $urlRedirects['default']['logout'] ) && $urlRedirects['default']['logout'] <> '' ) {
			$redirect = $urlRedirects['default']['logout'];
		}

		return $redirect;
	}

	/**
	 * Customize the redirect for the login process
	 *
	 * @param  string  $redirect
	 *
	 * @return string
	 */
	public static function getCustomLoginURL( $redirect ) {

		//Get Logout based on user Role
		$role         = HMWP_Classes_Tools::getUserRole();
		$urlRedirects = HMWP_Classes_Tools::getOption( 'hmwp_url_redirects' );
		if ( isset( $urlRedirects[ $role ]['login'] ) && $urlRedirects[ $role ]['login'] <> '' ) {
			$redirect = $urlRedirects[ $role ]['login'];
		} elseif ( isset( $urlRedirects['default']['login'] ) && $urlRedirects['default']['login'] <> '' ) {
			$redirect = $urlRedirects['default']['login'];
		}

		return $redirect;
	}

	/**
	 * Generate a string
	 *
	 * @param  int  $length
	 *
	 * @return bool|string
	 */
	public static function generateRandomString( $length = 10 ) {
		$chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$string = '';

		try {
			for ( $i = 0; $i < (int) $length; $i ++ ) {
				$string .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}
		} catch ( Exception $e ) {
			// No secure source available, fall back to the old generator
			$string = substr( str_shuffle( str_repeat( $chars, (int) ceil( $length / strlen( $chars ) ) ) ), 1, $length );
		}

		return $string;
	}

	/**
	 * make this plugin the first plugin that loads
	 */
	public static function movePluginFirst() {
		//Make sure the plugin is loaded first
		$plugin         = dirname( HMWP_BASENAME ) . '/index.php';
		$active_plugins = get_option( 'active_plugins' );

		if ( ! empty( $active_plugins ) ) {

			$this_plugin_key = array_search( $plugin, $active_plugins );

			if ( $this_plugin_key > 0 ) {
				array_splice( $active_plugins, $this_plugin_key, 1 );
				array_unshift( $active_plugins, $plugin );
				update_option( 'active_plugins', $active_plugins );


			}

		}
	}

	/**
	 * Instantiates the WordPress filesystem
	 *
	 * @static
	 * @access public
	 * @return WP_Filesystem_Base|WP_Filesystem_Direct
	 */
	public static function initFilesystem() {
		return HMWP_Classes_ObjController::initFilesystem();
	}

	/**
	 * Retrieve a list of files with a specific extension from a given directory.
	 *
	 * @param string $root The root directory to search for files.
	 * @param string $extension The file extension to filter by.
	 *
	 * @return array  An array of file names with the specified extension.
	 */
	public static function getFiles( $root, $extension ) {

		// Normalize inputs
		$root      = trailingslashit( $root );
		$extension = ltrim( strtolower( $extension ), '.' );

		// Try cache first | Mark as recorded for 1 hour
		$cacheKey   = 'hmwp_list_' . md5( $root . '|' . $extension );
		if ( $cached = get_transient( $cacheKey )  ) {
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$files = [];

		// Prefer glob if available
		if ( function_exists( 'glob' ) ) {
			foreach ( glob( $root . '*.' . $extension ) ?: [] as $path ) {
				$files[] = basename( $path );
			}
		} else {
			// Fallback
			foreach ( scandir( $root ) ?: [] as $file ) {
				if ( $file === '.' || $file === '..' ) {
					continue;
				}

				if ( is_file( $root . $file ) && strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) === $extension ) {
					$files[] = $file;
				}
			}
		}

		if ( ! empty( $files ) ) {
			$files = array_values( array_unique( $files ) );
		}

		// Cache for 1 hour (3600 seconds)
		set_transient( $cacheKey, $files, HOUR_IN_SECONDS );

		return $files;
	}


	/**
	 * Generate and display pagination for a given set of pages.
	 *
	 * @param int $paged Current page number.
	 * @param int $total_pages Total number of pages available for pagination.
	 *
	 * @return string
	 */
	public static function getPagination( &$array ) {

		// Pagination settings
		$per_page   = (int) get_option( 'posts_per_page' );
		$total_items = ! empty( $array ) ? count( $array ) : 0;

		$paged = max( 1, HMWP_Classes_Tools::getValue('paged', 1) );

		$total_pages = $total_items > 0 ? (int) ceil( $total_items / $per_page ) : 1;
		$paged  = min( $paged, $total_pages );

		$offset    = ( $paged - 1 ) * $per_page;
		$array = ! empty( $array ) ? array_slice( $array, $offset, $per_page ) : [];

		if ( $total_pages <= 1 ) {
            return '';
        }

		$links = paginate_links( [
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'current'   => $paged,
			'total'     => $total_pages,
			'type'      => 'array',
			'prev_text' => '«',
			'next_text' => '»',
		] );

		if ( empty( $links ) || ! is_array( $links ) ) {
			return '';
		}

		$html = '<style>
				.hmwp-pagination .page-numbers.btn{
	                font-size: 14px;
	                line-height: 1.2;
	                border-radius: 0;
	                min-width: 44px;
	                text-align: center;
	            }
	            .hmwp-pagination .page-numbers.current{
	                cursor: default;
	            }
	            .hmwp-pagination .page-numbers.disabled{
	                pointer-events: none;
	                opacity: .6;
	            }
	         </style>';
		$html .= '<div class="tablenav hmwp-pagination my-2">';
		$html .= '  <div class="tablenav-pages">';
		$html .= '    <span class="pagination-links">';

		foreach ( $links as $link_html ) {
			// Make links look like bigger buttons (Bootstrap-ish)
			$link_html = str_replace( 'page-numbers', 'page-numbers btn btn-sm btn-light mx-1 px-3 py-2', $link_html );
			$link_html = str_replace( 'page-numbers current', 'page-numbers current btn btn-sm btn-primary mx-1 px-3 py-2', $link_html );
			$link_html = str_replace( 'dots btn btn-sm btn-light', 'dots btn btn-sm btn-light mx-1 px-3 py-2 disabled', $link_html );

			$html .= wp_kses_post( $link_html );
		}

		$html .= '    </span>';
		$html .= '  </div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Check if the given IP address is whitelisted.
	 *
	 * @param string $ip IP address to be checked
	 *
	 * @return bool
	 * @deprecated since 8.3.04
	 */
	public static function isWhitelistedIP( $ip ) {
		$firewallRules = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Firewall_Rules' );
		return $firewallRules->isWhitelistedIP( $ip );
	}

	/**
	 * Check if the given IP address is blacklisted.
	 *
	 * @param string $ip The IP address to be checked.
	 *
	 * @return bool
	 * @deprecated since 8.3.04
	 */
	public static function isBlacklistedIP( $ip ) {
		$firewallRules = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Firewall_Rules' );
		return $firewallRules->isBlacklistedIP( $ip );
	}

	/**
	 * Check if the Advanced pack is installed and has the compatible version
	 *
	 * @return bool
	 */
	public static function isAdvancedpackInstalled() {
		return ( defined( 'HMWPP_VERSION' ) && version_compare( HMWPP_VERSION, '1.6.0') <= 0 );
	}

}
