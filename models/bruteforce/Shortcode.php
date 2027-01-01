<?php
/**
 * Brute Force Protection Model
 * Called from Brute Force Class
 *
 * @file  The Brute Force Shortcode file
 * @package HMWP/BruteForce/Shortcode
 * @since 8.1
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Bruteforce_Shortcode {

	public function __construct() {

		// Listen for brute force shortcode on forms
		add_shortcode( 'hmwp_bruteforce', array( $this, 'init' ) );

	}
	/**
	 * Get the brute force using shortcode
	 *
	 * @param  array  $atts
	 * @param  string  $content
	 *
	 * @return string|void
	 * @throws Exception
	 */
	public function init( $atts = array(), $content = '' ) {
		// Set brute force globally
		global $hmwp_bruteforce;

		if ( HMWP_Classes_Tools::isLoggedInUser() ) {
			return;
		}

		// Activate Brute Force globally
		$hmwp_bruteforce = true;

		/** @var HMWP_Models_Brute $bruteForceModel */
		$bruteForceModel = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Brute' );

		// Get the active Brute Force name
		$name = $bruteForceModel->getName();

		// Fields to copy into the login form when the shortcode stands outside it (V3 binds to the form by itself)
		$copy = array(
			'Math'      => array( 'brute_num', 'brute_ck' ),
			'Turnstile' => array( 'cf-turnstile-response' ),
			'GoogleV2'  => array( 'g-recaptcha-response' ),
		);
		if ( HMWP_Classes_Tools::getOption( 'brute_google_checkbox' ) ) {
			$copy['Google'] = array( 'g-recaptcha-response' );
		}

		// If extra script is needed for the shortcode
		$script = '';
		if ( isset( $copy[ $name ] ) ) {
			$script = '<script>
					(function () {
					  function upsertHidden(form, name, value) {
					    if (value == null) return;
					
					    // Avoid creating duplicates on repeated submits
					    var selector = \'input[type="hidden"][name="\' + name + \'"][data-hmwp="1"]\';
					    var input = form.querySelector(selector);
					
					    if (!input) {
					      input = document.createElement("input");
					      input.type = "hidden";
					      input.name = name;
					      input.setAttribute("data-hmwp", "1");
					      form.appendChild(input);
					    }
					
					    input.value = value;
					  }
					
					  function reCaptchaSubmit(e) {
					    var form = e.target;
					
					    // A search form needs no captcha
					    if (!form || !form.querySelector || form.querySelector(\'[name="s"]\')) return;
					
					    // Fields inside the form are sent by the form itself
					    ' . wp_json_encode( $copy[ $name ] ) . '.forEach(function (name) {
					      if (form.querySelector(\'[name="\' + name + \'"]:not([data-hmwp="1"])\')) return;
					      var field = document.querySelector(\'[name="\' + name + \'"]:not([data-hmwp="1"])\');
					      if (field) upsertHidden(form, name, field.value);
					    });
					  }
					
					  // Capture phase so we run before most libraries’ submit handlers
					  document.addEventListener("submit", reCaptchaSubmit, true);
					})();
			</script>';

		}

		// Get the active Brute Force class
		$bruteforce = $bruteForceModel->getInstance();

		// The captcha prints itself: catch it, so it shows where the shortcode stands
		ob_start();
		$bruteforce->head();
		$bruteforce->form();

		return ob_get_clean() . $script;

	}

}
