<?php
/**
 * Firewall Protection
 * Called when the Firewall Protection is activated
 *
 * @file  The Firewall file
 * @package HMWP/Firewall
 * @since 5.0
 */

defined( 'ABSPATH' ) || die( 'Cheating uh?' );

class HMWP_Models_Firewall_Rules {

	/** @var string Requested URI */
	protected $uri;
	/** @var string Request query string */
	protected $qs;
	/** @var string User agent string */
	protected $ua;
	/** @var array Request referrer */
	protected $ref;
	/** @var string Requested path, without the query string */
	protected $path;
	/** @var string|null Raw whitelist_rules option the decoded list was built from */
	protected $whitelistRaw = null;
	/** @var array Decoded whitelisted rule codes */
	protected $whitelist = array();

	public function __construct() {

		$this->uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; //phpcs:ignore

		// If multisite, exclude the subpath
		if ( $this->uri  <> '' && HMWP_Classes_Tools::isMultisiteWithPath() && ! is_main_site() ){
			$subsite_path = wp_parse_url( get_home_url(), PHP_URL_PATH );
			$this->uri = str_replace( $subsite_path, '', $this->uri );
		}

		$this->qs  = isset( $_SERVER['QUERY_STRING'] ) ? (string) $_SERVER['QUERY_STRING'] : ''; //phpcs:ignore

		// A letter or digit sent as %XX is read as typed, so it can't hide a word from the rules
		if ( strpos( $this->qs, '%' ) !== false ) {
			$this->qs = (string) preg_replace_callback( '/%(3[0-9]|[46][1-9a-f]|[57][0-9a])/i', function ( $match ) {
				return chr( hexdec( $match[1] ) );
			}, $this->qs );
		}
		$this->ua    =  isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; //phpcs:ignore
		$this->ref    =  isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : ''; //phpcs:ignore

		//Path without the query string, as in Apache's REQUEST_URI
		$pos        = strpos( $this->uri, '?' );
		$this->path = ( $pos === false ) ? $this->uri : substr( $this->uri, 0, $pos );

		$this->qs = $this->skipLoopbackRedirect( $this->qs );
	}

	/**
	 * AI assistant sign-in (MCP OAuth) may return to the user's own computer:
	 * drop that one redirect_uri so the localhost rules still check the rest
	 *
	 * @param string $qs The query string.
	 *
	 * @return string
	 */
	protected function skipLoopbackRedirect( $qs ) {

		if ( $qs === '' || untrailingslashit( $this->path ) !== home_url( 'oauth/authorize', 'relative' ) ) {
			return $qs;
		}

		// Only a real MCP sign-in (PKCE), for any plugin serving the common path
		if ( ! HMWP_Classes_Tools::isMcpAuthorizeRequest() ) {
			return $qs;
		}

		return preg_replace( '/(^|&)redirect_uri=http(%3A|:)(%2F|\/){2}(127\.0\.0\.1|localhost)((%3A|:)[0-9]{1,5})?((%2F|\/)[A-Za-z0-9._~%\/-]*)?(?=&|$)/i', '$1', $qs );
	}

	/**
	 * Detects WordPress theme and plugin detectors based on the HTTP_USER_AGENT string.
	 *
	 * This method checks if the user agent matches common patterns for popular WordPress detection services
	 * such as wpthemedetector, builtwith, isitwp, wappalyzer, and others. If blocking detectors is enabled
	 * in the settings, it returns true if a match is found.
	 *
	 * @return array|bool
	 */
	public function detectWPDetectors() {

		// If block detectors are activated
		if ( HMWP_Classes_Tools::getOption( 'hmwp_detectors_block' ) ) {
			if ( $this->ua !== '' ) {
				$hit = $this->matchRules( $this->ua, $this->getRulesTDUserAgent(), 'user_agent' );
				return $hit ?: false;
			}
		}

		return false;
	}

	/**
	 * Detects potential SQL injection and other malicious patterns in HTTP request data.
	 *
	 * This method implements different levels of protection against SQL injection attacks
	 * and other vulnerabilities by inspecting `QUERY_STRING` and `HTTP_USER_AGENT` inputs.
	 * It can block suspicious requests based on configured security levels.
	 *
	 * Level 1 - Minimal firewall: Basic checks for malicious patterns.
	 * Level 2 - Medium firewall (6G Firewall): More advanced rules for stricter security.
	 * Level 3 - Advanced firewall (7G Firewall): More comprehensive checks including defense against common payloads and exploits.
	 * Level 4 - Advanced firewall (8G Firewall): More comprehensive checks including defensexagainst common payloads and exploits.
	 *
	 * @return array|bool|string[] false if the request is secure or requires skipping firewall checks.
	 */
	public function detectRule( $level ) {

		// Cheap prefilter: if nothing to check, return early
		if ( $this->qs === '' && $this->uri === '' && $this->ua === '' && $this->ref === '' ) {
			return false;
		}

		// Level 1 (Minimal)
		if ( (int) $level === 1 ) {
			$hit = $this->matchRules( $this->qs, $this->getRulesL1Query(), 'query', true );
			return $hit ?: false;
		}

		// Level 2 (6G)
		if ( (int) $level === 2 ) {
			if ( $this->ua !== '' ) {
				$hit = $this->matchRules( $this->ua, $this->getRulesL2UserAgent(), 'user_agent', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->qs !== '' ) {
				$hit = $this->matchRules( $this->qs, $this->getRulesL2Query(), 'query', true );
				if ( $hit ) {
					return $hit;
				}

				// Additional XSS/JS patterns unless specific plugins are active
				if (
					! HMWP_Classes_Tools::isPluginActive( 'backup-guard-gold/backup-guard-pro.php' ) &&
					! HMWP_Classes_Tools::isPluginActive( 'wp-reset/wp-reset.php' ) &&
					! HMWP_Classes_Tools::isPluginActive( 'wp-statistics/wp-statistics.php' )
				) {
					$hit = $this->matchRules( $this->qs, $this->getRulesL2QueryXss(), 'query', true );
					if ( $hit ) {
						return $hit;
					}
				}
			}

			return false;
		}

		// Level 3 (7G)
		if ( (int) $level === 3 ) {
			if ( $this->ua !== '' ) {
				$hit = $this->matchRules( $this->ua, $this->getRulesL3UserAgent(), 'user_agent', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->qs !== '' ) {
				$hit = $this->matchRules( $this->qs, $this->getRulesL3Query() + $this->getRulesMediumQuery(), 'query', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->uri !== '' ) {
				$hit = $this->matchRules( $this->uri, $this->getRulesL3Uri(), 'uri', true );
				if ( $hit ) {
					return $hit;
				}
			}

			return false;
		}

		// Level 4 (8G) and Level 5 (2026 Ghost Firewall, the 8G rules plus the request checks)
		if ( (int) $level === 4 || (int) $level === 5 ) {

			if ( $this->ref !== '' ) {
				$hit = $this->matchRules( $this->ref, $this->getRulesL4Referer(), 'referer', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->ua !== '' ) {
				$hit = $this->matchRules( $this->ua, $this->getRulesL4UserAgent(), 'user_agent', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->qs !== '' ) {
				$hit = $this->matchRules( $this->qs, $this->getRulesL4Query() + $this->getRulesMediumQuery(), 'query', true );
				if ( $hit ) {
					return $hit;
				}
			}

			if ( $this->uri !== '' ) {
				//The 8G marker lists are short path names, random tracking tokens (fbclid, gclid) match them
				//Rows of dashes and commas only count in the path, as in the server rules: Medium links carry them in ?source= // 01.2027
				$uriRules    = $this->getRulesL4Uri();
				$markerRules = array_intersect_key( $uriRules, array_flip( preg_grep( '/^FW_URI_(?:MARKERS_|SEVEN_DASHES$|TRIPLE_COMMA$)/', array_keys( $uriRules ) ) ) );

				$hit = $this->matchRules( $this->uri, array_diff_key( $uriRules, $markerRules ), 'uri', true );
				if ( ! $hit && $this->path !== '' ) {
					$hit = $this->matchRules( $this->path, $markerRules, 'uri', true );
				}

				if ( $hit ) {
					return $hit;
				}
			}

			if ( (int) $level === 5 ) {
				return $this->detectRulesGhost();
			}

			return false;
		}

		return false;
	}

	/**
	 * Level 5 (2026 Ghost Firewall) - checks inside the request: fields, body, uploads and cookies
	 *
	 * @return array|false
	 */
	protected function detectRulesGhost() {

		// Exploit tools, object and database operators, SQL clauses and tags in the referrer // 11.2026
		if ( ( $hit = $this->matchRules( $this->ua, $this->getRulesGhostUserAgent(), 'user_agent', true ) ) ||
		     ( $hit = $this->matchRules( $this->qs, $this->getRulesGhostQuery(), 'query', true ) ) ||
		     ( $hit = $this->matchRules( $this->ref, $this->getRulesGhostReferer(), 'referer', true ) ) ) {
			return $hit;
		}

		$skip = array_flip( array_filter( (array) $this->getWhitelistRules(), 'is_string' ) );

		// Every query and form field is read, then the body that PHP left unparsed // 11.2026
		// Before WordPress adds its slashes the fields are read as sent, so a backslash path is kept // 11.2026
		$slashed = did_action( 'sanitize_comment_cookies' );
		if ( ( $hit = $this->walkFields( $slashed ? wp_unslash( (array) $_GET ) : (array) $_GET, '', $skip ) ) || //phpcs:ignore
		     ( $hit = $this->walkFields( $slashed ? wp_unslash( (array) $_POST ) : (array) $_POST, '', $skip ) ) || //phpcs:ignore
		     ( $hit = $this->detectBodyGhost( $skip ) ) ) {
			return $hit;
		}

		// No PHP files from visitors, also when the PHP code hides inside an image // 11.2026
		if ( ! isset( $skip['FW_GHOST_UPLOAD_PHP_SHELL'] ) && ! empty( $_FILES ) ) {
			foreach ( $this->getUploadedFiles( $_FILES ) as $file ) {
				if ( $this->isPhpFileName( $file[0] ) ) {
					return array( 'code' => 'FW_GHOST_UPLOAD_PHP_SHELL', 'area' => 'upload', 'pattern' => 'extension' );
				}

				// A page or a drawing that a browser opens is also checked for its own script
				if ( $this->hasPhpCode( $file[1], $this->matchGhost( $this->getGhostRegex( 'markup' ), (string) $file[0] ) ) ) {
					return array( 'code' => 'FW_GHOST_UPLOAD_PHP_SHELL', 'area' => 'upload', 'pattern' => 'content' );
				}
			}
		}

		// Serialized PHP objects in cookies // 11.2026
		if ( ! isset( $skip['FW_GHOST_OBJECT_INJECTION'] ) && ! empty( $_COOKIE ) ) {
			$cookies = array();
			array_walk_recursive( $_COOKIE, function ( $cookie ) use ( &$cookies ) { //phpcs:ignore
				$cookies[] = rawurldecode( (string) $cookie );
			} );

			foreach ( $cookies as $cookie ) {
				if ( isset( $cookie[10] ) && $this->matchGhost( $this->getGhostRegex( 'object' ), $cookie ) ) {
					return array( 'code' => 'FW_GHOST_OBJECT_INJECTION', 'area' => 'request', 'pattern' => 'serialized object' );
				}

				// The same object sent base64 encoded // 11.2026
				if ( isset( $cookie[23] ) && ! isset( $cookie[8192] ) && $this->matchGhost( $this->getGhostRegex( 'base64' ), $cookie ) ) {
					$plain = base64_decode( strtr( $cookie, '-_', '+/' ) ); //phpcs:ignore
					if ( $plain && $this->matchGhost( $this->getGhostRegex( 'object' ), $plain ) ) {
						return array( 'code' => 'FW_GHOST_OBJECT_INJECTION', 'area' => 'request', 'pattern' => 'base64 object' );
					}
				}
			}
		}

		// A cookie never climbs folders: template and language paths sent in cookies // 11.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && ! empty( $_COOKIE ) ) {
			$climb = false;
			array_walk_recursive( $_COOKIE, function ( $cookie ) use ( &$climb ) { //phpcs:ignore
				$cookie = rawurldecode( (string) $cookie );
				if ( ! $climb && strpos( $cookie, '..' ) !== false && preg_match( '/\.\.[\/\\\\]\.\.[\/\\\\]/', $cookie ) ) {
					$climb = true;
				}
			} );
			if ( $climb ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'cookie traversal' );
			}
		}

		// SQL, code and server files in a cookie // 12.2026
		if ( ! empty( $_COOKIE ) ) {
			$cookies = array();
			array_walk_recursive( $_COOKIE, function ( $cookie ) use ( &$cookies ) { //phpcs:ignore
				$cookies[] = rawurldecode( (string) $cookie );
			} );
			foreach ( $_COOKIE as $name => $cookie ) { //phpcs:ignore
				if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && is_string( $cookie ) && $this->isRemoteFile( strtolower( (string) $name ), rawurldecode( $cookie ) ) ) {
					return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'cookie remote file' );
				}
			}
			foreach ( $cookies as $cookie ) {
				if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && isset( $cookie[5] ) && ( $this->matchGhost( $this->getGhostRegex( 'file' ), $cookie ) || $this->hasTraversalGhost( $cookie ) ) ) {
					return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'cookie file' );
				}
				if ( $hit = $this->checkCodeGhost( $cookie, $skip ) ) {
					return $hit;
				}
			}
		}

		// A browser never sends SQL, PHP or scripts as its name or as the last page // 12.2026
		if ( ! isset( $skip['FW_GHOST_HEADER_CODE'] ) ) {
			foreach ( array( 'HTTP_USER_AGENT' => 'user_agent', 'HTTP_REFERER' => 'referer' ) as $header => $area ) {
				if ( ! empty( $_SERVER[ $header ] ) && $this->matchGhost( $this->getGhostRegex( 'header' ), substr( (string) $_SERVER[ $header ], 0, 4096 ) ) ) { //phpcs:ignore
					return array( 'code' => 'FW_GHOST_HEADER_CODE', 'area' => $area, 'pattern' => 'code' );
				}
			}
		}

		// No header climbs folders to a system file, and no page address holds a script tag // 12.2026
		if ( ! isset( $skip['FW_GHOST_HEADER_CODE'] ) ) {
			foreach ( $_SERVER as $header => $sent ) { //phpcs:ignore
				if ( is_string( $sent ) && strpos( (string) $header, 'HTTP_' ) === 0 && $header !== 'HTTP_COOKIE' && isset( $sent[9] ) && $this->hasTraversalGhost( substr( $sent, 0, 4096 ) ) ) {
					return array( 'code' => 'FW_GHOST_HEADER_CODE', 'area' => 'header', 'pattern' => 'traversal' );
				}
			}
			if ( preg_match( '/<script\b|<svg\b[^>]{0,200}\son/i', rawurldecode( substr( $this->path, 0, 4096 ) ) ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_XSS', 'area' => 'uri', 'pattern' => 'script in the address' );
			}
			if ( preg_match( '/\.\.\\\\\.\.(?:\\\\|\/|$)/', rawurldecode( substr( $this->path, 0, 4096 ) ) ) ) { // 01.2027
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'uri', 'pattern' => 'climb in the address' );
			}
		}

		// The IP headers only carry addresses, never code or SQL // 11.2026
		if ( ! isset( $skip['FW_GHOST_IP_HEADER'] ) ) {
			foreach ( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'HTTP_X_CLIENT_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_X_ORIGINATING_IP', 'HTTP_X_FORWARDED_HOST' ) as $header ) {
				if ( ! empty( $_SERVER[ $header ] ) && preg_match( $this->getGhostRegex( 'ip_header' ), (string) $_SERVER[ $header ] ) ) { //phpcs:ignore
					return array( 'code' => 'FW_GHOST_IP_HEADER', 'area' => 'header', 'pattern' => strtolower( substr( $header, 5 ) ) );
				}
			}
		}

		return false;
	}

	/**
	 * The patterns of the Level 5 field checks. All of them run in linear time.
	 *
	 * @param string $name
	 *
	 * @return string
	 */
	protected function getGhostRegex( $name ) {

		static $rules = array();

		if ( isset( $rules[ $name ] ) ) {
			return $rules[ $name ];
		}

		// PHP stream wrappers, PHP code as a data URL and system files // 11.2026
		$file = '(?:(?:php|phar|expect|zip|glob|rar|ogg|ssh2\.\w{1,10}|compress\.(?:zlib|bzip2))(?::|%3a)(?:\/|%2f){2}|data:[a-z0-9\/.+-]{0,40}+(?:;base64,\s*+(?:PD9waH|PD89|PD8g)|,\s*+<\?)|(?:file:\/\/)?\/(?:etc\/(?:passwd|shadow)|proc\/self\/(?:environ|cmdline|fd\/)))';

		$rules = array(
			'object'    => '/(?<![a-z0-9_])[oc]:\+?\d{1,9}:"[a-z_\x7f-\xff\\\\][a-z0-9_\x7f-\xff\\\\]*+":\d{1,9}:\{/i', // 11.2026
			'base64'    => '/^(?:Tzo|Qzo|YTo)[A-Za-z0-9+\/_-]{20,}+={0,2}$/', // 11.2026
			'ssrf'      => '/(169\.254\.169\.254|169\.254\.170\.2\b|metadata\.google\.internal|instance-data\.ec2\.internal|100\.100\.100\.200|fd00:ec2::254|::ffff:a9fe:a9fe|0251\.0376\.0251\.0376|0xa9\.0xfe\.0xa9\.0xfe|(\/\/|@)(2852039166|0xa9fea9fe)\b|(?<![a-z0-9_])(gopher|dict|ldaps?|tftp|sftp):\/\/)/i', // 11.2026
			'file'      => '/^[\s"\']*+(?:' . $file . '|\S{0,200}[\/\\\\]wp-config\.php\S{0,20}\s*+$|[a-z]:[\/\\\\]+(?:windows[\/\\\\]+(?:system32|syswow64|repair|panther|win\.ini)|inetpub[\/\\\\]|boot\.ini)\S{0,200}\s*+$)/i', // 12.2026
			'file_body' => '/(?:^|["\'=>])\s*+' . $file . '/i', // 11.2026
			'traversal' => '/(?:\.\.|%2e%2e|\.%2e|%2e\.)(?:;|%3b)?(?:\/|\\\\|%2f|%5c)/i', // 11.2026
			'datauri'   => '/data:[a-z0-9\/.+-]{0,40}+;base64,\s*+(?:PD9waH|PD89|PD8g)/i', // 11.2026
			'enc_climb' => '/(?:%(?:25)*+2e|\.){2}%(?:25)*+(?:2f|5c)|(?:%(?:25)*+2e(?:%(?:25)*+2e|\.)|\.%(?:25)*+2e)[\/\\\\]/i', // 11.2026
			'upload_php' => '/\.(?:php\d?|phtml?|pht|phar|phps|shtml?)(?:$|\/)/i', // 11.2026
			'loopback'  => '/(?:https?|ftp):\/\/(?:[^\/@\s]{0,100}@)?(?:0x7f[0-9a-fx.]{0,20}|0177(?:\.0{1,4}){0,2}\.0{0,3}1|2130706433|127\.(?:0\.)?\d{1,3}|0(?:\.0){0,3})(?=[:\/?#]|$)/i', // 11.2026
			'script_src' => '/^<script\b[^>]*?\ssrc\s*+=|createElement\s*+\(\s*+[\'"]script[\'"]/i', // 11.2026
			'ip_header' => '/[<>\'"();`{}$\\\\|&]/', // 11.2026
			'secret'    => '/(?:etc(?:\/|%2f)(?:passwd|shadow)|wp-config\.php|win\.ini|boot\.ini|proc(?:\/|%2f)self|id_rsa|\.aws(?:\/|%2f)|\.ssh(?:\/|%2f)|\.env\b|\.htpasswd)/i', // 11.2026
			'command'   => '/(?:^|[;&|`\n]|\$\()\s*+(?:\$\{?IFS\}?)*+(?:cat|type|more|less|head|tail|nl|tac|strings)(?:\s++|\$\{?IFS\}?|<)++(?:[a-z]:)?[\/\\\\.~]\S{0,200}?(?:etc[\/\\\\](?:passwd|shadow)|wp-config\.php|win\.ini|boot\.ini|\.env\b|id_rsa)/i', // 11.2026
			'xml'       => '/<!ENTITY\s++(?:%\s++)?[^\s>]{1,80}\s++(?:SYSTEM|PUBLIC)\s|<[a-z0-9_-]{1,20}:include\s[^<>]{0,300}?\bhref\s*+=/i', // 11.2026
			'role'      => '/^(administrator|editor|shop_manager|super_admin)$/i', // 11.2026
			'caps'      => '/^(administrator|super_admin|manage_options|manage_network|edit_users|create_users|promote_users|delete_users|install_plugins|activate_plugins|edit_plugins|edit_themes|install_themes|unfiltered_html|unfiltered_upload|update_core|level_10)$/', // 11.2026
			'option'    => '/^(siteurl|home|admin_email|new_admin_email|active_plugins|template|stylesheet|[a-z0-9]{1,20}_user_roles)$/', // 11.2026
			'call'      => '/^(shell_exec|passthru|proc_open|pcntl_exec|call_user_func(_array)?|create_function|phpinfo|file_put_contents|wp_(insert|create|update|delete)_user|wp_set_(auth_cookie|current_user|password))$/i', // 11.2026
			'call_short' => '/^(system|exec|assert|eval|popen|include|require|array_map|usort|register_shutdown_function)$/i', // 11.2026
			'role_body' => '/"(wp_capabilities|wp_user_level|default_role|users_can_register)"\s*+:|"(role|roles|user_role|new_role)"\s*+:\s*+\[?\s*+"(administrator|editor|shop_manager|super_admin)"/i', // 11.2026
			'upload'    => '/(\.(php\d*|phtml?|pht|phar|phps|pgif|shtml?|cgi|aspx?|jspx?|hphp)$|\.(php\d*|phtml?|pht|phar)\.|^\.ht|^\.user\.ini$|^php\.ini$|^web\.config$)/i', // 11.2026
			'sql_union' => '/\bunion (?:all |distinct )?\(?+ ?select (?:(?:null|\d{1,9}|\'[^\']{0,20}\'|@@\w{1,30}|0x[0-9a-f]{1,60}) ?(?:,|--|#|from\b|$)|\(* ?(?:database|schema|version|user|current_user|session_user|system_user|group_concat|concat|concat_ws|load_file|char|hex|unhex|md5|sha1|substring|ascii|extractvalue|updatexml) ?\([^()]{0,120}+\)|\* ?from ?\(+ ?select\b|[^;]{1,200}?\bfrom [`\w.]{0,40}(?:_users|_usermeta|_options|information_schema)\b)/', // 01.2027
			'sql_short' => '/\bunion\(++select\(|^\s*+-?\d{1,9}\)*+ (?:or|and) (\d{1,6}) ?= ?\1 ?(?:--|#|$)|\( ?select @@\w|\bunion (?:all |distinct )?\(?+ ?select [^;]{0,200}?\b(?:sleep|benchmark|pg_sleep)(?:\( ?\d| \( ?\d{1,9} ?\)++ ?(?:--|#|\/\*))|\b(?:or|and|where) [`\w.]{1,40} ?(?:=|<|>|like|in) ?\(* ?(?:sleep|benchmark|pg_sleep)(?:\( ?\d| \( ?\d{1,9} ?\)++ ?(?:--|#|\/\*))|\bcase when [^;]{1,100}? then \(*(?:sleep|benchmark)\(\d|^[\d \'"]{0,9}\(+ ?(?:sleep|benchmark|pg_sleep)\( ?\d[^()]{0,60}\)|^\S{0,40}?[\'")]++ ?(?:or|and) ?\(* ?(\d{1,6}) ?(?:=|<|>) ?\d{1,6} ?\)* ?(?:--|#|\/\*)[\s+-]{0,3}\w{0,2}$|^[\d ]{0,9}\(+ ?select \d{1,9} ?[-+*] ?\d{1,9} ?\)/', // 01.2027
			'sql_alone' => '/^\s*+\(*+ ?(?:sleep|benchmark|pg_sleep)\( ?\d{1,3} ?\)++\s*+$/', // 01.2027
			'php_lines' => '/(?:^|[;{])\s*+(?:echo|print|return|die|exit)\s*+\(?\s*+`\s*+[a-z\/.$][^`<>\n]{0,200}`\s*+\)?\s*+;|^\s*+ob_start\s*+\(\s*+\)\s*+;|^[^\n\'"]{0,40}[\'"][\s)]*+;\s*+@?+(?:system|exec|shell_exec|passthru|popen|proc_open|eval|assert|phpinfo|file_put_contents)\(/', // 01.2027
			'colon_call' => '/^[\w. -]{0,40}:(?:(?:exec|passthru|shell_exec|popen|proc_open):[^:\s]|system:[^:\s][^:]{0,100}?[\s\/])|^\s*+@?+\w{3,30}\s*+\(\s*+\$_(?:get|post|request|cookie|server)\b[^()]{0,60}+\)\s*+;?\s*+\?>/', // 01.2027
			'pipe_call' => '/^[\w. -]{0,60}\|(?:system|exec|passthru|shell_exec|popen|proc_open|assert|eval|call_user_func)$/', // 01.2027
			'climb_far' => '/^(?!.{0,300}\.(?:jpe?g|png|gif|webp|svg|css|js|pdf|html?)\s*+$)\s*+[\w.\/\\\\-]{0,60}?(?:(?:\.\.[\/\\\\]++){4}\S{0,200}+|(?:\.\.[\/\\\\]++){2}[\w.\/-]{0,100}?\.php|(?:\.\.[\/\\\\]++){2,}wp-(?:config|login|load|settings)\b\S{0,20})\s*+$/', // 01.2027
			'script_text' => '/^[\s\w-]{0,40}["\'`][\s"\'`>-]{0,10}(?:<\/[a-z]{1,10}\s*+>\s*+){1,5}<script\b|["\'`]\s++on[a-z]{3,22}\s*+=\s*+["\'`]?+\(?+(?:alert|confirm|prompt|eval|atob|import)\)?+\s*+[(`]/', // 01.2027
			'script_link' => '/\b(?:href|src|action|formaction|data)\s*+=\s*+["\'`]?+\s*+(?:javascript|vbscript)\s*+:\s*+(?!void\b)[\w.\[]{1,40}+\s*+[(`]/', // 01.2027
			'file_far'  => '/^[\s"\']*+(?:file:)?[\/.\\\\]{0,300}[\/\\\\](?:etc[\/\\\\]+(?:passwd|shadow|group|gshadow|hosts|hostname|issue|motd|fstab|mtab|crontab|sudoers|os-release|resolv\.conf|(?:apache2|httpd|nginx|mysql|ssh|php)[\/\\\\][\w.\/-]{1,100})|proc[\/\\\\]+(?:self|version|cpuinfo|mounts|net)\b[\w.\/-]{0,60}|var[\/\\\\]+log[\/\\\\]+[\w.\/-]{1,100})(?:%00|\x00)?\s*+$/i', // 01.2027
			'sql_wait'  => '/^\S{0,40}[ )\'"]{0,6}(?:and|or|xor|\|\||&&|[;,+*=-]) ?\(*+ ?(?:sleep|benchmark|pg_sleep)\( ?\d|^(?:\d{1,9}|\S{0,40}[\'")])[ )\'"]{0,6}(?:and|or|xor|\|\||&&|[;,+*=-]) ?\(*+ ?(?:sleep|benchmark|pg_sleep) \( ?\d{1,9} ?[,)]|\( ?select[^;]{0,200}?(?:sleep|benchmark|pg_sleep)(?:\( ?\d| \( ?\d{1,9} ?\)++ ?(?:--|#|\/\*))|\bif ?\([^;]{1,150}?(?:sleep|benchmark|pg_sleep)(?:\( ?\d| \( ?\d{1,9} ?\)++ ?(?:--|#|\/\*))|\bwaitfor delay [\'"]/', // 12.2026
			'sql_query' => '/(?:extractvalue|updatexml) ?\([^,()]{0,40}, ?concat|(?:\band|\bor|\bif|=|<|>|,|\|\||(?<!\()\() ?(?:(?:not )?exists ?)?\(++ ?select [^;]{1,300}?\bfrom[ (`][^;]{0,80}?(?:information_schema|_users\b|_usermeta\b|_options\b|select\b)/', // 12.2026
			'sql_stacked' => '/^[^; ]{0,40} ?; ?(?:update [`\w.]{1,60} set |delete from |insert into |drop (?:table|database) |truncate (?:table )?[`\w]|alter table |create (?:table|user) )/', // 12.2026
			'sql_true'  => '/^[^\s\'")]{0,40}[\'")]++ ?(?:or|and|\|\||&&) ?[\'"( ]*+([^\s\'"=<>()]{1,12})[\'" )]*+ ?(?:=|like|<=>) ?[\'"( ]*+\1(?![\w])/', // 12.2026
			'shell'     => '/^[^\s;|&`$]{0,60}[\'") ]{0,3}(?:;|\|\|?|&&|`|\$\(|\n) ?(?:(?:wget|curl|fetch) [^;|]{0,80}?(?:https?|ftp):\/\/|(?:cat|ls|rm|nc|bash|sh|chmod|touch|ping|nslookup|uname|perl|python\d?|php) [-\/~.\d]|sleep \d{1,3} ?(?:$|[;|&`)#])|(?:nslookup|ping|dig|curl|wget|nc|ncat) (?:-\w{1,10} )?[\w-]{1,60}(?:\.[\w-]{1,60}){1,6}\b|(?:\/usr)?\/bin\/\w{2,10}\b|(?:id|whoami|uname|hostname|ls|ps|env) ?(?:>{1,2}|\|) ?[\/\w])|^\S{0,60}\$\( ?(?:id|whoami|uname|hostname|pwd|ls|env|ps)(?: -\w{1,5})? ?\)(?![.\[])|^\S{1,60}` ?(?:id|whoami|uname|hostname|pwd|ls|env|ps)(?: -\w{1,5})? ?`|^(?:localhost|[\w-]{1,60}(?:\.[\w-]{1,60}){1,6})? ?(?:;|\|\|?|&&?|`|\$\() ?(?:id|whoami|uname(?: -a)?) ?[`);|&#]*+$/', // 12.2026
			'php_run'   => '/\b(?:eval|assert|system|exec|passthru|shell_exec|popen|proc_open|create_function|include|require)\s*+\(\s*+@?+(?:\$_(?:get|post|request|cookie|server)\b|(?:base64_decode|gzinflate|gzuncompress|str_rot13|hex2bin)\s*+\()/', // 12.2026
			'php_call'  => '/^\s*+(?:\[php\]|<\?php\s|<\?=|\$\{)?\s*+@?+(?:phpinfo\s*+\(\s*+-?\d{0,3}\s*+\)|(?:system|exec|shell_exec|passthru|popen|eval|assert|file_put_contents)\s*+\(\s*+[^\s)][^()]{0,200}+(?:\([^()]{0,200}+\)[^()]{0,60}+){0,3}\))\s*+;?\s*+(?:\[\/php\]|\?>|\})?\s*+$/', // 12.2026
			'script_run' => '/<[a-z][^<>]{0,400}?[\s\/"\'`]on[a-z]{3,22}\s*+=\s*+["\'`]?+[^<>]{0,80}?(?:alert|confirm|prompt|eval|fetch|import|atob|settimeout)\)?+\s*+[(`]|<[a-z][^<>]{0,400}?[\s\/"\'`]on[a-z]{3,22}\s*+=\s*+["\'`]?+[^<>]{0,80}?(?:document\.(?:cookie|write|location)|fromcharcode|xmlhttp)|<script\b[^>]{0,200}+>[^<]{0,2000}?(?:document\.cookie|\balert\s*+\(|\beval\s*+\(|\batob\s*+\(|fromcharcode|user-new\.php)|\b(?:href|src|action|formaction|data|background)\s*+=\s*+["\'`]?+\s*+(?:javascript|vbscript)\s*+:\s*+(?!void\b)[\w.\[]|^["\'\s>]{0,5}(?:javascript|vbscript):\s*+(?!void\b)[\w.\[]{1,40}+\s*+\(|\ssrcdoc\s*+=\s*+["\'`]?+\s*+<|^["\'`][\s;)+*,-]{0,6}(?:alert|confirm|prompt|eval)\s*+\(|^\S{0,60}?["\'`]\s*+on[a-z]{3,22}\s*+=\s*+["\'`]?+[^<>]{0,80}?(?:alert|confirm|prompt|eval|fetch|import|atob)\s*+[(`]/', // 12.2026
			'script_uri' => '/^["\'`>]{0,5}+(?:javascript|vbscript):(?!void\b)[\w.\[]{1,40}+\(|^data:(?:text\/html|application\/xhtml\+xml)[;,]/', // 12.2026
			'sql_more'  => '/^\S{0,40}?[\'")]++ ?(?:or|and) [`\w.]{1,40} ?(?:like|rlike|regexp|=|<|>|in) ?[\'"(0-9][^;]{0,80}?(?:--|#)|^\S{0,20}[\'") ]{0,3} ?(?:or|and) (?:true|false|(\d{1,6}) ?= ?\1) ?(?:--|#|\/\*|;)|^ ?\(? ?case when [^;]{1,80}? then [^;]{1,60}? end ?\)? ?(?:$|,|--|#)/', // 12.2026
			// A value that is only a separator and a command, also after an address or a number
			'shell_line' => '/^(?:localhost|\d{1,9}|[\w-]{1,60}(?:\.[\w-]{1,60}){1,6})?\s*+(?:[;`]|\|\|?|&&?|\$\()\s*+(?:id|whoami|uname|hostname|pwd|ls|env|printenv|ps|netstat|ifconfig|ip a|expr \d{1,9} ?\\\\?[-+*\/%] ?\d{1,9})(?: -?[a-z]{1,5})?\s*+[`);|&#]*+$|^(?:[\w-]{1,60}(?:\.[\w-]{1,60}){1,6})?[ \t]*+[\r\n]\s*+(?:id|whoami|uname|hostname|pwd)(?: -[a-z]{1,5})?\s*+$|^\S{0,60}?[ \t]*+(?:[;`|\n\r]|&&?|\$\()\s*+(?:cat|tac|head|tail|more|less|nl|strings|base64) (?:-\w{1,5} (?:\d{1,5} )?)?[\w.\/-]{0,80}?(?:wp-config\.php|\.env|\.htaccess|\.htpasswd)\s*+[`);|&#]*+$/', // 01.2027
			'shell_more' => '/^[^\n]{0,60}?(?:;|&&|\|\|?) ?(?:id|whoami|uname|ls)(?: -\w{1,5})? ?(?:;|&&|\|\|?)|^\S{0,60}\$\( ?(?:id|whoami|uname|hostname)\)\.[a-z0-9]{2,4}$|^\s*+(?:curl|wget) [^\n|]{0,300}\| ?(?:sudo )?(?:ba|da|z)?sh\s*+$|^\s*+(?:\/usr)?\/bin\/(?:ba|da|z)?sh\b|\| ?base64 (?:-d|--decode) ?\| ?(?:ba|da|z)?sh\b/', // 12.2026
			'php_join'  => '/^[^\s\'"]{0,40}[\'"]\s*+\.\s*+@?+(?:phpinfo|system|exec|shell_exec|passthru|eval|assert|file_get_contents)\s*+\(|\{\{[^{}]{0,200}?\|\s*+(?:filter|map|sort|reduce)\s*+\(\s*+[\'"](?:system|exec|passthru|shell_exec|assert|eval)[\'"]/', // 12.2026
			'script_more' => '/\b(?:href|src|action|formaction|data)\s*+=\s*+["\'`]?+\s*+(?:j\s*+a\s*+v\s*+a\s*+s\s*+c\s*+r\s*+i\s*+p\s*+t\s*+:\s*+(?!void\b)[\w.\[]{1,40}+\s*+\(|data:text\/html)|\[[a-z][^\[\]]{0,300}?[\s"\']on[a-z]{3,22}\s*+=\s*+["\'`]?+[^\[\]<>]{0,80}?(?:alert|confirm|prompt|eval|fetch|import|atob)\s*+[(`]/', // 12.2026
			// A value that closes the attribute it is printed in and adds its own event
			'script_break' => '/^[^\s<>=]{0,60}?["\'`][\s\/]*+on(?:abort|animation|auxclick|before|blur|cancel|canplay|change|click|close|context|copy|cut|dblclick|drag|drop|ended|error|focus|form|hashchange|input|invalid|key|load|message|mouse|page|paste|play|pointer|popstate|progress|reset|resize|scroll|select|show|start|submit|toggle|touch|transition|unload|wheel)[a-z]{0,16}\s*+=\s*+["\'`]?+\(?+[\w.]{1,40}+\)?+\s*+[(`][^()`]{0,200}+[)`]?+[\s;\/"\'`>]{0,10}+$|^[^\s<>=]{0,60}?["\'`][^<>]{0,60}?[\s\/"\'`]on[a-z]{3,22}\s*+=\s*+["\'`]?+\(?+(?:alert|confirm|prompt|eval|fetch|import|atob)\)?+\s*+[(`]|^[^\s<>=]{0,60}?["\'`]\s*+\/?+>[^<>]{0,60}?<[a-z][^<>]{0,300}?[\s\/"\'`]on[a-z]{3,22}\s*+=\s*+["\'`]?+(?:(?:window|document|self|top|parent)\.)?+location(?:\.href)?+\s*+=/', // 01.2027
			'dtd'       => '/<!DOCTYPE\s++(?!cxml\b)[\w:.-]{1,60}\s++SYSTEM\s++["\'](?:https?|ftp|file|php):/i', // 12.2026
			'template'  => '/(?:\{\{|\$\{|#\{|<%=)\s*+\d{1,9}\s*+\*\s*+[\'"]?\d{1,9}[\'"]?\s*+(?:\}|%>)/', // 12.2026
			'php_break' => '/^[^\n]{0,80}?;\s*+\}++\s*+(?:(?:echo|print|return)\s++)?@?+(?:shell_exec|system|passthru|exec|popen|proc_open|eval|assert|phpinfo|file_put_contents)\s*+\(|\$\{\s*+@?+(?:print|print_r|var_dump|md5|phpinfo|system|exec|shell_exec|passthru|eval|assert|file_get_contents)\s*+\(/', // 12.2026
			'header'    => '/\bunion\b.{0,20}?\bselect\b.{0,80}?(?:,|\bfrom\b)|\b(?:sleep|benchmark|extractvalue|updatexml)\s*+\(\s*+\d|\binformation_schema\b|\(\s*+select(?:\s++\S{1,40}\s++from\b|\s*+\()|;\s*+(?:update\s++\w{1,60}\s++set|delete\s++from|insert\s++into|drop\s++table)\b|[\'")]\s*+(?:or|and)\s++[\'"]?+(\w{1,12})[\'"]?+\s*+=\s*+[\'"]?+\1\b|<\?(?:php|=)|\b(?:phpinfo|system|eval|assert|passthru|shell_exec)\s*+\(|\$[({]|(?:;|&&|\|)\s*+(?:(?:cat|wget|curl)\s++[-\/h]|whoami\b)|\|\s*+id\s*+$|<[a-z!\/][^>]{0,200}?(?:\bon[a-z]{3,20}\s*+=|javascript|srcdoc|&#)|(?:^|[\s\'"?=])-?(?:alert|confirm|prompt)\s*+\(|javascript:\s*+\w{1,30}[(.]|`\s*+(?:id|whoami|uname|hostname|ls|cat\s)[^`]{0,60}`/is', // 12.2026
			'local_url' => '/^\s*+(?:https?|ftp):\/\/(?:[^\/@\s]{0,100}@)?((?:localhost|(?:[\w-]{1,40}\.)?(?:127|10|192[.-]168|172[.-](?:1[6-9]|2\d|3[01])|169[.-]254)[\d.-]{3,12}\.(?:nip|sslip|xip)\.io|localtest\.me|lvh\.me|127\.\d{1,3}\.\d{1,3}\.\d{1,3}|10\.\d{1,3}\.\d{1,3}\.\d{1,3}|192\.168\.\d{1,3}\.\d{1,3}|172\.(?:1[6-9]|2\d|3[01])\.\d{1,3}\.\d{1,3}|\[(?:::1|0{0,4}(?::0{0,4}){6}:0{0,3}1|::ffff:[0-9a-f.:]{3,20})\])(?::\d{1,5})?)(?:[\/?#]|\s*+$)/i', // 12.2026
			'path_name' => '/(?:^|\[)(?:_?abspath|wp_?(?:abs)?path|(?:absolute|root|script|include|doc(?:ument)?)_?(?:path|root|dir)|path_to_root|dompdf(?:_dir)?)\]?$/', // 12.2026
			'remote_name' => '/(?:^|[\[_-])(?:abs_?path|require|include|inc|template|tpl|view|layout|module|cfg|conf(?:ig)?|theme|skin|lang(?:uage)?|loader|load|path|dir|folder|root|page|file)(?:[\]_-]|$)/', // 12.2026
			'remote_file' => '/^\s*+(?:(?:(?:https?|ftps?):)?\/\/([^\/\s]{1,200})\/\S{0,300}?\.(?:php\d?|phtml?|inc|txt|pl|cgi)(?:[?#%]\S{0,80})?|\\\\{2}[\w.-]{1,100}\\\\\S{1,200})\s*+$/i', // 12.2026
			'pair_name' => '/^(?:user_role|new_role|default_role|\w{0,20}capabilities|users_can_register|(?:wp_?)?(?:abs)?path|path_to_root|script_root)$/i', // 12.2026
			'markup'    => '/\.(?:svg|x?html?|xht)[\s.\x00]*+$/i', // 11.2026
			'script'    => '/<script\b|javascript\s*+:|\son(?:load|error|click|begin|end|repeat|activate|toggle|mouse[a-z]{2,6}|focus[a-z]{0,3}|key[a-z]{2,5}|pointer[a-z]{2,6}|animation[a-z]{3,9})\s*+=/i', // 11.2026
			'php'       => '/<\?(?:php|=\s*+[@(]*+(?:\$_|`\s*+[a-z$\/.]|(?:eval|assert|system|exec|passthru|shell_exec|popen|proc_open|include|require|base64_decode|file_put_contents|phpinfo)\b)|\s++[@(]*+(?:\$_(?:GET|POST|REQUEST|COOKIE|SERVER|FILES)|(?:eval|assert|system|exec|passthru|shell_exec|popen|proc_open|include(?:_once)?|require(?:_once)?|base64_decode|file_put_contents|phpinfo|echo|print|if|function)\s*+[(\$"\'`])|=\s*+["\'][^"\'\x00-\x08]{1,80}["\']\s*+;?\s*+\?>)|__HALT_COMPILER\s*+\(/i', // 11.2026
		);

		return isset( $rules[ $name ] ) ? $rules[ $name ] : '';
	}

	/**
	 * Run a Level 5 pattern. An input that runs the regex engine out of its limits is refused.
	 *
	 * @param string $regex
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function matchGhost( $regex, $value ) {

		$found = preg_match( $regex, $value );

		if ( $found === false && in_array( preg_last_error(), array( PREG_BACKTRACK_LIMIT_ERROR, PREG_RECURSION_LIMIT_ERROR, PREG_JIT_STACKLIMIT_ERROR ), true ) ) {
			return true;
		}

		return (bool) $found;
	}

	/**
	 * Check every field of an array, however many fields it has and however deep they sit
	 *
	 * @param array $array
	 * @param string $prefix
	 * @param array $skip The whitelisted rule codes as keys
	 * @param int $depth
	 *
	 * @return array|false
	 */
	protected function walkFields( $array, $prefix, $skip, $depth = 0 ) {

		// A field name and its value sent as two entries of one small list // 12.2026
		if ( $depth > 0 && is_array( $array ) && count( $array ) > 1 && count( $array ) < 7 ) {
			$plain = array_filter( $array, 'is_string' );
			foreach ( $plain as $key => $field ) {
				if ( ! isset( $field[40] ) && preg_match( $this->getGhostRegex( 'pair_name' ), $field ) ) {
					foreach ( $plain as $other => $value ) {
						if ( $other !== $key && isset( $value[5] ) && ( $hit = $this->checkFieldGhost( $field, $value, $skip ) ) ) {
							return $hit;
						}
					}
				}
			}
		}

		foreach ( (array) $array as $key => $value ) {
			$name = ( $prefix === '' ) ? (string) $key : $prefix . '[' . $key . ']';

			if ( is_array( $value ) ) {
				// PHP and JSON never nest deeper than this
				if ( $depth < 512 && ( $hit = $this->walkFields( $value, $name, $skip, $depth + 1 ) ) ) {
					return $hit;
				}
			} elseif ( is_scalar( $value ) ) {
				$value = (string) $value;

				// A short value is only checked when the field name itself matters
				if ( ( isset( $value[5] ) || strpbrk( $name, '( ' ) !== false || strpbrk( $value, "|;&`\$%\n\r" ) !== false || preg_match( '/requests\[|capabilities|caps\b|user_level|users_can_register|default_role|author_|call_?back|func|\b(cb|fn)\b|opt(ion)?_?(name|key|id)|[\x80-\xff]/i', $name ) ) &&
				     ( $hit = $this->checkFieldGhost( $name, $value, $skip ) ) ) {
					return $hit;
				}
			}
		}

		return false;
	}

	/**
	 * Check one request field: its name, then its value
	 *
	 * @param string $name
	 * @param string $value
	 * @param array $skip
	 *
	 * @return array|false
	 */
	protected function checkFieldGhost( $name, $value, $skip ) {

		$name = strtolower( $name );

		// SQL or code in the name of a field // 12.2026
		if ( strpbrk( $name, '(;<\'" ' ) !== false && ( $hit = $this->checkCodeGhost( $name, $skip ) ) ) {
			return $hit;
		}

		if ( strpos( $name, 'requests[' ) !== false ) {
			// A batch call carries plain REST paths, never another batch // 11.2026
			if ( ! isset( $skip['FW_GHOST_REST_BATCH'] ) ) {
				if ( strpos( $name, '[body][requests]' ) !== false ) {
					return array( 'code' => 'FW_GHOST_REST_BATCH', 'area' => 'request', 'pattern' => 'nested batch' );
				}

				if ( preg_match( '/^requests\[\d+\]\[path\]$/', $name ) ) {
					$parts = explode( '?', $value, 2 );
					if ( ! preg_match( '#^/[a-z0-9]#i', $parts[0] ) || preg_match( '#(//|/\.\.?(/|$)|(^|/)batch(/v\d+)?/?$)#i', $parts[0] ) ) {
						return array( 'code' => 'FW_GHOST_REST_BATCH', 'area' => 'request', 'pattern' => 'batch path' );
					}

					// The query of an inner path is checked like the query of the request
					if ( isset( $parts[1] ) && $parts[1] !== '' ) {
						$hit = $this->matchRules( str_replace( ' ', '+', $parts[1] ), $this->getRulesL4Query() + $this->getRulesMediumQuery() + $this->getRulesGhostQuery(), 'query', true );
						if ( $hit ) {
							return $hit;
						}

						parse_str( $parts[1], $inner );
						if ( $hit = $this->walkFields( (array) $inner, '', $skip ) ) {
							return $hit;
						}
					}
				}
			}

			// The body of a request inside a batch call is read like the request itself
			$name = (string) preg_replace( '/^requests\[\d+\]\[body\]\[([^\]]+)\]/', '$1', $name );
		}

		// A visitor never sets an account role, capabilities or the registration options // 11.2026
		if ( ! isset( $skip['FW_GHOST_ROLE_ESCALATION'] ) ) {
			$keys = array();

			if ( preg_match( '/role|capabilities|caps\b|user_level|users_can_register/', $name ) ) {
				global $wpdb;

				$keys  = (array) preg_split( '/[\[\]]+/', $name, - 1, PREG_SPLIT_NO_EMPTY );
				$fixed = array( 'wp_capabilities', 'wp_user_level', 'default_role', 'users_can_register' );
				if ( isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
					$fixed[] = strtolower( $wpdb->prefix ) . 'capabilities';
					$fixed[] = strtolower( $wpdb->prefix ) . 'user_level';
				}

				if ( array_intersect( $keys, $fixed ) ||
				     ( array_intersect( $keys, array( 'role', 'roles', 'user_role', 'new_role' ) ) && preg_match( $this->getGhostRegex( 'role' ), trim( $value ) ) ) ) {
					return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => (string) $keys[0] );
				}

				// Any other role field that asks for a full access role // 11.2026
				if ( preg_grep( '/(^|_)roles?$/', $keys ) && preg_match( '/^(administrator|super_admin|shop_manager)$/i', trim( $value ) ) ) {
					return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'role field' );
				}

				// A capability list that names an admin capability or role // 11.2026
				if ( array_intersect( $keys, array( 'capabilities', 'caps', 'allcaps' ) ) && preg_grep( $this->getGhostRegex( 'caps' ), $keys ) ) {
					return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'capability' );
				}
			}

			// The same key hidden in the name of a field // 01.2027
			if ( preg_match( '/[\x80-\xff]/', $name ) && function_exists( 'remove_accents' ) && preg_match( '/(?:^|\[|_)(?:capabilities|user_level)(?:\[|\]|$)/i', remove_accents( $name ) ) ) {
				return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'hidden field' );
			}

			// Letters with accents that WordPress turns into plain ones: a hidden capabilities key // 12.2026
			if ( isset( $value[11] ) && ! isset( $value[80] ) && preg_match( '/[\x80-\xff]/', $value ) && function_exists( 'remove_accents' ) &&
			     preg_match( '/^([a-z0-9]{1,20}_(capabilities|user_level)|default_role|users_can_register)$/i', remove_accents( trim( $value ) ) ) ) {
				return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'hidden name' );
			}

			// The same names sent as the value of a key, name or option field // 11.2026
			if ( isset( $value[11] ) && ! isset( $value[40] ) && preg_match( '/(key|name|option|opt|meta|field)[^\[]*$/', $name ) &&
			     preg_match( '/^([a-z0-9]{1,20}_(capabilities|user_level)|default_role|users_can_register)$/i', trim( $value ) ) ) {
				return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'option name' );
			}

			// A core option named in an option field: site address, admin email, active plugins // 11.2026
			if ( isset( $value[3] ) && ! isset( $value[40] ) && strpos( $name, 'opt' ) !== false &&
			     ( ( preg_match( '/(^|\[)(option|opt)_?(name|key|id)\]?$/', $name ) && preg_match( $this->getGhostRegex( 'option' ), trim( $value ) ) ) ||
			       ( preg_match( '/(^|\[)option\]?$/', $name ) && preg_match( '/^(siteurl|new_admin_email|admin_email|active_plugins|[a-z0-9]{1,20}_user_roles)$/', trim( $value ) ) ) ) ) {
				return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'core option' );
			}
		}

		// A PHP or WordPress function name sent as the whole value of a field // 11.2026
		if ( ! isset( $skip['FW_GHOST_CALLBACK'] ) && isset( $value[3] ) && ! isset( $value[30] ) ) {
			$last = (string) preg_replace( '/^.*\[([^\]]*)\]$/', '$1', $name );

			if ( ! in_array( $last, array( 's', 'q', 'k', 'search', 'query', 'keyword', 'keywords', 'term' ), true ) ) {
				$call = ltrim( trim( $value ), '\\' );

				if ( preg_match( $this->getGhostRegex( 'call' ), $call ) ||
				     ( preg_match( '/(?:^|_)(?:call_?back|function|func|fn|cb|callable|handler|hook)$/', $last ) && preg_match( $this->getGhostRegex( 'call_short' ), $call ) ) ) {
					return array( 'code' => 'FW_GHOST_CALLBACK', 'area' => 'request', 'pattern' => 'function name' );
				}
			}
		}

		// A remote zip handed to a plugin, theme or package field // 11.2026
		if ( ! isset( $skip['FW_GHOST_PACKAGE_URL'] ) && isset( $value[15] ) && stripos( $value, '.zip' ) !== false &&
		     preg_match( '/(^|[_\[])(plugin|theme|package|pkg)(_[a-z]{1,10})?\]?$/', $name ) && preg_match( '/^\s*+https?:\/\/[^\s"\'<>]{1,400}\.zip(?:[?#]\S{0,200})?\s*+$/i', $value ) ) {
			return array( 'code' => 'FW_GHOST_PACKAGE_URL', 'area' => 'request', 'pattern' => 'package' );
		}

		// The author filters only take user IDs // 11.2026
		if ( ! isset( $skip['FW_GHOST_QS_AUTHOR_SQLI'] ) && strpos( $name, 'author_' ) === 0 ) {
			$root = (string) strtok( $name, '[' );

			if ( in_array( $root, array( 'author_exclude', 'author__not_in' ), true ) && preg_match( '/[^0-9,\s-]/', $value ) ) {
				return array( 'code' => 'FW_GHOST_QS_AUTHOR_SQLI', 'area' => 'request', 'pattern' => $root );
			}
		}

		// A folder setting that points to another site // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && isset( $value[5] ) && ( preg_match( $this->getGhostRegex( 'path_name' ), $name ) || preg_match( $this->getGhostRegex( 'path_name' ), (string) strtok( $name, '[' ) ) ) && preg_match( '/^\s*+(?:(?:https?|ftps?|data|php|expect):)?\/\//i', rawurldecode( $value ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'remote folder' );
		}

		// The settings file asked for by its name alone // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && preg_match( '/^\s*+[\w.\/-]{0,100}?wp-config\.php\s*+$/i', $value ) && ( preg_match( '/(?:^|[\[_-])(?:download|src|source|filename|attachment|read|open|show|document|doc)(?:[\]_-]|$)/', $name ) || preg_match( $this->getGhostRegex( 'remote_name' ), $name ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'settings file' );
		}

		// The same name alone in the address, whatever the field is called. Searches pass // 01.2027
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && isset( $_GET[ (string) strtok( $name, '[' ) ] ) && preg_match( '/^\s*+[\w.\/-]{0,100}?wp-config\.php\s*+$/i', $value ) && ! preg_match( '/(?:^|\[|_)(?:s|q|k|search|query|keywords?|term|title|subject|text)\]?$/', $name ) ) { //phpcs:ignore
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'settings file' );
		}

		// A value that is only a path and climbs four folders or more // 01.2027
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && isset( $value[7] ) && strpos( $value, '..' ) !== false && $this->matchGhost( $this->getGhostRegex( 'climb_far' ), rawurldecode( $value ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'far climb' );
		}

		// A function name behind a pipe, in an id or callback field // 01.2027
		if ( ! isset( $skip['FW_GHOST_CALLBACK'] ) && strpos( $value, '|' ) !== false && preg_match( '/(?:^|\[|_)(?:id|call_?back|func|function|filter|sanitize|validate)\]?$/', $name ) && $this->matchGhost( $this->getGhostRegex( 'pipe_call' ), strtolower( trim( $value ) ) ) ) {
			return array( 'code' => 'FW_GHOST_CALLBACK', 'area' => 'request', 'pattern' => 'piped function' );
		}

		// Folder signs written in a form no text uses // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && preg_match( '/\.\.(?:\xc0\xaf|\xc1\x9c|%c0%af|%c1%9c)|(?:\xc0\xae|%c0%ae){2}/i', $value ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'overlong path' );
		}

		// A script or text file of another site handed to a template, page or include field // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) && isset( $value[8] ) && $this->isRemoteFile( $name, rawurldecode( $value ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'remote file' );
		}

		// An address inside the server or its network, unless the site itself runs there // 12.2026
		if ( ! isset( $skip['FW_GHOST_SSRF'] ) && preg_match( '/:|%3a/i', $value ) && ! preg_match( '/redirect|refer|return|origin|page_?ur[il]|current|location|href|(?:^|\[|_)(?:ref|page|website)\]?$/', $name ) && $this->isLocalAddress( rawurldecode( $value ) ) ) {
			return array( 'code' => 'FW_GHOST_SSRF', 'area' => 'request', 'pattern' => 'local address' );
		}

		// The site address set to another site, in a settings import. A licence server gets a lone siteurl field // 12.2026
		if ( ! isset( $skip['FW_GHOST_ROLE_ESCALATION'] ) && preg_match( '/(?:^|\[)siteurl\]?$/', $name ) && ( preg_match( '/opt|setting/', $name ) || isset( $_POST['home'] ) || isset( $_GET['home'] ) ) && //phpcs:ignore
		     preg_match( '/^\s*+(?:https?:)?\/\/([^\/\s?#]{1,200})/i', $value, $match ) && ! $this->isOwnHost( $match[1] ) ) {
			return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'site address' );
		}

		// A PHP file sent as base64 text // 12.2026
		if ( ! isset( $skip['FW_GHOST_UPLOAD_PHP_SHELL'] ) && preg_match( '/^\s*+PD9(?:waH|89|8g)[A-Za-z0-9+\/]{4}/', $value ) ) {
			return array( 'code' => 'FW_GHOST_UPLOAD_PHP_SHELL', 'area' => 'request', 'pattern' => 'base64 file' );
		}

		// JSON sent as base64 text // 12.2026
		if ( isset( $value[11] ) && ! isset( $value[65536] ) && preg_match( '/^(?:eyJ|W3si|WyJ)[A-Za-z0-9+\/_-]++={0,2}$/', $value ) ) {
			$json = json_decode( (string) base64_decode( strtr( $value, '-_', '+/' ) ), true, 32 ); //phpcs:ignore
			// Coded data is only searched for SQL: remote managers send users and posts this way
			if ( is_array( $json ) && ! $this->isMainWP() && ( $hit = $this->walkFields( $json, '', $skip + array_fill_keys( array( 'FW_GHOST_ROLE_ESCALATION', 'FW_GHOST_FIELD_XSS', 'FW_GHOST_FIELD_RCE', 'FW_GHOST_FIELD_LFI', 'FW_GHOST_SSRF', 'FW_GHOST_CALLBACK', 'FW_GHOST_PACKAGE_URL', 'FW_GHOST_UPLOAD_PHP_SHELL' ), 1 ) ) ) ) {
				return $hit;
			}
		}

		// JSON sent inside a form field is read like the fields themselves // 12.2026
		if ( isset( $value[7] ) && ! isset( $value[65536] ) && preg_match( '/^\s*+(?:\{\s*+\\\\?"|\[\s*+[{\["\\\\])/', $value ) && substr_count( $value, '{' ) + substr_count( $value, '[' ) < 1000 ) {
			$json = json_decode( $value, true, 32 );
			if ( ! is_array( $json ) ) {
				$json = json_decode( stripslashes( $value ), true, 32 );
			}
			// A role named in tracking data is no request for it, a capabilities key is
			if ( is_array( $json ) && ( $hit = $this->walkFields( $json, '', $this->isRoleText( $name, $value ) ? $skip : $skip + array( 'FW_GHOST_ROLE_ESCALATION' => 1 ) ) ) ) {
				return $hit;
			}
		}

		$search = (bool) preg_match( '/(?:^|\[)(?:s|q|k|search|query|keywords?|term)\]?$/', $name );
		if ( $hit = $this->checkCodeGhost( $value, $skip, $search ) ) {
			return $hit;
		}

		// The value, as sent and URL-decoded once more
		if ( isset( $value[5] ) ) {
			if ( $hit = $this->checkValueGhost( $value, $skip ) ) {
				return $hit;
			}

			// A field read before WordPress slashed it is also checked without its escapes, as before // 11.2026
			if ( ! did_action( 'sanitize_comment_cookies' ) && strpos( $value, '\\' ) !== false && ( $hit = $this->checkValueGhost( stripslashes( $value ), $skip ) ) ) {
				return $hit;
			}

		}

		if ( strpos( $value, '%' ) !== false && ( $decoded = rawurldecode( $value ) ) !== $value ) {
			$hit = $this->checkCodeGhost( $decoded, $skip, $search );

			return $hit ? $hit : $this->checkValueGhost( $decoded, $skip );
		}

		return false;
	}

	/**
	 * Does a JSON text ask for a role: a capabilities key, a registration option or a sign-up form // 01.2027
	 *
	 * @param string $name
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function isRoleText( $name, $value ) {
		if ( preg_match( '/capabilities|users_can_register|default_role/i', $value ) ) {
			return true;
		}

		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : ''; //phpcs:ignore

		return stripos( $value, 'administrator' ) !== false && preg_match( '/regist|sign_?up|create_?(?:user|member)/i', $action . ' ' . $name );
	}

	/**
	 * Is the value a script or text file of another site, in a field that names a file or folder
	 *
	 * @param string $name
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function isRemoteFile( $name, $value ) {

		// Fields of form plugins hold what a visitor typed // 12.2026
		if ( preg_match( '/^(?:form_fields|wpforms|item_meta|input_\d|fields\[|your-|et_pb_contact|ff_|nf-field)/', $name ) ) {
			return false;
		}

		if ( ! preg_match( $this->getGhostRegex( 'remote_name' ), $name ) || ! preg_match( $this->getGhostRegex( 'remote_file' ), $value, $match ) ) {
			return false;
		}

		// Fields made for addresses carry them, only FTP and file shares are refused there
		if ( preg_match( '/ur[il]|link|redirect|return|refer|landing|current|origin/', $name ) ) {
			return ! preg_match( '/^\s*+(?:https?:)?\/\//i', $value );
		}

		// Another host of the same domain is the owner's own
		$own = strtolower( (string) preg_replace( '/:\d+$/', '', isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '' ) ); //phpcs:ignore
		if ( isset( $match[1] ) && preg_match( '/([a-z0-9-]{3,}\.[a-z]{2,})$/', $own, $domain ) && preg_match( '/(?:^|\.)' . preg_quote( $domain[1], '/' ) . '$/i', $match[1] ) ) {
			return false;
		}

		return ! isset( $match[1] ) || ! $this->isOwnHost( $match[1] );
	}

	/**
	 * A signed call to a site that is connected to a MainWP dashboard
	 *
	 * @return bool
	 */
	protected function isMainWP() {
		return ! empty( $_POST['mainwpsignature'] ) && ! empty( $_POST['function'] ) && get_option( 'mainwp_child_pubkey' ); //phpcs:ignore
	}

	/**
	 * Is the host the one this site runs on, with or without www
	 *
	 * @param string $host
	 *
	 * @return bool
	 */
	protected function isOwnHost( $host ) {
		$own  = strtolower( isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '' ); //phpcs:ignore
		$host = strtolower( (string) preg_replace( '/^.*@/', '', $host ) );

		// Another port of the same machine is another service
		$own = (string) preg_replace( '/^www\.|:(?:80|443)$/', '', $own );

		return $own !== '' && ( $own === (string) preg_replace( '/^www\.|:(?:80|443)$/', '', $host ) || (string) preg_replace( '/:\d+$/', '', $own ) === (string) preg_replace( '/^www\./', '', $host ) );
	}

	/**
	 * Is the value an address inside the server or its network. A site that runs in a local network may use them.
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function isLocalAddress( $value ) {
		if ( ! preg_match( $this->getGhostRegex( 'local_url' ), $value, $match ) || $this->isOwnHost( $match[1] ) ) {
			return false;
		}

		$own = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : ''; //phpcs:ignore

		return ! ( preg_match( '/^(?:10|192\.168|172\.(?:1[6-9]|2\d|3[01]))\./', $match[1] ) && preg_match( '/^(?:localhost|127\.|10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)|\.(?:local|lan|test|internal|home)(?::\d+)?$/i', $own ) );
	}

	/**
	 * Is one of the form fields an attack, not a message that talks about one
	 *
	 * @param array $fields
	 * @param int $depth
	 *
	 * @return bool
	 */
	public function isAttackText( $fields, $depth = 0 ) {
		foreach ( (array) $fields as $value ) {
			if ( is_array( $value ) ) {
				if ( $depth < 50 && $this->isAttackText( $value, $depth + 1 ) ) {
					return true;
				}
			} elseif ( is_scalar( $value ) ) {
				$value = rawurldecode( (string) $value );
				if ( $this->checkCodeGhost( $value, array() ) ) {
					return true;
				}
				$value = stripslashes( $value );
				// Two folders up, or a value that is only a path
				if ( preg_match( '/(?:\.\.|%2e%2e)(?:\/|%2f)(?:\.\.|%2e%2e)(?:\/|%2f)|%2e%2e%2f|%252e|^\s*+\S{0,60}?\.\.\/\S*+\s*+$/i', $value ) ||
				     $this->hasTraversalGhost( $value ) || $this->checkCodeGhost( $value, array() ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * SQL, commands, PHP and scripts sent as the value of a field or a cookie
	 *
	 * @param string $value
	 * @param array $skip
	 * @param bool $search A search box: function names are normal words there
	 *
	 * @return array|false
	 */
	protected function checkCodeGhost( $value, $skip, $search = false ) {

		$value = strtolower( substr( $value, 0, 65536 ) );
		// A tag written as \x3c or \u003c
		if ( strpos( $value, '\\' ) !== false ) {
			$value = (string) preg_replace( '/\\\\++(?:x|u00)3c/', '<', $value );
		}

		// SQL that reads, waits or writes. Words like select and union alone are never enough // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_SQLI'] ) && preg_match( '/select|sleep|benchmark|extractvalue|updatexml|waitfor|update|delete|insert|drop|truncate|alter|create|case|\bor\b|\band\b|\|\||&&/', $value ) ) {
			$sql = (string) preg_replace( array( '/\/\*!?\d*|\*\//', '/\s+/' ), ' ', $value );
			foreach ( array( 'sql_union', 'sql_wait', 'sql_query', 'sql_stacked', 'sql_true', 'sql_more', 'sql_short' ) as $name ) {
				if ( $this->matchGhost( $this->getGhostRegex( $name ), $sql ) ) {
					return array( 'code' => 'FW_GHOST_FIELD_SQLI', 'area' => 'request', 'pattern' => $name );
				}
			}
			// A field that holds only a wait call; a search box may ask about it // 01.2027
			if ( ! $search && $this->matchGhost( $this->getGhostRegex( 'sql_alone' ), $sql ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_SQLI', 'area' => 'request', 'pattern' => 'sql_alone' );
			}
		}

		// A server command behind a separator, and PHP that runs request data // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_RCE'] ) ) {
			// Quotes inside a word hide a command: c'a't // 12.2026
			if ( preg_match( '/^[^\s;|&`$]{0,60}[\'") ]{0,3}[;|&`$]/', $value ) && preg_match( '/\w[\'"\\\\]{1,2}\w/', $value ) ) {
				$plain = (string) preg_replace( '/(?<=\w)[\'"\\\\]{1,2}(?=\w)/', '', $value );
				if ( $this->matchGhost( $this->getGhostRegex( 'shell' ), $plain ) || $this->matchGhost( $this->getGhostRegex( 'command' ), $plain ) ) {
					return array( 'code' => 'FW_GHOST_FIELD_RCE', 'area' => 'request', 'pattern' => 'hidden command' );
				}
			}

			foreach ( $search ? array( 'shell', 'php_run' ) : array( 'shell', 'php_run', 'php_call', 'php_break', 'template', 'shell_more', 'shell_line', 'php_join', 'php_lines', 'colon_call' ) as $name ) {
				if ( $this->matchGhost( $this->getGhostRegex( $name ), $value ) ) {
					return array( 'code' => 'FW_GHOST_FIELD_RCE', 'area' => 'request', 'pattern' => $name );
				}
			}
		}

		// An address that runs a script, also with tabs or line breaks inside the word // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_XSS'] ) && preg_match( '/script|^\s*+data:/', (string) preg_replace( '/[\x00-\x20]+/', '', substr( $value, 0, 120 ) ) ) &&
		     $this->matchGhost( $this->getGhostRegex( 'script_uri' ), (string) preg_replace( '/[\x00-\x20]+/', '', substr( $value, 0, 300 ) ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_XSS', 'area' => 'request', 'pattern' => 'script address' );
		}

		// Script that runs by itself. Plain HTML and links pass // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_XSS'] ) && preg_match( '/<[a-z]|script|alert|confirm|prompt|eval|\[[a-z]|["\'`][^<>]{0,60}?on[a-z]{3,22}\s*+=|&#x?[0-9a-f]/', $value ) ) {
			$value = str_replace( "\0", '', $value );
			// Browsers also read &#40 and &#0000040 without the semicolon // 01.2027
			if ( strpos( $value, '&#' ) !== false ) {
				$value = (string) preg_replace_callback( '/&#(?:x0{0,20}([2-7][0-9a-f])(?![0-9a-f])|0{0,20}(3[2-9]|[4-9]\d|1[01]\d|12[0-6])(?!\d));?/', function ( $m ) {
					return strtolower( chr( $m[1] !== '' ? hexdec( $m[1] ) : (int) $m[2] ) );
				}, $value );
			}
			if ( strpos( $value, '&' ) !== false ) {
				$value = html_entity_decode( str_replace( array( '&tab;', '&newline;' ), array( "\t", "\n" ), $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			// Browsers leave out tabs and line breaks inside an address // 01.2027
			if ( strpbrk( $value, "\t\r\n" ) !== false && $this->matchGhost( $this->getGhostRegex( 'script_link' ), str_replace( array( "\t", "\r", "\n" ), '', $value ) ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_XSS', 'area' => 'request', 'pattern' => 'script' );
			}
			if ( $this->matchGhost( $this->getGhostRegex( 'script_run' ), $value ) || $this->matchGhost( $this->getGhostRegex( 'script_more' ), $value ) || $this->matchGhost( $this->getGhostRegex( 'script_break' ), $value ) ||
			     $this->matchGhost( $this->getGhostRegex( 'script_text' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_XSS', 'area' => 'request', 'pattern' => 'script' );
			}
		}

		return false;
	}

	/**
	 * Check a value, or a piece of the raw body, for objects, SSRF targets and file reads
	 *
	 * @param string $value
	 * @param array $skip
	 * @param bool $body True for a piece of the raw body
	 *
	 * @return array|false
	 */
	protected function checkValueGhost( $value, $skip, $body = false ) {

		// Serialized PHP objects, plain or base64 encoded // 11.2026
		if ( ! isset( $skip['FW_GHOST_OBJECT_INJECTION'] ) ) {
			if ( $this->matchGhost( $this->getGhostRegex( 'object' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_OBJECT_INJECTION', 'area' => 'request', 'pattern' => 'serialized object' );
			}

			// A stored widget block in a visitor's text // 12.2026
			if ( stripos( $value, 'wp:legacy-widget' ) !== false && preg_match( '/"encoded"\s*+:/', stripslashes( $value ) ) ) {
				return array( 'code' => 'FW_GHOST_OBJECT_INJECTION', 'area' => 'request', 'pattern' => 'widget block' );
			}

			if ( ! $body && isset( $value[23] ) && ! isset( $value[65536] ) && $this->matchGhost( $this->getGhostRegex( 'base64' ), $value ) ) {
				$plain = base64_decode( strtr( $value, '-_', '+/' ) ); //phpcs:ignore
				if ( $plain && $this->matchGhost( $this->getGhostRegex( 'object' ), $plain ) ) {
					return array( 'code' => 'FW_GHOST_OBJECT_INJECTION', 'area' => 'request', 'pattern' => 'base64 object' );
				}
			}
		}

		// Cloud metadata addresses and non-web URL schemes used for SSRF // 11.2026
		if ( ! isset( $skip['FW_GHOST_SSRF'] ) && $this->matchGhost( $this->getGhostRegex( 'ssrf' ), $value ) ) {
			return array( 'code' => 'FW_GHOST_SSRF', 'area' => 'request', 'pattern' => 'ssrf' );
		}

		// PHP stream wrappers, system files and a path that climbs to a secret file // 11.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_LFI'] ) ) {
			if ( $this->matchGhost( $this->getGhostRegex( $body ? 'file_body' : 'file' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'wrapper' );
			}

			if ( $this->hasTraversalGhost( $value ) || ( ! $body && $this->matchGhost( $this->getGhostRegex( 'file_far' ), $value ) ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'traversal' );
			}

			// An XML entity or include that loads a file, and a shell command that prints a secret file // 11.2026
			if ( $this->matchGhost( $this->getGhostRegex( 'xml' ), $value ) || ( stripos( $value, '<!doctype' ) !== false && $this->matchGhost( $this->getGhostRegex( 'dtd' ), $value ) ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'entity' );
			}

			if ( $this->matchGhost( $this->getGhostRegex( 'command' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'command' );
			}

			// PHP code as a data URL anywhere in a value, also inside JSON sent in a form field // 11.2026
			if ( $this->matchGhost( $this->getGhostRegex( 'datauri' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_UPLOAD_PHP_SHELL', 'area' => 'request', 'pattern' => 'data url' );
			}

			// A climb that is still URL-encoded after PHP decoded it, sent encoded twice on purpose // 11.2026
			if ( strpos( $value, '%' ) !== false && $this->matchGhost( $this->getGhostRegex( 'enc_climb' ), $value ) ) {
				return array( 'code' => 'FW_GHOST_FIELD_LFI', 'area' => 'request', 'pattern' => 'encoded traversal' );
			}

			// A PHP file inside the uploads folder named in a value, also when its extension is encoded // 11.2026
			if ( stripos( $value, 'uploads' ) !== false ) {
				$plain = $value;
				for ( $i = 0; $i < 3 && strpos( $plain, '%' ) !== false; $i ++ ) {
					$plain = rawurldecode( $plain );
				}
				if ( $this->hasPieceGhost( '/' . strtr( $plain, '\\', '/' ), '/uploads/', 'upload_php', " \t\r\n\"'<>?#&" ) ) {
					return array( 'code' => 'FW_GHOST_UPLOAD_PHP_SHELL', 'area' => 'request', 'pattern' => 'uploads path' );
				}
			}
		}

		// A loopback address written in decimal, hex, octal or short form // 11.2026
		if ( ! isset( $skip['FW_GHOST_SSRF'] ) && stripos( $value, '://' ) !== false && $this->matchGhost( $this->getGhostRegex( 'loopback' ), $value ) ) {
			return array( 'code' => 'FW_GHOST_SSRF', 'area' => 'request', 'pattern' => 'loopback' );
		}

		// A script loaded from another address, the stored XSS of the 2026 plugin campaigns // 11.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_XSS'] ) && stripos( $value, 'script' ) !== false &&
		     ( $this->hasPieceGhost( $value, '<script', 'script_src', '>' ) || ( stripos( $value, 'createelement' ) !== false && $this->matchGhost( $this->getGhostRegex( 'script_src' ), $value ) ) ) ) {
			return array( 'code' => 'FW_GHOST_FIELD_XSS', 'area' => 'request', 'pattern' => 'script src' );
		}

		return false;
	}

	/**
	 * Check if a path climbs out of its folder to reach a system or secret file
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function hasPieceGhost( $value, $start, $name, $stop ) {
		// Each piece that starts with $start, up to a stop character, is checked on its own, in linear time // 11.2026
		$offset = 0;
		for ( $i = 0; $i < 50 && ( $pos = stripos( $value, $start, $offset ) ) !== false; $i ++ ) {
			$piece = substr( $value, $pos, strcspn( $value, $stop, $pos + strlen( $start ), 300 ) + strlen( $start ) );
			if ( $this->matchGhost( $this->getGhostRegex( $name ), $name === 'upload_php' ? substr( $piece, strlen( $start ) ) : $piece ) ) {
				return true;
			}
			$offset = $pos + strlen( $start );
		}
		return false;
	}

	/**
	 * Check if a path climbs out of its folder to reach a system or secret file
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function hasTraversalGhost( $value ) {

		$offset = 0;
		$climb  = $this->getGhostRegex( 'traversal' );
		$secret = $this->getGhostRegex( 'secret' );

		// The file name must follow the climb in the same unbroken piece of text
		while ( preg_match( $climb, $value, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start  = $match[0][1];
			$length = strcspn( $value, " \t\r\n\"'<>", $start, 300 );

			if ( $length > 6 && preg_match( $secret, substr( $value, $start, $length ) ) ) {
				return true;
			}

			$offset = $start + max( $length, 1 );
		}

		return false;
	}

	/**
	 * Check the request body that PHP did not parse into form fields: JSON, PUT and PATCH forms, XML and text
	 *
	 * @param array $skip
	 *
	 * @return array|false
	 */
	protected function detectBodyGhost( $skip ) {

		// Empty for a multipart form, PHP has already read it into the fields and files
		if ( ! ( $handle = @fopen( 'php://input', 'rb' ) ) ) { //phpcs:ignore
			return false;
		}

		$hit  = false;
		$body = (string) stream_get_contents( $handle, 524289 );
		$type = isset( $_SERVER['CONTENT_TYPE'] ) ? (string) $_SERVER['CONTENT_TYPE'] : ''; //phpcs:ignore
		$text = true;

		// A body that fits is parsed the way WordPress will parse it
		if ( $body !== '' && ! isset( $body[524288] ) ) {
			$first = substr( ltrim( $body ), 0, 1 );

			if ( stripos( $type, 'json' ) !== false || $first === '{' || $first === '[' ) {
				// A body with too many levels is searched as text, parsing it could use up the memory
				if ( substr_count( $body, '{' ) + substr_count( $body, '[' ) <= 10000 ) {
					$json = json_decode( $body, true );
					if ( is_array( $json ) ) {
						$hit  = $this->walkFields( $json, '', $skip );
						$text = false;
					}
				}
			} elseif ( $first !== '<' && stripos( $type, 'x-www-form-urlencoded' ) !== false ) {
				// PHP leaves the form of a PUT, PATCH or DELETE request unparsed
				if ( empty( $_POST ) ) { //phpcs:ignore
					@parse_str( $body, $form ); //phpcs:ignore
					$hit = $this->walkFields( (array) $form, '', $skip );
				}

				$text = false;
			}
		}

		// Anything else is searched as text, piece by piece, so a large body is never skipped
		$tail = '';
		while ( ! $hit && $text && $body !== '' ) {
			$hit  = $this->scanRawBody( $tail . $body, $skip );
			$tail = substr( $body, - 1024 );
			$body = (string) stream_get_contents( $handle, 262144 );
		}

		fclose( $handle ); //phpcs:ignore

		return $hit;
	}

	/**
	 * Search a piece of the raw body
	 *
	 * @param string $text
	 * @param array $skip
	 *
	 * @return array|false
	 */
	protected function scanRawBody( $text, $skip ) {

		// JSON escapes are undone first, so an escaped payload reads like a plain one
		if ( strpos( $text, '\\' ) !== false ) {
			$clean = preg_replace_callback( '/\\\\u00([0-9a-f]{2})/i', function ( $match ) {
				return chr( hexdec( $match[1] ) );
			}, $text );

			$text = str_replace( array( '\\/', '\\"' ), array( '/', '"' ), is_string( $clean ) ? $clean : $text );
		}

		if ( $hit = $this->checkValueGhost( $text, $skip, true ) ) {
			return $hit;
		}

		// A pingback that makes the site call an address inside its own server // 12.2026
		if ( ! isset( $skip['FW_GHOST_SSRF'] ) && stripos( $text, 'pingback.ping' ) !== false && preg_match( '/<string>\s*+([^<\s]{8,300})/i', $text, $match ) && $this->isLocalAddress( $match[1] ) ) {
			return array( 'code' => 'FW_GHOST_SSRF', 'area' => 'request', 'pattern' => 'pingback' );
		}

		// SQL in a short XML-RPC value. Posts sent by an app are longer and are not read here // 12.2026
		if ( ! isset( $skip['FW_GHOST_FIELD_SQLI'] ) && stripos( $text, '<methodcall' ) !== false && preg_match_all( '/<(?:string|value)>([^<]{8,300})</i', $text, $match ) ) {
			foreach ( array_slice( $match[1], 0, 500 ) as $piece ) {
				$hit = $this->checkCodeGhost( html_entity_decode( $piece, ENT_QUOTES, 'UTF-8' ), $skip + array( 'FW_GHOST_FIELD_XSS' => 1, 'FW_GHOST_FIELD_RCE' => 1 ) );
				if ( $hit ) {
					return $hit;
				}
			}
		}

		// The field rules for a JSON body that was too large or too deep to parse
		if ( ! isset( $skip['FW_GHOST_ROLE_ESCALATION'] ) && $this->matchGhost( $this->getGhostRegex( 'role_body' ), $text ) ) {
			return array( 'code' => 'FW_GHOST_ROLE_ESCALATION', 'area' => 'request', 'pattern' => 'body' );
		}

		if ( ! isset( $skip['FW_GHOST_REST_BATCH'] ) && $this->matchGhost( '/"requests"\s*+:\s*+\[/i', $text ) && $this->matchGhost( '/"path"\s*+:/i', $text ) ) {
			return array( 'code' => 'FW_GHOST_REST_BATCH', 'area' => 'request', 'pattern' => 'batch size' );
		}

		if ( ! isset( $skip['FW_GHOST_QS_AUTHOR_SQLI'] ) && $this->matchGhost( '/"author_(?:exclude|_not_in)"\s*+:\s*+\[?\s*+"[0-9,\s-]*+[^0-9,\s"-]/i', $text ) ) {
			return array( 'code' => 'FW_GHOST_QS_AUTHOR_SQLI', 'area' => 'request', 'pattern' => 'body' );
		}

		return false;
	}

	/**
	 * Check if an uploaded file name can run as code or change the server settings
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	protected function isPhpFileName( $name ) {

		// The name as sent, and as a server reads it after a null byte, a space, a colon or a semicolon
		$name = rtrim( basename( str_replace( '\\', '/', (string) $name ) ), ". \t\r\n\0" );
		$cut  = rtrim( (string) preg_replace( '/(\x00|%00|[\s;:]).*$/s', '', $name ), '.' );

		return ( $this->matchGhost( $this->getGhostRegex( 'upload' ), $name ) || ( $cut !== $name && $this->matchGhost( $this->getGhostRegex( 'upload' ), $cut ) ) );
	}

	/**
	 * Search a whole uploaded file for PHP code, also in the short tag forms
	 *
	 * @param string $tmp
	 * @param bool $markup Search also for browser script, for an SVG or HTML file
	 *
	 * @return bool
	 */
	protected function hasPhpCode( $tmp, $markup = false ) {

		if ( $tmp === '' || ! is_uploaded_file( $tmp ) || ! ( $handle = @fopen( $tmp, 'rb' ) ) ) { //phpcs:ignore
			return false;
		}

		$found = false;
		$tail  = '';

		while ( ! $found && ( $chunk = (string) fread( $handle, 262144 ) ) !== '' ) { //phpcs:ignore
			$text = $tail . $chunk;

			if ( strpos( $text, '<?' ) !== false || stripos( $text, '__halt_compiler' ) !== false ) {
				$found = $this->matchGhost( $this->getGhostRegex( 'php' ), $text );
			}

			if ( ! $found && $markup ) {
				$found = $this->matchGhost( $this->getGhostRegex( 'script' ), $text ) || $this->matchGhost( $this->getGhostRegex( 'xml' ), $text );
			}

			$tail = substr( $chunk, - 64 );
		}

		fclose( $handle ); //phpcs:ignore

		return $found;
	}

	/**
	 * Get the uploaded file names and temporary paths, also from multiple file fields
	 *
	 * @param array $files
	 *
	 * @return array
	 */
	protected function getUploadedFiles( $files ) {

		$out = array();

		foreach ( (array) $files as $file ) {
			if ( ! is_array( $file ) || ! isset( $file['name'] ) ) {
				continue;
			}

			$names = (array) $file['name'];
			$tmps  = isset( $file['tmp_name'] ) ? (array) $file['tmp_name'] : array();
			$i     = count( $out );

			array_walk_recursive( $names, function ( $name ) use ( &$out ) {
				$out[] = array( (string) $name, '' );
			} );

			array_walk_recursive( $tmps, function ( $tmp ) use ( &$out, &$i ) {
				if ( isset( $out[ $i ] ) ) {
					$out[ $i ][1] = (string) $tmp;
				}
				$i ++;
			} );
		}

		return $out;
	}

	/**
	 * Theme Detectors - USER_AGENT rules
	 */
	protected function getRulesTDUserAgent() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'DET_UA_HOST'      => '/(wpthemedetector|builtwith|isitwp|wappalyzer|Wappalyzer|mShots|WhatCMS|gochyu|wpdetector|scanwp)/i',
		);

		return $rules;
	}

	/**
	 * The UNION SELECT rule of every level: the two words with only spaces,
	 * comments, ALL or DISTINCT between them
	 *
	 * @return string
	 */
	protected function getUnionSelectRegex() {
		return '/(?<!.)(?!(?:s|search)=(?:[a-z+]|%20)++(?:&post_type=[a-z_-]+)?$).*?union(?:[^a-z&=%\/*-]++|%(?!2[36adf])[0-9a-f][0-9a-f]|(?:\/|%2f)(?:\*|%2a)M?!|(?:\*|%2a)(?:\/|%2f)|(?:\/|%2f)(?:\*|%2a)(?!M?!)(?:[^*%]++|%(?!2a)[0-9a-f][0-9a-f]|(?:\*|%2a)(?!\/|%2f))*+(?:\*|%2a)(?:\/|%2f)|(?:%23|(?:-|%2d)(?:-|%2d))(?:[^&%]++|%(?!0[ad])[0-9a-f][0-9a-f])*+%0[ad]|all(?![a-z])|distinct(?:row)?(?![a-z]))*+select(?![a-z])/is';
	}

	/**
	 * Level 1 (Minimal) - QUERY_STRING rules
	 */
	protected function getRulesL1Query() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_QS_LONG_TOKEN'     => '/([a-z0-9]{2000,})/i',
			'FW_QS_OBJECT_TAG'     => '/(?<!.)(?>.*?(<|%3C))(?>.*?object).*(>|%3E)/i',
			'FW_QS_OBF_OBJECT'     => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?object).*(>|%3E)/i',
			'FW_QS_IFRAME_TAG'     => '/(?<!.)(?>.*?(<|%3C))(?>.*?iframe).*(>|%3E)/i',
			'FW_QS_OBF_IFRAME'     => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?iframe).*(>|%3E)/i',
			'FW_QS_ETC_PASSWD'     => '/(etc(\/|%2f)passwd|self(\/|%2f)environ)/i',
			'FW_QS_BASE64_ENCODE'  => '/(?<!.)(?>.*?base64_encode)(?>.*?\().*\)/i',
			'FW_QS_BASE64_CODEC'   => '/base64_(en|de)code[^(]*\([^)]*\)/i',
			'FW_QS_LOCALHOST'      => '/(^|[^a-z0-9+_-]|%(25)?(2[1-9a-f]|[013-9a-f][0-9a-f]))(localhost|loopback|127\.0\.0\.1)/i',
			'FW_QS_SQL_KEYWORDS_1'  => $this->getUnionSelectRegex(),
			'FW_QS_EVAL_CONCAT'     => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?!.)[^a-z]).*(\(|%28)/i',
		);

		return $rules;
	}


	/**
	 * Level 2 (6G) - USER_AGENT rules
	 */
	protected function getRulesL2UserAgent() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_UA_LONG_TOKEN'      => '/([a-z0-9]{2000,})/i',
			'FW_UA_BAD_CHARS'       => '/(&lt;|%0a|%0d|%27|%3c|%3e|%00|0x00)/i',
			'FW_UA_SHELL_TOKENS'     => '/(base64_decode|bin\/bash|disconnect|eval|lwp-download|unserialize)/i',
			'FW_UA_CRLF_NULL'        => '/(%0A|%0D|%3C|%3E|%00)/i',
			'FW_UA_SCANNER_STACK'    => '/(?<!.)(?>.*?(;|<|>|\'|"|\)|\(|%0A|%0D|%22|%28|%3C|%3E|%00)).*(libwww-perl|wget|python|nikto|curl|scan|java(?!\/[0-9._]+\))|winhttp|HTTrack|clshttp|archiver|loader|email|harvest|extract|grab|miner)/i',
		);

		return $rules;
	}

	/**
	 * Level 2 (6G) - QUERY_STRING rules
	 */
	protected function getRulesL2Query() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_QS_TRAVERSAL_ASSIGN'  => '/[a-zA-Z0-9_]=(\.\.\/\/?)+/i',
			'FW_QS_ABS_PATH_ASSIGN'   => '/[a-zA-Z0-9_]=\/([a-z0-9_.]\/\/?)+/i',
			'FW_QS_PHPSESSID_FORMAT'  => '/=PHP[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i',
			'FW_QS_TRAVERSAL_ENC'     => '/(\.\.\/|%2e%2e%2f|%2e%2e\/|\.\.%2f|%2e\.%2f|%2e\.\/|\.%2e%2f|\.%2e\/)/i',
			'FW_QS_FTP_SCHEME'        => '/ftp:/i',
			'FW_QS_SELF_PATH'         => '/^(.*)\/self\/(.*)$/i',
			'FW_QS_CPATH_URL'         => '/^(.*)cPath=(http|https):\/\/(.*)$/i',
			'FW_QS_ETC_PASSWD'        => '/(etc(\/|%2f)passwd|self(\/|%2f)environ)/i',
			'FW_QS_BASE64_ENCODE'     => '/(?<!.)(?>.*?base64_encode)(?>.*?\().*\)/i',
			'FW_QS_BASE64_CODEC'      => '/base64_(en|de)code[^(]*\([^)]*\)/i',
			'FW_QS_LOCALHOST'         => '/(^|[^a-z0-9+_-]|%(25)?(2[1-9a-f]|[013-9a-f][0-9a-f]))(localhost|loopback|127\.0\.0\.1)/i',
			'FW_QS_GLOBALS'           => '/GLOBALS(=|\[|%[0-9A-Z]{0,2})/i',
			'FW_QS_REQUEST'           => '/(?<![a-z])_REQUEST(=|\[|%[0-9A-Z]{0,2})/i',
			'FW_QS_CTRL_BYTES'        => '/[\x00\x04\x08\x0d\x1b\x20\x3c\x3e\x7f]/',
			'FW_QS_NULL_OUTFILE'      => '/(?:^|[^a-z0-9_]|%(?:25)?[0-9a-f]{2})(?:(?:outfile|load_file)(?:[^a-z0-9_]|%(?:25)?[0-9a-f]{2}|$)|null(?:\+|%(?!(?:25)?2c)(?:25)?[0-9a-f]{2}|\/\*|\*\/)*+(?:,|%(?:25)?2c)(?:\+|,|%(?:25)?[0-9a-f]{2}|\/\*|\*\/)*+null(?:[^a-z0-9_]|$))/i',
			'FW_QS_DOTSLASH_MOTD'     => '/\.\/(motd|etc|bin)/i',
			'FW_QS_SQL_KEYWORDS_1'    => $this->getUnionSelectRegex(),
			'FW_QS_EVAL_CONCAT'       => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?!.)[^a-z]).*(\(|%28)/i',
			'FW_QS_PHP_INI_OVERRIDES' => '/(?<!.)(?>.*?-[sdcr]).*(allow_url_include|allow_url_fopen|safe_mode|disable_functions|auto_prepend_file)/i',
			'FW_QS_SP_EXECUTESQL'     => '/sp_executesql/i',
			'FW_QS_PHP_FUNC_CALLS'    => '/(?:^|[^a-z0-9_]|%(?:25)?[0-9a-f]{2})(?:passthru|shell_exec|proc_open|popen|pcntl_exec|curl_exec|ini_set|phpinfo|unserialize|file_(?:get|put)_contents|fopen|fwrite|fputs|call_user_func(?:_array)?|create_function|gzinflate|gzuncompress|str_rot13|pg_sleep|extractvalue|updatexml|group_concat)(?:\(|%28|(?:\+|%20)++(?:\(|%28)(?:\+|%20)*+(?:\'|"|%2[247]|\$|`|%60))/i',
			'FW_QS_ARG_FUNC_CALLS'    => '/(^|[^a-z0-9_]|%(25)?[0-9a-f]{2})((system|exec)(\(|%28)(?!s?(\)|%29))|(assert|sleep|benchmark|char|chr)(\(|%28)(\+|%20)*(\'|"|%2[247]|\$|`|%60|[0-9.]|\(|%28|\)|%29|[a-z_][a-z0-9_]*(\(|%28)))/i',
			'FW_QS_ENC_EVAL'          => '/(^|[^a-z]|%(25)?[0-9a-f]{2})(e|%65|%45)(v|%76|%56)(a|%61|%41)(l|%6c|%4c)(\(|%28)/i',
			'FW_QS_CLOUD_METADATA'    => '/(169(\.|%2e)254(\.|%2e)169(\.|%2e)254|metadata(\.|%2e)google(\.|%2e)internal)/i',
			'FW_QS_MOSCONFIG'         => '/mosconfig[a-z_]{1,22}(=|%3d)/i',
			'FW_QS_JS_PROTOCOL_CALL'  => '/(?:^|&)(?>[^&]*?javascript(:|%3a))(?!(\+|%20)*void(\(|%28)0(\)|%29)(;|%3b)?(&|$))[^&]*([a-z0-9_$\])]|%29|%5d)(\(|%28|`|%60)/i',
			'FW_QS_EVENT_ATTR'        => '/(?:(\'|"|`|%2[27]|%60)|(?:^|&)(?>[^&]*?(\'|"|`|%2[27]|%60))[^&]*(\+|%20|%09|%0[acd]|\/|%2f))on[a-z]{3,20}(\+|%20|%09|%0[acd])*(=|%3d)/i', // 11.2026
			'FW_QS_REMOTE_INCLUDE'    => '/[a-z0-9_]=https?:\/\/[^&?]*(\?|%3f|%00)(&|$)/i',
			'FW_QS_CRLF_HEADER'       => '/%0[ad](?:\+|%20)*+(?:(?:set-cookie|location|refresh|bcc|cc|cache-control|access-control-[a-z-]++|content-[a-z-]++|x-[a-z0-9-]++)(?:\+|%20)*+(?::|%3a)|HTTP(?:\/|%2f)[0-9])/i',
		);

		return $rules;
	}

	/**
	 * The Medium whole-word checks, a higher level never checks less than Medium
	 */
	protected function getRulesMediumQuery() {
		return array_intersect_key( $this->getRulesL2Query(), array_flip( array(
			'FW_QS_NULL_OUTFILE',
			'FW_QS_PHP_FUNC_CALLS',
			'FW_QS_ARG_FUNC_CALLS',
			'FW_QS_ENC_EVAL',
			'FW_QS_CLOUD_METADATA',
			'FW_QS_MOSCONFIG',
			'FW_QS_JS_PROTOCOL_CALL',
			'FW_QS_EVENT_ATTR',
			'FW_QS_REMOTE_INCLUDE',
			'FW_QS_CRLF_HEADER',
		) ) );
	}

	/**
	 * Level 5 (2026 Ghost Firewall) - USER_AGENT rules
	 */
	protected function getRulesGhostUserAgent() {
		return array(
			'FW_GHOST_UA_EXPLOIT_TOOLS' => '/(wp2shell|hellskeybot|havij|acunetix|nessus|openvas|dirbuster|gobuster|feroxbuster|wfuzz|fuzz\sfaster|nuclei|zgrab|jorgee|nmap\sscripting|\(\)\s*\{|(<|%3c)(script|iframe|svg|img))/i', // 11.2026
			'FW_GHOST_UA_FAKE_BROWSER'  => '/(Mozlila\/|\sBulid\/)/', // 11.2026
		);
	}

	/**
	 * Level 5 (2026 Ghost Firewall) - QUERY_STRING rules
	 */
	protected function getRulesGhostQuery() {
		return array(
			'FW_GHOST_QS_PROTO_POLLUTION' => '/((_|%5f){2}proto(_|%5f){2}|constructor(\[|%5b)prototype)/i', // 11.2026
			'FW_GHOST_QS_NOSQL_OPERATORS' => '/(\[|%5b)(\$|%24)(ne|gt|gte|lt|lte|regex|where|nin|in|exists|or|and)(\]|%5d)/i', // 11.2026
			'FW_GHOST_QS_SQLI_CLAUSE'     => '/(?:order(?:\+|%20)++by(?:\+|%20)++[0-9]++(?:\+|%20)*+(?:--|#|%23|\/\*)|having(?:\+|%20)++[0-9]++(?:\+|%20)*+(?:=|%3d)(?:\+|%20)*+[0-9])/i', // 11.2026
			'FW_GHOST_QS_BACKTICK'        => '/(`|%60)/i', // 11.2026
		);
	}

	/**
	 * Level 5 (2026 Ghost Firewall) - HTTP_REFERER rules
	 */
	protected function getRulesGhostReferer() {
		return array(
			'FW_GHOST_REF_TAGS' => '/(<|%3c)(\/|%2f)?(script|iframe|svg|img|object|embed|body|style)/i', // 11.2026
		);
	}

	/**
	 * Level 2 (6G) - QUERY_STRING XSS/JS rules (conditional by plugin active list)
	 */
	protected function getRulesL2QueryXss() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_QS_SCRIPT_TAG'     => '/(?<!.)(?>.*?(<|%3C))(?>.*?script).*(>|%3E)/i',
			'FW_QS_OBF_SCRIPT'     => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?script).*(>|%3E)/i',
			'FW_QS_EMBED_TAG'      => '/(?<!.)(?>.*?(<|%3C))(?>.*?embed).*(>|%3E)/i',
			'FW_QS_OBF_EMBED'      => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?embed).*(>|%3E)/i',
			'FW_QS_OBJECT_TAG'     => '/(?<!.)(?>.*?(<|%3C))(?>.*?object).*(>|%3E)/i',
			'FW_QS_OBF_OBJECT'     => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?object).*(>|%3E)/i',
			'FW_QS_IFRAME_TAG'     => '/(?<!.)(?>.*?(<|%3C))(?>.*?iframe).*(>|%3E)/i',
			'FW_QS_OBF_IFRAME'     => '/^(?>[\s\S]*?(<|%3C))(?:.*(?!.)[\s\S])*?(?>.*?iframe).*(>|%3E)/i',
			'FW_QS_ANGLE_QUOTES'   => '/(\'|%00)/i',
			'FW_QS_TAG_OPEN'       => '/(?:<|%3c)(?:!|%21|\?|%3f|(?:\/|%2f)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])|(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])(?:[a-z0-9:-]|%[46][1-9a-f]|%[57][0-9a]|%3[0-9])*+(?:\+|%20|%09|%0[acd]|\/|%2f|>|%3e))|(?:>|%3e)(?:<|%3c)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])/i',
			'FW_QS_SQLI_XSS_MIX'   => '/(?:^|&)(?>[^&]*?(;|<|>|\'|"|\)|%0A|%0D|%22|%27|%3C|%3E|%00))(?:[^&]*(\/\*|script([^a-z&]|$))|([^&]*([^a-z&]|%(25)?[0-9a-f]{2}))?(?=[acdi])((drop|create|alter)(?:\+|%20|%0[9a-d])++(table|database|schema|user|view|index|function|procedure|trigger)|delete(?:\+|%20|%0[9a-d])++from|insert(?:\+|%20|%0[9a-d])++into)|(?>(?:[^&]*?([^a-z&]|%(25)?[0-9a-f]{2}))??(?=[abcdeimsu])(union|select|insert|drop|delete|cast|create|char|convert|alter|declare|set|md5|benchmark|encode)(?=[^a-z&]))[^&]*(\(|\)|=|@|\*|--|#|%(25)?(28|29|3d|40|2a|23))|(?>(?:[^&]*?([^a-z&]|%(25)?[0-9a-f]{2}))??(?=[su])(union|select)(?=[^a-z&]))[^&]*(,|%(25)?2c))/i',
		);

		return $rules;
	}

	/**
	 * Level 3 (7G) - USER_AGENT rules
	 */
	protected function getRulesL3UserAgent() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_UA_LONG_TOKEN'    => '/([a-z0-9]{2000,})/i',
			'FW_UA_BAD_CHARS'     => '/(&lt;|%0a|%0d|%27|%3c|%3e|%00|0x00)/i',
			'FW_UA_SHELL_TOKENS'  => '/(base64_decode|bin\/bash|disconnect|eval|lwp-download|unserialize)/i',
		);

		return $rules;
	}

	/**
	 * Level 3 (7G) - QUERY_STRING rules
	 */
	protected function getRulesL3Query() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_QS_LONG_TOKEN'       => '/([a-z0-9]{2000,})/i',
			'FW_QS_SLASH_COLON'      => '/(\/|%2f)(:|%3a)(\/|%2f)/i',
			'FW_QS_ORDER_BY_NUM'     => '/order(\s|%20)+by(\s|%20)*[0-9]+(--)?/i',
			'FW_QS_COMMENT_BLOCK'    => '/(\/|%2f)(\*|%2a)(\*|%2a)(\/|%2f)/i',
			'FW_QS_CKEDITOR'         => '/(ckfinder|fckeditor|fullclick)/i',
			'FW_QS_META_CHARS'       => '/(`|<|>|\^|\|\\\\|0x00|%00|%0d%0a)/i',
			'FW_QS_HEADER_INJECT'    => '/((.*)header:|(.*)set-cookie:(.*)=)/i',
			'FW_QS_LOCALHOST'        => '/(^|[^a-z0-9+_-]|%(25)?(2[1-9a-f]|[013-9a-f][0-9a-f]))(localhost|127(\.|%2e)0(\.|%2e)0(\.|%2e)1)/i',
			'FW_QS_CMD_CHDIR'        => '/(cmd|command)(=|%3d)(chdir|mkdir)(.*)(x20)/i',
			'FW_QS_GLOBALS_REQUEST'  => '/(globals|mosconfig([a-z_]{1,22})|request)(=|\[)/i',
			'FW_QS_WP_CONFIG'        => '/(\/|%2f)((wp-)?config)((\.|%2e)inc)?((\.|%2e)php)/i',
			'FW_QS_TIMTHUMB'         => '/(thumbs?(_editor|open)?|tim(thumbs?)?)((\.|%2e)php)/i',
			'FW_QS_ABS_PATHS'        => '/(absolute_|base|root_)(dir|path)(=|%3d)(ftp|https?)/i',
			'FW_QS_SFTP_INURL'       => '/(s)?(ftp|inurl|php)(s)?(:(%2f|%u2215)(%2f|%u2215))/i',
			'FW_QS_ETC_PASSWD'       => '/((boot|win)((\.|%2e)ini)|etc(\/|%2f)passwd|self(\/|%2f)environ)/i',
			'FW_QS_TRAVERSAL_HEAVY'  => '/(((\/|%2f){3,3})((\.|%2e){3,3})|((\.|%2e){2,2})(\/|%2f|%u2215))/i',
			'FW_QS_FUNC_CALLS'       => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefh])(benchmark|char|exec|fopen|function|html)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefh])(benchmark|char|exec|fopen|function|html)(?!.)[^a-z])(?>.*?(\(|%28)).*(\)|%29)/i',
			'FW_QS_PHP_UUID'         => '/(php)([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i',
			'FW_QS_OBF_EVAL'         => '/(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?:e|%65|%45)(?:v|%76|%56)(?:a|%61|%41)(?:l|%6c|%4c)(?![a-z]))(?>.*?(?:\(|%28)).*(?:\)|%29)/i',
			'FW_QS_PATH_EQ_MOD'      => '/(\/|%2f)(=|%3d|_mm|inurl(:|%3a)(\/|%2f)|(mod|path)(=|%3d)(\.|%2e))/i',
			'FW_QS_EMBED_TAG'        => '/(?<!.)(?>.*?(<|%3c))(?>.*?(e|%65|%45)(m|%6d|%4d)(b|%62|%42)(e|%65|%45)(d|%64|%44)).*(>|%3e)/i',
			'FW_QS_IFRAME_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(i|%69|%49)(f|%66|%46)(r|%72|%52)(a|%61|%41)(m|%6d|%4d)(e|%65|%45)).*(>|%3e)/i',
			'FW_QS_OBJECT_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(o|%4f|%6f)(b|%62|%42)(j|%4a|%6a)(e|%65|%45)(c|%63|%43)(t|%74|%54)).*(>|%3e)/i',
			'FW_QS_SCRIPT_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(s|%73|%53)(c|%63|%43)(r|%72|%52)(i|%69|%49)(p|%70|%50)(t|%74|%54)).*(>|%3e)/i',
			'FW_QS_TAG_OPEN'         => '/(?:<|%3c)(?:!|%21|\?|%3f|(?:\/|%2f)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])|(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])(?:[a-z0-9:-]|%[46][1-9a-f]|%[57][0-9a]|%3[0-9])*+(?:\+|%20|%09|%0[acd]|\/|%2f|>|%3e))|(?:>|%3e)(?:<|%3c)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])/i',
			'FW_QS_CAST_OR_1EQ1'     => '/(\\\\x00|("|%22|\'|%27)?0("|%22|\'|%27)?(=|%3d)("|%22|\'|%27)?0|cast(\(|%28)0x|or%201(=|%3d)1)/i',
			'FW_QS_GLOBALS_ENC'      => '/(g|%67|%47)(l|%6c|%4c)(o|%6f|%4f)(b|%62|%42)(a|%61|%41)(l|%6c|%4c)(s|%73|%53)(=|\[|%[0-9A-Z]{0,2})/i',
			'FW_QS_REQUEST_ENC'      => '/(?<![a-z])(_|%5f)(r|%72|%52)(e|%65|%45)(q|%71|%51)(u|%75|%55)(e|%65|%45)(s|%73|%53)(t|%74|%54)(=|\[|%[0-9A-Z]{2,})/i',
			'FW_QS_JS_PROTOCOL'      => '/(j|%6a|%4a)(a|%61|%41)(v|%76|%56)(a|%61|%31)(s|%73|%53)(c|%63|%43)(r|%72|%52)(i|%69|%49)(p|%70|%50)(t|%74|%54)(:|%3a)(.*)(;|%3b|\)|%29)/i',
			'FW_QS_BASE64_OBF'       => '/(b|%62|%42)(a|%61|%41)(s|%73|%53)(e|%65|%45)(6|%36)(4|%34)(_|%5f)(e|%65|%45|d|%64|%44)(e|%65|%45|n|%6e|%4e)(c|%63|%43)(o|%6f|%4f)(d|%64|%44)(e|%65|%45)(.*)(\()(.*)(\))/i',
			'FW_QS_MALWARE_TOKENS_1' => '/(@copy|\$_(files|get|post)|allow_url_(fopen|include)|auto_prepend_file|blexbot|browsersploit|(c99|php)shell|curl(_exec|test))/i',
			'FW_QS_MALWARE_TOKENS_2' => '/(disable_functions?|document_root|elastix|encodeuricom|exploit|fclose|fgets|file_put_contents|fputs|fsbuff|fsockopen|gethostbyname|grablogin|hmei7)/i',
			'FW_QS_MALWARE_TOKENS_3' => '/(input_file|open_basedir|outfile|passthru|phpinfo|popen|proc_open|quickbrute|remoteview|root_path|safe_mode|shell_exec|site((.){0,2})copier|sux0r|trojan|user_func_array|wget|xertive)/i',
			'FW_QS_SQLI_MIX'         => '/(?<!.)(?!(?:(?:utm_[a-z_]+|mc_[ce]id|gclid|fbclid|msclkid|gad_source)=(?:(?!union|from|sleep|benchmark|0x|--|%25[0-9a-f]{2}|%22|(?<![a-z])(?:%27|\')|(?:%27|\')(?![a-z])|%2f|%2a|%23|%3b|%3c|%3e|%5c|%60)[a-z0-9_.~+*!%\'(),:-])*(?:&|$))+$)(?>.*?(;|<|>|\'|"|\)|%0a|%0d|%22|%27|%3c|%3e|%00))((.*)(\/\*|base64|(benchmark|concat|encode|script|union)([^a-z]|$))|(.*([^a-z]|%(25)?[0-9a-f]{2}))?(alter|cast|convert|create|declare|delete|drop|insert|md5|(?<![a-z]_)request|select|set|update)([^a-z]|$))/i',
			'FW_QS_DOUBLE_ENC_TRAV'  => '/(%252e%252e|(\.\.|%2e%2e)(%252f|%255c)|%252e(%252f|%255c))/i',
			'FW_QS_EVENT_HANDLER'    => '/(?<!.)(?>.*?(<|%3c)).*(\s|%20|\+|%09)on(load|error|focus|blur|toggle|mouseover|mouseenter|mouseout|click|dblclick|keydown|keyup|keypress|submit|change|input|scroll|contextmenu|animationstart|animationend|transitionend|pointerover|pointerdown|wheel|beforeunload|hashchange|play|canplay|loadstart|progress|resize|select|drag)(=|%3d)/i',
			'FW_QS_STACKED_SQL'      => '/(?:;|%3b)(?:\+|%20|\s)*+(?:(?:drop|truncate|alter|rename|create)(?:\+|%20|\s)++(?:table|database)|delete(?:\+|%20|\s)++from|insert(?:\+|%20|\s)++into|update(?:\+|%20|\s)++[a-z0-9_]++(?:\+|%20|\s)++set)/i',
			'FW_QS_BOOLEAN_NUM'      => '/(=|%3d|\+|%20|\s)[0-9]+(\+|%20|\s)+(and|or)(\+|%20|\s)+[0-9]+(\+|%20|\s)*(=|%3d|%3c|%3e|<|>)(\+|%20|\s)*[0-9]+/i',
			'FW_QS_STACKED_SELECT'   => '/(;|%3b)(\+|%20|\s)*select(\+|%20|\s)+[^\s;&%]+(\+|%20|\s)+from(\+|%20|\s)/i',
			'FW_QS_B64_SERIALIZED'   => '/(Tzo[0-9wxyz])/',
			'FW_QS_UNION_SELECT'     => $this->getUnionSelectRegex(),
			'FW_QS_UNION_SELECT_FN'  => '/(?<!.)(?>.*?union)(?>.*?select).*(\(|%28)/i',
			'FW_QS_EVAL_CONCAT'      => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?!.)[^a-z]).*(\(|%28)/i',
		);

		return $rules;
	}

	/**
	 * Level 3 (7G) - REQUEST_URI rules
	 */
	protected function getRulesL3Uri() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_URI_META_CHARS'     => '/(\^|`|<|>|\\\\|\|)/i',
			'FW_URI_LONG_TOKEN'     => '/([a-z0-9]{2000,})/i',
			'FW_URI_TRAILING_GARB'  => '/(\/)(\*|"|\'|\.|,|&|&amp;?)\/?$/i',
			'FW_URI_VBULLETIN'      => '/(\/)(vbulletin|boards|vbforum)(\/)?/i',
			'FW_URI_HEADER_INJECT'  => '/(?<!.)(?>.*?\/)(?:.*header:|(?>.*?set-cookie:).*=)/i',
			'FW_URI_CKEDITOR'       => '/(\/)(ckfinder|fckeditor|fullclick)/i',
			'FW_URI_SFTP_CONFIG'    => '/(\.(s?ftp-?)config|(s?ftp-?)config\.)/i',
			'FW_URI_ZEROS'          => '/(\{0\}|"?0"?="?0|\(\/\(|\+\+\+|\\\\")/i',
			'FW_URI_TIMTHUMB'       => '/(thumbs?(_editor|open)?|tim(thumbs?)?)(\.php)/i',
			'FW_URI_GET_PERMALINK'  => '/(\.|20)(get|the)(_)(permalink|posts_page_url)(\()/i',
			'FW_URI_CRLF_NULL'      => '/(\/\/\/|(?<!\/_static\/|\/_jb_static\/)\?\?|\/&&|(?<!.)(?>.*?\/\*).*\*\/|\/:\/|\\\\\\\\|0x00|%00|%0d%0a)/i',
			'FW_URI_TILDE_ROOT'     => '/(\/%7e)(root|ftp|bin|nobody|named|guest|logs|sshd)(\/)/i',
			'FW_URI_ETC_VAR'        => '/(\/)(etc|var)(\/)(hidden|secret|shadow|ninja|passwd|tmp)(\/)?$/i',
			'FW_URI_SFTP_INURL'     => '/(s)?(ftp|inurl|php)(s)?(:(\/|%2f|%u2215)(\/|%2f|%u2215))/i',
			'FW_URI_EQ_MM_VTI'      => '/(\/)(=|\$&?|&?(pws|rk)=0|_mm|_vti_|(=|\/|;|,)nt\.)/i',
			'FW_URI_DOTFILES'       => '/(\.)(ds_store|htaccess|htpasswd|init?|mysql-select-db)(\/)?$/i',
			'FW_URI_BIN_TOOLS'      => '/(\/)(bin)(\/)(cc|chmod|chsh|cpp|echo|id|kill|mail|nasm|perl|ping|ps|python|tclsh)(\/)?$/i',
			'FW_URI_LOCALHOSTS'     => '/(\/)(::[0-9999]|%3a%3a[0-9999]|127\.0\.0\.1|localhost|makefile|pingserver|wwwroot)(\/)?/i',
			'FW_URI_COMMON_PAYLOAD' => '/(\(null\)|\{\$itemURL\}|cAsT\(0x|(?<!.)(?>.*?echo).*kae|etc\/passwd|eval\(|self\/environ|\+union\+all\+select)/i',
			'FW_URI_JS_PROTOCOL'    => '/(\/)?j((\s)+)?a((\s)+)?v((\s)+)?a((\s)+)?s((\s)+)?c((\s)+)?r((\s)+)?i((\s)+)?p((\s)+)?t((\s)+)?(%3a|:)/i',
			'FW_URI_SHELL_WORDS'    => '/(\/)(awstats|(c99|php|web)shell|document_root|error_log|listinfo|muieblack|remoteview|site((.){0,2})copier|sqlpatch|sux0r)/i',
			'FW_URI_SHELL_FILES'    => '/(?<!.)(?>.*?(\/)((php|web)?shell(?!\/([a-z0-9_-]+\/)*[a-z0-9_-]+(\.min)?\.(css|js)(\?|$))|crossdomain|fileditor|locus7|nstview|php(get|remoteview|writer)|r57|remview|sshphp|storm7|webadmin)).*(\.|\()/i',
			'FW_URI_ADMIN_DIRS'     => '/(\/)(author-panel|(db|mysql)-?admin|filemanager|htdocs|httpdocs|https?|mailman|mailto|msoffice|_?php-my-admin(.*)|tmp|undefined|usage|var|vhosts|webmaster)(\/)/i',
			'FW_URI_FUNC_CALLS'     => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefhlps])(base64_(en|de)code|benchmark|child_terminate|curl_exec|e?chr|eval|function|fwrite|(f|p)open|html|leak|passthru|p?fsockopen|phpinfo|posix_(kill|mkfifo|setpgid|setsid|setuid)|proc_(close|get_status|nice|open|terminate)|(shell_)?exec|system)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefhlps])(base64_(en|de)code|benchmark|child_terminate|curl_exec|e?chr|eval|function|fwrite|(f|p)open|html|leak|passthru|p?fsockopen|phpinfo|posix_(kill|mkfifo|setpgid|setsid|setuid)|proc_(close|get_status|nice|open|terminate)|(shell_)?exec|system)(?!.)[^a-z])(?>.*?(\()).*(\))/i',
			'FW_URI_SHELL_DBS'      => '/(\/)(^$|00.temp00|0day|3index|3xp|70bex?|admin_events|bkht|(php|web)?shell|c99|config(\.)?bak|curltest|db|dompdf|filenetworks|hmei7|index\.php\/index\.php\/index|jahat|kcrew|keywordspy|libsoft|marg|mobiquo|mysql|php-?info|racrew|sql|vuln|(web-?|wp-)?(conf\b|config(uration)?)|xertive)(\.php)/i',
			'FW_URI_BAD_EXTS_1'       => '/(\.)(ab4|ace|afm|ashx|aspx?|bash|ba?k?|bin|bz2|cfg|cfml?|conf\b|config|ctl|dat|db|dist)$/i',
			'FW_URI_BAD_EXTS_2'       => '/(\.)(eml|engine|env|et2|fec|fla|hg|inc|inv|jsp|lqd|make|mbf|mdb|mmw|mny|module|old|one|orig|out)$/i',
			'FW_URI_BAD_EXTS_3'       => '/(\.)(passwd|pdbprofile|psd|pst|ptdb|pwd|py|qbb|qdf|rdf|save|sdb|sh|soa|svn|swl|swo|swp|stx|tax|tgz|theme|tls|tmd|wow|xtmpl|ya?ml)$/i',
		);

		return $rules;
	}

	/**
	 * Level 4 (8G) - HTTP_REFERER rules
	 */
	protected function getRulesL4Referer() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_REF_ORDER_BY'     => '/order(\s|%20)+by(\s|%20)*[0-9]+(--)?/i',
			'FW_REF_BAD_CHARS'    => '/(&lt;|%0a|%0d|%00|0x00|%3c([a-z\/!?]|%2f|%21|%3f))/i',
			'FW_REF_UNLINK_ASSERT'=> '/(@unlink|assert\(|print_r\(|\x00|xbshell)/i',
			'FW_REF_SPAM_PHARMA_1'=> '/(100dollars|blue\spill|cocaine|ejaculat|erectile|erections|hoodia|huronriveracres|impotence)/i',
			'FW_REF_SPAM_PHARMA_2'=> '/(pornhelm|pro[sz]ac|sandyauer|semalt\.com|social-buttions|todaperfeita|tramadol|troyhamby|ultram(?![a-z])|unicauca|valium|viagra|vicodin|xanax|ypxaieo)/i',
		);

		return $rules;
	}

	/**
	 * Level 4 (8G) - USER_AGENT rules
	 */
	protected function getRulesL4UserAgent() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_UA_LONG_TOKEN'    => '/([a-z0-9]{2000,})/i',
			'FW_UA_BAD_CHARS'     => '/(&lt;|%0a|%0d|%27|%3c|%3e|%00|0x00)/i',
			'FW_UA_SHELL_TOKENS'  => '/(base64_decode|bin\/bash|disconnect|eval|lwp-download|unserialize)/i',

			// Massive bad-bot list (kept as-is from your code)
			'FW_UA_BAD_BOTS_1'      => '/(acapbot|acoonbot|alexibot|asterias|attackbot|awario)/i',
			'FW_UA_BAD_BOTS_2'      => '/(backdor|becomebot|binlar|blackwidow|blekkobot|blex|blowfish|bullseye|bunnys|butterfly)/i',
			'FW_UA_BAD_BOTS_3'      => '/(careerbot|casper|checkpriv|cheesebot|cherrypick|chinaclaw|choppy|clshttp|cmsworld|copernic|copyrightcheck|cosmos|crescent)/i',
			'FW_UA_BAD_BOTS_4'      => '/(datacha|diavol|discobot|dittospyder|dotnetdotcom|dumbot)/i',
			'FW_UA_BAD_BOTS_5'      => '/(econtext|emailcollector|emailsiphon|emailwolf|eolasbot|eventures|extract|eyenetie)/i',
			'FW_UA_BAD_BOTS_6'      => '/(feedfinder|flaming|flashget|flicky|foobot|fuck)/i',
			'FW_UA_BAD_BOTS_7'      => '/(g00g1e|getright|go-ahead-got|gozilla|grabnet|grafula|harvest|httracks?|icarus6j|jetbot|jetcar|kmccrew|leechftp|libweb|liebaofast|linkscan|linkwalker|loader|lwp-download)/i',
			'FW_UA_BAD_BOTS_8'      => '/(miner|morfeus|moveoverbot|netmechanic|netspider|nicerspro|nikto|ninja|nominet|octopus|pagegrabber|planetwork|postrank|proximic|purebot|queryn|queryseeker)/i',
			'FW_UA_BAD_BOTS_9'      => '/(radian6|radiation|realdownload|remoteview|scan|semalt|siclab|sindice|sitebot|sitesnagger|skygrid|smartdownload|snoopy|sosospider|spankbot|spbot|sqlmap|stackrambler|stripper|sucker|surftbot|sux0r|suzukacz|suzuran)/i',
			'FW_UA_BAD_BOTS_10'      => '/(takeout|teleport|telesoft|true_robots|turingos|turnit|vampire|vikspider|voideye|webleacher|webreaper|webstripper|webvac|webviewer|webwhacker|winhttp|wwwoffle|woxbot|xaldon|xxxyy|youda|zeus|zmeu|zune|zyborg)/i',
		);

		return $rules;
	}

	/**
	 * Level 4 (8G) - QUERY_STRING rules
	 */
	protected function getRulesL4Query() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_QS_DASH_ONLY'        => '/^(%2d|-)[^=]+$/i',
			'FW_QS_LONG_TOKEN'       => '/([a-z0-9]{4000,})/i',
			'FW_QS_SLASH_COLON'      => '/(\/|%2f)(:|%3a)(\/|%2f)/i',
			'FW_QS_ETC_HOSTS'        => '/(etc\/(hosts|motd|shadow))/i',
			'FW_QS_ORDER_BY_NUM'     => '/order(\s|%20)+by(\s|%20)*[0-9]+(--)?/i',
			'FW_QS_COMMENT_BLOCK'    => '/(\/|%2f)(\*|%2a)(\*|%2a)(\/|%2f)/i',
			'FW_QS_META_CHARS'       => '/(`|<|>|\^|\|\\\\|0x00|%00|%0d%0a)/i',
			'FW_QS_CKEDITOR'         => '/(f?ckfinder|f?ckeditor|fullclick)/i',
			'FW_QS_HEADER_INJECT'    => '/((.*)header:|(.*)set-cookie:(.*)=)/i',
			'FW_QS_LOCALHOST'        => '/(^|[^a-z0-9+_-]|%(25)?(2[1-9a-f]|[013-9a-f][0-9a-f]))(localhost|127(\.|%2e)0(\.|%2e)0(\.|%2e)1)/i',
			'FW_QS_CMD_CHDIR'        => '/(cmd|command)(=|%3d)(chdir|mkdir)(.*)(x20)/i',
			'FW_QS_GLOBALS_REQUEST'  => '/(globals|mosconfig([a-z_]{1,22})|request)(=|\[)/i',
			'FW_QS_WP_CONFIG'        => '/(\/|%2f)((wp-)?config)((\.|%2e)inc)?((\.|%2e)php)/i',
			'FW_QS_TIMTHUMB'         => '/(thumbs?(_editor|open)?|tim(thumbs?)?)((\.|%2e)php)/i',
			'FW_QS_ABS_PATHS'        => '/(absolute_|base|root_)(dir|path)(=|%3d)(ftp|https?)/i',
			'FW_QS_SFTP_INURL'       => '/(s)?(ftp|inurl|php)(s)?(:(\/|%2f|%u2215)(\/|%2f|%u2215))/i',
			'FW_QS_GET_PERMALINK'    => '/(\.|20)(get|the)(_|%5f)(permalink|posts_page_url)(\(|%28)/i',
			'FW_QS_ETC_PASSWD'       => '/((boot|win)((\.|%2e)ini)|etc(\/|%2f)passwd|self(\/|%2f)environ)/i',
			'FW_QS_TRAVERSAL_HEAVY'  => '/(((\/|%2f){3,3})((\.|%2e){3,3})|((\.|%2e){2,2})(\/|%2f|%u2215))/i',
			'FW_QS_FUNC_CALLS'       => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefh])(benchmark|char|exec|fopen|function|html)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefh])(benchmark|char|exec|fopen|function|html)(?!.)[^a-z])(?>.*?(\(|%28)).*(\)|%29)/i',
			'FW_QS_PHP_UUID'         => '/(php)([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i',
			'FW_QS_OBF_EVAL'         => '/(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?:e|%65|%45)(?:v|%76|%56)(?:a|%61|%41)(?:l|%6c|%4c)(?![a-z]))(?>.*?(?:\(|%28)).*(?:\)|%29)/i',
			'FW_QS_PATH_EQ_MOD'      => '/(\/|%2f)(=|%3d|\$&|_mm|inurl(:|%3a)(\/|%2f)|(mod|path)(=|%3d)(\.|%2e))/i',
			'FW_QS_EMBED_TAG'        => '/(?<!.)(?>.*?(<|%3c))(?>.*?(e|%65|%45)(m|%6d|%4d)(b|%62|%42)(e|%65|%45)(d|%64|%44)).*(>|%3e)/i',
			'FW_QS_IFRAME_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(i|%69|%49)(f|%66|%46)(r|%72|%52)(a|%61|%41)(m|%6d|%4d)(e|%65|%45)).*(>|%3e)/i',
			'FW_QS_OBJECT_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(o|%4f|%6f)(b|%62|%42)(j|%4a|%6a)(e|%65|%45)(c|%63|%43)(t|%74|%54)).*(>|%3e)/i',
			'FW_QS_SCRIPT_TAG'       => '/(?<!.)(?>.*?(<|%3c))(?>.*?(s|%73|%53)(c|%63|%43)(r|%72|%52)(i|%69|%49)(p|%70|%50)(t|%74|%54)).*(>|%3e)/i',
			'FW_QS_TAG_OPEN'         => '/(?:<|%3c)(?:!|%21|\?|%3f|(?:\/|%2f)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])|(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])(?:[a-z0-9:-]|%[46][1-9a-f]|%[57][0-9a]|%3[0-9])*+(?:\+|%20|%09|%0[acd]|\/|%2f|>|%3e))|(?:>|%3e)(?:<|%3c)(?:[a-z]|%[46][1-9a-f]|%[57][0-9a])/i',
			'FW_QS_CAST_OR_1EQ1'     => '/(\\\\x00|("|%22|\'|%27)?0("|%22|\'|%27)?(=|%3d)("|%22|\'|%27)?0|cast(\(|%28)0x|or%201(=|%3d)1)/i',
			'FW_QS_GLOBALS_ENC'      => '/(g|%67|%47)(l|%6c|%4c)(o|%6f|%4f)(b|%62|%42)(a|%61|%41)(l|%6c|%4c)(s|%73|%53)(=|\[|%[0-9A-Z]{0,2})/i',
			'FW_QS_REQUEST_ENC'      => '/(?<![a-z])(_|%5f)(r|%72|%52)(e|%65|%45)(q|%71|%51)(u|%75|%55)(e|%65|%45)(s|%73|%53)(t|%74|%54)(=|\[|%[0-9A-Z]{2,})/i',
			'FW_QS_JS_PROTOCOL'      => '/(j|%6a|%4a)(a|%61|%41)(v|%76|%56)(a|%61|%31)(s|%73|%53)(c|%63|%43)(r|%72|%52)(i|%69|%49)(p|%70|%50)(t|%74|%54)(:|%3a)(.*)(;|%3b|\)|%29)/i',
			'FW_QS_BASE64_OBF'       => '/(b|%62|%42)(a|%61|%41)(s|%73|%53)(e|%65|%45)(6|%36)(4|%34)(_|%5f)(e|%65|%45|d|%64|%44)(e|%65|%45|n|%6e|%4e)(c|%63|%43)(o|%6f|%4f)(d|%64|%44)(e|%65|%45)(.*)(\()(.*)(\))/i',

			// Split malware tokens across 3 patterns as per your code
			'FW_QS_MALWARE_TOKENS_1' => '/(@copy|\$_(files|get|post)|allow_url_(fopen|include)|auto_prepend_file|blexbot|browsersploit|call_user_func_array|(php|web)shell|curl(_exec|test)|disable_functions?|document_root)/i',
			'FW_QS_MALWARE_TOKENS_2' => '/(elastix|encodeuricom|exploit|fclose|fgets|file_put_contents|fputs|fsbuff|fsockopen|gethostbyname|grablogin|hmei7|hubs_post-cta|input_file|invokefunction|(\b)load_file|open_basedir|outfile|p3dlite)/i',
			'FW_QS_MALWARE_TOKENS_3' => '/(pass(=|%3d)shell|passthru|phpinfo|phpshells|popen|proc_open|quickbrute|remoteview|root_path|safe_mode|shell_exec|site((.){0,2})copier|sp_executesql|sux0r|trojan|udtudt|user_func_array|wget|wp_insert_user|xertive)/i',

			'FW_QS_SQLI_MIX'         => '/(?<!.)(?!(?:(?:utm_[a-z_]+|mc_[ce]id|gclid|fbclid|msclkid|gad_source)=(?:(?!union|from|sleep|benchmark|0x|--|%25[0-9a-f]{2}|%22|(?<![a-z])(?:%27|\')|(?:%27|\')(?![a-z])|%2f|%2a|%23|%3b|%3c|%3e|%5c|%60)[a-z0-9_.~+*!%\'(),:-])*(?:&|$))+$)(?>.*?(;|<|>|\'|"|\)|%0a|%0d|%22|%27|%3c|%3e|%00))((.*)(\/\*|base64|(benchmark|concat|encode|script)([^a-z]|$))|(.*([^a-z]|%(25)?[0-9a-f]{2}))?(alter|cast|convert|create|declare|delay|delete|drop|hex|insert|load(?!_(?!file))|md5|null|replace|(?<![a-z]_)request|select|set|sleep|truncate|unhex|update)([^a-z]|$))/i',
			'FW_QS_DOUBLE_ENC_TRAV'  => '/(%252e%252e|(\.\.|%2e%2e)(%252f|%255c)|%252e(%252f|%255c))/i',
			'FW_QS_EVENT_HANDLER'    => '/(?<!.)(?>.*?(<|%3c)).*(\s|%20|\+|%09)on(load|error|focus|blur|toggle|mouseover|mouseenter|mouseout|click|dblclick|keydown|keyup|keypress|submit|change|input|scroll|contextmenu|animationstart|animationend|transitionend|pointerover|pointerdown|wheel|beforeunload|hashchange|play|canplay|loadstart|progress|resize|select|drag)(=|%3d)/i',
			'FW_QS_STACKED_SQL'      => '/(?:;|%3b)(?:\+|%20|\s)*+(?:(?:drop|truncate|alter|rename|create)(?:\+|%20|\s)++(?:table|database)|delete(?:\+|%20|\s)++from|insert(?:\+|%20|\s)++into|update(?:\+|%20|\s)++[a-z0-9_]++(?:\+|%20|\s)++set)/i',
			'FW_QS_BOOLEAN_NUM'      => '/(=|%3d|\+|%20|\s)[0-9]+(\+|%20|\s)+(and|or)(\+|%20|\s)+[0-9]+(\+|%20|\s)*(=|%3d|%3c|%3e|<|>)(\+|%20|\s)*[0-9]+/i',
			'FW_QS_STACKED_SELECT'   => '/(;|%3b)(\+|%20|\s)*select(\+|%20|\s)+[^\s;&%]+(\+|%20|\s)+from(\+|%20|\s)/i',
			'FW_QS_B64_SERIALIZED'   => '/(Tzo[0-9wxyz])/',
			'FW_QS_UNION_SELECT'     => $this->getUnionSelectRegex(), // 11.2026
			'FW_QS_UNION_SELECT_FN'  => '/(?<!.)(?>.*?union)(?>.*?select).*(\(|%28)/i',
			'FW_QS_EVAL_CONCAT'      => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[ce])(concat|eval)(?!.)[^a-z]).*(\(|%28)/i',
		);

		return $rules;
	}

	/**
	 * Level 4 (8G) - REQUEST_URI rules
	 *
	 * This is the biggest block in your code; it is included as rule-codes one-to-one
	 * with your preg_match calls so you can log exactly which one triggered.
	 */
	protected function getRulesL4Uri() {
		static $rules = null;
		if ( $rules !== null ) {
			return $rules;
		}

		$rules = array(
			'FW_URI_TRIPLE_COMMA'     => '/(,,,)/i',
			'FW_URI_SEVEN_DASHES'     => '/(-------)/i',
			'FW_URI_META_CHARS'       => '/(\^|`|<|>|\\\\|\|)/i',
			'FW_URI_LONG_TOKEN'       => '/([a-z0-9]{2000,})/i',
			'FW_URI_QUOTE_DOT'        => '/(=?\(\'|%27\)\/?)(\.)/i',
			'FW_URI_TRAILING_GARB'    => '/(\/)(\*|"|\'|\.|,|&|&amp;?)(\/)?$/i',
			'FW_URI_DOTPHP_NUM'       => '/(\.)(php)(\()?([0-9]+)(\))?(\/)?$/i',
			'FW_URI_HEADER_INJECT'    => '/(?<!.)(?>.*?\/)(?:.*header:|(?>.*?set-cookie:).*=)/i',
			'FW_URI_SFTP_CONFIG'      => '/(\.(s?ftp-?)config|(s?ftp-?)config\.)/i',
			'FW_URI_CKEDITOR'         => '/(\/)(f?ckfinder|f?ckeditor|fullclick)/i',
			'FW_URI_DL_FRAMEWORK'     => '/(\/)((force-)?download|framework\/main)(\.php)/i',
			'FW_URI_ZEROS'            => '/(\{0\}|"?0"?="?0|\(\/\(|\+\+\+|\\\\")/i',
			'FW_URI_VBULLETIN'        => '/(\/)(vbull(etin)?|boards|vbforum|vbweb|webvb)(\/)?/i',
			'FW_URI_GET_PERMALINK'    => '/(\.|20)(get|the)(_)(permalink|posts_page_url)(\()/i',
			'FW_URI_CRLF_NULL'        => '/(\/\/\/|(?<!\/_static\/|\/_jb_static\/)\?\?|\/&&|(?<!.)(?>.*?\/\*).*\*\/|\/:\/|\\\\\\\\|0x00|%00|%0d%0a)/i',
			'FW_URI_CGI_ALPHA'        => '/(\/)(cgi_?)?alfa(_?cgiapi|_?data|_?v[0-9]+)?(\.php)/i',
			'FW_URI_TIMTHUMB'         => '/(thumbs?(_editor|open)?|tim(thumbs?)?)((\.|%2e)php)/i',
			'FW_URI_ADMINER'          => '/(\/)((boot)?_?admin(er|istrator|s)(_events)?)(\.php)/i',
			'FW_URI_TILDE_ROOT'       => '/(\/%7e)(root|ftp|bin|nobody|named|guest|logs|sshd)\//i',
			'FW_URI_SHELL_SH3LL'      => '/(\/)(\.?mad|alpha|c99|web)?sh(3|e)ll([0-9]+|\w)(\.php)/i',
			'FW_URI_UPLOADERS'        => '/(\/)(admin-?|file-?)(upload)(bg|_?file|ify|svu|ye)?(\.php)/i',
			'FW_URI_ETC_VAR'          => '/(\/)(etc|var)(\/)(hidden|secret|shadow|ninja|passwd|tmp)(\/)?$/i',
			'FW_URI_SFTP_INURL'       => '/(s)?(ftp|inurl|php)(s)?(:(\/|%2f|%u2215)(\/|%2f|%u2215))/i',
			'FW_URI_EQ_MM_VTI'        => '/(\/)(=|\$&?|&?(pws|rk)=0|_mm|_vti_|(=|\/|;|,)nt\.)/i',
			'FW_URI_DOTFILES'         => '/(\.)(ds_store|htaccess|htpasswd|init?|mysql-select-db)(\/)?$/i',
			'FW_URI_BIN_TOOLS'        => '/(\/)(bin)(\/)(cc|chmod|chsh|cpp|echo|id|kill|mail|nasm|perl|ping|ps|python|tclsh)(\/)?$/i',
			'FW_URI_LOCALHOSTS'       => '/(\/)(::[0-9999]|%3a%3a[0-9999]|127\.0\.0\.1|ccx|localhost|makefile|pingserver|wwwroot)(\/)?/i',
			'FW_URI_JS_PROTOCOL'      => '/(\/)?j((\s)+)?a((\s)+)?v((\s)+)?a((\s)+)?s((\s)+)?c((\s)+)?r((\s)+)?i((\s)+)?p((\s)+)?t((\s)+)?(%3a|:)/i',
			'FW_URI_OLD_STAGING'      => '/^(\/)(old-?site(back)?|old(web)?site(here)?|sites?|staging|undefined)(\/)?$/i',
			'FW_URI_HTTPDOCS'         => '/(\/)(htdocs|httpdocs|https?|mailman|mailto|msoffice|undefined|usage|var|vhosts|webmaster|www)(\/)/i',
			'FW_URI_COMMON_PAYLOAD'   => '/(\(null\)|\{\$itemURL\}|cast\(0x|(?<!.)(?>.*?echo).*kae|etc\/passwd|eval\(|(?<!.)(?>.*?null)(?>.*?(,|%(25)?2c)).*null|open_basedir|self\/environ|\+union\+all\+select)/i',
			'FW_URI_DB_CONFIG'        => '/(\/)(db-?|j-?|my(sql)?-?|setup-?|web-?|wp-?)?(admin-?)?(setup-?)?(conf\b|conf(ig)?)(uration)?(\.?bak|\.inc)?(\.inc|\.old|\.php|\.txt)/i',
			'FW_URI_ADMIN_DIRS'       => '/((?<!.)(?>.*?\/).*(crlf-?injection|xss-?protection)|(\/)(__(inc|jsc)|administrator|author-panel|downloader|(db|mysql)-?admin))(\/)/i',
			'FW_URI_TYPO_FILENAMES'   => '/(\/)(haders|head|hello|helpear|incahe|includes?|indo(sec)?|infos?|install|ioptimizes?|jmail|js|king|kiss|kodox|kro|legion|libsoft)(\.php)/i',
			'FW_URI_PHPUNIT_REMOTE'   => '/(\/)(awstats|document_root|dologin\.action|error.log|extension\/ext|htaccess\.|lib\/php|listinfo|phpunit\/php|remoteview|server\/php|www\.root\.)/i',
			'FW_URI_FUNC_CALLS_1'     => '/(?:(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefhlp])(base64_(en|de)code|benchmark|curl_exec|e?chr|eval|function|fwrite|(f|p)open|html|leak|passthru|p?fsockopen|phpinfo)(?![a-z])(?=.))|(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?=[bcefhlp])(base64_(en|de)code|benchmark|curl_exec|e?chr|eval|function|fwrite|(f|p)open|html|leak|passthru|p?fsockopen|phpinfo)(?!.)[^a-z])(?>.*?(\(|%28)).*(\)|%29)/i',
			'FW_URI_FUNC_CALLS_2'     => '/(?<!.)(?>.*?(?:(?<!.)|[^a-z]|%(?:25)?[0-9a-f]{2})(?:posix_(?:kill|mkfifo|setpgid|setsid|setuid)|(?:child|proc)_(?:close|get_status|nice|open|terminate)|(?:shell_)?exec|system)(?![a-z]))(?>.*?(?:\(|%28)).*(?:\)|%29)/i',
			'FW_URI_SHELL_FILES'      => '/(?<!.)(?>.*?(\/)((c99|php|web)?shell(?!\/([a-z0-9_-]+\/)*[a-z0-9_-]+(\.min)?\.(css|js)(\?|$))|crossdomain|fileditor|locus7|nstview|php(get|remoteview|writer)|r57|remview|sshphp|storm7|webadmin)).*(\.|%2e|\(|%28)/i',
			'FW_URI_WP_FAKE_FILES'    => '/(\/)((wp-)((201\d|202\d|[0-9]{2})|ad|admin(fx|rss|setup)|booking|confirm|crons|data|file|mail|one|plugins?|readindex|reset|setups?|story))(\.php)/i',

			// The remaining huge filename-based patterns from your code (kept)
			'FW_URI_FILENAME_BUCKET_1'=> '/(\/)(^$|-|\!|\w|\.(.*)|100|123|([^iI])?ndex|index\.php\/index|3xp|777|7yn|90sec|99|active|aill|ajs\.delivery|al277|alexuse?|ali|allwrite)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_2'=> '/(\/)(analyser|apache|apikey|apismtp|authenticat(e|ing)|autoload_classmap|backup(_index)?|bakup|bkht|black|bogel|bookmark|bypass|cachee?)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_3'=> '/(\/)(clean|cm(d|s)|con|connector\.minimal|contexmini|contral|curl(test)?|data(base)?|db|db-cache|db-safe-mode|defau11|defau1t|dompdf|dst)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_4'=> '/(\/)(elements|emails?|error.log|ecscache|edit-form|eval-stdin|evil|fbrrchive|filemga|filenetworks?|f0x|gank(\.php)?|gass|gel|guide)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_5'=> '/(\/)(logo_img|lufix|mage|marg|mass|mide|moon|mssqli|mybak|myshe|mysql|mytag_js?|nasgor|newfile|nf_?tracking|nginx|ngoi|ohayo|old-?index)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_6'=> '/(\/)(olux|owl|pekok|petx|php-?info|phpping|popup-pomo|priv|r3x|radio|rahma|randominit|readindex|readmy|reads|repair-?bak|root)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_7'=> '/(\/)(router|savepng|semayan|shell|shootme|sky|socket(c|i|iasrgasf)ontrol|sql(bak|_?dump)?|support|sym403|sys|system_log|test|tmp-?(uploads)?)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_8'=> '/(\/)(traffic-advice|u2p|udd|ukauka|up__uzegp|up14|upxx?|vega|vip|vu(ln)?(\w)?|webroot|weki|wikindex|wp_logns?|wp_wrong_datlib)(\.php)/i',
			'FW_URI_FILENAME_BUCKET_9'=> '/(\/)((wp-?)?install(ation)?|wp(3|4|5|6)|wpfootes|wpzip|ws0|wsdl|wso(\w)?|www|(uploads|wp-admin)?xleet(-shell)?|xmlsrpc|xup|xxu|xxx|zibi|zipy)(\.php)/i',

			'FW_URI_MARKERS_1'        => '/(bkv74|cachedsimilar|core-stab|crgrvnkb|ctivrc|deadcode|deathshop|dkiz|e7xue|eqxafaj90zir|exploits|ffmkpcal|filellli7|(fox|sid)wso|gel4y|goog1es|gvqqpinc)/i',
			'FW_URI_MARKERS_2'        => '/(@md5|00.temp00|0byte|0d4y|0day|0xor|wso1337|1h6j5|3xp|40dd1d|4price|70bex?|a57bze893|abbrevsprl|abruzi|adminer|aqbmkwwx|archivarix|backdoor|beez5|bgvzc29)/i',
			'FW_URI_MARKERS_3'        => '/(handler_to_code|hax(0|o)r|hmei7|hnap1|ibqyiove|icxbsx|indoxploi|jahat|jijle3|kcrew|keywordspy|laobiao|lock360|longdog|marijuan|mod_(aratic|ariimag))/i',
			'FW_URI_MARKERS_4'        => '/(mobiquo|muiebl|osbxamip|phpunit|priv8|qcmpecgy|r3vn330|racrew|raiz0|reportserver|r00t|respectmus|rom2823|roseleif|sh3ll|site((.){0,2})copier|sqlpatch|sux0r)/i',
			'FW_URI_MARKERS_5'        => '/(sym403|telerik|uddatasql|utchiha|visualfrontend|w0rm|wangdafa|wpyii2|wsoyanzo|x5cv|xattack|xbaner|xertive|xiaolei|xltavrat|xorz|xsamxad|xsvip|xxxs?s?|zabbix|zebda)/i',

			'FW_URI_BAD_EXTS_1'       => '/(\.)(ab4|ace|afm|alfa|as(h|m)x?|aspx?|aws|axd|bash|ba?k?|bat|bin|bz2|cfg|cfml?|cms|conf\b|config|ctl|dat|db|dist|dll|eml|eng(ine)?|env|et2|fec|fla|git(ignore)?)$/i',
			'FW_URI_BAD_EXTS_2'       => '/(\.)(hg|idea|inc|index|ini|inv|jar|jspa?|lib|local|log|lqd|make|mbf|mdb|mmw|mny|mod(ule)?|msi|old|one|orig|out|passwd|pdb|php\.(php|suspect(ed)?)|php([^\/])|phtml?|pl|profiles?)$/i',
			'FW_URI_BAD_EXTS_3'       => '/(\.)(pst|ptdb|production|pwd|py|qbb|qdf|rdf|remote|save|sdb|sh|soa|svn|swf|swl|swo|swp|stx|tax|tgz?|theme|tls|tmb|tmd|wok|wow|xsd|xtmpl|xz|ya?ml|za|zlib)$/i',
		);

		return $rules;
	}


	/**
	 * Check if the request only reads robots.txt: no fields, no body
	 *
	 * @return bool
	 */
	public function isRobotsFile() {
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; //phpcs:ignore
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : ''; //phpcs:ignore

		return ( $uri === '/robots.txt' && in_array( $method, array( 'GET', 'HEAD' ), true ) && empty( $_SERVER['CONTENT_LENGTH'] ) && empty( $_SERVER['HTTP_TRANSFER_ENCODING'] ) );
	}

	/**
	 * Returns first match with code/pattern.
	 *
	 * @param string $value
	 * @param array  $rules array('CODE' => '/regex/i', ...)
	 * @param string $area  query|uri|user_agent|referer
	 * @param bool   $skipWhitelisted skip the rules in the whitelist_rules option
	 *
	 * @return array|false
	 */
	protected function matchRules( $value, $rules, $area, $skipWhitelisted = false ) {
		if ( $value === '' || empty( $rules ) ) {
			return false;
		}

		$whitelist = $skipWhitelisted ? $this->getWhitelistRules() : array();

		foreach ( $rules as $code => $regex ) {
			// A site that runs on localhost has its own host in the login and redirect links
			if ( ( $code === 'FW_QS_LOCALHOST' || $code === 'FW_URI_LOCALHOSTS' ) && HMWP_Classes_Tools::isLocalSite() ) {
				continue;
			}

			//A whitelisted rule is skipped on its own, the rules after it still run
			if ( ! empty( $whitelist ) && in_array( (string) $code, $whitelist, true ) ) {
				continue;
			}

			$found = preg_match( $regex, $value );

			// An input that runs the regex engine out of its limits is refused, not let through
			if ( $found === false && in_array( preg_last_error(), array( PREG_BACKTRACK_LIMIT_ERROR, PREG_RECURSION_LIMIT_ERROR, PREG_JIT_STACKLIMIT_ERROR ), true ) ) {
				$found = 1;
			}

			if ( $found ) {
				return array(
					'code'    => (string) $code,
					'area'    => (string) $area,
					'pattern' => (string) $regex,
				);
			}
		}

		return false;
	}

	public function detectBanlist( ) {

		// If user_agent blocking is activated. robots.txt stays readable: it holds the Disallow lines for these crawlers // 01.2027
		if ( ! $this->isRobotsFile() && $banlist = HMWP_Classes_Tools::getOption( 'banlist_user_agent' ) ) {

			if ( ! is_array( $banlist ) ) {
				$banlist = json_decode( $banlist, true );
				$banlist = is_array($banlist) ? $banlist : array();
			}

			if ( ! empty( $banlist ) ) {
				// Remove empty data
				$banlist = array_filter( $banlist );
			}

			if ( ! empty( $banlist ) ) {
				if ( $this->ua <> '' ) {

					// Check if the current item is in the blocked list
					foreach ( $banlist as $item ) {
						if($item <> '') {
							if ( stripos( $this->ua, $item ) !== false ) {
								return true;
							}
						}
					}

				}
			}

		}

		// If referrer blocking is activated
		if ( $banlist = HMWP_Classes_Tools::getOption( 'banlist_referrer' ) ) {

			if ( ! is_array( $banlist ) ) {
				$banlist = json_decode( $banlist, true );
				$banlist = is_array($banlist) ? $banlist : array();
			}

			if ( ! empty( $banlist ) ) {
				// Remove empty data
				$banlist = array_filter( $banlist );
			}

			if ( ! empty( $banlist ) ) {
				if ( isset( $_SERVER['HTTP_REFERER'] ) && $_SERVER['HTTP_REFERER'] <> '' ) {

					// Set the referrer
					$referrer = wp_unslash( $_SERVER['HTTP_REFERER'] ); //phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

					// Check if the current item is in the blocked list
					foreach ( $banlist as $item ) {
						if($item <> '') {
							if ( stripos( $referrer, $item ) !== false ) {
								return true;
							}
						}
					}

				}
			}
		}

		// If hostname blocking is activated
		if ( $banlist = HMWP_Classes_Tools::getOption( 'banlist_hostname' ) ) {

			if ( ! is_array( $banlist ) ) {
				$banlist = json_decode( $banlist, true );
				$banlist = is_array($banlist) ? $banlist : array();
			}

			if ( ! empty( $banlist ) ) {
				// Remove empty data
				$banlist = array_filter( $banlist );
			}

			if ( ! empty( $banlist ) ) {

				// Get caller server IPs
				$ips = $this->getServerVariableIPs();

				if ( ! empty( $ips ) ) {

					// For each IP found on the caller
					foreach ( $ips as $ip ) {
						// Get the hostname from the IP if possible
						$hostname = $this->getHostname( $ip );

						// Check if the current item is in the blocked list
						foreach ( $banlist as $item ) {
							if($item <> '' && $hostname <> ''){
								if ( stripos( $hostname, $item ) !== false ) {
									return true;
								}
							}
						}

					}
				}
			}
		}

		return false;
	}


    /**
     * Check if there are whitelisted IPs for accessing the hidden paths
     *
     * @return void
     * @throws Exception
     */
	public function checkWhitelistIPs() {

		/** @var HMWP_Models_Firewall_Server $server */
		$server = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Firewall_Server' );

		// Only the resolved visitor IP counts, never a header value or a proxy's address
		if ( ! $server->isUnknownIp() && $this->isWhitelistedIP( $server->getIp() ) ) {
			$this->whitelistLevel( HMWP_Classes_Tools::getOption( 'whitelist_level' ) );
		}

	}

	/**
	 * Checks if a given threat code is part of the whitelist rules.
	 *
	 * The method retrieves the whitelist rules from the options and determines
	 * if the provided threat code is included in those rules.
	 *
	 * @return bool Returns true if the threat code is whitelisted, otherwise false.
	 * @throws Exception
	 */
	public function checkWhitelistRule( $code ) {

		if ( $code <> '' && in_array( $code, $this->getWhitelistRules(), true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get the whitelisted rule codes, decoded once per option value
	 *
	 * @return array
	 * @throws Exception
	 */
	public function getWhitelistRules() {

		$raw = HMWP_Classes_Tools::getOption( 'whitelist_rules' );

		if ( $raw !== $this->whitelistRaw ) {
			$this->whitelistRaw = $raw;
			$rules              = ! empty( $raw ) ? json_decode( $raw, true ) : array();
			$this->whitelist    = is_array( $rules ) ? $rules : array();

			// Keep entries saved under the old FW_9G_ codes matching after the rename
			$this->whitelist = array_map( function ( $code ) {
				return str_replace( 'FW_9G_', 'FW_GHOST_', (string) $code );
			}, $this->whitelist );
		}

		return $this->whitelist;
	}

    /**
     * Check if there are whitelisted paths for the current path
     *
     * @return void
     * @throws Exception
     */
	public function checkWhitelistPaths() {

		if ( $this->uri <> '' ) {
			$uri = untrailingslashit( strtok( $this->uri, '?' ) );

            // Check the whitelist URLs
			$whitelist_urls = HMWP_Classes_Tools::getOption( 'whitelist_urls' );
			if ( ! empty( $whitelist_urls ) ) {
                // Unpack and filter whitelist URLs
				$whitelist_urls = json_decode( $whitelist_urls, true );
				// Remove empty data
				$whitelist_urls = array_filter( $whitelist_urls );
			}

			if ( ! empty( $whitelist_urls ) ) {
				foreach ( $whitelist_urls as $path ) {
					foreach ( explode( ',', (string) $path ) as $spath ) {
						if ( $this->isWhitelistPath( $uri, $spath ) ) {
							// Apply whitelist level of security
							$this->whitelistLevel( HMWP_Classes_Tools::getOption( 'whitelist_level' ) );
							break 2;
						}
					}
				}
			}

		}

	}

	/**
	 * Check if the request path starts with a whitelisted path
	 *
	 * @param  string  $uri  Request path without the query
	 * @param  string  $path  Whitelisted path or URL
	 *
	 * @return bool
	 */
	private function isWhitelistPath( $uri, $path ) {

		$path = trim( (string) $path );

		// A full URL counts by its path
		if ( strpos( $path, '://' ) !== false ) {
			$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		}

		$path = '/' . trim( strtolower( $path ), '/' ) . '/';

		// Dot segments and encoded dots or slashes reach another file than the path names // 11.2026
		if ( $path === '//' || ! is_string( $uri ) || ! HMWP_Classes_Tools::isCleanUrlPath( $uri ) || preg_match( '#%(?:2e|2f|5c|00|25)|\\\\#i', $uri ) ) {
			return false;
		}

		$uri  = '/' . trim( strtolower( $uri ), '/' ) . '/';
		$uris = array( $uri );

		// The same page inside the site folder and with index.php permalinks
		$root = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
		$root = is_string( $root ) ? '/' . trim( strtolower( $root ), '/' ) . '/' : '/';
		if ( $root !== '//' && $root !== '/' && strpos( $uri, $root ) === 0 ) {
			$uris[] = $uri = '/' . substr( $uri, strlen( $root ) );
		}
		if ( strpos( $uri, '/index.php/' ) === 0 ) {
			$uris[] = substr( $uri, 10 );
		}

		// The same page behind a language folder like /fr/ or /pt-br/
		foreach ( $uris as $item ) {
			if ( preg_match( '#^/[a-z]{2,3}(?:-[a-z0-9]{2,4})?(/.+)$#', $item, $match ) ) {
				$uris[] = $match[1];
			}
		}

		// Only the start of the request path counts, never a part inside it
		foreach ( $uris as $item ) {
			if ( strpos( $item, $path ) === 0 ) {
				return true;
			}
		}

		return false;
	}


	/**
	 * Check if there are whitelisted IPs for accessing the hidden paths
	 *
	 * @return bool
	 */
	public function isWhitelistedIP( $ip ) {
		$wl_items = array();

		// Fail closed: an invalid/unparsable IP must never be treated as whitelisted,
		// otherwise a malformed forwarded header could downgrade the protections.
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		//jetpack whitelist
		$known_ips = array(
			'122.248.245.244/32',
			'54.217.201.243/32',
			'54.232.116.4/32',
			'185.64.140.0/22',
			'76.74.255.0/22',
			'192.0.64.0/18',
			'192.0.65.0/22',
			'192.0.80.0/22',
			'192.0.96.0/22',
			'192.0.112.0/20',
			'192.0.123.0/22',
			'195.234.108.0/22',
			'54.148.171.133',//WordFence
			'35.83.41.128', //WordFence
			'52.25.185.95', //WordFence
		);

		$local_ips = $this->getLocalIPs();

		if ( HMWP_Classes_Tools::getOption( 'whitelist_ip' ) ) {
			$wl_items = (array) json_decode( HMWP_Classes_Tools::getOption( 'whitelist_ip' ), true );
		}

		//merge all the whitelisted ips and also add the hook for users
		$wl_items = apply_filters( 'hmwp_whitelisted_ips', array_merge( $local_ips, $wl_items, $known_ips ) );
		$wl_items = array_filter( $wl_items );
		$wl_items = array_unique( $wl_items );

		try {
			foreach ( $wl_items as $item ) {
				$item = trim( $item );

				if ( filter_var( $item, FILTER_VALIDATE_IP ) && $ip == $item ) {
					return true;
				}

				if ( strpos( $item, '*' ) === false && strpos( $item, '/' ) === false ) { //no match, no wildcard
					continue;
				}

				if ( strpos( $ip, '.' ) !== false ) {

					if ( strpos( $item, '/' ) !== false ) {
						list( $range, $bits ) = explode( '/', $item, 2 );

						if ( 0 == (int) $bits ) {
							continue;
						}

						if ( (int) $bits < 0 || (int) $bits > 32 ) {
							continue;
						}

						$subnet = ip2long( $range );
						$iplong = ip2long( $ip );
						$mask   = - 1 << ( 32 - $bits );
						$subnet &= $mask;

						if ( ( $iplong & $mask ) == $subnet ) {
							return true;
						}
					}

					$iplong  = ip2long( $ip );
					$ip_low  = ip2long( str_replace( '*', '0', $item ) );
					$ip_high = ip2long( str_replace( '*', '255', $item ) );

					if ( $iplong >= $ip_low && $iplong <= $ip_high ) {//IP is within wildcard range
						return true;
					}
				}

			}
		} catch ( Exception $e ) {
		}

		return false;
	}

	/**
	 * Return the server IP address
	 *
	 * @return array
	 */
	public function getLocalIPs() {

		$ips = array();

		$domain = ( HMWP_Classes_Tools::isMultisites() && defined( 'BLOG_ID_CURRENT_SITE' ) ) ? get_home_url( BLOG_ID_CURRENT_SITE ) : site_url();

		if ( filter_var( $domain, FILTER_VALIDATE_URL ) !== false && strpos( $domain, '.' ) !== false ) {
			if ( ! HMWP_Classes_Tools::isLocalFlywheel() ) {
				$ips[] = '127.0.0.1';

				//set local domain IP
				if ( HMWP_Classes_Tools::getOption( 'hmwp_disable_rest_api' ) ) {
					if( $local_ip = get_transient('hmwp_local_ip') ){
						$ips[] = $local_ip;
					}elseif( $local_ip = @gethostbyname( wp_parse_url($domain, PHP_URL_HOST) ) ) {
						set_transient( 'hmwp_local_ip', $local_ip);
						$ips[] = $local_ip;
					}
				}
			}
		}

		return $ips;

	}

	/**
	 * Check if there are banned IPs for accessing the hidden paths
	 *
	 * @return bool
	 */
	public function isBlacklistedIP( $ip ) {
		$bl_items = array();

		$bl_blacklisted = array(
			'35.214.130.0/22', // detector
			'54.86.50.0/22', // detector
			'172.105.48.0/22', // detector
			'192.185.4.40', // detector
			'172.105.48.130', // detector
			'167.99.233.123', // detector
		);

		if ( HMWP_Classes_Tools::getOption( 'banlist_ip' ) ) {
			$bl_items = (array) json_decode( HMWP_Classes_Tools::getOption( 'banlist_ip' ), true );
		}

		//merge all the whitelisted ips and also add the hook for users
		$bl_items = apply_filters( 'hmwp_banlist_ips', array_merge( $bl_blacklisted, $bl_items ) );

		try {
			foreach ( $bl_items as $item ) {
				$item = trim( $item );

				if ( $ip == $item ) {
					return true;
				}

				if ( strpos( $item, '*' ) === false && strpos( $item, '/' ) === false ) { //no match, no wildcard
					continue;
				}

				if ( strpos( $ip, '.' ) !== false ) {

					if ( strpos( $item, '/' ) !== false ) {
						list( $range, $bits ) = explode( '/', $item, 2 );

						if ( 0 == (int) $bits ) {
							continue;
						}

						if ( (int) $bits < 0 || (int) $bits > 32 ) {
							continue;
						}

						$subnet = ip2long( $range );
						$iplong = ip2long( $ip );
						$mask   = - 1 << ( 32 - $bits );
						$subnet &= $mask;

						if ( ( $iplong & $mask ) == $subnet ) {
							return true;
						}
					}

					$iplong  = ip2long( $ip );
					$ip_low  = ip2long( str_replace( '*', '0', $item ) );
					$ip_high = ip2long( str_replace( '*', '255', $item ) );

					if ( $iplong >= $ip_low && $iplong <= $ip_high ) {//IP is within wildcard range
						return true;
					}
				}

			}
		} catch ( Exception $e ) {
		}

		return false;
	}

    /**
     * Check if the IP is in blacklist
     * Include also the theme detectors
     *
     * @return void
     * @throws Exception
     */
	public function checkBlacklistIPs() {

		// Don't ban IPs in preview mode
		if ( HMWP_Classes_Tools::getValue( 'hmwp_preview' ) == HMWP_Classes_Tools::getOption( 'hmwp_disable_name' ) ) {
			return;
		}

        // Get caller server IPs
		$ips = $this->getServerVariableIPs();

		if ( ! empty( $ips ) ) {
            // For each IP found on the caller
			foreach ( $ips as $ip ) {
                // If the IP is not whitelisted and is blacklisted, block it
                if ( ! $this->isWhitelistedIP( $ip ) && $this->isBlacklistedIP( $ip ) ) {
                    /** @var HMWP_Models_Brute $bruteForceModel */
                    $bruteForceModel = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Brute' );

                    // Register the process as failed
                    $bruteForceModel->bruteForceBlock();
					break;
				}
			}
		}

	}

    /**
     * Whitelist features based on whitelist level
     *
     * @param int $level
     *
     * @return void
     * @throws Exception
     */
	private function whitelistLevel( $level = 0 ) {

		// Disable brute force reCaptcha on whitelist paths
		add_filter( 'hmwp_option_brute_use_math', '__return_false' );
		add_filter( 'hmwp_option_brute_use_turnstile', '__return_false' );
		add_filter( 'hmwp_option_brute_use_captcha', '__return_false' );
		add_filter( 'hmwp_option_brute_use_captcha_v3', '__return_false' );
		add_filter( 'hmwp_preauth_check', '__return_false' );

        // If whitelist_level == 0, stop hiding URLs
		add_filter( 'hmwp_process_hide_urls', '__return_false' );
		add_filter( 'hmwp_process_firewall', '__return_false' );
		add_filter( 'hmwp_process_threats', '__return_false' );

        // If whitelist_level > 0, stop hiding URLs and find/replace process
		if ( $level > 0 ) {
			add_filter( 'hmwp_process_find_replace', '__return_false' );
		}

        // If whitelist_level > 1, stop further processes
		if ( $level > 1 ) {
			//add_filter( 'hmwp_process_init', '__return_false' );
			add_filter( 'hmwp_process_buffer', '__return_false' );
			add_filter( 'hmwp_process_hide_disable', '__return_false' );
		}
	}

	/**
	 * Get Hostname from IP
	 *
	 * @param $ip
	 *
	 * @return array|false|mixed|string
	 */
	private function getHostname( $ip ) {
		$host = false;

		// This function works for IPv4 or IPv6
		if ( function_exists( 'gethostbyaddr' ) ) {
			$host = @gethostbyaddr( $ip );
		}

		if ( ! $host ) {
			$ptr = false;
			if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) !== false ) {
				$ptr = implode( ".", array_reverse( explode( ".", $ip ) ) ) . ".in-addr.arpa";
			} else if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) !== false ) {
				$ptr = implode( ".", array_reverse( str_split( bin2hex( $ip ) ) ) ) . ".ip6.arpa";
			}

			if ( $ptr && function_exists( 'dns_get_record' ) ) {
				$host = @dns_get_record( $ptr, DNS_PTR );

				if ( $host ) {
					$host = $host[0]['target'];
				}

			}
		}

		return $host;
	}

	private function getServerVariableIPs() {
		/** @var HMWP_Models_Firewall_Server $server */
		$server = HMWP_Classes_ObjController::getClass( 'HMWP_Models_Firewall_Server' );

		// Get caller server IP
		return $server->getServerVariableIPs();
	}
}
