<?php
/*
  Copyright (c) 2016 - 2026, WP Ghost
  The copyrights to the software code in this file are licensed under the (revised) BSD open source license.

  Plugin Name: WP Ghost Lite
  Plugin URI: https://wordpress.org/plugins/hide-my-wp/
  Description: Proactive WordPress Hack Prevention: Secure WP paths & login, firewall protection, brute force defense, 2FA, GEO security & bot blocking.
  Version: 7.2.01
  Author: WP Ghost
  Company: MINBO QRE SRL
  Author URI: https://wpghost.com
  License: GPLv2 or later
  License URI: https://www.gnu.org/licenses/gpl-2.0.html
  Text Domain: hide-my-wp
  Domain Path: /languages
  Network: true
  Requires at least: 5.8
  Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

if ( ! defined( 'HMW_VERSION' ) ) {

	//Set current plugin version
	define( 'HMWP_VERSION', '7.2.01' );

	// Oldest version offered in Rollback, raise it when a security fix ships
	define( 'HMWP_STABLE_VERSION', '7.1.03' );

	//Set the type of plugin
	define( 'HMWP_CLASS_CTA', 'hmwp_pro' );

	//Set the plugin basename
	define( 'HMWP_BASENAME', plugin_basename( __FILE__ ) );

	//Set the PHP version ID for later use
	defined( 'PHP_VERSION_ID' ) || define( 'PHP_VERSION_ID', (int) str_replace( '.', '', PHP_VERSION ) );

	//Set the HMWP id for later verification
	defined( 'HMWP_VERSION_ID' ) || define( 'HMWP_VERSION_ID', (int) str_replace( '.', '', HMWP_VERSION ) );

	//Deactivate advanced pack as is not needed anymore
	define( 'HMWPP_DISABLE', true );

	//important to check the PHP version
	try {

		// Call config files
		include dirname( __FILE__ ) . '/config/config.php';

		// Import main classes
		include_once _HMWP_CLASSES_DIR_ . 'ObjController.php';
		if ( is_file( _HMWP_CLASSES_DIR_ . 'Repair.php' ) ) {
			include_once _HMWP_CLASSES_DIR_ . 'Repair.php';
			HMWP_Classes_Repair::watch();
		}

		if ( class_exists( 'HMWP_Classes_ObjController' ) ) {

			// Load Exception, Error and Tools class
			HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' );
			HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Error' );

			// A plugin file is missing: show only the alert in admin, the paths keep working
			if ( is_admin() && ! ( defined( 'HMWP_DISABLE' ) && HMWP_DISABLE ) && class_exists( 'HMWP_Classes_Repair', false ) && HMWP_Classes_Repair::isOn() ) {
				HMWP_Classes_Repair::hooks();
				if ( HMWP_Classes_Repair::isOff() ) {
					return;
				}
				HMWP_Classes_ObjController::getClass( 'HMWP_Classes_FrontController' );
				if ( $hmwp_firewall = HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Firewall' ) ) {
					$hmwp_firewall->init();
				}

				return;
			}

			// The website stopped because of a missing file: it goes on without WP Ghost until the file is back
			if ( class_exists( 'HMWP_Classes_Repair', false ) && HMWP_Classes_Repair::isOff() ) {
				return;
			}

			// Load Front Controller
			HMWP_Classes_ObjController::getClass( 'HMWP_Classes_FrontController' );

			// WP-CLI commands: "wp help hmwp"
			if ( defined( 'WP_CLI' ) && WP_CLI && ! ( defined( 'HMWP_DISABLE' ) && HMWP_DISABLE ) ) {
				if ( HMWP_Classes_Tools::getOption( 'hmwp_wpcli' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Cli' );
					WP_CLI::add_command( 'hmwp', 'HMWP_Controllers_Cli' );
				} else {
					// Switched off in Overview: say so instead of "not a registered command"
					WP_CLI::add_command( 'hmwp', function () {
						WP_CLI::error( 'WP Ghost commands are switched off. Turn on "WP-CLI Commands" in WP Ghost > Overview.' );
					} );
				}
			}

			// Read-only abilities for AI assistants (MCP plugins read the WordPress Abilities registry)
			if ( ! ( defined( 'HMWP_DISABLE' ) && HMWP_DISABLE ) && function_exists( 'wp_register_ability' ) && HMWP_Classes_Tools::getOption( 'hmwp_ai_abilities' ) ) {
				HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Abilities' );
			}

			// If the disabled signal is on, return
			// Don't run cron hooks and update if there are installations
			if ( defined( 'HMWP_DISABLE' ) && HMWP_DISABLE ) {
				return;
			} elseif ( ! is_multisite() && defined( 'WP_INSTALLING' ) && WP_INSTALLING ) {
				return;
			} elseif ( is_multisite() && defined( 'WP_INSTALLING_NETWORK' ) && WP_INSTALLING_NETWORK ) {
				return;
			} elseif ( defined( 'WP_UNINSTALL_PLUGIN' ) && WP_UNINSTALL_PLUGIN <> '' ) {
				return;
			}

			// The owner comes back from the account website
			if ( isset( $_GET['hmwp_link'], $_GET['state'] ) ) { //phpcs:ignore
				add_action( 'init', array( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' ), 'goBack' ), 1 );
			}
			if ( is_admin() && isset( $_GET['state'] ) && ( isset( $_GET['hmwp_code'] ) || isset( $_GET['hmwp_error'] ) ) ) { //phpcs:ignore
				add_action( 'admin_init', array( HMWP_Classes_ObjController::getClass( 'HMWP_Models_Link' ), 'finishWindow' ), 1 );
			}

			// Don't load brute force, firewall and events on cron jobs
			if ( ! HMWP_Classes_Tools::isCron() ) {

				// Run the logs before the firewall to hook the threats
				if ( HMWP_Classes_Tools::getOption( 'hmwp_activity_log' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_EventsLog' );
				}
				// Run the user event logs before firewall to hook the actions
				if ( HMWP_Classes_Tools::getOption( 'hmwp_threats_log' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_ThreatsLog' );
				}

				// Run the firewall before brute force but after the logs
				HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Firewall' )->init();

				// If Brute Force is activated
				if ( HMWP_Classes_Tools::getOption( 'hmwp_bruteforce' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Brute' );
				}
				// If Temp Login is activated
				if ( HMWP_Classes_Tools::getOption( 'hmwp_templogin' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Templogin' );
				}

				// If the password checks are activated
				if ( HMWP_Classes_Tools::getOption( 'hmwp_password_leaked' ) || HMWP_Classes_Tools::getOption( 'hmwp_password_strong' ) ) {
					HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Passwords' );
				}

				// If the advanced pack is not installed, load the unique login and 2FA
				if ( ! HMWP_Classes_Tools::isAdvancedpackInstalled() ) {

					// If the unique login is activated
					if (HMWP_Classes_Tools::getOption('hmwp_uniquelogin') ) {
						HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Uniquelogin' );
					}

					// If the 2FA is activated
					if (HMWP_Classes_Tools::getOption('hmwp_2falogin') ) {
						HMWP_Classes_ObjController::getClass('HMWP_Controllers_Twofactor');
					}
				}

			} else {

				// The firewall still checks a cron call that carries request fields
				HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Firewall' )->initCron();

			}

			if ( is_admin() || is_network_admin() ) {

				// Check the user roles
				HMWP_Classes_ObjController::getClass( 'HMWP_Models_RoleManager' );

				// Make sure to write the rewrites with other plugins
				add_action( 'rewrite_rules_array', array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'checkRewriteUpdate' ), 11, 1 );

				// Hook activation and deactivation
				register_activation_hook( __FILE__, array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'hmwp_activate' ) );
				register_deactivation_hook( __FILE__, array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'hmwp_deactivate' ) );

				// Verify if there are updated and all plugins and themes are in the right list
				add_action( 'activated_plugin', array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'checkPluginsThemesUpdates' ), 11, 0 );
				// When a theme is changed
				add_action( 'after_switch_theme', array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'checkPluginsThemesUpdates' ), 11, 0 );

			} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {

				// WP-CLI is not admin: "wp plugin deactivate" also removes the rules
				register_deactivation_hook( __FILE__, array( HMWP_Classes_ObjController::getClass( 'HMWP_Classes_Tools' ), 'hmwp_deactivate' ) );

			}

			// If not default mode
			if ( ( HMWP_Classes_Tools::getOption( 'hmwp_mode' ) <> 'default' ) ) {

                // Update rules in .htaccess on other plugins update to avoid rule deletion
                if(!HMWP_Classes_Tools::isApache() || HMWP_Classes_Tools::isLitespeed()){

					// When WordPress is automatically updated
                    add_action( 'automatic_updates_complete', function( $options ) {
                        if ( isset( $options['action'] ) && $options['action'] == 'update' ) {
                            set_transient( 'hmwp_update', 1 );
                        }
                    }, 10, 1 );

                    // When plugins are updated
                    add_action( 'upgrader_process_complete', function( $upgrader_object, $options ) {
                        $our_plugin = plugin_basename( __FILE__ );

                        if ( isset( $options['action'] ) && $options['action'] == 'update' ) {
                            if ( $options['type'] == 'plugin' && isset( $options['plugins'] ) ) {
                                foreach ( $options['plugins'] as $plugin ) {
                                    if ( $plugin <> $our_plugin ) {
                                        set_transient( 'hmwp_update', 1 );
                                    }
                                }
                            }
                        }
                    }, 10, 2 );

                }

				// Register the cron interval
				HMWP_Classes_ObjController::getClass( 'HMWP_Controllers_Cron' )->registerInterval();

			}

			// Request the plugin update when a new version is released
			if ( HMWP_Classes_Tools::getOption( 'hmwp_token' ) && WP_AUTO_UPDATE_HMWP  && file_exists( dirname( __FILE__ ) . '/update.php' )) {
				require dirname( __FILE__ ) . '/update.php';
			}

		}

	} catch ( Throwable $e ) {
		// The website goes on without the part that failed
		error_log( 'WP Ghost: ' . $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine() ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		if ( class_exists( 'HMWP_Classes_Repair', false ) ) {
			HMWP_Classes_Repair::stopped();
		}
	}

}
