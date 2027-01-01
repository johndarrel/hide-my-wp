<?php
/**
 * Set the ajax action and call for WordPress
 *
 * @file The Actions file
 * @package HMWP/Action
 * @since 4.0.0
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Classes_Action extends HMWP_Classes_FrontController {

	/**
	 *
	 * All the registered actions
	 *
	 * @var array with all form and ajax actions
	 */
	var $actions = array();

	/**
	 * The hookAjax is loaded as custom hook in hookController class
	 *
	 * @return void
	 * @throws Exception
	 */
	public function hookInit() {
		if ( HMWP_Classes_Tools::isAjax() ) {
			$this->getActions( true );
		}
	}

	/**
	 * Fires on the admin_menu hook.
	 *
	 * Dispatches non-AJAX form actions when a POST request is made from the admin panel.
	 *
	 * @return void
	 * @throws Exception
	 */
	function hookMenu() {
		/* Only if post */
		if ( ! HMWP_Classes_Tools::isAjax() ) {
			$this->getActions();
		}
	}

	/**
	 * Hook the Multisite Menu
	 *
	 * @throws Exception
	 */
	function hookMultisiteMenu() {
		/* Only if post */
		if ( ! HMWP_Classes_Tools::isAjax() ) {
			$this->getActions();
		}
	}

	/**
	 * Returns the full action routing table for the plugin.
	 *
	 * Each entry maps an action name (the `action` POST/GET parameter value) to the
	 * controller class that should handle it. This table is consumed by {@see getActions()}
	 * to look up and dispatch the correct controller after nonce verification.
	 *
	 * @return array[]
	 */
	public function getActionsTable() {
		return array(
			array(
				"name"    => "HMWP_Controllers_Settings",
				"actions" => array(
					"action" => array(
						"hmwp_settings",
						"hmwp_tweakssettings",
						"hmwp_confirm",
						"hmwp_newpluginschange",
						"hmwp_abort",
						"hmwp_ignore_errors",
						"hmwp_restore_settings",
						"hmwp_manualrewrite",
						"hmwp_rules_restore",
						"hmwp_rules_keep",
						"hmwp_mappsettings",
						"hmwp_firewall",
						"hmwp_firewall_whitelist_path",
						"hmwp_firewall_whitelist_rule",
						"hmwp_firewall_blacklist_ip",
						"hmwp_geo_download",
						"hmwp_advsettings",
						"hmwp_logsettings",
						"hmwp_export_threats_csv",
						"hmwp_export_events_csv",
						"hmwp_changepathsincache",
						"hmwp_savecachepath",
						"hmwp_backup",
						"hmwp_restore",
						"hmwp_rollback",
						"hmwp_rollback_stable",
						"hmwp_advanced_install",
						"hmwp_pause_enable",
						"hmwp_pause_disable",
						"hmwp_update_product_name",
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Overview",
				"actions" => array(
					"action" => array(
						"hmwp_feature_save"
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Ghostdoctor",
				"actions" => array(
					"action" => array(
						"hmwp_ghostdoctor_diagnose",
						"hmwp_ghostdoctor_repair",
						"hmwp_ghostdoctor_keep",
						"hmwp_ghostdoctor_undo",
						"hmwp_ai_explain"
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Malwarescan",
				"actions" => array(
					"action" => array(
						"hmwp_malwarescan_install",
						"hmwp_malwarescan_start"
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_SecurityCheck",
				"actions" => array(
					"action" => array(
						"hmwp_securitycheck",
						"hmwp_frontendcheck",
						"hmwp_fixsettings",
						"hmwp_fixconfig",
						"hmwp_fixcheck",
						"hmwp_fixprefix",
						"hmwp_fixpermissions",
						"hmwp_fixsalts",
						"hmwp_fixadmin",
						"hmwp_fixupgrade",
						"hmwp_securityexclude",
						"hmwp_resetexclude"
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Brute",
				"actions" => array(
					"action" => array(
						"hmwp_brutesettings",
						"hmwp_google_enterprise",
						"hmwp_deleteip",
						"hmwp_deleteallips",
						"hmwp_recaptcha_check"
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_ThreatsLog",
				"actions" => array(
					"action" => array(
						"hmwp_load_threat_map",
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Templogin",
				"actions" => array(
					"action" => array(
						"hmwp_temploginsettings",
						"hmwp_templogin_block",
						"hmwp_templogin_activate",
						"hmwp_templogin_delete",
						"hmwp_templogin_new",
						"hmwp_templogin_update",
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Uniquelogin",
				"actions" => array(
					"action" => array(
						"hmwp_uniquelogin_new",
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Twofactor",
				"actions" => array(
					"action" => array(
						"hmwp_2fasettings",
						"hmwp_2fa_testmail",
						"hmwp_2fa_method",
						"hmwp_totp_submit",
						"hmwp_totp_reset",
						"hmwp_codes_generate",
						"hmwp_email_submit",
						"hmwp_email_reset",
						"hmwp_passkey_submit",
						"hmwp_passkey_register",
						"hmwp_passkey_remove",
					)
				),
			),
			array(
				"name"    => "HMWP_Controllers_Widget",
				"actions" => array(
					"action" => "hmwp_widget_securitycheck"
				),
			),
			array(
				"name"    => "HMWP_Controllers_Connect",
				"actions" => array(
					"action" => array(
						"hmwp_connect",
						"hmwp_reconnect",
						"hmwp_dont_connect",
						"hmwp_link",
						"hmwp_disconnect",
					)
				),
			),
			array(
				"name"    => "HMWP_Classes_Error",
				"actions" => array(
					"action" => array(
						"hmwp_ignoreerror"
					)
				),
			),
		);
	}


	/**
	 * Get all actions from config.json in core directory and add them in the WP
	 *
	 * @param  bool  $ajax
	 *
	 * @throws Exception
	 * @since 4.0.0
	 */
	public function getActions( $ajax = false ) {
		//Proceed only if logged in and in dashboard
		if ( ! is_admin() && ! is_network_admin() ) {
			return;
		}

		$this->actions = array();
		$action        = HMWP_Classes_Tools::getValue( 'action' );
		$nonce         = HMWP_Classes_Tools::getValue( 'hmwp_nonce' );

		if ( $action == '' || $nonce == '' ) {
			return;
		}

		//Get all the plugin actions
		$actions = $this->getActionsTable();

		foreach ( $actions as $block ) {
			//If there is a single action
			if ( isset( $block['actions']['action'] ) ) {

				//If there are more actions for the current block
				if ( ! is_array( $block['actions']['action'] ) ) {
					//Add the action in the actions array
					if ( $block['actions']['action'] == $action ) {
						$this->actions[] = array( 'class' => $block['name'] );
					}
				} else {
					//If there are more actions for the current block
					foreach ( $block['actions']['action'] as $value ) {
						//Add the actions in the actions array
						if ( $value == $action ) {
							$this->actions[] = array( 'class' => $block['name'] );
						}
					}
				}
			}
		}

		//Validate referer based on the call type
		if ( $ajax ) {
			check_ajax_referer( $action, 'hmwp_nonce' );
		} else {
			check_admin_referer( $action, 'hmwp_nonce' );
		}

		//Add the actions in WP.
		foreach ( $this->actions as $actions ) {
			HMWP_Classes_ObjController::getClass( $actions['class'] )->action();
		}
	}

}
